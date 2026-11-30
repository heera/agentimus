<?php
/**
 * read-list and save-list — the editor's List section, for a connected agent.
 *
 * The rules under test:
 *   - read-list is a READ: there with writes off, and to a read-only connection;
 *   - save-list exists only when the owner allows writes, sits in the "Write and
 *     edit posts" box, and addresses ONE post per call;
 *   - an agent picks items by the heading numbers read-list gave it, so it can only
 *     choose headings that are really on the page, never invent an item;
 *   - it adds no heading ids (the server never rewrites content), and its save is
 *     recorded as an agent's, never passed off as the owner's;
 *   - every key either tool returns is declared, or MCP clients drop it.
 *
 * @package Agentimus\Tests
 */

namespace Agentimus\Tests {

	use Agentimus\Abilities\ConnectionAccess;
	use Agentimus\Abilities\Registrar;
	use Agentimus\ItemList;
	use Agentimus\Settings;
	use PHPUnit\Framework\TestCase;

	/**
	 * Separate processes: the capture stub defines a global wp_register_ability().
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 */
	final class ListAbilityTest extends TestCase {

		protected function setUp(): void {
			\_af_reset_options();
			$GLOBALS['_af_posts'][11]       = new \WP_Post(
				array(
					'ID'           => 11,
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Winter Picks',
					'post_content' => '<h2>Why</h2><p>a</p><h2>My picks</h2>'
						. '<h3 id="oud"><a href="https://example.org/1">Oud Wood</a></h3><p>b</p>'
						. '<h3 id="layton"><a href="https://example.org/2">Layton</a></h3><p>c</p>'
						. '<h3 id="hawas"><a href="https://example.org/3">Hawas</a></h3><p>d</p>',
					// ⚠️ Every item heading has an id: since 2026-11-30 save-list gives a
					// heading without one an id by SAVING THE POST, which needs a database.
					// That half is proven in integration/SaveListAnchorsDbTest.
				)
			);
			$GLOBALS['_af_current_user_id'] = 1;
		}

		private function ensure_capture_stub(): void {
			if ( ! function_exists( 'wp_register_ability' ) ) {
				eval( 'function wp_register_ability( $name, array $args = array() ) { $GLOBALS["_af_abilities"][ $name ] = $args; return true; }' );
			}
		}

		private function registered( bool $writes ): array {
			$this->ensure_capture_stub();
			$settings = new Settings();
			$all      = $settings->all();
			$all['enable_mcp_server']   = true;
			$all['enable_agent_writes'] = $writes;
			$settings->update( $all );
			$GLOBALS['_af_abilities'] = array();
			( new Registrar( new Settings() ) )->register_abilities();
			return $GLOBALS['_af_abilities'];
		}

		private function run_tool( string $slug, array $input ) {
			$tool = $this->registered( true )[ 'agentimus/' . $slug ];
			return call_user_func( $tool['execute_callback'], $input );
		}

		/**
		 * Every key in $value is declared in $schema (recursively), where the
		 * schema closes its objects. Returns the undeclared paths.
		 */
		private function undeclared( $value, array $schema, string $path = '' ): array {
			$out = array();
			if ( is_array( $value ) && isset( $schema['properties'] ) ) {
				foreach ( $value as $k => $v ) {
					if ( ! isset( $schema['properties'][ $k ] ) ) {
						if ( empty( $schema['additionalProperties'] ) ) {
							$out[] = $path . '.' . $k;
						}
						continue;
					}
					$out = array_merge( $out, $this->undeclared( $v, $schema['properties'][ $k ], $path . '.' . $k ) );
				}
			} elseif ( is_array( $value ) && isset( $schema['items'] ) ) {
				foreach ( $value as $i => $v ) {
					$out = array_merge( $out, $this->undeclared( $v, $schema['items'], $path . '[' . $i . ']' ) );
				}
			}
			return $out;
		}

		/* -- Where each tool lives ------------------------------------------ */

		public function test_read_list_is_a_read_that_survives_the_write_switch() {
			foreach ( array( true, false ) as $writes ) {
				$all = $this->registered( $writes );
				$this->assertArrayHasKey( 'agentimus/read-list', $all );
				$this->assertTrue( $all['agentimus/read-list']['meta']['annotations']['readonly'] );
			}
			$this->assertFalse( Registrar::is_write_tool_name( 'agentimus/read-list' ) );
			$this->assertNull( ConnectionAccess::box_of( 'read-list' ) );
		}

