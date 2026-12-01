<?php
/**
 * McpSurface — everything MCP, kept out of the frozen discovery.json core. We do
 * NOT run an MCP server; we DISCOVER and advertise the ones a shared mcp-adapter
 * library has registered (WooCommerce, Fluent Cart, the default abilities server,
 * …) and project them into the experimental /.well-known/mcp.json manifest and the
 * SEP-2127 server cards. Reads the live adapter, so it tolerates adapter shape
 * drift and a total absence of MCP alike. Pulls site identity from the Envelope.
 *
 * @package Agentimus
 */

namespace Agentimus\Discovery;

use Agentimus\Settings;

defined( 'ABSPATH' ) || exit;

final class McpSurface {

	/** @var Settings */
	private $settings;

	/** @var Registry */
	private $registry;

	/** @var Envelope The manifest, for shared site identity. */
	private $envelope;

	/**
	 * @param Settings $settings Site identity + feature flags.
	 * @param Registry $registry Collected resources.
	 * @param Envelope $envelope The manifest (site identity source).
	 */
	public function __construct( Settings $settings, Registry $registry, Envelope $envelope ) {
		$this->settings = $settings;
		$this->registry = $registry;
		$this->envelope = $envelope;
	}

	/**
	 * Whether Agentimus's own MCP endpoint is registered and answering right now.
	 * A cheap, envelope-free check for the settings-card status probe — asks the REST
	 * server whether our route exists, exactly the liveness question the old browser
	 * ping asked (a live server 401s, a disabled one 404s), but from the server so the
	 * admin never has to fire an unauthenticated request that logs a console 401. Only
	 * meaningful inside a REST request, where the MCP adapter has registered its route.
	 *
	 * @return bool
	 */
	public static function agentimus_server_live() {
		if ( ! function_exists( 'rest_get_server' ) ) {
			return false;
		}
		$routes = rest_get_server()->get_routes();
		return isset( $routes['/agentimus/v1/mcp'] );
	}

	/**
	 * The MCP/tools surface — served at /.well-known/mcp.json and shown on the admin
	 * Discovery screen, but intentionally NOT part of the frozen discovery.json core
	 * (MCP discovery is still an unsettled proposal).
	 *
	 * Reads {@see Envelope::published_resources()}, NOT the raw registry. It used to collect
	 * straight from the registry "so callers don't round-trip through the full envelope" — which
	 * quietly bypassed owner suppression. An owner who suppressed a Resource still had it published
	 * here, with every tool's description and input/output schemas, at a PUBLIC endpoint. The
	 * envelope's own comment claimed suppression covered "every served surface"; mcp.json is a
	 * served surface, and it did not. A provider proposes, the owner disposes — on every surface,
	 * or the rule is decoration.
	 *
	 * @return array{tools:array[],mcp:array}
	 */
	public function mcp_surface() {
		$resources = $this->envelope->published_resources();
		return array(
			'tools' => $this->tools( $resources ),
			'mcp'   => $this->mcp( $resources ),
		);
	}

