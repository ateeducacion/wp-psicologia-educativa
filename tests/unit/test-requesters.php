<?php
/**
 * Tests for the list of people authorised to request.
 *
 * @package Pse
 */

use Pse\Access\Access;
use Pse\Access\Requesters;
use Pse\Centre\CentreCatalogue;
use Pse\Centre\Zones;
use Pse\PostType\Requests;
use Pse\PublicFront\Screen;

/**
 * Quien figura en «Personas autorizadas a solicitar» solicita por el centro
 * que dice la lista, sin que nadie le dé el perfil en Usuarios, y deja de
 * poder hacerlo cuando se borra su línea (ADR-0012).
 */
class Test_Requesters extends WP_UnitTestCase {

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
				'90000002' => array(
					'code'         => '90000002',
					'name'         => 'CEIP Ejemplo Sur',
					'island'       => 'Isla 1',
					'municipality' => 'Municipio B',
					'active'       => true,
				),
			)
		);
		Zones::save( array( '90000001' => 'Zona 1' ), array( 'Zona 1' => array( 'uno@example.org' ) ) );
		delete_option( Requests::OPTION_SEQUENCE );
		delete_option( Requesters::OPTION );
		delete_option( Requesters::OPTION_TEXT );
	}

	/**
	 * A subscriber, logged in.
	 *
	 * @param string $login Login.
	 * @param string $email Email.
	 * @return int
	 */
	private function login_as( string $login, string $email ): int {
		$id = self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_login' => $login,
				'user_email' => $email,
			)
		);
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
	 * Una línea es «persona; código», con comentario o sin él; las que no valen no cuentan.
	 */
	public function test_the_list_reads_person_and_code() {
		$text = implode(
			"\n",
			array(
				'# Delegaciones',
				'12345678Z; 90000001 # Orientación',
				'Ana.Perez@Example.org,90000002',
				"pruiz\t90000001",
				'lgarcia 90000002',
				'12345678Z; 90000002 # repetida: vale la primera',
				'sin código',
				'mal; 123',
				'con espacio en medio; 90000001; otro',
				'',
			)
		);
		$this->assertSame(
			array(
				'12345678z'             => '90000001',
				'ana.perez@example.org' => '90000002',
				'pruiz'                 => '90000001',
				'lgarcia'               => '90000002',
			),
			Requesters::parse( $text )
		);
	}

	/**
	 * El texto se guarda tal como se pegó, con sus comentarios.
	 */
	public function test_the_list_keeps_its_comments() {
		Requesters::save( "# IES Ejemplo Norte\nperson1; 90000001 # Orientación" );
		$this->assertSame( "# IES Ejemplo Norte\nperson1; 90000001 # Orientación", Requesters::text() );
		$this->assertSame( array( 'person1' => '90000001' ), Requesters::all() );
	}

	/**
	 * En la lista, por su usuario o por su correo: solicita por el centro de la lista.
	 */
	public function test_someone_in_the_list_requests_for_its_centre() {
		$id = $this->login_as( '12345678Z', 'orienta@example.org' );
		$this->assertFalse( user_can( $id, Access::CAP_REQUEST ) );
		$this->assertSame( '', Access::centre_code( $id ) );

		Requesters::save( '12345678z; 90000001' );
		$this->assertTrue( user_can( $id, Access::CAP_REQUEST ), 'el usuario se compara sin distinguir mayúsculas' );
		$this->assertSame( '90000001', Access::centre_code( $id ) );
		$this->assertArrayHasKey( 'new', Screen::tabs() );

		Requesters::save( 'ORIENTA@example.org; 90000002' );
		$this->assertSame( '90000002', Access::centre_code( $id ), 'también por el correo' );

		Requesters::save( '' );
		$this->assertFalse( user_can( $id, Access::CAP_REQUEST ), 'al borrar la línea deja de solicitar' );
		$this->assertArrayNotHasKey( 'new', Screen::tabs() );
	}

	/**
	 * La lista manda sobre el centro de la cuenta: la delegación dice por qué centro se solicita.
	 */
	public function test_the_list_wins_over_the_centre_of_the_account() {
		$id = $this->login_as( 'director', 'director@example.org' );
		( new WP_User( $id ) )->add_role( 'pse_school_head' );
		update_user_meta( $id, 'pse_centre_code', '90000002' );
		$this->assertSame( '90000002', Access::centre_code( $id ) );

		Requesters::save( 'director; 90000001' );
		$this->assertSame( '90000001', Access::centre_code( $id ) );
	}

	/**
	 * Quien está en la lista registra una solicitud de su centro, y va a la zona de ese centro.
	 */
	public function test_someone_in_the_list_creates_a_request() {
		$id = $this->login_as( 'person1', 'person1@example.org' );
		$this->assertSame( 'pse_denied', Requests::create( $id, 'bullying', 'group', 'authorized' )->get_error_code() );

		Requesters::save( 'person1; 90000001' );
		$post = Requests::create( $id, 'bullying', 'group', 'authorized' );
		$this->assertIsInt( $post );
		$this->assertSame( '90000001', get_post_meta( $post, Requests::CENTRE_CODE, true ) );
		$this->assertSame( 'Zona 1', get_post_meta( $post, Requests::ZONE, true ) );
		$this->assertTrue( Access::can_view( get_post( $post ), $id ) );
	}

	/**
	 * La lista da el perfil al entrar y lo quita cuando se borra la línea; el dado a mano se queda.
	 */
	public function test_the_list_gives_and_takes_back_the_role() {
		$id = $this->login_as( 'person1', 'person1@example.org' );
		Requesters::save( 'person1; 90000001' );
		Access::sync_requester_role();
		$this->assertContains( 'pse_school_head', $this->roles( $id ) );
		$this->assertNotEmpty( get_user_option( Access::OPTION_ROLE_FROM_REQUESTERS, $id ) );

		Requesters::save( '' );
		wp_set_current_user( $id );
		Access::sync_requester_role();
		$this->assertNotContains( 'pse_school_head', $this->roles( $id ) );
		$this->assertEmpty( get_user_option( Access::OPTION_ROLE_FROM_REQUESTERS, $id ) );

		$other = $this->login_as( 'person2', 'person2@example.org' );
		( new WP_User( $other ) )->add_role( 'pse_school_head' );
		Access::sync_requester_role();
		$this->assertContains( 'pse_school_head', $this->roles( $other ), 'el perfil dado a mano no lo quita la lista' );
	}

	/**
	 * Quien despliega puede decir de qué otra forma nombra una línea a una cuenta.
	 */
	public function test_the_deployment_adds_other_keys() {
		$id = $this->login_as( '12345678Z', 'ppersona@corp.example.org' );
		Requesters::save( 'ppersona; 90000001' );
		$this->assertSame( '', Access::centre_code( $id ) );

		$local = static function ( array $keys, WP_User $user ): array {
			$keys[] = strtok( (string) $user->user_email, '@' );
			return $keys;
		};
		add_filter( 'pse_requester_keys', $local, 10, 2 );
		$this->assertSame( '90000001', Access::centre_code( $id ) );
		remove_filter( 'pse_requester_keys', $local, 10 );
	}

	/**
	 * La pantalla dice quién de la lista no tiene todavía cuenta.
	 */
	public function test_people_without_an_account_are_reported() {
		$this->login_as( '12345678Z', 'con-cuenta@example.org' );
		Requesters::save( "12345678Z; 90000001\ncon-cuenta@example.org; 90000001\n87654321X; 90000002\nnadie@example.org; 90000002" );
		$this->assertSame( array( '87654321x', 'nadie@example.org' ), Requesters::without_account() );
	}

	/**
	 * En un multisitio, quien entra por primera vez puede no ser aún miembro del sitio: la lista le basta.
	 */
	public function test_someone_who_is_not_yet_a_member_of_the_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Solo en multisitio (WP_TESTS_MULTISITE=1).' );
		}
		$id = $this->login_as( 'person1', 'person1@example.org' );
		remove_user_from_blog( $id, get_current_blog_id() );
		clean_user_cache( $id );
		wp_set_current_user( $id );
		$this->assertFalse( is_user_member_of_blog( $id ) );

		Requesters::save( 'person1; 90000001' );
		$this->assertTrue( user_can( $id, Access::CAP_REQUEST ) );
		Access::sync_requester_role();
		$this->assertTrue( is_user_member_of_blog( $id ), 'el perfil lo hace miembro del sitio' );
		$this->assertContains( 'pse_school_head', $this->roles( $id ) );
	}
}
