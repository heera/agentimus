<?php
/**
 * ⭐ The four listed tools: find-tools, tool-info, run-read-tool, run-write-tool.
 *
 * His ruling, 2026-12-01: tools/list shows only these; every other tool, ours and
 * other plugins' abilities, is reached through them. The router decides nothing
 * about access: what a connection may see and run is exactly what it could before.
 *
 * The real write tier is registered here (the suite boots with writes off) and
 * removed again after each test, so the rest of the suite sees what it always did.
 *
 * @package Agentimus\Tests\Integration
 */

namespace Agentimus\Tests\Integration;

use Agentimus\Abilities\ConnectionAccess;
use Agentimus\Abilities\OtherAbilities;
use Agentimus\Abilities\Registrar;
use Agentimus\Abilities\ToolRouter;
use Agentimus\McpToken;
use Agentimus\Oauth\Server;
use Agentimus\Settings;

/** The adapter's tool DTO, as far as the list filters look at it. */
final class RouterTestTool {
	/** @var string */
	private $name;

	public function __construct( $name ) {
		$this->name = $name;
	}

	public function getName() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- mirrors the adapter DTO.
		return $this->name;
	}
}

/** A tool handed over with the older accessor. */
final class RouterTestOldTool {
	/** @var string */
	private $name;

	public function __construct( $name ) {
		$this->name = $name;
	}

	public function get_name() {
		return $this->name;
	}
}

/** The server the list filter is called for. */
final class RouterTestServer {
	/** @var string */
	private $id;

	public function __construct( $id ) {
		$this->id = $id;
	}

	public function get_server_id() {
		return $this->id;
	}
}

final class ToolRouterDbTest extends DbTestCase {

	const READ  = 'router-shop/list-orders';
	const WRITE = 'router-shop/update-order';

	/** @var Settings */
	private $settings;

	/** @var int */
	private $admin;

	/** @var array */
	private $server_before;

	/** @var array Globals sign_in() changes, put back in tear_down. */
	private $globals_before = array();