	/**
	 * The /.well-known/mcp.json manifest: site identity, the MCP descriptor, and
	 * the tool list — what an agent fetches to find this site's MCP surface.
	 *
	 * @return string
	 */
	public function mcp_json() {
		$surface = $this->mcp_surface();
		$site    = $this->envelope->site();
		$doc     = array(
			'name'        => $site['name'],
			'description' => $site['description'],
			'url'         => $site['url'],
			// Cast to object so an empty descriptor encodes as {}, not [].
			'mcp'         => (object) $surface['mcp'],
			'tools'       => $surface['tools'],
		);
		$json = wp_json_encode( $doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * The MCP Server Card at /.well-known/mcp/server-card.json — a standard SINGLE-server
	 * card (the shape scanners expect), describing the PRIMARY server (the richest,
	 * filterable via `agentimus_mcp_card_server`) with its real, directly-registered
	 * tools — callable at its endpoint by those exact names, NOT the site-wide ability
	 * registry. There is no standard for listing several servers in one card (SEP-2127
	 * defines no array/index), so additional servers get their own cards at the named
	 * sub-path /.well-known/mcp/{id}/server-card.json. Served ONLY when a real MCP server
	 * is advertised; a content site with none returns '' → a clean 404.
	 *
	 * @return string JSON, or '' when no MCP server is available.
	 */
	public function mcp_server_card_json() {
		$surface = $this->mcp_surface();
		$mcp     = $surface['mcp'];
		if ( empty( $mcp['available'] ) || empty( $mcp['servers'] ) ) {
			return '';
		}
		$server = self::primary_server( $mcp['servers'] );
		if ( empty( $server ) ) {
			return '';
		}
		return $this->encode( $this->build_server_card( $server, $mcp ) );
	}

	/**
	 * The per-server card at /.well-known/mcp/{id}/server-card.json — a single-server
	 * card for one named MCP server. Served only for a tool-bearing server matching
	 * $id; an unknown id (or a server with no visible tools) returns '' → a clean 404.
	 *
	 * @param string $id Server id.
	 * @return string JSON, or '' when no such server.
	 */
	public function mcp_server_card_json_for( $id ) {
		$id = (string) $id;
		if ( '' === $id ) {
			return '';
		}
		$surface = $this->mcp_surface();
		$mcp     = $surface['mcp'];
		if ( empty( $mcp['available'] ) ) {
			return '';
		}
		foreach ( $mcp['servers'] as $s ) {
			// ⚠️ Matched on the id alone. It used to require a non-empty tool_list,
			// which was harmless while every server published its tools and became a
			// 404 on an advertised address the moment one stopped.
			if ( isset( $s['id'] ) && (string) $s['id'] === $id ) {
				return $this->encode( $this->build_server_card( $s, $mcp ) );
			}
		}
		return '';
	}

	/**
	 * Deduped union of every resource's PUBLISHED MCP tools — what mcp.json serves,
	 * and what the Discovery screen shows under "Listed in your public file".
	 *
	 * @param array[] $resources Resources.
	 * @return array[]
	 */
	private function tools( $resources ) {
		$tools = array();
		$seen  = array();
		foreach ( $resources as $resource ) {
			foreach ( $resource['tools'] as $tool ) {
				$name = isset( $tool['name'] ) ? $tool['name'] : '';
				if ( '' === $name || isset( $seen[ $name ] ) ) {
					continue;
				}
				// A document is not a tool. It is offered through MCP's resources
				// list, and putting it in `tools` is the same conflation that had
				// the admin counting 4 documents as tools.
				if ( isset( $tool['kind'] ) && 'resource' === $tool['kind'] ) {
					continue;
				}
				// ⛔ THE PUBLICATION BOUNDARY IS PER TOOL, not per resource. A vendor
				// with a mixed hand — some abilities marked `mcp.public`, some not —
				// publishes exactly the hand they dealt. Envelope::wire_resource()
				// draws this line for discovery.json; without it here, a kept-back
				// tool rode into mcp.json on a published group, carrying its full
				// description and input schema.
				if ( isset( $tool['public'] ) && ! (bool) $tool['public'] ) {
					continue;
				}
				$seen[ $name ] = true;
				// `kind`, `public` and `uri` are internal — same reason
				// Envelope::wire_resource() strips them from discovery.json: this
				// document has consumers too. ⛔ `public` is the dangerous one:
				// printed beside `"auth": "wp"` on the same tool, the word says
				// "anyone may run this" to whoever reads the document — the exact
				// misreading that once shipped 32 tools as "no sign-in needed".
				unset( $tool['kind'], $tool['public'], $tool['uri'] );
				$tools[] = $tool;
			}
		}
		return $tools;
	}

	/**
	 * The MCP server descriptor. We do NOT run an MCP server — we advertise one.
	 * If an official MCP adapter is installed we point at it; otherwise we signal
	 * that tools exist via the Abilities API but no server fronts them yet.
	 *
	 * @param array[] $resources Resources.
	 * @return array
	 */
	private function mcp( $resources ) {
		$ability_tools = 0;
		foreach ( $resources as $resource ) {
			$ability_tools += count( $resource['tools'] );
		}

		$servers = $this->mcp_servers();

		if ( ! empty( $servers ) ) {
			// A real MCP server is running — point at it.
			$tools = 0;
			foreach ( $servers as $server ) {
				$tools += $server['tools'];
			}
			// The adapter's default auth is application-password; OAuth applies when
			// the owner has declared an external authorization server OR the built-in
			// one is live (it ships with the MCP server since 1.32 — application
			// passwords still work, but OAuth is the settled discovery handshake, so
			// the hint names it and links its metadata below). Advertising basic-only
			// here made scanners conclude the site "does not implement OAuth".
			$oauth   = trim( (string) $this->settings->get( 'oauth_auth_server', '' ) );
			$builtin = $this->settings->enabled( 'enable_mcp_server' );
			$mcp     = array(
				'available' => true,
				'source'    => 'wordpress-mcp',
				'endpoint'  => $servers[0]['endpoint'],
				'transport' => $servers[0]['transport'],
				'auth'      => ( '' !== $oauth || $builtin ) ? 'oauth' : 'application-password',
				'tools'     => $tools,
				'servers'   => $servers,
			);
		} elseif ( $ability_tools > 0 ) {
			// Tools exist via the Abilities API, but no MCP server fronts them yet.
			$mcp = array(
				'available' => false,
				'source'    => 'abilities',
				'endpoint'  => '',
				'transport' => '',
				'auth'      => '',
				'tools'     => $ability_tools,
				'servers'   => array(),
			);
		} else {
			$mcp = array(
				'available' => false,
				'source'    => '',
				'endpoint'  => '',
				'transport' => '',
				'auth'      => '',
				'tools'     => 0,
				'servers'   => array(),
			);
		}

		// MCP discovery is still an unsettled area of the ecosystem; flag it so
		// consumers treat this block as provisional, not stable contract.
		$mcp['status'] = 'experimental';

		// RFC 9728: a live MCP server is an OAuth protected resource. When the site
		// actually publishes the standard Protected Resource Metadata, link it so an
		// agent uses the settled auth-discovery handshake rather than the bespoke
		// `auth` hint above. Gated on real presence — never a dead link.
		if ( ! empty( $servers ) ) {
			$prm = $this->oauth_prm_url();
			if ( '' !== $prm ) {
				$mcp['auth_metadata'] = $prm;
			}
		}

		/**
		 * Filter the advertised MCP descriptor.
		 *
		 * @param array   $mcp       The descriptor.
		 * @param array[] $resources Collected resources.
		 */
		return (array) apply_filters( 'agentimus_mcp', $mcp, $resources );
	}

	/**
	 * Resolve live MCP servers registered through the shared mcp-adapter library
	 * (WooCommerce, Fluent Cart, the default abilities server, …). Each server is
	 * created during `mcp_adapter_init` and exposes a REST route, so we can hand
	 * agents a concrete endpoint + transport + tool count instead of just
	 * "available". Readable only once that action has fired (it runs on `init`,
	 * before our front-end/REST output), so the front-controller path sees it too.
	 *
	 * @return array[]
	 */
	private function mcp_servers() {
		if ( ! class_exists( '\WP\MCP\Core\McpAdapter' ) || ! did_action( 'mcp_adapter_init' ) ) {
			return array();
		}
		try {
			$adapter = \WP\MCP\Core\McpAdapter::instance();
			if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'get_servers' ) ) {
				return array();
			}
			$out = array();
			foreach ( (array) $adapter->get_servers() as $server ) {
				if ( ! is_object( $server ) || ! method_exists( $server, 'get_server_route_namespace' ) ) {
					continue;
				}
				$namespace = (string) $server->get_server_route_namespace();
				if ( '' === $namespace ) {
					continue;
				}
				$route     = method_exists( $server, 'get_server_route' ) ? (string) $server->get_server_route() : '';
				$held      = method_exists( $server, 'get_tools' ) ? count( (array) $server->get_tools() ) : 0;
				$id        = method_exists( $server, 'get_server_id' ) ? (string) $server->get_server_id() : '';
				if ( 'agentimus' === $id && $held > 0 ) {
					// Our count is the tools an assistant reaches, the same number the
					// admin card shows (ToolRouter::reachable_count()).
					$held = \Agentimus\Abilities\ToolRouter::reachable_count( array_map( array( self::class, 'tool_name' ), (array) $server->get_tools() ) );
				}
				$allow     = $this->publishable_tool_names();
				if ( 'agentimus' === $id && $this->settings->enabled( 'mcp_public_tool_list' ) ) {
					$allow = self::with_our_tools( $server, $allow );
				}
				$tool_list = self::server_tools( $server, $allow );
				$entry     = array(
					'id'          => $id,
					'name'        => method_exists( $server, 'get_server_name' ) ? (string) $server->get_server_name() : '',
					'description' => method_exists( $server, 'get_server_description' ) ? (string) $server->get_server_description() : '',
					'version'     => method_exists( $server, 'get_server_version' ) ? (string) $server->get_server_version() : '',
					'endpoint'  => esc_url_raw( rest_url( trailingslashit( $namespace ) . ltrim( $route, '/' ) ) ),
					'transport' => 'streamable-http',
					// ⭐ THE COUNT IS WHAT THE SERVER REALLY HOLDS, not what this
					// document names. Withholding the list must never become a claim
					// that there is nothing here — "34 tools, sign in to see them" is
					// true and useful; "0 tools" would be a lie told by omission, and
					// it is the shape a reader mistakes for "this server is empty".
					'tools'     => $held,
					// Only the tools something has actually marked publishable. On a
					// stock install that is none of Agentimus's own, by its own
					// declaration — an agent gets the full list over the protocol once
					// it has a key.
					'tool_list' => $tool_list,
				);
				// Link each server to its own SEP-2127 card, so an agent can enumerate
				// servers here and jump straight to each card without guessing.
				// ⚠️ Gated on the ID, never on the tool list: withholding the names
				// must not withdraw the card's ADDRESS, or a link we advertise here
				// starts 404ing — advertising an address that does not exist fails
				// the same honesty test as advertising a tool that is kept back.
				if ( '' !== $id ) {
					$entry['card'] = esc_url_raw( home_url( '/.well-known/mcp/' . rawurlencode( $id ) . '/server-card.json' ) );
				}
				$out[] = $entry;
			}
			return $out;
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * A server tool's name, whatever shape the adapter hands it over in.
	 *
	 * @param mixed $tool A tool.
	 * @return string
	 */
	public static function tool_name( $tool ) {
		if ( is_object( $tool ) && method_exists( $tool, 'getName' ) ) {
			return (string) $tool->getName();
		}
		if ( is_object( $tool ) && method_exists( $tool, 'get_name' ) ) {
			return (string) $tool->get_name();
		}
		return is_string( $tool ) ? $tool : '';
	}

	/**
	 * A server's real, directly-registered MCP tools as `[{name, description}]`.
	 * Read from the live server object (`get_tools()`), so it reflects exactly what
	 * is callable at that server's endpoint — not the ability registry. Tolerant of
	 * adapter shape drift (string entries, missing getters).
	 *
	 * @param object $server An MCP server object.
	 * @param array|null $publishable The names allowed through; null names none.
	 * @param bool   $every  Read every tool, ignoring $publishable. Only for
	 *                       {@see with_our_tools()}, which filters what it gets.
	 * @return array<int,array{name:string,description:string}>
	 */
	private static function server_tools( $server, ?array $publishable = null, $every = false ) {
		// ⛔⛔ THE SAME PUBLICATION RULE AS EVERY OTHER SURFACE — added 2026-08-24,
		// after this path was found ignoring it for as long as it has existed.
		//
		// This asks the LIVE server what it holds, which is why it drifted: the
		// per-tool `public` boundary is drawn over REGISTRY resources ({@see
		// tools()} and Envelope::wire_resource()), and a server object knows
		// nothing about that. So every Agentimus tool — all of them registered
		// with `mcp.public => false`, deliberately, so their signatures stay off
		// public surfaces — was printed into /.well-known/mcp.json with its full
		// description anyway. Four surfaces, one of them saying the opposite of
		// the other three, and the dashboard's own "0 listed" was the truthful one.
		//
		// ⭐ THE RULE, his call: we hold ourselves to what we hold other plugins
		// to. A tool nobody has marked publishable is not named in a served
		// document — ours included. An agent that connects still sees every one
		// of them over the protocol, because that is a question asked WITH a key.
		// ⚠️ The COUNT still goes out ({@see mcp_servers()}), so withholding the
		// names never becomes "this server is empty".
		//
		// ⚠️ $publishable is the set of names {@see tools()} allows through. Null
		// means the caller could not work it out, and then this fails CLOSED —
		// naming nothing is recoverable, naming something kept back is not.
		if ( ! is_object( $server ) || ! method_exists( $server, 'get_tools' ) ) {
			return array();
		}
		$allow = null === $publishable ? array() : $publishable;
		$tools = array();
		foreach ( (array) $server->get_tools() as $tool ) {
			if ( is_object( $tool ) && method_exists( $tool, 'get_name' ) ) {
				$name = (string) $tool->get_name();
				$desc = method_exists( $tool, 'get_description' ) ? (string) $tool->get_description() : '';
			} elseif ( is_object( $tool ) && method_exists( $tool, 'getName' ) ) {
				// Adapter 0.5+: get_tools() returns php-mcp-schema DTOs, whose
				// accessors are camelCase (getName/getDescription, nullable).
				$name = (string) $tool->getName();
				$desc = method_exists( $tool, 'getDescription' ) ? (string) $tool->getDescription() : '';
			} elseif ( is_string( $tool ) ) {
				$name = $tool;
				$desc = '';
			} else {
				continue;
			}
			if ( '' !== $name && ( $every || isset( $allow[ $name ] ) ) ) {
				$tools[] = array( 'name' => $name, 'description' => $desc );
			}
		}
		return $tools;
	}

	/**
	 * The publishable set, plus Agentimus's own tools on its own server.
	 *
	 * ⭐ HIS RULING 2026-11-22: with `mcp_public_tool_list` on, anonymous
	 * tools/list names our tools ({@see \Agentimus\McpPublicSurface}), and the
	 * card must say the same — two public answers about one server may not
	 * disagree. Only our four listed tools ({@see \Agentimus\Abilities\ToolRouter}):
	 * a tool another plugin added to our server through a filter is still theirs
	 * to publish.
	 *
	 * @param object             $server The Agentimus MCP server.
	 * @param array<string,true> $allow  The publishable set so far.
	 * @return array<string,true>
	 */
	private static function with_our_tools( $server, array $allow ) {
		$settings = new \Agentimus\Settings();
		foreach ( self::server_tools( $server, null, true ) as $tool ) {
			// Only the four tools tools/list shows (his ruling 2026-12-01): the
			// rest stay on the server, unlisted, so the card names them no more
			// than tools/list does.
			if ( \Agentimus\Abilities\ToolRouter::is_listed( $tool['name'] ) && ! \Agentimus\McpPublicSurface::held_back( $tool['name'], $settings ) ) {
				$allow[ $tool['name'] ] = true;
			}
		}
		return $allow;
	}

	/**
	 * The names {@see tools()} lets into a served document, as a lookup.
	 *
	 * Built from the same resources and the same per-tool boundary, so the server
	 * card can never name a tool discovery.json withholds — the two documents
	 * disagreeing is exactly the bug this closes.
	 *
	 * @return array<string,true>
	 */
	private function publishable_tool_names() {
		$names = array();
		foreach ( $this->tools( $this->envelope->all_resources() ) as $tool ) {
			if ( isset( $tool['name'] ) && '' !== $tool['name'] ) {
				$names[ (string) $tool['name'] ] = true;
			}
		}
		return $names;
	}

	/**
	 * Choose which single server the server card represents. The well-known path
	 * holds one card, but a site can run several servers — so pick the one with the
	 * most real tools (the card stays non-empty and useful), tie-broken by detection
	 * order. Filterable so a site can pin a specific server by id.
	 *
	 * @param array[] $servers Detected servers (each from mcp_servers()).
	 * @return array The chosen server, or [] when there are none.
	 */
	private static function primary_server( $servers ) {
		$servers = array_values( (array) $servers );
		if ( empty( $servers ) ) {
			return array();
		}

		/**
		 * Filter the server id the MCP server card should describe.
		 *
		 * @param string  $id      Server id to pin ('' = auto: the one with the most tools).
		 * @param array[] $servers All detected servers.
		 */
		$pinned = (string) apply_filters( 'agentimus_mcp_card_server', '', $servers );
		if ( '' !== $pinned ) {
			foreach ( $servers as $s ) {
				if ( isset( $s['id'] ) && $pinned === $s['id'] ) {
					return $s;
				}
			}
		}

		$best = $servers[0];
		foreach ( $servers as $s ) {
			if ( ( isset( $s['tools'] ) ? (int) $s['tools'] : 0 ) > ( isset( $best['tools'] ) ? (int) $best['tools'] : 0 ) ) {
				$best = $s;
			}
		}
		return $best;
	}

	/**
	 * Project a detected server's real tools into the card's `{name, description}`
	 * shape. Used for both the primary server's `tools` and each entry in `servers[]`.
	 *
	 * @param array $server A server row from mcp_servers().
	 * @return array<int,array{name:string,description:string}>
	 */
	private static function card_tools( $server ) {
		$tools = array();
		foreach ( ( isset( $server['tool_list'] ) ? (array) $server['tool_list'] : array() ) as $tool ) {
			$tools[] = array(
				'name'        => isset( $tool['name'] ) ? $tool['name'] : '',
				'description' => isset( $tool['description'] ) ? $tool['description'] : '',
			);
		}
		return $tools;
	}

	/**
	 * Build a standard single-server card array for one server row.
	 *
	 * @param array $server A server from mcp_servers().
	 * @param array $mcp    The MCP descriptor (for auth).
	 * @return array
	 */
	private function build_server_card( $server, $mcp ) {
		$site        = $this->envelope->site();
		$name        = ( isset( $server['name'] ) && '' !== $server['name'] ) ? $server['name'] : $site['name'];
		$version     = ( isset( $server['version'] ) && '' !== $server['version'] ) ? $server['version'] : '1.0.0';
		$description = ( isset( $server['description'] ) && '' !== $server['description'] ) ? $server['description'] : $site['description'];
		$endpoint    = isset( $server['endpoint'] ) ? $server['endpoint'] : '';
		$card        = array(
			'schemaVersion' => '2024-11-05',
			// The same identity twice: top-level name/description/version/serverUrl is
			// the flat shape scanners validate a server card against; serverInfo +
			// transport is the SEP-2127 nesting MCP clients read. Serving only the
			// nested form read as "card missing name/description/version" to the flat
			// consumers, so the card speaks both.
			'name'          => $name,
			'description'   => $description,
			'version'       => $version,
			'serverUrl'     => $endpoint,
			'serverInfo'    => array(
				'name'    => $name,
				'version' => $version,
			),
			'transport'     => array(
				'type' => ( isset( $server['transport'] ) && '' !== $server['transport'] ) ? $server['transport'] : 'http',
				'url'  => $endpoint,
			),
			'tools'         => self::card_tools( $server ),
		);
		// A branded listing is name + description + icon together; the site icon is
		// the only image the owner has actually chosen, so it is the only candidate.
		$icon = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 512 ) : '';
		if ( '' !== $icon ) {
			$card['icon'] = esc_url_raw( $icon );
		}
		if ( ! empty( $mcp['auth'] ) ) {
			// The card speaks standard vocabulary, not WordPress-isms: an
			// application password IS HTTP Basic (RFC 7617), and "oauth2" is the
			// scheme name every client toolchain recognises. A client that has
			// never heard of WordPress can read `http` + `basic` and know exactly
			// how to sign in. The mcp.json descriptor keeps its own established
			// `auth` strings — this translation is card-only.
			if ( 'application-password' === $mcp['auth'] ) {
				$card['auth'] = array(
					'type'        => 'http',
					'scheme'      => 'basic',
					'description' => 'WordPress application password',
				);
			} elseif ( 'oauth' === $mcp['auth'] ) {
				$card['auth'] = array( 'type' => 'oauth2' );
			} else {
				$card['auth'] = array( 'type' => $mcp['auth'] );
			}
			if ( ! empty( $mcp['auth_metadata'] ) ) {
				$card['auth']['metadata'] = $mcp['auth_metadata'];
			}
		}
		return $card;
	}

	/**
	 * The RFC 9728 Protected Resource Metadata URL when this site serves it — by ANY
	 * means: the owner-declared auth server (settings → oauth_auth_server), a real
	 * file on disk, or a registry-registered provider. Lets the MCP block link the
	 * OAuth handshake regardless of HOW the doc is produced. Returns '' — never a
	 * dead link — when nothing serves it.
	 *
	 * @return string Absolute URL, or ''.
	 */
	private function oauth_prm_url() {
		// The built-in OAuth server (live whenever the MCP server is on) publishes
		// its PRM at the issuer-path form — the same URL the endpoint's own 401
		// WWW-Authenticate hints. Prefer it: it describes the MCP endpoint itself.
		if ( $this->settings->enabled( 'enable_mcp_server' ) ) {
			return home_url( '/.well-known/oauth-protected-resource/agentimus/mcp' );
		}
		$served = '' !== trim( (string) $this->settings->get( 'oauth_auth_server', '' ) )
			|| file_exists( \Agentimus\Paths::site_root() . '.well-known/oauth-protected-resource' )
			|| isset( $this->registry->well_known()['oauth-protected-resource'] );
		return $served ? home_url( '/.well-known/oauth-protected-resource' ) : '';
	}

	/**
	 * Pretty JSON for a well-known doc (slashes/unicode unescaped), or '' on failure.
	 *
	 * @param mixed $data Data to encode.
	 * @return string
	 */
	private function encode( $data ) {
		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : '';
	}
}