		public function test_save_list_exists_only_with_writes_and_sits_in_the_posts_box() {
			$this->assertArrayNotHasKey( 'agentimus/save-list', $this->registered( false ) );

			$tool = $this->registered( true )['agentimus/save-list'];
			$this->assertFalse( $tool['meta']['annotations']['readonly'] );
			$this->assertTrue( Registrar::is_write_tool_name( 'agentimus/save-list' ) );
			$this->assertSame( 'posts', ConnectionAccess::box_of( 'save-list' ) );
		}

		public function test_save_list_addresses_one_post_per_call() {
			$props = $this->registered( true )['agentimus/save-list']['input_schema']['properties'];
			$this->assertSame( 'integer', $props['post_id']['type'], 'One post per call: no list of posts.' );
			$this->assertSame( 'array', $props['headings']['type'] );
			$this->assertSame( 'integer', $props['headings']['items']['type'] );
		}

		public function test_both_tools_reach_the_mcp_server() {
			$settings = new Settings();
			$all      = $settings->all();
			$all['enable_mcp_server']   = true;
			$all['enable_agent_writes'] = true;
			$settings->update( $all );
			$names = ( new Registrar( new Settings() ) )->mcp_abilities();
			$this->assertContains( 'agentimus/read-list', $names );
			$this->assertContains( 'agentimus/save-list', $names );
		}

		public function test_only_someone_who_can_edit_the_post_may_use_either() {
			$all = $this->registered( true );
			$GLOBALS['_af_user_can'] = false;
			$this->assertFalse( call_user_func( $all['agentimus/read-list']['permission_callback'], array( 'post_id' => 11 ) ) );
			$this->assertFalse( call_user_func( $all['agentimus/save-list']['permission_callback'], array( 'post_id' => 11, 'headings' => array( 2, 3 ) ) ) );
		}

		/* -- find-content: the step before read-list ---------------------------- */

		public function test_find_content_is_a_read_that_survives_the_write_switch() {
			// An agent asked to save five posts' lists had no way to turn a title
			// into an id (heera.it, 2026-11-30).
			foreach ( array( true, false ) as $writes ) {
				$all = $this->registered( $writes );
				$this->assertArrayHasKey( 'agentimus/find-content', $all );
				$this->assertTrue( $all['agentimus/find-content']['meta']['annotations']['readonly'] );
			}
			$this->assertFalse( Registrar::is_write_tool_name( 'agentimus/find-content' ) );
			$this->assertNull( ConnectionAccess::box_of( 'find-content' ) );
			$this->assertContains( 'agentimus/find-content', ( new Registrar( new Settings() ) )->mcp_abilities() );
		}

		public function test_find_content_answers_a_bare_call() {
			// Every argument is optional; a read runs as a GET that cannot send {}.
			$schema = $this->registered( false )['agentimus/find-content']['input_schema'];
			$this->assertArrayHasKey( 'default', $schema );
			$this->assertSame( array( 'search', 'type', 'page', 'per' ), array_keys( $schema['properties'] ) );
		}

		public function test_every_key_find_content_returns_is_declared() {
			$schema = $this->registered( false )['agentimus/find-content']['output_schema'];
			$out    = array(
				'items' => array( array( 'id' => 1, 'title' => 'T', 'type' => 'post', 'url' => 'https://x.test/t', 'published' => '2026-01-01T00:00:00+00:00', 'modified' => '2026-01-02T00:00:00+00:00' ) ),
				'total' => 1,
				'pages' => 1,
				'page'  => 1,
				'per'   => 20,
			);
			$this->assertSame( array(), $this->undeclared( $out, $schema ) );
			// And the shape the class builds is the shape declared.
			$src = (string) file_get_contents( dirname( __DIR__ ) . '/inc/Abilities/ContentFind.php' );
			foreach ( array( 'id', 'title', 'type', 'url', 'published', 'modified' ) as $key ) {
				$this->assertStringContainsString( "'$key'", $src );
				$this->assertArrayHasKey( $key, $schema['properties']['items']['items']['properties'] );
			}
		}

		/* -- What read-list says -------------------------------------------- */

