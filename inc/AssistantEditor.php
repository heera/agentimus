<?php
/**
 * AssistantEditor — the writing assistant INSIDE the block editor, which is
 * the only place it writes. The page is the workspace:
 *
 *  - the ASK BAR, docked under the canvas — one input whose meaning follows
 *    where the author is: an empty post is described and drafted (outline
 *    first, or straight to a draft); an empty paragraph is written into; a
 *    selection is changed; with nothing selected the whole post is. Every
 *    answer lands in the post and its notice carries Undo — no preview, no
 *    list to approve;
 *  - a "Generate image" button in EVERY Image block's toolbar — the block's
 *    own alt text is the prompt, so the placeholders the assistant leaves
 *    behind (alt filled, media empty) are one click from real images, and a
 *    filled block regenerates the same way;
 *  - a "Featured image (AI)" document-sidebar panel — one click, seeded from
 *    the post title, set as featured on success;
 *  - the same one click again on the AI-Readability panel's "No featured
 *    image" row (rendered by PageCheckMetaBox when featured_one_click() says
 *    the whole chain could deliver, bound here by delegation).
 *
 * Enqueued only where it can actually work: block editor on agent-visible
 * types, writes switch on, a user who may edit; the image features also need
 * an image-capable provider and a user who may upload. No build step — the script is inline, using wp globals,
 * the same pattern EditorPanel ships with.
 *
 * @package Agentimus
 */

namespace Agentimus;

defined( 'ABSPATH' ) || exit;

final class AssistantEditor {

	const HANDLE = 'agentimus-assistant-editor';

	/** @var Settings */
	private $settings;

