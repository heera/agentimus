<?php
/**
 * The "List" section of the editor's JSON-LD tab: confirm, edit or remove the
 * list a post publishes as a schema.org ItemList ({@see ItemList}).
 *
 * The panel shows every heading (h2–h4), with the detector's suggestion
 * ({@see ListDetect}) ticked in advance, so a wrong guess is one untick and a
 * missed item is one tick. Nothing is published until the person saves.
 *
 * Jump links: in the block editor, saving gives each chosen heading that has no
 * id an anchor, exactly as typing in the block's "HTML anchor" field does. That
 * is an ordinary unsaved edit in the editor, published when the person updates
 * the post; the server never rewrites post content for this. Until then the
 * JSON-LD names the item without a jump link, because {@see ItemList::node()}
 * links only to ids the page really has.
 *
 * Gated by the JSON-LD switch (`enable_schema`): off means the section is not
 * shown AND the routes refuse.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class ListMetaBox {

	const NS    = 'agentimus/v1';
	const ROUTE = '/list-items';

	/** @var Settings */
	private $settings;

	/**
	 * @param Settings $settings Settings store.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hook the REST routes (REST requests are not is_admin(), so not admin-gated).
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
	}

	/**
	 * Whether the section is on — it follows the JSON-LD feature.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->settings->enabled( 'enable_schema' );
	}

	/**
	 * Permission for every route: the feature is on and the user may edit the post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can( $request ) {
		$post_id = absint( $request->get_param( 'post' ) );
		return $this->is_enabled() && $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * GET (state), POST (save) and DELETE (remove) on /list-items. Values are
	 * validated in the callbacks, not args enums, so a refusal is always the
	 * permission check's 403 first (the 1.27.1 lesson).
	 */
	public function register_rest() {
		$post_arg = array(
			'type'              => 'integer',
			'required'          => true,
			'sanitize_callback' => 'absint',
		);
		register_rest_route(
			self::NS,
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_state' ),
					'permission_callback' => array( $this, 'can' ),
					'args'                => array( 'post' => $post_arg ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_save' ),
					'permission_callback' => array( $this, 'can' ),
					'args'                => array( 'post' => $post_arg ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'rest_remove' ),
					'permission_callback' => array( $this, 'can' ),
					'args'                => array( 'post' => $post_arg ),
				),
			)
		);
	}

	/**
	 * The panel's state for a post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public function rest_state( $request ) {
		$post = $this->post( $request );
		return is_wp_error( $post ) ? $post : rest_ensure_response( $this->state( $post ) );
	}

	/**
	 * Save the list the person confirmed, then return the new state.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public function rest_save( $request ) {
		$post = $this->post( $request );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$items = $request->get_param( 'items' );
		if ( ! is_array( $items ) ) {
			return new \WP_Error( 'agentimus_list_items', __( 'The list’s items did not arrive as a list.', 'agentimus' ), array( 'status' => 400 ) );
		}
		$user  = wp_get_current_user();
		$saved = ItemList::save(
			$post->ID,
			array(
				'type'  => (string) $request->get_param( 'type' ),
				'items' => $items,
			),
			array(
				'kind'    => 'person',
				'name'    => isset( $user->display_name ) && '' !== (string) $user->display_name ? $user->display_name : ( $user->user_login ?? '' ),
				'user_id' => get_current_user_id(),
			)
		);
		if ( null === $saved ) {
			return new \WP_Error(
				'agentimus_list_too_short',
				sprintf(
					/* translators: %d: the fewest items a list may have. */
					__( 'A list needs at least %d items. Nothing was saved.', 'agentimus' ),
					ItemList::MIN_ITEMS
				),
				array( 'status' => 400 )
			);
		}
		return rest_ensure_response( $this->state( $post ) );
	}

	/**
	 * Remove the post's list, then return the new state.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public function rest_remove( $request ) {
		$post = $this->post( $request );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		ItemList::remove( $post->ID );
		return rest_ensure_response( $this->state( $post ) );
	}

	/**
	 * The requested post, if it is covered content.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Post|\WP_Error
	 */
	private function post( $request ) {
		$post = get_post( absint( $request->get_param( 'post' ) ) );
		if ( ! $post || ! in_array( $post->post_type, Content::post_types(), true ) ) {
			return new \WP_Error( 'agentimus_list_not_found', __( 'That content is not available.', 'agentimus' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	/**
	 * Everything the panel draws from: the saved post's headings, the suggestion,
	 * the saved list checked against the page, and why it might not go live.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	public function state( $post ) {
		list( $html, $too_long ) = self::rendered( $post );

		$suggestion = $too_long ? null : ListDetect::detect( $html, get_the_title( $post ) );
		$suggested  = $suggestion ? array_column( $suggestion['items'], 'index' ) : array();

		$headings = array();
		foreach ( $too_long ? array() : ListDetect::headings( $html ) as $h ) {
			$headings[] = array(
				'index'     => $h['index'],
				'level'     => $h['level'],
				'name'      => ListDetect::item_name( $h['text'] ),
				'id'        => $h['id'],
				'link'      => $h['link'],
				'suggested' => in_array( $h['index'], $suggested, true ),
			);
		}

		$saved = ItemList::get( $post->ID );
		$out   = null;
		if ( $saved ) {
			$at  = (int) ( $saved['at'] ?? 0 );
			$out = array(
				'type'  => $saved['type'],
				'items' => ItemList::reconcile( $saved, $html ),
				'by'    => array(
					'kind'   => $saved['by']['kind'] ?? 'person',
					'name'   => $saved['by']['name'] ?? '',
					'is_you' => (int) ( $saved['by']['user_id'] ?? 0 ) === get_current_user_id() && 'person' === ( $saved['by']['kind'] ?? 'person' ),
				),
				'when'  => $at ? wp_date( (string) get_option( 'date_format', 'j F Y' ), $at ) : '',
			);
		}

		// The graph as the JSON-LD box below shows it, so that box can refresh after
		// a save instead of showing the old graph until the page reloads. The same
		// preview the box itself renders (an unpublished post's would-be node).
		$doc = ( new Schema( $this->settings ) )->build_document( $post, false, true );

		return array(
			'schema_json' => null === $doc ? '' : (string) wp_json_encode( $doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'suggestion'  => $suggestion ? array(
				'strength' => $suggestion['strength'],
				'clues'    => $suggestion['clues'],
				'count'    => count( $suggestion['items'] ),
			) : null,
			'headings'    => $headings,
			'saved'       => $out,
			'types'       => ItemList::types(),
			'stands_down' => ( new Schema( $this->settings ) )->seo_plugin_active(),
			'too_long'    => $too_long,
			'published'   => 'publish' === $post->post_status && '' === (string) $post->post_password,
		);
	}

	/**
	 * The post's body as the page renders it, or '' when it is over the size
	 * ceiling the front end applies (then no list is published for it).
	 *
	 * @param \WP_Post $post Post.
	 * @return array{0:string,1:bool} [ html, too_long ]
	 */
	public static function rendered( $post ) {
		$content = (string) $post->post_content;
		$max     = (int) apply_filters( 'agentimus_list_max_bytes', 256 * 1024 );
		if ( $max > 0 && strlen( $content ) > $max ) {
			return array( '', true );
		}
		return array( function_exists( 'do_blocks' ) ? do_blocks( $content ) : $content, false );
	}

	/**
	 * The section's shell; the script fills it.
	 *
	 * @param \WP_Post $post Post being edited.
	 */
	public function render_meta_box( $post ) {
		if ( ! $this->is_enabled() ) {
			return;
		}
		printf(
			'<div class="agentimus-li" data-post="%1$d"><h4 class="agentimus-li__title">%2$s</h4><div class="agentimus-li__body"><p class="agentimus-li__muted">%3$s</p></div></div>',
			(int) $post->ID,
			esc_html__( 'List', 'agentimus' ),
			esc_html__( 'Reading the headings…', 'agentimus' )
		);
	}

	/**
	 * The section's behaviour. Vanilla JS, no build step.
	 *
	 * @return string
	 */
	public static function js() {
		$config = array(
			'endpoint' => esc_url_raw( rest_url( self::NS . self::ROUTE ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'min'      => ItemList::MIN_ITEMS,
			'types'    => array(
				'Thing'        => __( 'Things', 'agentimus' ),
				'Organization' => __( 'Organizations (shops, brands)', 'agentimus' ),
				'Place'        => __( 'Places', 'agentimus' ),
				'Person'       => __( 'People', 'agentimus' ),
			),
			'i18n'     => array(
				'strong'      => __( 'This post looks like a list. The items Agentimus found are ticked — check them, then save.', 'agentimus' ),
				'hint'        => __( 'This post might be a list. The likely items are ticked — check them, then save if it is one.', 'agentimus' ),
				'none'        => __( 'No list found in this post’s headings. If it is one, tick the headings that are its items.', 'agentimus' ),
				'noHeadings'  => __( 'This post has no headings (H2–H4) to build a list from. Lists are read from headings.', 'agentimus' ),
				'tooLong'     => __( 'This post is too long for Agentimus to read for a list, so no list is published for it.', 'agentimus' ),
				'standsDown'  => __( 'An SEO plugin owns your site’s schema, so Agentimus stands down and this list will not appear on the live page.', 'agentimus' ),
				'unpublished' => __( 'The list goes live when this is published.', 'agentimus' ),
				'typeLabel'   => __( 'Items are', 'agentimus' ),
				'typeNote'    => __( 'Products and recipes aren’t offered: search engines expect a price, rating or image for those, and Agentimus never makes them up.', 'agentimus' ),
				'save'        => __( 'Save list', 'agentimus' ),
				'saving'      => __( 'Saving…', 'agentimus' ),
				'cancel'      => __( 'Cancel', 'agentimus' ),
				'edit'        => __( 'Edit list', 'agentimus' ),
				'remove'      => __( 'Remove list', 'agentimus' ),
				'removeAsk'   => __( 'Click again to remove', 'agentimus' ),
				/* translators: 1: ticked headings, 2: all headings. */
				'ticked'      => __( '%1$d of %2$d headings ticked', 'agentimus' ),
				/* translators: %d: the fewest items a list may have. */
				'needMin'     => __( 'Tick at least %d items.', 'agentimus' ),
				/* translators: 1: item count, 2: who saved it, 3: date. */
				'savedLine'   => __( 'Saved as a list of %1$d · by %2$s on %3$s', 'agentimus' ),
				'you'         => __( 'you', 'agentimus' ),
				/* translators: %s: the agent's name. */
				'agent'       => __( 'an agent (%s)', 'agentimus' ),
				'notFound'    => __( 'not on the page any more', 'agentimus' ),
				/* translators: %d: number of items. */
				'goneNote'    => __( '%d saved items are no longer on the page, so they are left out. Edit the list to fix it.', 'agentimus' ),
				/* translators: %d: number of headings. */
				'anchorsNote' => __( 'Jump links were added to %d headings. They go live when you update the post.', 'agentimus' ),
				'pendingNote' => __( 'Some items have no jump link yet: their headings get one when you update the post.', 'agentimus' ),
				'classicNote' => __( 'Jump links need an id on each heading. Agentimus adds them only in the block editor; here the items are published without them.', 'agentimus' ),
				'error'       => __( 'Couldn’t reach the site — try again.', 'agentimus' ),
			),
		);

		return 'window.agentimusLi=' . wp_json_encode( $config ) . ';' . <<<'JS'
(function(){
  var CFG = window.agentimusLi || {};
  var root = document.querySelector('.agentimus-li');
  if (!root || !CFG.endpoint) { return; }
  var postId = parseInt(root.getAttribute('data-post'), 10) || 0;
  var T = CFG.i18n || {};
  var body = root.querySelector('.agentimus-li__body');
  var state = null, editing = false, note = '';

  function esc(s){ return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function fmt(s){ var a = Array.prototype.slice.call(arguments, 1), i = 0; return String(s).replace(/%(\d\$)?[sd]/g, function(m, pos){ return pos ? a[parseInt(pos, 10) - 1] : a[i++]; }); }
  function blockEditor(){ return !!(window.wp && wp.data && wp.data.select('core/block-editor') && wp.data.select('core/block-editor').getBlocks); }

  function call(method, payload){
    var url = CFG.endpoint + (CFG.endpoint.indexOf('?') === -1 ? '?' : '&') + 'post=' + postId;
    var opts = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': CFG.nonce } };
    if (payload) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(payload); }
    return fetch(url, opts).then(function(r){ return r.json().then(function(j){ if (!r.ok) { throw j; } return j; }); });
  }

  /* Take a fresh state from the server, and refresh the JSON-LD box below
     with the graph it now produces. */
  function take(s){
    state = s;
    var code = document.querySelector('.agentimus-schema-box__code code');
    if (code && typeof s.schema_json === 'string' && s.schema_json) { code.textContent = s.schema_json; }
  }

  function load(){
    if (!postId) { return; }
    call('GET').then(function(s){ take(s); render(); }).catch(function(){ body.innerHTML = '<p class="agentimus-li__warn">' + esc(T.error) + '</p>'; });
  }

  /* ---- Block editor: heading blocks, and anchors for the chosen ones ---- */
  function headingBlocks(){
    var out = [];
    (function walk(list){ (list || []).forEach(function(b){ if (b.name === 'core/heading') { out.push(b); } walk(b.innerBlocks); }); })(wp.data.select('core/block-editor').getBlocks());
    return out;
  }
  function blockText(b){
    var c = b.attributes && b.attributes.content;
    c = (c && typeof c === 'object' && c.toHTMLString) ? c.toHTMLString() : String(c || '');
    var d = document.createElement('div'); d.innerHTML = c;
    return (d.textContent || '').replace(/\s+/g, ' ').trim();
  }
  function stripNumber(s){ return s.replace(/^\s*(?:#\s*\d{1,3}|\d{1,3}\s*[.):\-–—])\s*(?=\S)/, '').trim(); }
  function slug(s){
    var out = String(s);
    if (out.normalize) { out = out.normalize('NFKD').replace(/[̀-ͯ]/g, ''); }
    return out.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
  }
  /* Give each chosen heading without an id an anchor, in the editor only.
     Returns { index: anchor } for the headings it could find; a heading it
     cannot find in the editor is left alone (its item has no jump link). */
  function addAnchors(chosen){
    var added = {};
    if (!blockEditor()) { return added; }
    var blocks = headingBlocks(), taken = {}, used = {};
    blocks.forEach(function(b){ if (b.attributes.anchor) { taken[b.attributes.anchor] = true; } });
    state.headings.forEach(function(h){ if (h.id) { taken[h.id] = true; } });
    chosen.forEach(function(h, n){
      if (h.id) { return; }
      var match = null;
      for (var i = 0; i < blocks.length; i++) {
        var b = blocks[i];
        if (used[b.clientId] || b.attributes.anchor || (b.attributes.level || 2) !== h.level) { continue; }
        if (stripNumber(blockText(b)).toLowerCase() === h.name.toLowerCase()) { match = b; break; }
      }
      if (!match) { return; }
      var base = slug(h.name) || ('item-' + (n + 1)), a = base, k = 2;
      while (taken[a]) { a = base + '-' + (k++); }
      taken[a] = true; used[match.clientId] = true;
      wp.data.dispatch('core/block-editor').updateBlockAttributes(match.clientId, { anchor: a });
      added[h.index] = a;
    });
    return added;
  }

  /* ---- Drawing ---- */
  function render(){
    if (!state) { return; }
    var html = '';
    if (state.stands_down) { html += '<p class="agentimus-li__info">' + esc(T.standsDown) + '</p>'; }
    if (state.too_long) { body.innerHTML = html + '<p class="agentimus-li__muted">' + esc(T.tooLong) + '</p>'; return; }
    if (state.saved && !editing) { html += savedView(); } else { html += editView(); }
    if (note) { html += '<p class="agentimus-li__good">' + esc(note) + '</p>'; }
    body.innerHTML = html;
    bind();
  }

  function savedView(){
    var s = state.saved, found = s.items.filter(function(i){ return i.found; });
    var who = s.by.is_you ? T.you : (s.by.kind === 'agent' ? fmt(T.agent, s.by.name) : s.by.name);
    var html = '<p class="agentimus-li__lead">' + esc(fmt(T.savedLine, found.length, who, s.when)) + '</p>';
    if (!state.published) { html += '<p class="agentimus-li__muted">' + esc(T.unpublished) + '</p>'; }
    html += '<ol class="agentimus-li__saved">';
    s.items.forEach(function(i){
      html += '<li class="' + (i.found ? '' : 'is-gone') + '">' + esc(i.name) + (i.found ? '' : ' <span class="agentimus-li__tag">' + esc(T.notFound) + '</span>') + '</li>';
    });
    html += '</ol>';
    var gone = s.items.length - found.length;
    if (gone) { html += '<p class="agentimus-li__warn">' + esc(fmt(T.goneNote, gone)) + '</p>'; }
    var pending = found.some(function(i){ return i.anchor && !i.live_anchor; });
    if (pending) { html += '<p class="agentimus-li__muted">' + esc(T.pendingNote) + '</p>'; }
    html += '<p class="agentimus-li__actions"><button type="button" class="button" data-act="edit">' + esc(T.edit) + '</button> '
      + '<button type="button" class="button-link agentimus-li__remove" data-act="remove">' + esc(T.remove) + '</button></p>';
    return html;
  }

  function editView(){
    var hs = state.headings;
    if (!hs.length) { return '<p class="agentimus-li__muted">' + esc(T.noHeadings) + '</p>'; }
    var ticked = {};
    if (state.saved && editing) {
      // Re-tick the headings the saved list still matches (by id, else by name).
      state.saved.items.forEach(function(i){
        for (var k = 0; k < hs.length; k++) {
          if (ticked[k]) { continue; }
          if ((i.anchor && hs[k].id === i.anchor) || hs[k].name.toLowerCase() === i.name.toLowerCase()) { ticked[k] = true; break; }
        }
      });
    } else {
      hs.forEach(function(h, k){ if (h.suggested) { ticked[k] = true; } });
    }
    var lead = !state.suggestion ? T.none : (state.suggestion.strength === 'strong' ? T.strong : T.hint);
    var html = (state.saved && editing) ? '' : '<p class="agentimus-li__lead">' + esc(lead) + '</p>';
    html += '<div class="agentimus-li__card"><ul class="agentimus-li__heads">';
    hs.forEach(function(h, k){
      html += '<li style="padding-left:' + (10 + (h.level - 2) * 20) + 'px"><label><input type="checkbox" data-k="' + k + '"' + (ticked[k] ? ' checked' : '') + '> '
        + '<span class="agentimus-li__lvl">H' + h.level + '</span>' + esc(h.name) + '</label></li>';
    });
    html += '</ul>';
    var current = (state.saved && state.saved.type) || 'Thing';
    html += '<div class="agentimus-li__bar"><span class="agentimus-li__count" aria-live="polite"></span>'
      + '<label class="agentimus-li__type"><span>' + esc(T.typeLabel) + '</span><select data-role="type">';
    state.types.forEach(function(t){ html += '<option value="' + esc(t) + '"' + (t === current ? ' selected' : '') + '>' + esc((CFG.types || {})[t] || t) + '</option>'; });
    html += '</select></label><span class="agentimus-li__btns">'
      + (state.saved ? '<button type="button" class="button" data-act="cancel">' + esc(T.cancel) + '</button>' : '')
      + '<button type="button" class="button button-primary" data-act="save">' + esc(T.save) + '</button></span></div></div>';
    html += '<p class="agentimus-li__fine">' + esc(T.typeNote) + (blockEditor() ? '' : ' ' + esc(T.classicNote)) + '</p>';
    return html;
  }

  function chosen(){
    var out = [];
    Array.prototype.forEach.call(body.querySelectorAll('input[type=checkbox][data-k]'), function(cb){ if (cb.checked) { out.push(state.headings[parseInt(cb.getAttribute('data-k'), 10)]); } });
    return out;
  }
  function recount(){
    var n = chosen().length, el = body.querySelector('.agentimus-li__count'), btn = body.querySelector('[data-act=save]');
    if (el) { el.textContent = n < CFG.min ? fmt(T.needMin, CFG.min) : fmt(T.ticked, n, state.headings.length); }
    if (btn) { btn.disabled = n < CFG.min; }
  }

  function bind(){
    Array.prototype.forEach.call(body.querySelectorAll('input[type=checkbox][data-k]'), function(cb){ cb.addEventListener('change', recount); });
    recount();
    var on = function(act, fn){ var b = body.querySelector('[data-act=' + act + ']'); if (b) { b.addEventListener('click', fn); } };
    on('edit', function(){ editing = true; note = ''; render(); });
    on('cancel', function(){ editing = false; note = ''; render(); });
    on('remove', function(e){
      var b = e.currentTarget;
      // Two clicks, no browser dialog: the first arms it, the second removes.
      if (!b.getAttribute('data-armed')) { b.setAttribute('data-armed', '1'); b.textContent = T.removeAsk; return; }
      call('DELETE').then(function(s){ take(s); editing = false; note = ''; render(); }).catch(fail);
    });
    on('save', function(e){
      var picks = chosen();
      if (picks.length < CFG.min) { return; }
      var btn = e.currentTarget; btn.disabled = true; btn.textContent = T.saving;
      var added = addAnchors(picks), n = Object.keys(added).length;
      var items = picks.map(function(h){ return { name: h.name, anchor: h.id || added[h.index] || '', link: h.link }; });
      var sel = body.querySelector('[data-role=type]');
      call('POST', { type: sel ? sel.value : 'Thing', items: items }).then(function(s){
        take(s); editing = false; note = n ? fmt(T.anchorsNote, n) : ''; render();
      }).catch(fail);
    });
  }
  function fail(err){
    note = '';
    var msg = (err && err.message) ? err.message : T.error;
    var p = document.createElement('p'); p.className = 'agentimus-li__warn'; p.textContent = msg;
    body.appendChild(p);
    var btn = body.querySelector('[data-act=save]'); if (btn) { btn.disabled = false; btn.textContent = T.save; }
  }

  load();

  /* After a block-editor save the page's headings (and their new ids) are
     saved too, so read the state again. */
  if (window.wp && wp.data && wp.data.select('core/editor')) {
    var was = false;
    wp.data.subscribe(function(){
      var ed = wp.data.select('core/editor');
      if (!ed || !ed.isSavingPost) { return; }
      var saving = ed.isSavingPost() && !ed.isAutosavingPost();
      if (was && !saving && (!ed.didPostSaveRequestSucceed || ed.didPostSaveRequestSucceed())) { note = ''; if (!editing) { load(); } }
      was = saving;
    });
  }
})();
JS;
	}

	/**
	 * Styles, scoped to the section. WordPress-admin palette.
	 *
	 * @return string
	 */
	public static function css() {
		return '.agentimus-li{margin:0 0 18px;padding:0 0 16px;border-bottom:1px solid #dcdcde}'
			. '.agentimus-li__title{margin:0 0 8px;font-size:13px;font-weight:600;color:#1d2327}'
			. '.agentimus-li__lead{margin:0 0 10px;font-size:13px;line-height:1.6;color:#1d2327}'
			. '.agentimus-li__muted{margin:0 0 10px;font-size:12px;line-height:1.6;color:#646970}'
			. '.agentimus-li__info{margin:0 0 10px;padding:8px 11px;background:#f0f6fc;border-left:4px solid #72aee6;font-size:12px;line-height:1.6}'
			. '.agentimus-li__warn{margin:0 0 10px;padding:8px 11px;background:#fcf9e8;border-left:4px solid #dba617;font-size:12px;line-height:1.6}'
			. '.agentimus-li__good{margin:10px 0 0;padding:8px 11px;background:#edfaef;border-left:4px solid #00a32a;font-size:12px;line-height:1.6}'
			. '.agentimus-li__card{border:1px solid #dcdcde;border-radius:4px;background:#fff;overflow:hidden}'
			. '.agentimus-li__heads{margin:0;padding:6px 0;max-height:320px;overflow:auto;list-style:none;background:#f6f7f7}'
			. '.agentimus-li__heads li{margin:0;padding-top:4px;padding-bottom:4px;padding-right:10px;font-size:13px;line-height:1.5}'
			. '.agentimus-li__heads label{display:inline-flex;align-items:center;gap:6px}'
			. '.agentimus-li__heads input[type=checkbox]{margin:0}'
			. '.agentimus-li__lvl{display:inline-block;min-width:20px;font-size:10px;font-weight:600;letter-spacing:.02em;color:#8c8f94}'
			. '.agentimus-li__bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;padding:10px 12px;border-top:1px solid #dcdcde}'
			. '.agentimus-li__count{flex:1 1 auto;font-size:12px;color:#646970}'
			. '.agentimus-li__type{display:inline-flex;align-items:center;gap:8px;font-size:13px;color:#1d2327}'
			. '.agentimus-li__type select{min-width:0;max-width:240px}'
			. '.agentimus-li__btns{display:inline-flex;gap:8px}'
			. '.agentimus-li__fine{margin:8px 0 0;font-size:12px;line-height:1.6;color:#646970}'
			. '.agentimus-li__saved{margin:0 0 10px 20px;font-size:13px}'
			. '.agentimus-li__saved li.is-gone{color:#8a6d00}'
			. '.agentimus-li__tag{font-size:11px;color:#8a6d00}'
			. '.agentimus-li__actions{display:flex;align-items:center;gap:10px;margin:10px 0 0}'
			. '.agentimus-li__remove{color:#b32d2e}';
	}
}