	/** @var string[] Abilities this test registered, removed again in tear_down. */
	private $added = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Needs the Abilities API (WP 6.9+).' );
		}
		$this->server_before = $_SERVER;
		$this->globals_before = array(
			'current_screen' => $GLOBALS['current_screen'] ?? null,
			'pagenow'        => $GLOBALS['pagenow'] ?? null,
			'get'            => $_GET,
			'post'           => $_POST,
		);
		McpToken::reset_request();
		Server::reset_request();
		unset( $GLOBALS['wp_rest_application_password_uuid'], $_SERVER['HTTP_AUTHORIZATION'] );
		delete_option( OtherAbilities::OPTION );
		delete_option( McpToken::OPTION );

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		$this->settings = new Settings();
		$this->writes( true );

		$before = array_keys( self::abilities() );
		$this->register_write_tier();
		$this->register_fixture();
		$this->added = array_values( array_diff( array_keys( self::abilities() ), $before ) );
	}

	public function tear_down(): void {
		foreach ( $this->added as $name ) {
			if ( wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
		McpToken::reset_request();
		Server::reset_request();
		$_SERVER                   = $this->server_before;
		$GLOBALS['current_screen'] = $this->globals_before['current_screen'];
		$GLOBALS['pagenow']        = $this->globals_before['pagenow'];
		$_GET                      = $this->globals_before['get'];
		$_POST                     = $this->globals_before['post'];
		parent::tear_down();
	}

	/* -- helpers ---------------------------------------------------------- */

	private static function abilities() {
		$out = array();
		foreach ( wp_get_abilities() as $ability ) {
			$out[ $ability->get_name() ] = true;
		}
		return $out;
	}

	private static function during( $hook, callable $fn ) {
		global $wp_current_filter;
		$wp_current_filter[] = $hook;
		try {
			$fn();
		} finally {
			array_pop( $wp_current_filter );
		}
	}

	private function writes( $on ) {
		$all                        = $this->settings->stored();
		$all['enable_mcp_server']   = true;
		$all['enable_agent_writes'] = $on;
		$this->settings->update( $all );
	}

	/** The real write tier, as a site with writes on registers it. */
	private function register_write_tier() {
		if ( wp_has_ability( 'agentimus/run-write-tool' ) ) {
			return;
		}
		$registrar = new Registrar( $this->settings );
		$method    = new \ReflectionMethod( Registrar::class, 'register_write_abilities' );
		\_af_accessible( $method );
		self::during(
			'wp_abilities_api_init',
			static function () use ( $registrar, $method ) {
				$method->invoke( $registrar, array( $registrar, 'can_manage' ) );
			}
		);
		$this->assertTrue( wp_has_ability( 'agentimus/run-write-tool' ), 'The write tier must really be registered, or this proves nothing.' );
	}

	/** A pretend plugin with one ability that reads and one that writes. */
	private function register_fixture() {
		if ( ! wp_has_ability_category( 'router-shop' ) ) {
			self::during(
				'wp_abilities_api_categories_init',
				static function () {
					wp_register_ability_category( 'router-shop', array( 'label' => 'Router Shop', 'description' => 'A pretend shop.' ) );
				}
			);
		}
		$make = static function ( $name, $readonly ) {
			wp_register_ability(
				$name,
				array(
					'label'               => 'Label of ' . $name,
					'description'         => 'Does ' . $name . '. A second sentence the summary drops.',
					'category'            => 'router-shop',
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array( 'id' => array( 'type' => 'integer' ) ),
						'additionalProperties' => false,
					),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => static function ( $input ) use ( $name ) {
						return array(
							'ran'   => $name,
							'input' => $input,
						);
					},
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array( 'readonly' => $readonly ),
					),
				)
			);
		};
		self::during(
			'wp_abilities_api_init',
			static function () use ( $make ) {
				$make( self::READ, true );
				$make( self::WRITE, false );
			}
		);
	}

	/** Seat the shared token with this access and scope, as a real request would. */
	private function sign_in( array $access, $scope = 'write' ) {
		$token = McpToken::create( $scope, $this->admin );
		McpToken::set_access( $access );
		$state          = get_option( McpToken::OPTION );
		$state['scope'] = $scope;
		update_option( McpToken::OPTION, $state );
		McpToken::reset_request();
		// A token signs in only on a front-end request to the MCP address. An
		// earlier test can leave an admin screen or a rest_route behind; clear
		// them, and tear_down puts them back.
		$GLOBALS['current_screen'] = null;
		$GLOBALS['pagenow']        = 'index.php';
		unset( $_GET['rest_route'], $_POST['rest_route'] );
		$_SERVER['REQUEST_URI']        = '/wp-json/agentimus/v1/mcp';
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		$this->assertSame( $this->admin, McpToken::authenticate( false ), 'The token must really sign in.' );
	}

	private function router() {
		return new ToolRouter( new Registrar( $this->settings ), $this->settings );
	}

	private function find( array $input = array() ) {
		$out = wp_get_ability( 'agentimus/find-tools' )->execute( $input );
		$this->assertNotWPError( $out );
		$kinds = array();
		foreach ( $out['tools'] as $row ) {
			$kinds[ $row['name'] ] = $row['kind'];
		}
		return $kinds;
	}

	private function route( $runner, array $input ) {
		return wp_get_ability( 'agentimus/run-' . $runner . '-tool' )->execute( $input );
	}

	/* -- what is listed --------------------------------------------------- */

	public function test_the_tool_list_keeps_only_the_four_router_tools() {
		$tools = array();
		foreach ( array( 'find-tools', 'tool-info', 'run-read-tool', 'run-write-tool', 'read-readiness', 'create-content', 'run-ability' ) as $slug ) {
			$tools[] = new RouterTestTool( 'agentimus-' . $slug );
		}
		$tools[] = new RouterTestTool( 'other-plugin-orders' );
		$kept    = array_map(
			static function ( $t ) {
				return $t->getName();
			},
			( new Registrar( $this->settings ) )->keep_listed_tools( $tools, new RouterTestServer( 'agentimus' ) )
		);
		$this->assertSame( array( 'agentimus-find-tools', 'agentimus-tool-info', 'agentimus-run-read-tool', 'agentimus-run-write-tool' ), $kept );
	}

	// Review 12-01: the filter must never empty a list it cannot read.
	public function test_the_list_filter_drops_nothing_it_cannot_read() {
		$registrar = new Registrar( $this->settings );
		$tools     = array( new RouterTestTool( 'agentimus-read-readiness' ), new RouterTestTool( 'acme-orders' ) );
		$this->assertSame( $tools, $registrar->keep_listed_tools( $tools ), 'No server named: the list is left alone.' );
		$this->assertSame( $tools, $registrar->keep_listed_tools( $tools, new RouterTestServer( 'acme' ) ), 'Another server\'s list is not ours.' );

		$mixed = array( new RouterTestOldTool( 'agentimus-find-tools' ), new RouterTestOldTool( 'agentimus-read-readiness' ), array( 'name' => 'agentimus-tool-info' ), 42 );
		$kept  = $registrar->keep_listed_tools( $mixed, new RouterTestServer( 'agentimus' ) );
		$this->assertCount( 3, $kept, 'An older accessor and an array are read; a shape it cannot read is kept.' );
		$this->assertSame( 'agentimus-find-tools', $kept[0]->get_name() );
		$this->assertSame( 42, $kept[2] );
	}

	public function test_the_card_and_the_public_files_count_the_tools_an_assistant_reaches() {
		$this->assertSame(
			2,
			ToolRouter::reachable_count( array( 'agentimus/find-tools', 'agentimus-run-read-tool', 'agentimus/run-ability', 'agentimus/check-page', 'agentimus-site-info' ) )
		);
	}

	public function test_find_tools_lists_every_tool_once_with_a_short_line_and_its_kind() {
		$out = wp_get_ability( 'agentimus/find-tools' )->execute( array() );
		$this->assertNotWPError( $out );
		$names = array_column( $out['tools'], 'name' );
		$this->assertSame( count( $names ), count( array_unique( $names ) ), 'No tool is listed twice.' );
		foreach ( array_merge( ToolRouter::LISTED, ToolRouter::FOLDED ) as $slug ) {
			$this->assertNotContains( $slug, $names, $slug . ' is not a tool to find: it is how you find and run them.' );
		}
		foreach ( $out['tools'] as $row ) {
			$this->assertNotSame( '', $row['about'], $row['name'] . ' needs a one-line summary.' );
			$this->assertLessThanOrEqual( ToolRouter::ABOUT_MAX, mb_strlen( $row['about'] ), $row['name'] . ': ' . $row['about'] );
		}
		$kinds = $this->find();
		$this->assertSame( 'read', $kinds['check-page'] );
		$this->assertSame( 'write', $kinds['write-topics'] );
		$this->assertSame( count( $names ), $out['total'] );
		$this->assertArrayHasKey( 'skills', $out, 'The owner\'s skills ride along with the first discovery.' );
	}

	public function test_a_query_narrows_the_list_and_says_so() {
		$out = wp_get_ability( 'agentimus/find-tools' )->execute( array( 'query' => 'alt text' ) );
		$this->assertNotWPError( $out );
		$this->assertSame( array( 'describe-image', 'describe-content-image' ), array_column( $out['tools'], 'name' ) );
		$this->assertStringContainsString( '2 of', $out['note'] );

		$writes = $this->find( array( 'kind' => 'write' ) );
		$this->assertNotContains( 'read', array_values( $writes ) );
	}

	public function test_tool_info_gives_the_full_description_and_both_schemas() {
		$out = wp_get_ability( 'agentimus/tool-info' )->execute( array( 'tool' => 'agentimus-check-page' ) );
		$this->assertNotWPError( $out );
		$this->assertSame( 'check-page', $out['name'] );
		$this->assertSame( 'run-read-tool', $out['runWith'] );
		$this->assertSame( wp_get_ability( 'agentimus/check-page' )->get_description(), $out['description'] );
		$this->assertSame( wp_get_ability( 'agentimus/check-page' )->get_output_schema(), $out['output'] );
		$this->assertArrayHasKey( 'post_id', $out['input']['properties'] );
	}

	/* -- running ---------------------------------------------------------- */

	public function test_run_read_tool_runs_a_read_with_input_as_an_object_or_a_json_string() {
		$post = self::factory()->post->create( array( 'post_title' => 'Routed' ) );
		foreach ( array( array( 'post_id' => $post ), wp_json_encode( array( 'post_id' => $post ) ) ) as $input ) {
			$out = $this->route( 'read', array( 'tool' => 'read-content', 'input' => $input ) );
			$this->assertNotWPError( $out );
			$this->assertSame( 'read-content', $out['tool'] );
			$this->assertSame( $post, $out['result']['postId'] );
			$this->assertSame( 'Routed', $out['result']['title'] );
		}
		$this->assertNotWPError( $this->route( 'read', array( 'tool' => 'site-info' ) ), 'A tool that takes no input runs with none.' );
	}

	public function test_each_runner_refuses_the_other_kind_and_does_nothing() {
		$post = self::factory()->post->create();
		$out  = $this->route( 'read', array( 'tool' => 'write-topics', 'input' => array( 'post_id' => $post, 'topics' => array( 'x' ) ) ) );
		$this->assertWPError( $out );
		$this->assertSame( 'agentimus_needs_run_write_tool', $out->get_error_code() );
		$this->assertEmpty( get_post_meta( $post, '_agentimus_topics', true ), 'Nothing was written.' );

		$out = $this->route( 'write', array( 'tool' => 'site-info' ) );
		$this->assertWPError( $out );
		$this->assertSame( 'agentimus_needs_run_read_tool', $out->get_error_code() );
	}

	public function test_unknown_tools_and_bad_input_are_refused_in_words() {
		$out = $this->route( 'read', array( 'tool' => 'no-such-tool' ) );
		$this->assertSame( 'agentimus_tool_not_available', $out->get_error_code() );
		$this->assertStringContainsString( 'find-tools', $out->get_error_message() );

		$out = $this->route( 'read', array( 'tool' => 'site-info', 'input' => '[1,' ) );
		$this->assertSame( 'agentimus_input_not_object', $out->get_error_code() );

		$out = $this->route( 'read', array( 'tool' => 'list-plugins' ) );
		$this->assertSame( 'agentimus_tool_not_available', $out->get_error_code(), 'The folded tools are not reached through the router.' );
	}

	/* -- access is exactly what it was ------------------------------------ */

	public function test_a_read_only_key_sees_and_runs_no_write_tool() {
		$this->sign_in( ConnectionAccess::some( array() ), 'read' );
		$kinds = $this->find();
		$this->assertNotEmpty( $kinds );
		$this->assertNotContains( 'write', array_values( $kinds ), 'No write tool is offered to a key that cannot write.' );
		$this->assertFalse( ( new Registrar( $this->settings ) )->tool_visible( 'agentimus-run-write-tool' ), 'Nor is the runner for writes.' );

		$out = $this->route( 'write', array( 'tool' => 'write-topics', 'input' => array( 'post_id' => 1, 'topics' => array( 'x' ) ) ) );
		$this->assertWPError( $out, 'The write runner refuses a read-only key.' );
		$out = $this->route( 'read', array( 'tool' => 'write-topics', 'input' => array( 'post_id' => 1, 'topics' => array( 'x' ) ) ) );
		$this->assertSame( 'agentimus_tool_not_available', $out->get_error_code() );
	}

	public function test_only_some_things_offers_and_runs_only_the_ticked_boxes() {
		$this->sign_in( ConnectionAccess::some( array( 'reviews' ) ) );
		$kinds = $this->find();
		$this->assertSame( 'write', $kinds['set-aside-page'] ?? null, 'A ticked box is offered.' );
		$this->assertArrayNotHasKey( 'write-topics', $kinds, 'An unticked one is not.' );
		$this->assertArrayHasKey( 'check-page', $kinds, 'Reading is always included.' );

		$post = self::factory()->post->create();
		$out  = $this->route( 'write', array( 'tool' => 'write-topics', 'input' => array( 'post_id' => $post, 'topics' => array( 'x' ) ) ) );
		$this->assertSame( 'agentimus_tool_not_available', $out->get_error_code() );
		$this->assertEmpty( get_post_meta( $post, '_agentimus_topics', true ), 'Nothing was written.' );
	}

	public function test_a_write_tool_run_through_the_router_still_runs_its_own_checks() {
		$editor = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $editor );
		$post = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		$out  = $this->route( 'write', array( 'tool' => 'write-topics', 'input' => array( 'post_id' => $post, 'topics' => array( 'x' ) ) ) );
		$this->assertWPError( $out, 'A subscriber may not set another person\'s topics, router or not.' );
	}

	/* -- other plugins' abilities ----------------------------------------- */

	public function test_another_plugins_ability_is_found_only_once_the_owner_turns_it_on() {
		$this->assertArrayNotHasKey( self::READ, $this->find(), 'Every ability starts off.' );

		OtherAbilities::set( array( self::READ, self::WRITE ), true );
		$out  = wp_get_ability( 'agentimus/find-tools' )->execute( array( 'query' => 'router-shop' ) );
		$rows = array();
		foreach ( $out['tools'] as $row ) {
			$rows[ $row['name'] ] = $row;
		}
		$this->assertSame( 'read', $rows[ self::READ ]['kind'] );
		$this->assertSame( 'write', $rows[ self::WRITE ]['kind'] );
		$this->assertSame( 'router-shop', $rows[ self::READ ]['plugin'] );
		$this->assertSame( 'Does ' . self::READ . '.', $rows[ self::READ ]['about'] );

		$ran = $this->route( 'read', array( 'tool' => self::READ, 'input' => array( 'id' => 3 ) ) );
		$this->assertNotWPError( $ran );
		$this->assertSame( 3, $ran['result']['input']['id'] );
		$this->assertStringContainsString( 'data', $ran['note'] );

		$this->assertSame( 'agentimus_needs_run_write_tool', $this->route( 'read', array( 'tool' => self::WRITE ) )->get_error_code() );
		$this->assertNotWPError( $this->route( 'write', array( 'tool' => self::WRITE, 'input' => array( 'id' => 4 ) ) ) );

		$info = wp_get_ability( 'agentimus/tool-info' )->execute( array( 'tool' => self::READ ) );
		$this->assertSame( 'router-shop', $info['plugin'] );
		$this->assertStringContainsString( 'data', $info['note'] );
	}

	public function test_a_connection_without_the_abilities_box_finds_no_plugin_ability() {
		OtherAbilities::set( array( self::READ ), true );
		$this->sign_in( ConnectionAccess::some( array( 'posts' ) ) );
		$this->assertArrayNotHasKey( self::READ, $this->find() );
		$this->assertSame( 'agentimus_tool_not_available', $this->route( 'read', array( 'tool' => self::READ ) )->get_error_code() );
	}

	public function test_at_the_read_level_a_writing_plugin_ability_is_not_offered() {
		OtherAbilities::set( array( self::READ, self::WRITE ), true );
		$this->writes( false );
		$kinds = $this->find();
		$this->assertSame( 'read', $kinds[ self::READ ] ?? null );
		$this->assertArrayNotHasKey( self::WRITE, $kinds );
	}

	/* -- review 12-01 ----------------------------------------------------- */

	public function test_find_tools_runs_with_no_input_at_all() {
		$out = wp_get_ability( 'agentimus/find-tools' )->execute();
		$this->assertNotWPError( $out, 'Called with nothing, as over REST with no ?input.' );
		$this->assertNotEmpty( $out['tools'] );
	}

	public function test_only_a_user_who_may_read_skills_gets_them_from_find_tools() {
		\Agentimus\Abilities\Skills::save_from_owner( 0, 'Private rule', 'Before anything', 'Steps.', true );
		$this->assertSame( 'Private rule', $this->find_out()['skills'][0]['name'] ?? null, 'The owner gets them.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array(), $this->find_out()['skills'], 'An editor does not: list-skills needs manage_options too.' );
	}

	public function test_the_write_runner_carries_the_drafting_rules() {
		$description = wp_get_ability( 'agentimus/run-write-tool' )->get_description();
		$this->assertStringContainsString( \Agentimus\Assistant::readability_rules(), $description );
		$this->assertStringContainsString( 'MARKUP:', $description );
	}

	public function test_a_query_that_is_not_text_is_refused_not_ignored() {
		$out = wp_get_ability( 'agentimus/find-tools' )->execute( array( 'query' => "alt \xC3\x28 text" ) );
		$this->assertWPError( $out );
		$this->assertSame( 'agentimus_bad_query', $out->get_error_code() );
	}

	private function find_out() {
		$out = wp_get_ability( 'agentimus/find-tools' )->execute( array() );
		$this->assertNotWPError( $out );
		return $out;
	}

	/* -- after the blind test, 12-01 -------------------------------------- */

	// An unbriefed agent spent calls on tool-info for tools that take nothing,
	// and on list-skills after find-tools had already given the skills.
	public function test_find_tools_marks_tools_that_take_no_input_and_leaves_out_list_skills() {
		$rows = array();
		foreach ( $this->find_out()['tools'] as $row ) {
			$rows[ $row['name'] ] = $row;
		}
		$this->assertTrue( $rows['read-readiness']['noInput'] ?? false, 'read-readiness takes nothing.' );
		$this->assertArrayNotHasKey( 'noInput', $rows['check-page'], 'check-page needs a post.' );
		$this->assertArrayNotHasKey( 'list-skills', $rows, 'find-tools already gives the skills.' );
		$this->assertStringContainsString( 'noInput', $this->find_out()['how'] );
	}
}
