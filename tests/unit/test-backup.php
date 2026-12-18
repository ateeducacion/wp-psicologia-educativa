<?php
/**
 * Tests for the read-only data export.
 *
 * @package Pse
 */

use Pse\Domain\Backup;
use Pse\PostType\Requests;

/**
 * La copia de antes de cada despliegue: solo la administración la pide, y
 * trae lo del aplicativo y nada más.
 */
class Test_Backup extends WP_UnitTestCase {

	/**
	 * The REST server, with the routes registered.
	 */
	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	/**
	 * Leave the REST server as it was.
	 */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	/**
	 * Ask for the copy.
	 *
	 * @return WP_REST_Response
	 */
	private function ask(): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'GET', '/' . Backup::REST_NAMESPACE . '/backup' ) );
	}

	/**
	 * Sin sesión o sin ser administración, no hay copia.
	 */
	public function test_only_administrators_get_the_copy() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->ask()->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'pse_coordinator' ) ) );
		$this->assertSame( 403, $this->ask()->get_status() );
	}

	/**
	 * La copia trae las opciones, las solicitudes (también en la papelera) y
	 * la meta de las cuentas del aplicativo; no las de nadie más.
	 */
	public function test_the_copy_holds_the_application_data_only() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		update_option( 'pse_zone_staff', array( 'Zona 1' => array( 'uno@example.org' ) ), false );
		update_option( 'pse_centres_sync_lock', 'token', false );
		update_option( 'otro_pse_dato', 'ajeno' );
		set_transient( 'pse_temporal', 'x' );
		update_user_meta( $admin, 'pse_centre_code', '90000001' );
		update_user_option( $admin, 'pse_marked', 1 );
		update_user_meta( $admin, 'otro_dato', 'ajeno' );
		$request = self::factory()->post->create( array( 'post_type' => Requests::TYPE ) );
		update_post_meta( $request, 'pse_status', 'pending' );
		$trashed = self::factory()->post->create(
			array(
				'post_type'   => Requests::TYPE,
				'post_status' => 'trash',
			)
		);
		self::factory()->post->create();

		$response = $this->ask();
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( array( 'Zona 1' => array( 'uno@example.org' ) ), $data['options']['pse_zone_staff'] );
		foreach ( array_keys( $data['options'] ) as $name ) {
			$this->assertStringStartsWith( 'pse_', $name );
		}
		$this->assertArrayNotHasKey( 'pse_centres_sync_lock', $data['options'], 'los candados no son datos' );

		$this->assertSame( array( $request, $trashed ), array_column( $data['posts'], 'ID' ) );
		$this->assertSame( array( 'pending' ), $data['posts'][0]['meta']['pse_status'] );

		$keys = array_column( $data['user_meta'], 'meta_key' );
		$this->assertContains( 'pse_centre_code', $keys );
		$this->assertContains( $GLOBALS['wpdb']->get_blog_prefix() . 'pse_marked', $keys );
		$this->assertNotContains( 'otro_dato', $keys );

		$this->assertNotFalse( wp_json_encode( $data ) );
	}
}