		public function test_read_list_gives_numbered_headings_and_the_suggestion() {
			$out = $this->run_tool( 'read-list', array( 'post_id' => 11 ) );

			$this->assertSame( 'strong', $out['suggestion']['strength'] );
			$this->assertSame( array( 0, 1, 2, 3, 4 ), array_column( $out['headings'], 'index' ) );
			$this->assertSame( array( 2, 3, 4 ), $out['suggestion']['headings'] );
			$this->assertNull( $out['saved'] );
			// Nothing stands in the way, but nothing is saved, so nothing is live.
			$this->assertSame( '', $out['why_not_live'] );
			$this->assertFalse( $out['live'] );

			$this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 3 ) ) );
			$this->assertTrue( $this->run_tool( 'read-list', array( 'post_id' => 11 ) )['live'] );
		}

		public function test_every_key_read_list_returns_is_declared() {
			ItemList::save( 11, array( 'type' => 'Thing', 'items' => array( array( 'name' => 'Oud Wood', 'anchor' => 'oud', 'link' => '' ), array( 'name' => 'Gone', 'anchor' => '', 'link' => '' ) ) ), array( 'kind' => 'person', 'name' => 'Sam' ) );
			$schema = $this->registered( true )['agentimus/read-list']['output_schema'];
			$out    = $this->run_tool( 'read-list', array( 'post_id' => 11 ) );
			$this->assertSame( array(), $this->undeclared( $out, $schema ) );
		}

		public function test_save_list_declares_how_many_ids_it_added() {
			$schema = $this->registered( true )['agentimus/save-list']['output_schema'];
			$this->assertSame( 'integer', $schema['properties']['ids_added']['type'] );
			$out = $this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 3, 4 ) ) );
			$this->assertSame( 0, $out['ids_added'], 'These headings already have ids: the post was not touched.' );
		}

		public function test_every_key_save_list_returns_is_declared() {
			$schema = $this->registered( true )['agentimus/save-list']['output_schema'];
			$out    = $this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 3, 4 ) ) );
			$this->assertSame( array(), $this->undeclared( $out, $schema ) );
		}

		/* -- What save-list does --------------------------------------------- */

		public function test_save_list_builds_the_items_from_the_real_headings_and_records_an_agent() {
			$this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 3, 4 ), 'type' => 'Thing' ) );
			$saved = ItemList::get( 11 );

			$this->assertSame( array( 'Oud Wood', 'Layton', 'Hawas' ), array_column( $saved['items'], 'name' ) );
			$this->assertSame( array( 'oud', 'layton', 'hawas' ), array_column( $saved['items'], 'anchor' ), 'The ids the headings already have are kept.' );
			$this->assertSame( 'https://example.org/2', $saved['items'][1]['link'] );
			$this->assertSame( 'agent', $saved['by']['kind'] );
		}

		public function test_an_agent_cannot_save_without_naming_any_headings() {
			// Without a heading number there is no item an agent could name.
			$out = $this->run_tool( 'save-list', array( 'post_id' => 11 ) );
			$this->assertInstanceOf( \WP_Error::class, $out );
			$this->assertNull( ItemList::get( 11 ) );
		}

		public function test_a_heading_number_not_on_the_page_is_refused_and_nothing_is_saved() {
			$out = $this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 3, 99 ) ) );

			$this->assertInstanceOf( \WP_Error::class, $out );
			$this->assertSame( 400, $out->get_error_data()['status'] );
			$this->assertStringContainsString( '99', $out->get_error_message() );
			$this->assertNull( ItemList::get( 11 ) );
		}

		public function test_a_type_not_offered_is_refused_not_quietly_changed() {
			$out = $this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 3 ), 'type' => 'Product' ) );

			$this->assertInstanceOf( \WP_Error::class, $out );
			$this->assertNull( ItemList::get( 11 ) );
		}

		public function test_too_few_items_is_refused() {
			$out = $this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 2 ) ) );
			$this->assertInstanceOf( \WP_Error::class, $out );
			$this->assertNull( ItemList::get( 11 ) );
		}

		public function test_remove_forgets_the_list() {
			$this->run_tool( 'save-list', array( 'post_id' => 11, 'headings' => array( 2, 3 ) ) );
			$out = $this->run_tool( 'save-list', array( 'post_id' => 11, 'remove' => true ) );

			$this->assertNull( ItemList::get( 11 ) );
			$this->assertNull( $out['saved'] );
		}
	}
}
