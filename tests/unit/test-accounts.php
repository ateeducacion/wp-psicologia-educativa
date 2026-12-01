<?php
/**
 * Tests for the role that the zones list gives and for centre accounts.
 *
 * @package Pse
 */

use Pse\Access\Access;
use Pse\Centre\CentreCatalogue;
use Pse\Centre\Zones;
use Pse\PublicFront\Views;

/**
 * Quien está en «Zonas» recibe el perfil de psicología al entrar, y lo pierde
 * al salir de la lista si se lo dio la lista. Quien entra con la cuenta de un
 * centro ve por qué no tiene acceso (ADR-0010).
 */
class Test_Accounts extends WP_UnitTestCase {

	/**
	 * Roles, an invented catalogue and one zone.
	 */
	public function set_up() {
		parent::set_up();
		pse_register_roles();
		Access::grant_caps_to_roles();
		update_option(
			CentreCatalogue::OPTION_CATALOGUE,
			array(
				'90000001' => array(
					'code'         => '90000001',
					'name'         => 'IES Ejemplo Norte',
					'island'       => 'Isla 1',
					'municipality' => 'Municipio A',
					'active'       => true,
				),
			)
		);
		Zones::save( array( '90000001' => 'Zona 1' ), array( 'Zona 1' => array( 'uno@example.org' ) ) );
	}

	/**
	 * A subscriber with an email, logged in.
	 *
	 * @param string $email Email.
	 * @param string $login Login.
	 * @return int
	 */
	private function login_as( string $email, string $login = '' ): int {
		$args = array(
			'role'       => 'subscriber',
			'user_email' => $email,
		);
		if ( '' !== $login ) {
			$args['user_login'] = $login;
		}
		$id = self::factory()->user->create( $args );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * Roles of a user on this site, fresh from the database.
	 *
	 * @param int $id User.
	 * @return string[]
	 */
	private function roles( int $id ): array {
		clean_user_cache( $id );
		return ( new WP_User( $id ) )->roles;
	}

	/**
	 * En la lista: recibe el perfil y queda marcado como dado por la lista.
	 */
	public function test_someone_in_the_zones_list_gets_the_role() {
		$id = $this->login_as( 'uno@example.org' );
		Access::sync_zone_role();
		$this->assertContains( 'pse_psychologist', $this->roles( $id ) );
		$this->assertContains( 'subscriber', $this->roles( $id ), 'se añade, no sustituye' );
		$this->assertNotEmpty( get_user_option( Access::OPTION_ROLE_FROM_ZONES, $id ) );
	}

	/**
	 * Fuera de la lista no se da nada.
	 */
	public function test_someone_outside_the_list_gets_nothing() {
		$id = $this->login_as( 'otra@example.org' );
		Access::sync_zone_role();
		$this->assertNotContains( 'pse_psychologist', $this->roles( $id ) );
	}

	/**
	 * Al salir de la lista pierde el perfil que le dio la lista.
	 */
	public function test_leaving_the_list_removes_the_role_it_gave() {
		$id = $this->login_as( 'uno@example.org' );
		Access::sync_zone_role();
		Zones::save( array( '90000001' => 'Zona 1' ), array( 'Zona 1' => array( 'dos@example.org' ) ) );
		Access::sync_zone_role();
		$this->assertNotContains( 'pse_psychologist', $this->roles( $id ) );
		$this->assertEmpty( get_user_option( Access::OPTION_ROLE_FROM_ZONES, $id ) );
	}

	/**
	 * El perfil dado a mano en Usuarios no lo quita la lista.
	 */
	public function test_a_role_given_by_hand_stays() {
		$id = $this->login_as( 'otra@example.org' );
		( new WP_User( $id ) )->add_role( 'pse_psychologist' );
		Access::sync_zone_role();
		$this->assertContains( 'pse_psychologist', $this->roles( $id ) );
		$this->assertEmpty( get_user_option( Access::OPTION_ROLE_FROM_ZONES, $id ), 'ya lo tenía: la lista no lo marca' );
	}

	/**
	 * Sin sesión no se hace nada.
	 */
	public function test_without_a_session_nothing_happens() {
		wp_set_current_user( 0 );
		Access::sync_zone_role();
		$this->assertTrue( true );
	}

	/**
	 * La cuenta de un centro se reconoce por el usuario o por el correo.
	 */
	public function test_a_centre_account_is_recognised() {
		$this->login_as( 'cuenta@example.org', '90000001' );
		$this->assertSame( '90000001', Access::centre_account_code() );

		$this->login_as( '90000001@example.org', 'otrologin' );
		$this->assertSame( '90000001', Access::centre_account_code() );

		$this->login_as( 'persona@example.org', 'persona' );
		$this->assertSame( '', Access::centre_account_code() );

		$this->login_as( 'numeros@example.org', '90000099' );
		$this->assertSame( '', Access::centre_account_code(), 'ocho cifras que no son un centro del catálogo' );
	}

	/**
	 * La cuenta del centro sin perfil ve por qué y qué hacer.
	 */
	public function test_a_centre_account_sees_why_it_has_no_access() {
		$this->login_as( 'cuenta@example.org', '90000001' );
		$screen = Views::screen( '' );
		$this->assertSame( 'Sin acceso', $screen['title'] );
		$this->assertStringContainsString( 'cuenta del centro educativo', $screen['body'] );
		$this->assertStringContainsString( 'IES Ejemplo Norte', $screen['body'] );

		$this->login_as( 'persona@example.org', 'persona' );
		$this->assertStringNotContainsString( 'cuenta del centro educativo', Views::screen( '' )['body'] );
	}
}