	/**
	 * @param Settings $settings Settings store.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hook the editor assets and the featured-image box.
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		// Priority 9: registered BEFORE Topics' box (default 10), so in the
		// side column this box sits directly ABOVE "AI Description & Topics".
		add_action( 'add_meta_boxes', array( $this, 'featured_meta_box' ), 9 );
	}

	/**
	 * Whether the editor-side assistant can serve the current screen: block
	 * editor on an agent-visible type, writes switch on, a user who may edit.
	 * The TEXT features (per-section revise) need no more than this; the image
	 * features add their own capability/provider checks on top.
	 *
	 * @return bool
	 */
	private function can_serve() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, Content::post_types(), true ) ) {
			return false;
		}
		if ( ! method_exists( $screen, 'is_block_editor' ) || ! $screen->is_block_editor() ) {
			return false;
		}
		if ( ! $this->settings->enabled( 'enable_agent_writes' ) ) {
			return false;
		}
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Whether image generation can serve here — on top of {@see can_serve()}:
	 * the user may upload and the provider can actually paint.
	 *
	 * @return bool
	 */
	private function images_ready() {
		return current_user_can( 'upload_files' ) && Assistant::image_ready();
	}

	/**
	 * Whether the AI-Readability "No featured image" row may offer its one-click
	 * Generate — true only where the whole chain could deliver: a block-editor
	 * context (the panel's REST refresh counts — only the block editor calls it),
	 * the writes switch on, a user who may edit and upload, and a provider that
	 * can actually paint. Static because the row renderer
	 * ({@see PageCheckMetaBox::rows_html()}) has no AssistantEditor instance.
	 *
	 * @return bool
	 */
	public static function featured_one_click() {
		if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! method_exists( $screen, 'is_block_editor' ) || ! $screen->is_block_editor() ) {
				return false;
			}
		}
		if ( ! ( new Settings() )->enabled( 'enable_agent_writes' ) ) {
			return false;
		}
		if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'upload_files' ) ) {
			return false;
		}
		return Assistant::image_ready();
	}

	/**
	 * The "Featured image (AI)" box — a real side meta box (not a document
	 * panel), so it sits in the meta-box column right above the
	 * "AI Description & Topics" box, wearing the same Agentimus mark.
	 */
	public function featured_meta_box() {
		if ( ! $this->can_serve() || ! $this->images_ready() ) {
			return;
		}
		$screen = get_current_screen();
		add_meta_box(
			'agentimus-featured-ai',
			// Short title, like core's own panel — the button below says what the
			// box DOES, and the title stays one line in the 280px sidebar.
			self::meta_box_title( __( 'Featured Image', 'agentimus' ) ),
			array( $this, 'render_featured_box' ),
			$screen->post_type,
			'side',
			'default'
		);
	}

	/**
	 * The box body: one sentence, one full-width button. The behaviour lives
	 * in the same inline editor script that powers the per-block Generate.
	 *
	 * @param \WP_Post $post Post being edited.
	 */
	public function render_featured_box( $post ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- WP passes the post; the JS reads editor state instead.
		echo '<p class="agentimus-feat__hint">'
			. esc_html__( 'Generates a featured image from the post title and saves it to your library.', 'agentimus' )
			. '</p>';
		echo '<button type="button" class="button agentimus-feat__btn" id="agentimus-generate-featured">'
			. esc_html__( 'Generate featured image', 'agentimus' )
			. '</button>';
	}

	/**
	 * The shared Agentimus mark + title, identical to the one on the
	 * "AI Description & Topics" box (see Topics::meta_box_title()).
	 *
	 * @param string $text The plain-text title (already translated).
	 * @return string
	 */
	private static function meta_box_title( $text ) {
		return Admin::brand_title( $text ); // The one shared brand tile.
	}

	/**
	 * Enqueue on block-editor screens for agent-visible types — and only when
	 * every prerequisite holds, so a dead button never renders.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		if ( ! $this->can_serve() ) {
			return;
		}

		wp_register_script(
			self::HANDLE,
			false,
			// wp-plugins carries registerPlugin, which mounts the Ask bar.
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-blocks', 'wp-data', 'wp-api-fetch', 'wp-plugins', 'wp-editor', 'wp-notices' ),
			AGENTIMUS_VERSION,
			true
		);
		wp_enqueue_script( self::HANDLE );
		// The image affordances hide themselves when the provider can't paint
		// or the user can't upload; the text features stand on their own.
		wp_add_inline_script(
			self::HANDLE,
			'var _agentimusEd = ' . wp_json_encode( self::config( (string) get_current_screen()->post_type, $this->images_ready() ) ) . ';',
			'before'
		);
		wp_add_inline_script( self::HANDLE, self::js() );

		wp_register_style( self::HANDLE, false, array(), AGENTIMUS_VERSION );
		wp_enqueue_style( self::HANDLE );
		wp_add_inline_style(
			self::HANDLE,
			// Header reads like a core sidebar panel (Categories/Tags): title +
			// the collapse toggle only — Heera's call 2026-07-25. The classic
			// move-up/down arrows add ~88px of chrome (wider still since 7.1
			// wrapped them in tooltips) and forced the title onto two lines in
			// the 280px sidebar; boxes stay drag-sortable by their headers.
			'#agentimus-featured-ai .handle-order-higher,#agentimus-featured-ai .handle-order-lower{display:none}'
			. '.agentimus-feat__hint{margin:0 0 10px;color:#646970;font-size:12px;line-height:1.5}'
			. '.agentimus-feat__btn{width:100%;text-align:center;justify-content:center}'
			. '.agentimus-feat__btn[disabled]{cursor:default}'
			. self::bar_css()
		);
	}

	/**
	 * What the editor script is told about the open post's type: the noun the
	 * bar speaks in, the starting frames an empty post is offered, and the
	 * outline ceiling the server will hold it to.
	 *
	 * @param string $type         Post type slug.
	 * @param bool   $images_ready Whether image generation can serve here.
	 * @return array
	 */
	public static function config( $type, $images_ready ) {
		$noun = trim( (string) preg_replace( '/\s*[\(\[][^\)\]]*[\)\]]\s*/u', ' ', (string) Content::singular( $type ) ) );
		$noun = function_exists( 'mb_strtolower' ) ? mb_strtolower( $noun ) : strtolower( $noun );

		return array(
			'imagesReady' => (bool) $images_ready,
			'noun'        => '' !== $noun ? $noun : 'post',
			'presets'     => array_values( Assistant::presets_for( $type ) ),
			'maxSections' => Assistant::MAX_OUTLINE_SECTIONS,
			'shape'       => Assistant::shape_for( $type ),
		);
	}

	/**
	 * The bar's own look. It lives in the editor's outer document (it is docked
	 * over the canvas, not inside it), so it wears the editor's chrome: white
	 * card, the admin theme colour on its primary buttons.
	 *
	 * @return string
	 */
	private static function bar_css() {
		return '.agentimus-ask{position:fixed;z-index:99;box-sizing:border-box;background:#fff;border:1px solid #dcdcde;border-radius:14px;'
			. 'box-shadow:0 8px 28px rgba(0,0,0,.14),0 1px 2px rgba(0,0,0,.06);padding:8px 10px;font-size:13px;color:#1e1e1e}'
			. '.agentimus-ask *{box-sizing:border-box}'
			. '.agentimus-ask.is-empty{padding:12px 14px 14px}'
			. '.agentimus-ask.is-min{width:auto;padding:0;border-radius:50%;border:0;background:none;box-shadow:0 6px 18px rgba(0,0,0,.22)}'
			. '.agentimus-ask__open.components-button{width:44px;height:44px;padding:0;border-radius:50%;justify-content:center;background:#1b1913}'
			. '.agentimus-ask__open.components-button:hover{background:#1b1913}'
			. '.agentimus-ask__open svg rect{stroke:none}'
			. '.agentimus-ask__head{display:flex;align-items:center;gap:8px;margin:0 0 8px}'
			. '.agentimus-ask__head strong{flex:1;font-size:13px;font-weight:600}'
			. '.agentimus-ask__row{display:flex;align-items:flex-end;gap:8px}'
			. '.agentimus-ask__row>svg{margin-bottom:6px}'
			. '.agentimus-ask__input{flex:1;min-width:0;width:100%;display:block;resize:none;border:0;outline:0;box-shadow:none;background:transparent;'
			. 'padding:8px 2px;margin:0;font:inherit;font-size:14px;line-height:1.45;color:inherit;min-height:36px}'
			. '.agentimus-ask__input:focus{border:0;outline:0;box-shadow:none}'
			. '.agentimus-ask__input::placeholder{color:#757575}'
			. '.agentimus-ask.is-empty .agentimus-ask__input{border:1px solid #c3c4c7;border-radius:8px;padding:10px 12px;min-height:76px}'
			. '.agentimus-ask.is-empty .agentimus-ask__input:focus{border-color:var(--wp-admin-theme-color,#3858e9);'
			. 'box-shadow:0 0 0 1px var(--wp-admin-theme-color,#3858e9)}'
			. '.agentimus-ask__scope{flex:none;margin:0 0 5px;padding:4px 9px;border:1px solid #dcdcde;border-radius:999px;background:#f6f7f7;'
			. 'font:inherit;font-size:12px;line-height:1.4;color:#50575e;white-space:nowrap}'
			. '.agentimus-ask__scope.is-switch{cursor:pointer;color:#1e1e1e;border-color:#c3c4c7;background:#fff}'
			. '.agentimus-ask__scope.is-switch:hover{border-color:var(--wp-admin-theme-color,#3858e9);color:var(--wp-admin-theme-color,#3858e9)}'
			. '.agentimus-ask__send.components-button{flex:none;width:36px;height:36px;padding:0;border-radius:50%;justify-content:center}'
			. '.agentimus-ask__grip.components-button{flex:none;width:18px;min-width:18px;height:32px;padding:0;margin-left:-6px;justify-content:center;color:#a7aaad;cursor:grab;touch-action:none}'
			. '.agentimus-ask__grip.components-button:hover{color:#50575e;background:transparent}'
			. '.agentimus-ask__grip.components-button:active{cursor:grabbing}'
			. '.agentimus-ask__min.components-button{flex:none;width:36px;height:36px;padding:0;justify-content:center;color:#757575}'
			. '.agentimus-ask__chips{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 0}'
			. '.agentimus-ask__chip{padding:4px 11px;border:1px solid #c3c4c7;border-radius:999px;background:#fff;font:inherit;font-size:12px;'
			. 'line-height:1.5;color:#1e1e1e;cursor:pointer}'
			. '.agentimus-ask__chip:hover{border-color:var(--wp-admin-theme-color,#3858e9);color:var(--wp-admin-theme-color,#3858e9)}'
			. '.agentimus-ask__chip[disabled]{opacity:.5;cursor:default}'
			. '.agentimus-ask__foot{display:flex;align-items:center;gap:8px;margin:12px 0 0}'
			. '.agentimus-ask__hint{flex:1;color:#757575;font-size:12px;line-height:1.4}'
			. '.agentimus-ask__busy{flex:1;display:flex;align-items:center;gap:8px;min-height:36px;color:#50575e}'
			. '.agentimus-ask__busy .components-spinner{margin:0}'
			. '.agentimus-ask__outline{display:flex;align-items:center;gap:8px;margin:2px 2px 8px;padding:0 0 8px;border-bottom:1px solid #f0f0f1;'
			. 'font-size:12px;line-height:1.45;color:#50575e}'
			. '.agentimus-ask__outline span{flex:1}'
			. '.agentimus-ask__outline .components-button{flex:none}'
			. '.agentimus-ask-toggle{display:flex;align-items:center}'
			// One size in both states: the tile fills the button, as tall as the
			// editor's own Settings button beside it. On or off changes only the
			// ring around it — never how big it looks.
			. '.agentimus-ask__toggle.components-button,.agentimus-ask__toggle.components-button.is-pressed,.agentimus-ask__toggle.components-button.is-pressed:hover:not(:disabled){width:32px;height:32px;min-width:32px;padding:0;justify-content:center;border-radius:7px;background:transparent;opacity:.72}'
			. '.agentimus-ask__toggle.components-button svg{width:32px;height:32px;display:block}'
			. '.agentimus-ask__toggle.components-button:hover{opacity:1}'
			. '.agentimus-ask__toggle.components-button.is-on,.agentimus-ask__toggle.components-button.is-on:hover:not(:disabled){opacity:1;box-shadow:0 0 0 2px var(--wp-admin-theme-color,#3858e9)}'
			. '.agentimus-ask__warn{margin:6px 2px 2px;color:#a15c00;font-size:12px;line-height:1.45}';
	}

	/**
	 * The editor script: the Ask bar, the per-block Generate button and the
	 * featured panel.
	 *
	 * @return string
	 */
	private static function js() {
		return <<<'JS'
(function () {
	if (!window.wp || !wp.hooks || !wp.element || !wp.blockEditor || !wp.components) { return; }
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	/* The brand tile — the same mark every Agentimus meta box header wears. */
	var tileIcon = function (size) {
		return el('svg', { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', 'aria-hidden': 'true', style: { flex: 'none' } },
			el('rect', { x: 1.2, y: 1.2, width: 21.6, height: 21.6, rx: 6, fill: '#1b1913', stroke: '#146b64', strokeWidth: 1.5 }),
			el('path', { d: 'M7.35 17.3 12 6.7 16.65 17.3', stroke: '#f3f0e7', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round' }),
			el('path', { d: 'M9.5 13H14.5', stroke: '#ad7b18', strokeWidth: 1.9, strokeLinecap: 'round' })
		);
	};
	function notice(kind, msg) {
		wp.data.dispatch('core/notices')[('ok' === kind) ? 'createSuccessNotice' : 'createErrorNotice'](msg, { type: 'snackbar' });
	}
	function generate(alt, then, done) {
		var title = '';
		try { title = wp.data.select('core/editor').getEditedPostAttribute('title') || ''; } catch (e) {}
		wp.apiFetch({ path: '/agentimus/v1/assistant/generate-image', method: 'POST', data: { alt: alt, title: title } })
			.then(function (r) { then(r); notice('ok', 'Image generated and saved to your media library.'); })
			.catch(function (e) { notice('err', (e && e.message) || 'The image didn’t come back — please try again.'); })
			.then(function () { done(); });
	}

	var imagesReady = !!(window._agentimusEd && window._agentimusEd.imagesReady);
	var REVISABLE = ['core/paragraph', 'core/heading', 'core/list', 'core/quote'];

	/* Blocks in a selection the assistant can't write back. The server answers
	   with clean HTML in its own vocabulary, so anything outside it would come
	   back as something else — a table would return as paragraphs. Named rather
	   than silently dropped: the fix is to narrow the selection, which takes a
	   second once you know which block is the problem. */
	function unsupportedIn(blocks) {
		var names = [];
		(blocks || []).forEach(function (b) {
			if (b && -1 === REVISABLE.indexOf(b.name) && -1 === names.indexOf(b.name)) { names.push(b.name); }
		});
		return names;
	}

	/* ONE revision path, shared by every ask the bar sends, so they can never
	   drift. Sends the selection as serialized block markup
	   plus the post as context; the answer is real block markup that REPLACES
	   the whole selection — which is how one instruction can turn three
	   paragraphs into two, or add a heading above them. */
	function reviseBlocks(ids, instruction, quiet) {
		var be = wp.data.select('core/block-editor');
		var blocks = ids.map(function (id) { return be.getBlock(id); }).filter(Boolean);
		if (!blocks.length) { return Promise.resolve(false); }

		var title = '';
		var context = '';
		var type = '';
		try {
			var ed = wp.data.select('core/editor');
			title = ed.getEditedPostAttribute('title') || '';
			context = ed.getEditedPostContent() || '';
			/* The post type rides along so a page is revised with the page-shaped
			   prompt — shorter, no invented sections — instead of the article one. */
			type = ed.getCurrentPostType() || '';
		} catch (e) {}

		/* Returns a promise so a plan can run its accepted edits one after another
		   and know when each has landed. `quiet` silences the per-edit snackbar:
		   during a plan the summary at the end is the honest report, and eleven
		   toasts are not. */
		var sent = wp.blocks.serialize(blocks);

		return askServer({
			path: '/agentimus/v1/assistant/revise-block',
			method: 'POST',
			data: {
				block: sent,
				instruction: instruction,
				context: context,
				title: title,
				type: type
			}
		}).then(function (r) {
			var out = wp.blocks.parse(r.content);
			if (!out.length) { throw new Error('The revision came back empty.'); }

			/* A model that hands back exactly what it was given has not made a
			   change, and must never be reported as though it had. It happens for
			   an honest reason: an instruction can ask for something the writing
			   rules forbid — "add ten products" against "never invent products" —
			   and returning the block untouched is the correct answer to that.
			   Counting it as applied is what turns a principled refusal into a
			   silent no-op the owner discovers by reading their own post. */
			if (norm(wp.blocks.serialize(out)) === norm(sent)) {
				throw new Error('The section came back unchanged — the instruction may ask for something the writer '
					+ 'has no grounds to write. Try naming the specifics yourself.');
			}

			wp.data.dispatch('core/block-editor').replaceBlocks(ids, out);
			if (!quiet) {
				notice('ok', (1 === ids.length ? 'Section updated' : ids.length + ' blocks updated')
					+ ' — undo (Ctrl+Z) brings the old version back.');
			}
			/* The NEW client ids, not a boolean. replaceBlocks mints fresh ids, so
			   the block a caller just revised no longer exists under the id it
			   passed in — and a plan with two edits on the same block would look
			   up a dead id for the second one. */
			return { ids: out.map(function (b) { return b.clientId; }) };
		}).catch(function (e) {
			var msg = (e && e.message) || 'The revision didn’t come back — please try again.';
			/* `quiet` suppresses the toast, never the reason. A plan runs this in a
			   loop, so eleven toasts would be noise — but swallowing WHY an edit
			   failed left "0 changes applied" as the whole explanation. */
			if (!quiet) { notice('err', msg); }
			return { error: msg };
		});
	}

	/* Block markup differs in whitespace between a serialize round-trip and the
	   original, so compare on content, not on characters. */
	function norm(markup) {
		return String(markup).replace(/\s+/g, ' ').trim();
	}

	/* ── Changing the whole post ─────────────────────────────────────────────
	   One instruction about the WHOLE post, answered as targeted edits instead
	   of a new document. The two halves are deliberately split:

	     · the SERVER plans. It sees an outline — number, block type, the first
	       140 characters — so it cannot rewrite anything, and returns targets
	       with a per-target instruction.
	     · the CLIENT executes, one edit at a time, through the same
	       revise-block call a selection uses. Deletes and moves need no model
	       at all.

	   A block the plan doesn't name is never touched, so a table, an embed or a
	   separator is safe without anyone checking for it. */
	function outlineOf(blocks) {
		return blocks.map(function (b) {
			var text = '';
			try {
				/* The rendered text of the block, however it stores it — attributes
				   differ per block type, so serialize-and-strip is the one reading
				   that works for all of them. */
				text = wp.blocks.serialize(b).replace(/<!--[\s\S]*?-->/g, ' ').replace(/<[^>]*>/g, ' ');
				text = text.replace(/\s+/g, ' ').trim();
			} catch (e) {}
			return { type: b.name, text: text };
		});
	}

	/* ONE edit. Targets were resolved to client ids when the plan
	   arrived, so nothing here depends on positions that earlier edits have
	   already shifted — the single most likely way a batch like this corrupts a
	   document. */
	function applyEdit(edit, anchors) {
		var dispatch = wp.data.dispatch('core/block-editor');
		var select = wp.data.select('core/block-editor');
		/* Where this edit actually lands NOW. A plan can name the same block more
		   than once — "add fragrances 1 and 2 after block 22", then 3 and 4, and
		   so on — and each revision replaces that block with new ones under new
		   ids. Without this the second edit onward would look up a block that
		   stopped existing a moment ago and be dropped as "couldn't be applied".
		   The anchor advances to the LAST block each revision produced, so
		   successive inserts stack in the order they were proposed rather than
		   piling up in reverse. */
		var id = (anchors && anchors[edit.clientId]) || edit.clientId;
		if (!id || !select.getBlock(id)) { return Promise.resolve(false); }

		if ('delete' === edit.action) {
			/* false: don't move the selection to the block above. A change to the
			   whole post should not leave the author's cursor somewhere new. */
			dispatch.removeBlock(id, false);
			return Promise.resolve(true);
		}
		if ('move-after' === edit.action) {
			var toId = (anchors && anchors[edit.toClientId]) || edit.toClientId;
			if (!toId || !select.getBlock(toId)) { return Promise.resolve(false); }
			var to = select.getBlockIndex(toId);
			var from = select.getBlockIndex(id);
			/* Moving down lands after the target; moving up lands directly on it,
			   because removing the block first shifts everything below up one. */
			dispatch.moveBlocksToPosition([id], '', '', from < to ? to : to + 1);
			return Promise.resolve(true);
		}

		/* replace / insert-after / insert-before all go through revise-block: it
		   already returns one-or-more blocks for a selection, so an insert is
		   just a revision told to keep what it was given and add beside it. */
		var instruction = edit.instruction;
		if ('insert-after' === edit.action) {
			instruction = 'Leave the block you are given EXACTLY as it is, word for word, and then after it add: ' + instruction;
		} else if ('insert-before' === edit.action) {
			instruction = 'Add this BEFORE the block you are given: ' + instruction
				+ '\nThen repeat the block you were given, exactly as it is, word for word, after it.';
		}
		return reviseBlocks([id], instruction, true).then(function (r) {
			if (!r || !r.ids || !r.ids.length) { return r && r.error ? { error: r.error } : false; }
			if (anchors) {
				/* Both the id this edit was written against and the id it actually
				   used now point at the tail of what came back — so a third edit on
				   the same original block still finds its way. */
				anchors[edit.clientId] = r.ids[r.ids.length - 1];
				anchors[id] = r.ids[r.ids.length - 1];
			}
			return true;
		});
	}

	/* ── The Ask bar ─────────────────────────────────────────────────────────
	   ONE input, docked under the canvas, for everything the assistant writes.
	   What it does follows where the author is:

	     · an empty post      → describe it; "Outline first" or "Draft it now"
	     · an empty paragraph → write here
	     · a selection        → change those blocks
	     · nothing selected   → change the whole post

	   Nothing is previewed and nothing is listed for approval: the answer lands
	   in the post, and the notice that reports it carries Undo. The page is the
	   workspace; the editor's own tools are the outline editor and the review. */
	var cfg = window._agentimusEd || {};
	var noun = cfg.noun || 'post';
	/* What the writer makes, as the button says it: an article, or — for a
	   standing page — a page. */
	var Thing = 'page' === cfg.shape ? 'Page' : 'Article';
	var thing = Thing.toLowerCase();

	/* Every paid request goes through here. The site caps how many one person
	   may send in a minute; a long article written part by part can reach that
	   cap honestly, and the right answer to "too many, wait" is to wait — not
	   to fail a section the author then has to notice and retry. Three waits,
	   then the refusal is real and is shown. */
	function askServer(options, waited) {
		return wp.apiFetch(options).catch(function (e) {
			if (e && 'agentimus_ai_rate_limited' === e.code && (waited || 0) < 3) {
				return new Promise(function (resolve) { window.setTimeout(resolve, 20000); })
					.then(function () { return askServer(options, (waited || 0) + 1); });
			}
			throw e;
		});
	}
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var OUTLINE_KEY = 'agentimus:ask:outline:';
	var MIN_KEY = 'agentimus:ask:min';
	var MOVE_KEY = 'agentimus:ask:move';
	var OUTLINE_TTL = 7 * 24 * 3600 * 1000;

	function store(key, value) {
		try {
			if (null === value) { window.localStorage.removeItem(key); } else { window.localStorage.setItem(key, JSON.stringify(value)); }
		} catch (e) {}
	}
	function stored(key) {
		try { return JSON.parse(window.localStorage.getItem(key) || 'null'); } catch (e) { return null; }
	}

	/* A block's text as a reader would see it — entities decoded, so a heading
	   reading "Tea & Cake" is sent as that and not as "Tea &amp; Cake". */
	var decoder = document.createElement('textarea');
	function blockText(b) {
		decoder.innerHTML = outlineOf([b])[0].text;
		return decoder.value.trim();
	}
	function isBlank(b) {
		return !!b && 'core/paragraph' === b.name && '' === blockText(b);
	}
	function postIsEmpty(blocks) {
		return (blocks || []).every(isBlank);
	}
	function postFacts() {
		var ed = wp.data.select('core/editor');
		return {
			title: (ed.getEditedPostAttribute('title') || '').trim(),
			type: ed.getCurrentPostType() || ''
		};
	}

	/* Undo that does not depend on how many steps the change took. A plan makes
	   several edits and a draft makes dozens; Ctrl+Z would walk back through
	   them one at a time. The notice's Undo puts the post back as it was when
	   the ask was sent — and that reset is itself one undoable step. */
	function snapshot() {
		var ed = wp.data.select('core/editor');
		return {
			blocks: wp.data.select('core/block-editor').getBlocks(),
			title: ed.getEditedPostAttribute('title') || '',
			excerpt: ed.getEditedPostAttribute('excerpt') || '',
			tags: ed.getEditedPostAttribute('tags'),
			categories: ed.getEditedPostAttribute('categories')
		};
	}
	/* Tags and categories the writer suggested that do not exist yet. They are
	   held here and created when the author saves — a post nobody saved must
	   not leave new terms on the site. Undo empties it: what was undone is not
	   coming back on save. */
	var pendingTerms = { type: '', tags: [], categories: [] };
	function pendingNote() {
		var names = pendingTerms.tags.concat(pendingTerms.categories);
		if (!names.length) { return ''; }
		var both = pendingTerms.tags.length && pendingTerms.categories.length;
		var what = both ? 'tags and categories' : (pendingTerms.tags.length ? (1 === names.length ? 'tag' : 'tags') : (1 === names.length ? 'category' : 'categories'));
		return ' New ' + what + ' (' + names.join(', ') + ') will be added when you save.';
	}
	/* Create the held terms and answer the post's tag and category ids with
	   them added. Empties the list first, so two saves in a row cannot create
	   twice; a failure puts nothing back — terms are a courtesy, never a reason
	   a save fails. */
	function createPending() {
		var held = pendingTerms;
		pendingTerms = { type: '', tags: [], categories: [] };
		if (!held.tags.length && !held.categories.length) { return Promise.resolve(null); }
		return wp.apiFetch({
			path: '/agentimus/v1/assistant/terms',
			method: 'POST',
			data: { type: held.type, tags: held.tags, categories: held.categories }
		}).then(function (r) {
			var terms = {};
			['tags', 'categories'].forEach(function (k) {
				var ids = (r && r[k]) || [];
				if (!ids.length) { return; }
				var cur = wp.data.select('core/editor').getEditedPostAttribute(k) || [];
				terms[k] = cur.concat(ids.filter(function (id) { return -1 === cur.indexOf(id); }));
			});
			return (terms.tags || terms.categories) ? terms : null;
		}).catch(function () { return null; });
	}
	if (wp.hooks && wp.hooks.applyFiltersAsync) {
		/* The editor's own "before save" step: the new terms ride the very
		   save the author pressed. An autosave is not that. */
		wp.hooks.addFilter('editor.preSavePost', 'agentimus/ask-terms', function (edits, options) {
			if (options && options.isAutosave) { return edits; }
			return createPending().then(function (terms) {
				return terms ? Object.assign({}, edits, terms) : edits;
			});
		});
	} else if (wp.data && wp.data.subscribe) {
		/* An older editor has no such step: create them once the author's save
		   has landed, then save the two lists that changed. */
		var wasSaving = false;
		wp.data.subscribe(function () {
			var ed = wp.data.select('core/editor');
			if (!ed || !ed.isSavingPost) { return; }
			var saving = ed.isSavingPost() && !(ed.isAutosavingPost && ed.isAutosavingPost());
			if (wasSaving && !saving && (!ed.didPostSaveRequestSucceed || ed.didPostSaveRequestSucceed())) {
				wasSaving = false;
				createPending().then(function (terms) {
					if (!terms) { return; }
					wp.data.dispatch('core/editor').editPost(terms);
					wp.data.dispatch('core/editor').savePost();
				});
				return;
			}
			wasSaving = saving;
		});
	}

	function restore(snap) {
		pendingTerms = { type: '', tags: [], categories: [] };
		var edit = { title: snap.title, excerpt: snap.excerpt };
		if (snap.tags) { edit.tags = snap.tags; }
		if (snap.categories) { edit.categories = snap.categories; }
		wp.data.dispatch('core/editor').editPost(edit);
		var ed = wp.data.dispatch('core/editor');
		if (ed.resetEditorBlocks) { ed.resetEditorBlocks(snap.blocks); } else { wp.data.dispatch('core/block-editor').resetBlocks(snap.blocks); }
	}
	function report(kind, msg, snap) {
		wp.data.dispatch('core/notices')[('ok' === kind) ? 'createSuccessNotice' : 'createErrorNotice'](msg, {
			type: 'snackbar',
			actions: snap ? [{ label: 'Undo', onClick: function () { restore(snap); } }] : []
		});
	}

	/* The post's dressing — title, excerpt, AI description, topics, tags and
	   categories. Each lands only where the author has left the field empty:
	   what they typed is theirs. Description and topics live in the Agentimus
	   meta box, so they are set in its own fields and saved with the post like
	   anything typed there. */
	function applyMeta(meta, type) {
		if (!meta) { return Promise.resolve(); }
		var ed = wp.data.select('core/editor');
		var edit = {};
		if (meta.title && !(ed.getEditedPostAttribute('title') || '').trim()) { edit.title = meta.title; }
		if (meta.excerpt && !(ed.getEditedPostAttribute('excerpt') || '').trim()) { edit.excerpt = meta.excerpt; }
		if (edit.title || edit.excerpt) { wp.data.dispatch('core/editor').editPost(edit); }

		var desc = document.getElementById('agentimus-description-input');
		if (desc && meta.description && !desc.value.trim()) {
			desc.value = meta.description;
			desc.dispatchEvent(new Event('input', { bubbles: true }));
		}
		var topics = document.querySelector('.agentimus-topics');
		if (topics && meta.topics && meta.topics.length) {
			topics.dispatchEvent(new CustomEvent('agentimus-topics:add', { detail: { topics: meta.topics } }));
		}

		var tags = meta.tags || [];
		var cats = meta.categories || [];
		if (!tags.length && !cats.length) { return Promise.resolve(); }
		return wp.apiFetch({
			path: '/agentimus/v1/assistant/terms',
			method: 'POST',
			/* hold: tick what already exists now; only NAME what would be new. */
			data: { type: type, tags: tags, categories: cats, hold: true }
		}).then(function (r) {
			var terms = {};
			['tags', 'categories'].forEach(function (k) {
				var ids = (r && r[k]) || [];
				if (!ids.length) { return; }
				var cur = wp.data.select('core/editor').getEditedPostAttribute(k) || [];
				terms[k] = cur.concat(ids.filter(function (id) { return -1 === cur.indexOf(id); }));
			});
			if (terms.tags || terms.categories) { wp.data.dispatch('core/editor').editPost(terms); }
			var pending = (r && r.pending) || {};
			pendingTerms.type = type;
			['tags', 'categories'].forEach(function (k) {
				(pending[k] || []).forEach(function (name) {
					if (-1 === pendingTerms[k].indexOf(name)) { pendingTerms[k].push(name); }
				});
			});
		}).catch(function () {
			/* Terms are a courtesy. A draft that arrived whole is not a failure
			   because its tags could not be filed. */
		});
	}

	/* Suggested images land as alt-only Image blocks under their heading — one
	   click on the block's Generate button from a real picture. A heading that
	   no longer exists falls back to after the first paragraph; an image is
	   never dropped because its anchor moved. */
	function placeImages(images) {
		(images || []).forEach(function (img) {
			var alt = String((img && img.alt) || '').trim();
			if (alt.length < 5) { return; }
			var blocks = wp.data.select('core/block-editor').getBlocks();
			var anchor = String(img.after_heading || '').trim().toLowerCase();
			var at = -1;
			if (anchor) {
				blocks.some(function (b, i) {
					if ('core/heading' === b.name && blockText(b).toLowerCase() === anchor) { at = i + 1; return true; }
					return false;
				});
			}
			if (at < 0) {
				blocks.some(function (b, i) {
					if ('core/paragraph' === b.name && blockText(b)) { at = i + 1; return true; }
					return false;
				});
			}
			while (at >= 0 && blocks[at] && 'core/image' === blocks[at].name) { at += 1; }
			wp.data.dispatch('core/block-editor').insertBlocks(
				wp.blocks.createBlock('core/image', { alt: alt }), at < 0 ? undefined : at, '', false);
		});
	}

	/* Replace whatever is in an empty post (its blank paragraphs) with blocks. */
	function fillEmptyPost(out) {
		var ids = wp.data.select('core/block-editor').getBlocks().map(function (b) { return b.clientId; });
		if (ids.length) {
			wp.data.dispatch('core/block-editor').replaceBlocks(ids, out);
		} else {
			wp.data.dispatch('core/block-editor').insertBlocks(out, undefined, '', false);
		}
	}

	/* The outline as the POST holds it now — which is the point of putting it
	   there: the author renames, reorders, deletes and adds sections with the
	   editor's own tools, and this reads back whatever they left. Every H2 opens
	   a section; the text under it is that section's note. Anything above the
	   first H2 is the author's own opening and is left alone. */
	function readOutline() {
		var lead = [];
		var sections = [];
		var cur = null;
		wp.data.select('core/block-editor').getBlocks().forEach(function (b) {
			var level = (b.attributes && b.attributes.level) || 2;
			if ('core/heading' === b.name && 2 === level && blockText(b)) {
				cur = { heading: blockText(b), ids: [b.clientId], notes: [] };
				sections.push(cur);
				return;
			}
			if (cur) {
				cur.ids.push(b.clientId);
				if (blockText(b)) { cur.notes.push(blockText(b)); }
			} else {
				lead.push(b);
			}
		});
		return { lead: lead, sections: sections };
	}

	/* The post as plain text, from the top down to (not including) a block —
	   or all of it. This is what a part written in order is shown: the article
	   so far, as the reader will have read it. */
	function textAbove(stopIds) {
		var lines = [];
		wp.data.select('core/block-editor').getBlocks().some(function (b) {
			if (stopIds && -1 !== stopIds.indexOf(b.clientId)) { return true; }
			var text = blockText(b);
			if ('core/image' === b.name) {
				text = (b.attributes && b.attributes.alt) ? '[Image: ' + b.attributes.alt + ']' : '';
			} else if ('core/heading' === b.name && text) {
				text = '## ' + text;
			}
			if (text) { lines.push(text); }
			return false;
		});
		return lines.join('\n\n');
	}

	/* Write the outlined post in place, IN ORDER: the opening, each section,
	   then the closing — one after another, each shown the article as it stands
	   above it, so a section follows on from the last instead of starting cold,
	   and takes its length from what is left. Each lands in the post the moment
	   it comes back: the section's heading and note are replaced by the written
	   section. The dressing (title, excerpt, terms, image ideas) reads only the
	   outline, so it runs alongside. A part that fails leaves its heading and
	   note where they were and is returned, so a retry asks for only what is
	   missing — and the parts after it still get written. */
	function writeParts(parts, progress) {
		var landed = 0;
		var failed = [];
		var firstError = '';
		var total = parts.length;
		var run = function (p) {
			return p.call().then(function (r) {
				p.land(r);
				landed += 1;
			}).catch(function (e) {
				failed.push(p);
				if (!firstError) { firstError = (e && e.message) || 'A part didn’t come back.'; }
			}).then(function () {
				progress(landed + failed.length, total);
			});
		};
		var inOrder = parts.filter(function (p) { return !p.aside; });
		var aside = parts.filter(function (p) { return !!p.aside; }).map(run);
		var step = function (i) {
			return i >= inOrder.length ? Promise.resolve() : run(inOrder[i]).then(function () { return step(i + 1); });
		};
		progress(0, total);
		return Promise.all(aside.concat([step(0)])).then(function () {
			return { landed: landed, failed: failed, error: firstError };
		});
	}

	function outlineParts(brief) {
		var facts = postFacts();
		var read = readOutline();
		var max = cfg.maxSections || 10;
		var sections = read.sections.slice(0, max);
		if (!sections.length) { return null; }

		var outline = {
			title: facts.title || 'Untitled',
			sections: sections.map(function (s) { return { heading: s.heading, note: s.notes.join(' ').slice(0, 240) }; })
		};
		var select = wp.data.select('core/block-editor');
		var dispatch = wp.data.dispatch('core/block-editor');
		var blocksOf = function (r) {
			var out = wp.blocks.parse((r && r.blocks) || '');
			if (!out.length) { throw new Error('A part came back empty.'); }
			return out;
		};
		/* `before` is read when the request is SENT, not when the job is
		   built: by then the parts above this one have landed in the post. */
		var ask = function (part, index, before) {
			return function () {
				return askServer({
					path: '/agentimus/v1/assistant/compose-section',
					method: 'POST',
					data: { prompt: brief, outline: outline, part: part, index: index, type: facts.type, before: before() }
				});
			};
		};
		var images = { list: [] };

		var parts = sections.map(function (s, i) {
			return {
				call: ask('section', i, function () { return textAbove(s.ids); }),
				land: function (r) {
					var out = blocksOf(r);
					var live = s.ids.filter(function (id) { return !!select.getBlock(id); });
					if (live.length) { dispatch.replaceBlocks(live, out, undefined, 0); } else { dispatch.insertBlocks(out, undefined, '', false); }
				}
			};
		});

		/* The author's own opening stands. Only an empty top gets an intro. */
		var ownLead = read.lead.some(function (b) { return !isBlank(b); });
		if (!ownLead) {
			parts.unshift({
				call: ask('intro', -1, function () { return ''; }),
				land: function (r) {
					var out = blocksOf(r);
					var blanks = read.lead.map(function (b) { return b.clientId; }).filter(function (id) { return !!select.getBlock(id); });
					if (blanks.length) { dispatch.replaceBlocks(blanks, out, undefined, 0); } else { dispatch.insertBlocks(out, 0, '', false); }
				}
			});
		}
		parts.push({
			call: ask('conclusion', -1, function () { return textAbove(null); }),
			land: function (r) { dispatch.insertBlocks(blocksOf(r), undefined, '', false); }
		});
		parts.push({
			aside: true,
			call: function () {
				return askServer({
					path: '/agentimus/v1/assistant/compose-meta',
					method: 'POST',
					data: { prompt: brief, outline: outline, type: facts.type }
				});
			},
			land: function (r) {
				images.list = (r && r.meta && r.meta.images) || [];
				applyMeta(r && r.meta, facts.type);
			}
		});

		/* What one whole-article call needs: the outline, and the blocks it will
		   replace — the blank top and every outlined section. Not offered when
		   the author wrote their own opening: one call writes its own. */
		var whole = ownLead ? null : {
			outline: outline,
			type: facts.type,
			ids: read.lead.map(function (b) { return b.clientId; }).concat(
				sections.reduce(function (all, sec) { return all.concat(sec.ids); }, []))
		};

		return { parts: parts, images: images, skipped: read.sections.length - sections.length, whole: whole };
	}

	/* A change to the WHOLE post: the server plans against an outline (it sees
	   each block's type and first words, never enough to rewrite anything) and
	   the edits run here one after another. Blocks the plan does not name are
	   never touched. */
	function changePost(instruction, progress, review) {
		var blocks = wp.data.select('core/block-editor').getBlocks();
		var facts = postFacts();
		return askServer({
			path: '/agentimus/v1/assistant/plan',
			method: 'POST',
			/* A read-through sends no instruction — the server has its own — and
			   is shown each block whole, where a plan sees only its first words. */
			data: review
				? { review: true, outline: outlineOf(blocks), title: facts.title, type: facts.type }
				: { instruction: instruction, outline: outlineOf(blocks), title: facts.title, type: facts.type }
		}).then(function (r) {
			/* Addresses become client ids NOW, against the list the plan was made
			   from, so an edit stays pointed at its block while earlier edits
			   shift everything around it. */
			var edits = ((r && r.edits) || []).map(function (e) {
				var b = blocks[e.target - 1];
				return Object.assign({}, e, {
					clientId: b && b.clientId,
					toClientId: e.to && blocks[e.to - 1] ? blocks[e.to - 1].clientId : null
				});
			}).filter(function (e) { return !!e.clientId; });

			var done = 0;
			var failed = 0;
			var firstError = '';
			var anchors = {};
			var step = function (i) {
				if (i >= edits.length) { return Promise.resolve(); }
				progress(i + 1, edits.length);
				return applyEdit(edits[i], anchors).then(function (res) {
					if (true === res) {
						done += 1;
					} else {
						failed += 1;
						if (!firstError && res && res.error) { firstError = res.error; }
					}
					return step(i + 1);
				});
			};
			return step(0).then(function () {
				/* Each rewrite selects the block it wrote. Left alone, the bar
				   would read "Selected block" after a whole-post change and the
				   next ask would quietly be about one paragraph. */
				if (edits.length) { wp.data.dispatch('core/block-editor').clearSelectedBlock(); }
				return { done: done, failed: failed, error: firstError, note: (r && r.note) || '', planned: edits.length };
			});
		});
	}

	/* "Write here": the cursor sits in an empty paragraph. The writer needs text
	   to work from, so the ask rides on the nearest written block beside it —
	   kept word for word, with the new writing added after (or before) it — and
	   the empty paragraph is removed once the writing has landed. */
	function writeHere(emptyId, instruction) {
		var select = wp.data.select('core/block-editor');
		var root = select.getBlockRootClientId(emptyId) || '';
		var siblings = select.getBlocks(root);
		var at = select.getBlockIndex(emptyId);
		var usable = function (b) { return b && -1 !== REVISABLE.indexOf(b.name) && '' !== blockText(b); };
		var i;
		var target = null;
		var after = true;
		for (i = at - 1; i >= 0 && !target; i -= 1) { if (usable(siblings[i])) { target = siblings[i]; } }
		if (!target) {
			after = false;
			for (i = at + 1; i < siblings.length && !target; i += 1) { if (usable(siblings[i])) { target = siblings[i]; } }
		}
		if (!target) {
			return Promise.resolve({ error: 'There’s no text beside this spot to write from yet.' });
		}
		var ask = after
			? 'Leave the block you are given EXACTLY as it is, word for word, and then after it add: ' + instruction
			: 'Add this BEFORE the block you are given: ' + instruction
				+ '\nThen repeat the block you were given, exactly as it is, word for word, after it.';
		return reviseBlocks([target.clientId], ask, true).then(function (r) {
			if (r && r.ids && select.getBlock(emptyId)) { wp.data.dispatch('core/block-editor').removeBlock(emptyId, false); }
			return r;
		});
	}

	/* Where the bar sits: centred along the bottom of the canvas, clear of the
	   sidebars and of the meta-box pane under it. Measured, because every one of
	   those can be opened, closed or dragged, and none of them tells anyone. */
	function useDock() {
		var st = useState(null);
		var set = st[1];
		useEffect(function () {
			var measure = function () {
				var host = document.querySelector('.editor-visual-editor') || document.querySelector('.edit-post-visual-editor')
					|| document.querySelector('.interface-interface-skeleton__content');
				if (!host) { set(null); return; }
				var r = host.getBoundingClientRect();
				var next = { left: Math.round(r.left), width: Math.round(r.width), bottom: Math.max(0, Math.round(window.innerHeight - r.bottom)) };
				set(function (prev) {
					return (prev && prev.left === next.left && prev.width === next.width && prev.bottom === next.bottom) ? prev : next;
				});
			};
			measure();
			var timer = window.setInterval(measure, 400);
			window.addEventListener('resize', measure);
			return function () {
				window.clearInterval(timer);
				window.removeEventListener('resize', measure);
			};
		}, []);
		return st[0];
	}

	/* A place in the editor's top bar for the Ask AI button. WordPress offers
	   plugins a pinned icon there only for sidebars, so this adds one element
	   to the header's own button row and renders into it. The header is the
	   editor's to redraw, so the element is looked for again on a timer and put
	   back if it has gone; where no such row exists (a WordPress that names it
	   differently) this returns nothing and the bar keeps its own round button. */
	function useHeaderSlot() {
		var st = useState(null);
		var set = st[1];
		useEffect(function () {
			var find = function () {
				var host = document.querySelector('.editor-header__settings') || document.querySelector('.edit-post-header__settings');
				if (!host) { set(null); return; }
				var node = null;
				var i;
				for (i = 0; i < host.children.length; i += 1) {
					if (host.children[i].className === 'agentimus-ask-toggle') { node = host.children[i]; break; }
				}
				if (!node) {
					node = document.createElement('div');
					node.className = 'agentimus-ask-toggle';
					host.insertBefore(node, host.firstChild);
				}
				set(function (prev) { return prev === node ? prev : node; });
			};
			find();
			var timer = window.setInterval(find, 500);
			return function () {
				window.clearInterval(timer);
				var left = document.querySelector('.agentimus-ask-toggle');
				if (left && left.parentNode) { left.parentNode.removeChild(left); }
			};
		}, []);
		return st[0];
	}

	var sendIcon = el('svg', { width: 18, height: 18, viewBox: '0 0 24 24', fill: 'none', 'aria-hidden': 'true' },
		el('path', { d: 'M12 19V5M5.5 11.5 12 5l6.5 6.5', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round' }));
	/* A cross, not an arrow: the bar does not fold down to anything any more —
	   it closes, and the top-bar button opens it again. */
	var minIcon = el('svg', { width: 18, height: 18, viewBox: '0 0 24 24', fill: 'none', 'aria-hidden': 'true' },
		el('path', { d: 'M6.5 6.5 17.5 17.5M17.5 6.5 6.5 17.5', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round' }));
	var gripIcon = el('svg', { width: 14, height: 18, viewBox: '0 0 14 18', fill: 'currentColor', 'aria-hidden': 'true' },
		[[4, 4], [10, 4], [4, 9], [10, 9], [4, 14], [10, 14]].map(function (c, i) {
			return el('circle', { key: i, cx: c[0], cy: c[1], r: 1.5 });
		}));

	function AskBar() {
		var dock = useDock();
		var t = useState('');
		var text = t[0];
		var setText = t[1];
		var w = useState('');
		var busy = w[0];
		var setBusy = w[1];
		var m = useState(!!stored(MIN_KEY));
		var min = m[0];
		var setMin = m[1];
		var o = useState(null);
		var outline = o[0];
		var setOutline = o[1];
		var wh = useState(false);
		var whole = wh[0];
		var setWhole = wh[1];
		var wr = useState(false);
		var wrote = wr[0];
		var setWrote = wr[1];
		var slot = useHeaderSlot();
		/* Where the author dragged the bar to, as a distance from its docked
		   place (right, up). Kept across posts and visits; {0,0} is docked. */
		var mv = useState(function () {
			var saved = stored(MOVE_KEY);
			return (saved && isFinite(saved.x) && isFinite(saved.y)) ? { x: +saved.x, y: +saved.y } : { x: 0, y: 0 };
		});
		var move = mv[0];
		var setMove = mv[1];
		var drag = useRef(null);
		var input = useRef(null);

		var s = wp.data.useSelect(function (select) {
			var be = select('core/block-editor');
			var ed = select('core/editor');
			var many = be.getMultiSelectedBlockClientIds ? be.getMultiSelectedBlockClientIds() : [];
			var one = be.getSelectedBlockClientId();
			var ids = (many && many.length) ? many : (one ? [one] : []);
			var blocks = be.getBlocks();
			var empty = postIsEmpty(blocks);
			/* The code editor has no blocks to act on. The selector moved to
			   core/editor in WP 6.5; older installs keep it on core/edit-post. */
			var old = select('core/edit-post');
			var mode = ed.getEditorMode ? ed.getEditorMode() : ((old && old.getEditorMode) ? old.getEditorMode() : 'visual');
			return {
				empty: empty,
				idsKey: ids.join(','),
				here: !empty && 1 === ids.length && isBlank(be.getBlock(ids[0])),
				postId: ed.getCurrentPostId(),
				visual: 'text' !== mode
			};
		}, []);

		var ids = s.idsKey ? s.idsKey.split(',') : [];

		/* A new selection is a new question about scope: the "whole post"
		   override belongs to the selection it was chosen against. */
		useEffect(function () { setWhole(false); }, [s.idsKey]);

		/* An outline placed on an earlier visit is still an outline. */
		useEffect(function () {
			if (!s.postId) { return; }
			var held = stored(OUTLINE_KEY + s.postId);
			if (held && held.brief && held.at && (Date.now() - held.at) < OUTLINE_TTL && readOutline().sections.length) {
				setOutline({ brief: held.brief, retry: null });
			}
		}, [s.postId]);

		/* Arriving from "Write a new post" on the Agentimus screen. */
		useEffect(function () {
			if (-1 === window.location.search.indexOf('agentimus_write=1')) { return; }
			setMin(false);
			window.setTimeout(function () { if (input.current) { input.current.focus(); } }, 600);
		}, []);

		/* The box grows with what is typed, up to a few lines. */
		useEffect(function () {
			var node = input.current;
			if (!node) { return; }
			node.style.height = 'auto';
			node.style.height = Math.min(node.scrollHeight, 168) + 'px';
		}, [text, s.empty, min]);

		if (!dock || !s.visual || dock.width < 300) { return null; }

		var mode = s.empty ? 'empty' : (s.here ? 'here' : ((ids.length && !whole) ? 'selection' : 'post'));
		var be = wp.data.select('core/block-editor');
		var chosen = 'selection' === mode ? ids.map(function (id) { return be.getBlock(id); }).filter(Boolean) : [];
		var blocked = unsupportedIn(chosen).map(function (name) {
			var type = wp.blocks.getBlockType(name);
			return (type && type.title) || name;
		});

		var setMinimised = function (next) {
			setMin(next);
			store(MIN_KEY, next ? 1 : null);
		};

		var fail = function (e) {
			report('err', (e && e.message) || 'That didn’t come back — please try again.');
		};

		var brief = function () {
			var value = text.trim();
			if (value.length < 8) {
				report('err', 'Describe the ' + noun + ' in a sentence or two first.');
				return '';
			}
			return value;
		};

		var outlineFirst = function () {
			var value = brief();
			if (busy || !value) { return; }
			var snap = snapshot();
			var facts = postFacts();
			setBusy('Planning the sections…');
			askServer({
				path: '/agentimus/v1/assistant/outline',
				method: 'POST',
				data: { prompt: value, type: facts.type }
			}).then(function (r) {
				var plan = r && r.outline;
				if (!plan || !plan.sections || !plan.sections.length) { throw new Error('The outline came back empty — please try again.'); }
				var out = [];
				plan.sections.forEach(function (sec) {
					out.push(wp.blocks.createBlock('core/heading', { level: 2, content: sec.heading }));
					if (sec.note) { out.push(wp.blocks.createBlock('core/paragraph', { content: sec.note })); }
				});
				fillEmptyPost(out);
				if (plan.title && !facts.title) { wp.data.dispatch('core/editor').editPost({ title: plan.title }); }
				store(OUTLINE_KEY + s.postId, { brief: value, at: Date.now() });
				setOutline({ brief: value, retry: null });
				setText('');
				report('ok', 'Outline added. Shape it, then generate the ' + thing + '.', snap);
			}).catch(fail).then(function () { setBusy(''); });
		};

		var draftNow = function () {
			var value = brief();
			if (busy || !value) { return; }
			var snap = snapshot();
			var facts = postFacts();
			setBusy('Writing the ' + noun + '…');
			askServer({
				path: '/agentimus/v1/assistant/compose',
				method: 'POST',
				data: { prompt: value, type: facts.type }
			}).then(function (r) {
				var out = wp.blocks.parse((r && r.blocks) || '');
				if (!out.length) { throw new Error('The draft came back empty — please try again.'); }
				fillEmptyPost(out);
				setText('');
				return applyMeta(r.draft, facts.type).then(function () {
					setWrote(true);
					report('ok', Thing + ' written. Save the ' + noun + ' to keep it.' + pendingNote(), snap);
				});
			}).catch(fail).then(function () { setBusy(''); });
		};

		var writeSections = function () {
			if (busy || !outline) { return; }
			var job = outline.retry;
			/* A retry finishes the SAME write, so its Undo goes back to before
			   the first attempt — not to the half-written post in between. */
			var snap = job ? job.snap : snapshot();
			if (!job) {
				job = outlineParts(outline.brief);
				if (!job) {
					report('err', 'There are no section headings to write under. Add a Heading block for each section.');
					return;
				}
			}
			/* From here the post is no longer "an outline": a reload must not
			   offer to write the sections again over the ones already written. */
			store(OUTLINE_KEY + s.postId, null);
			var inParts = function () {
			setBusy('Writing…');
			writeParts(job.parts, function (n, total) {
				setBusy('Writing ' + Math.min(n + 1, total) + ' of ' + total + '…');
			}).then(function (res) {
				if (!res.failed.length) {
					placeImages(job.images.list);
					job.images.list = [];
					setOutline(null);
					setWrote(true);
					report('ok', Thing + ' written' + (job.skipped > 0 ? ' — the first ' + (cfg.maxSections || 10) + ' sections; the rest are as you left them' : '')
						+ '. Save the ' + noun + ' to keep it.' + pendingNote(), snap);
					return;
				}
				setOutline({ brief: outline.brief, retry: { parts: res.failed, images: job.images, skipped: job.skipped, snap: snap } });
				report('err', res.failed.length + (1 === res.failed.length ? ' part' : ' parts') + ' didn’t come back: ' + res.error, res.landed ? snap : null);
			}).catch(fail).then(function () { setBusy(''); });
			};

			/* The article is written WHOLE, in one call, whenever it can be: the
			   way a person writes from an outline — start to finish, each section
			   knowing what the others said, one count of the length. Parts are for
			   what one call cannot hold (the server says so before spending
			   anything), for a retry of parts already begun, and for a post whose
			   opening the author wrote themselves, which only the parts leave be. */
			if (outline.retry || !job.whole) { inParts(); return; }
			setBusy('Writing the ' + thing + '…');
			askServer({
				path: '/agentimus/v1/assistant/compose',
				method: 'POST',
				data: { prompt: outline.brief, outline: job.whole.outline, type: job.whole.type, parts_ok: true }
			}).then(function (r) {
				var out = wp.blocks.parse((r && r.blocks) || '');
				if (!out.length) { throw new Error('The ' + noun + ' came back empty — please try again.'); }
				var select = wp.data.select('core/block-editor');
				var live = job.whole.ids.filter(function (id) { return !!select.getBlock(id); });
				if (live.length) {
					wp.data.dispatch('core/block-editor').replaceBlocks(live, out, undefined, 0);
				} else {
					wp.data.dispatch('core/block-editor').insertBlocks(out, undefined, '', false);
				}
				wp.data.dispatch('core/block-editor').clearSelectedBlock();
				setOutline(null);
				return applyMeta(r.draft, job.whole.type).then(function () {
					setWrote(true);
					report('ok', Thing + ' written. Save the ' + noun + ' to keep it.' + pendingNote(), snap);
					setBusy('');
				});
			}).catch(function (e) {
				/* Handed back before anything was spent (too long for one call),
				   or come back unusable — which is what a draft cut off at the
				   output ceiling looks like. Either way the parts can still
				   write it, so they do, instead of leaving the author with an
				   error and an outline. */
				var code = (e && e.code) || '';
				/* 'agentimus_ai_failed' is how a call that ran out of time arrives:
				   the whole article was too much to answer in one request, and
				   the parts — each a small request — are how it still gets
				   written. If the trouble is the connection itself, the first
				   part fails the same way and says so. */
				if ('agentimus_write_in_parts' === code || 'agentimus_ai_bad_output' === code || 'agentimus_ai_empty' === code || 'agentimus_ai_failed' === code) {
					inParts();
					return;
				}
				/* The outline is untouched, so the offer to write it stands. */
				store(OUTLINE_KEY + s.postId, { brief: outline.brief, at: Date.now() });
				fail(e);
				setBusy('');
			});
		};

		/* The read-through an editor gives a finished draft: repeats, things that
		   disagree, a list missing an item, two endings, a paragraph that does
		   not follow. Offered once, after the writer has written — never run
		   unasked, because it spends more and changes text the author may
		   already be happy with. */
		var checkOver = function () {
			if (busy) { return; }
			var snap = snapshot();
			setBusy('Reading it through…');
			changePost('', function (n, total) {
				setBusy('Fixing ' + n + ' of ' + total + '…');
			}, true).then(function (res) {
				setWrote(false);
				if (!res.planned) {
					report('ok', 'Read through — nothing needed fixing.');
					return;
				}
				if (!res.done) {
					report('err', res.error || 'Nothing could be fixed — please try again.');
					return;
				}
				report(res.failed ? 'err' : 'ok',
					res.done + (1 === res.done ? ' fix made' : ' fixes made')
					+ (res.failed ? ', ' + res.failed + ' couldn’t be: ' + (res.error || 'no reason given') : '') + '.', snap);
			}).catch(fail).then(function () { setBusy(''); });
		};

		var send = function () {
			var instruction = text.trim();
			if (busy) { return; }
			if (instruction.length < 4) {
				report('err', 'Say what should change — e.g. “make this shorter”.');
				return;
			}
			var snap = snapshot();

			if ('here' === mode) {
				setBusy('Writing…');
				writeHere(ids[0], instruction).then(function (r) {
					if (r && r.ids) { setText(''); report('ok', 'Written.', snap); } else { report('err', (r && r.error) || 'Nothing came back — please try again.'); }
				}).catch(fail).then(function () { setBusy(''); });
				return;
			}

			if ('selection' === mode) {
				if (blocked.length) { return; }
				setBusy('Working…');
				reviseBlocks(ids, instruction, true).then(function (r) {
					if (r && r.ids) {
						setText('');
						report('ok', 1 === ids.length ? 'Block changed.' : ids.length + ' blocks changed.', snap);
					} else {
						report('err', (r && r.error) || 'Nothing came back — please try again.');
					}
				}).catch(fail).then(function () { setBusy(''); });
				return;
			}

			setBusy('Reading the ' + noun + '…');
			changePost(instruction, function (n, total) {
				setBusy('Changing ' + n + ' of ' + total + '…');
			}).then(function (res) {
				if (!res.planned) {
					report('ok', res.note || 'Nothing needed changing — the ' + noun + ' already does that.');
					return;
				}
				if (!res.done) {
					report('err', res.error || 'Nothing could be changed — try saying it another way.');
					return;
				}
				setText('');
				report(res.failed ? 'err' : 'ok',
					res.done + (1 === res.done ? ' change made' : ' changes made')
					+ (res.failed ? ', ' + res.failed + ' couldn’t be: ' + (res.error || 'no reason given') : '') + '.', snap);
			}).catch(fail).then(function () { setBusy(''); });
		};

		var width = Math.min('empty' === mode ? 640 : 600, dock.width - 32);
		/* Docked place plus the author's own offset, held inside the window: a
		   bar dragged on a wide screen must still be reachable on a narrow one. */
		var baseLeft = dock.left + Math.round((dock.width - width) / 2);
		var baseBottom = dock.bottom + 16;
		var clamp = function (v, lo, hi) { return Math.max(lo, Math.min(Math.max(lo, hi), v)); };
		var placed = function (m) {
			return {
				left: clamp(baseLeft + m.x, 8, window.innerWidth - width - 8),
				bottom: clamp(baseBottom + m.y, 8, window.innerHeight - 120)
			};
		};
		var at = placed(move);
		var place = {
			left: at.left + 'px',
			bottom: at.bottom + 'px',
			width: width + 'px'
		};
		/* The offset is stored as what the window allowed, so a drag past an
		   edge does not leave a hidden surplus to be dragged back through. */
		var settle = function (m) {
			var p = placed(m);
			var next = { x: Math.round(p.left - baseLeft), y: Math.round(p.bottom - baseBottom) };
			setMove(next);
			return next;
		};
		var onGripDown = function (e) {
			if (e.button) { return; }
			e.preventDefault();
			/* The post's canvas is an iframe, and a pointer that crosses into
			   one stops reporting to this window — the bar would stick the
			   moment it was dragged over the text. Capturing keeps every move
			   and the release coming to the grip, wherever the pointer is. */
			var gripEl = e.currentTarget;
			try { gripEl.setPointerCapture(e.pointerId); } catch (err) { /* an old browser drags within the frame only */ }
			drag.current = { px: e.clientX, py: e.clientY, x: move.x, y: move.y, last: move };
			var onMove = function (ev) {
				var d = drag.current;
				if (!d) { return; }
				d.last = settle({ x: d.x + (ev.clientX - d.px), y: d.y - (ev.clientY - d.py) });
			};
			var onUp = function () {
				gripEl.removeEventListener('pointermove', onMove);
				gripEl.removeEventListener('pointerup', onUp);
				gripEl.removeEventListener('pointercancel', onUp);
				gripEl.removeEventListener('lostpointercapture', onUp);
				if (drag.current) { store(MOVE_KEY, drag.current.last); }
				drag.current = null;
			};
			gripEl.addEventListener('pointermove', onMove);
			gripEl.addEventListener('pointerup', onUp);
			gripEl.addEventListener('pointercancel', onUp);
			gripEl.addEventListener('lostpointercapture', onUp);
		};
		var onGripKey = function (e) {
			var step = { ArrowLeft: [-16, 0], ArrowRight: [16, 0], ArrowUp: [0, 16], ArrowDown: [0, -16] }[e.key];
			if (!step) { return; }
			e.preventDefault();
			store(MOVE_KEY, settle({ x: move.x + step[0], y: move.y + step[1] }));
		};
		var grip = el(wp.components.Button, {
			className: 'agentimus-ask__grip',
			label: 'Drag to move. Double-click to put it back.',
			showTooltip: true,
			onPointerDown: onGripDown,
			onKeyDown: onGripKey,
			onDoubleClick: function () { setMove({ x: 0, y: 0 }); store(MOVE_KEY, null); }
		}, gripIcon);

		var toggleBar = function () {
			var next = !min;
			setMinimised(next);
			if (!next) { window.setTimeout(function () { if (input.current) { input.current.focus(); } }, 50); }
		};
		var MoreItem = (wp.editor && wp.editor.PluginMoreMenuItem) || (wp.editPost && wp.editPost.PluginMoreMenuItem) || null;

		/* The bar's switch lives in the editor's top bar, where every other
		   panel's switch lives, and in the ⋮ menu (WordPress's own slot for
		   plugins, so it is there even if the top bar is ever out of reach). */
		var chrome = el(Fragment, null,
			slot ? wp.element.createPortal(
				el(wp.components.Button, {
					className: 'agentimus-ask__toggle' + (min ? '' : ' is-on'),
					label: min ? 'Show Ask AI' : 'Hide Ask AI',
					showTooltip: true,
					'aria-pressed': !min,
					onClick: toggleBar
				}, tileIcon(32)),
				slot
			) : null,
			MoreItem ? el(MoreItem, { icon: tileIcon(20), onClick: toggleBar }, min ? 'Show Ask AI' : 'Hide Ask AI') : null
		);

		if (min) {
			/* With a top-bar button there is nothing to float over the text. The
			   round button is only the fallback for an editor with no such bar. */
			return el(Fragment, null, chrome, slot ? null : wp.element.createPortal(
				el('div', { className: 'agentimus-ask is-min', style: { left: (dock.left + dock.width - 60) + 'px', bottom: place.bottom } },
					el(wp.components.Button, {
						className: 'agentimus-ask__open',
						label: 'Ask AI',
						showTooltip: true,
						onClick: toggleBar
					}, tileIcon(28))
				),
				document.body
			));
		}

		var scopeLabel = 'here' === mode ? 'Write here'
			: ('selection' === mode ? (1 === ids.length ? 'Selected block' : ids.length + ' selected blocks') : 'Whole ' + noun);
		var canSwitch = ids.length > 0 && 'here' !== mode;
		var placeholder = 'empty' === mode ? 'Describe the ' + noun + ' you want — topic, audience, tone, length.'
			: ('here' === mode ? 'What should be written here?'
				: ('selection' === mode ? 'What should change here?' : 'Ask for a change to the whole ' + noun));

		var field = el('textarea', {
			ref: input,
			className: 'agentimus-ask__input',
			rows: 'empty' === mode ? 3 : 1,
			value: text,
			disabled: !!busy,
			placeholder: placeholder,
			'aria-label': 'Ask AI',
			onChange: function (e) { setText(e.target.value); },
			onKeyDown: function (e) {
				if ('Enter' === e.key && !e.shiftKey && 'empty' !== mode) {
					e.preventDefault();
					send();
				}
			}
		});

		var minimise = el(wp.components.Button, {
			className: 'agentimus-ask__min',
			label: 'Close',
			showTooltip: true,
			onClick: function () { setMinimised(true); }
		}, minIcon);

		var working = busy
			? el('div', { className: 'agentimus-ask__busy', role: 'status' }, el(wp.components.Spinner, null), el('span', null, busy))
			: null;

		var banner = (outline && 'empty' !== mode)
			? el('div', { className: 'agentimus-ask__outline' },
				el('span', null, outline.retry
					? 'Some parts are still missing.'
					: 'The outline is in the ' + noun + '. Rename, reorder or delete the headings and edit the notes under them.'),
				el(wp.components.Button, {
					variant: 'primary',
					size: 'compact',
					disabled: !!busy,
					onClick: writeSections
				}, outline.retry ? 'Try Those Again' : 'Generate ' + Thing),
				el(wp.components.Button, {
					variant: 'tertiary',
					size: 'compact',
					disabled: !!busy,
					onClick: function () {
						store(OUTLINE_KEY + s.postId, null);
						setOutline(null);
					}
				}, 'Dismiss')
			)
			: ((wrote && 'empty' !== mode)
				? el('div', { className: 'agentimus-ask__outline' },
					el('span', null, 'Written. Want it read through for repeats, things that disagree, and gaps?'),
					el(wp.components.Button, { variant: 'primary', size: 'compact', disabled: !!busy, onClick: checkOver }, 'Check It Over'),
					el(wp.components.Button, { variant: 'tertiary', size: 'compact', disabled: !!busy, onClick: function () { setWrote(false); } }, 'Dismiss')
				)
				: null);

		var body;
		if ('empty' === mode) {
			body = el(Fragment, null,
				el('div', { className: 'agentimus-ask__head' }, grip, tileIcon(20), el('strong', null, 'Ask AI'), minimise),
				field,
				(cfg.presets && cfg.presets.length)
					? el('div', { className: 'agentimus-ask__chips' }, cfg.presets.map(function (p, i) {
						return el('button', {
							key: i,
							type: 'button',
							className: 'agentimus-ask__chip',
							disabled: !!busy,
							onClick: function () {
								setText(p.seed);
								if (input.current) { input.current.focus(); }
							}
						}, p.label);
					}))
					: null,
				el('div', { className: 'agentimus-ask__foot' },
					working || el('span', { className: 'agentimus-ask__hint' }, 'Written into this ' + noun + '. Nothing is saved until you save it.'),
					/* Off until there is a brief to act on: a button that can only
					   answer "describe it first" should not look ready. Same floor
					   as brief() above, so the two can never disagree. */
					el(wp.components.Button, { variant: 'secondary', disabled: !!busy || text.trim().length < 8, onClick: draftNow }, 'Draft it now'),
					el(wp.components.Button, { variant: 'primary', disabled: !!busy || text.trim().length < 8, onClick: outlineFirst }, 'Outline first')
				)
			);
		} else {
			body = el(Fragment, null,
				banner,
				el('div', { className: 'agentimus-ask__row' },
					grip,
					tileIcon(24),
					el('button', {
						type: 'button',
						className: 'agentimus-ask__scope' + (canSwitch ? ' is-switch' : ''),
						disabled: !!busy || !canSwitch,
						'aria-label': canSwitch ? scopeLabel + ' — switch to ' + (whole ? 'the selection' : 'the whole ' + noun) : scopeLabel,
						onClick: function () { setWhole(!whole); }
					}, scopeLabel),
					working || field,
					working ? null : el(wp.components.Button, {
						className: 'agentimus-ask__send',
						variant: 'primary',
						label: 'Send',
						showTooltip: true,
						disabled: !!busy || !!blocked.length || text.trim().length < 4,
						onClick: send
					}, sendIcon),
					minimise
				),
				blocked.length
					? el('p', { className: 'agentimus-ask__warn' },
						'The assistant writes text. This selection includes ' + blocked.join(', ') + ' — narrow it to text blocks.')
					: null
			);
		}

		return el(Fragment, null, chrome, wp.element.createPortal(
			el('div', { className: 'agentimus-ask is-' + mode, style: place, role: 'region', 'aria-label': 'Ask AI' }, body),
			document.body
		));
	}

	if (wp.plugins && wp.plugins.registerPlugin && wp.element.createPortal) {
		wp.plugins.registerPlugin('agentimus-ask-bar', { render: AskBar });
	}

	/* 1 — Image blocks get the toolbar "Generate image" (when the provider can
	   paint): the block's alt text is the prompt. Text blocks carry no panel of
	   their own any more — the Ask bar acts on whatever is selected. */
	if (imagesReady) {
		wp.hooks.addFilter('editor.BlockEdit', 'agentimus/assistant',
			wp.compose.createHigherOrderComponent(function (BlockEdit) {
				return function (props) {
					if ('core/image' !== props.name) { return el(BlockEdit, props); }
					var state = useState(false);
					var busy = state[0];
					var setBusy = state[1];
					var alt = (props.attributes && props.attributes.alt) || '';
					return el(Fragment, null,
						el(BlockEdit, props),
						el(wp.blockEditor.BlockControls, { group: 'other' },
							el(wp.components.ToolbarButton, {
								icon: tileIcon(20),
								label: busy ? 'Generating…' : 'Generate image from the alt text',
								isBusy: busy,
								disabled: busy,
								onClick: function () {
									if (busy) { return; }
									if (alt.trim().length < 5) {
										notice('err', 'Write the alt text first — it’s the description the image is painted from.');
										return;
									}
									setBusy(true);
									generate(alt, function (r) {
										props.setAttributes({ id: r.id, url: r.fullUrl || r.url, alt: alt, sizeSlug: 'large' });
									}, function () { setBusy(false); });
								}
							})
						)
					);
				};
			}, 'withAgentimusAssistant')
		);
	}

	/* 2 — featured-image generation, shared by its two buttons: the side meta
	   box's (server-rendered once, bound directly) and the AI-Readability
	   "No featured image" row's one-click (that panel re-renders its rows after
	   every save, so the click is delegated on the document — the Fix-with-AI
	   pattern). Both seed from the post title and set the result as featured. */
	function setFeaturedFromTitle(btn) {
		if (btn.disabled) { return; }
		var title = '';
		try { title = (wp.data.select('core/editor').getEditedPostAttribute('title') || '').trim(); } catch (e) {}
		if (!title) {
			notice('err', 'Give the post a title first — the featured image is generated from it.');
			return;
		}
		var idle = btn.innerHTML;
		btn.disabled = true;
		btn.textContent = 'Generating…';
		generate('A featured image for the post “' + title + '”', function (r) {
			wp.data.dispatch('core/editor').editPost({ featured_media: r.id });
		}, function () {
			btn.disabled = false;
			btn.innerHTML = idle;
		});
	}
	function bindFeatured() {
		var btn = document.getElementById('agentimus-generate-featured');
		if (btn) { btn.addEventListener('click', function () { setFeaturedFromTitle(btn); }); }
	}
	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', bindFeatured);
	} else {
		bindFeatured();
	}
	if (imagesReady) {
		document.addEventListener('click', function (e) {
			var btn = e.target && e.target.closest ? e.target.closest('.agentimus-pc__genfeat') : null;
			if (btn) { setFeaturedFromTitle(btn); }
		});
	}
})();
JS;
	}
}
