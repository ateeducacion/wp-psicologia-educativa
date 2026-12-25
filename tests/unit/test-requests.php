<?php
/**
 * Tests for the request, its zones, its permissions and its notice.
 *
 * @package Pse
 */

use Pse\Access\Access;
use Pse\Centre\CentreCatalogue;
use Pse\Centre\Zones;
use Pse\Domain\Stats;
use Pse\Domain\Vocabulary;
use Pse\Notifications\Mailer;
use Pse\PostType\Requests;
use Pse\PublicFront\Screen;

/**
 * La solicitud: qué guarda, quién la crea, quién la ve y a quién se avisa.
 */
class Test_Requests extends WP_UnitTestCase {

	/**
	 * Roles, an invented catalogue and two zones.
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
				'90000006' => array(
					'code'         => '90000006',
					'name'         => 'IES Ejemplo Costa',
					'island'       => 'Isla 2',
					'municipality' => 'Municipio D',
					'active'       => true,
				),
			)
		);
		Zones::save(
			array(
				'90000001' => 'Zona 1',
				'90000006' => 'Zona 3',
			),
			array(
				'Zona 1' => array( 'uno@example.org' ),
				'Zona 3' => array( 'tres@example.org' ),
			)
		);
		delete_option( Requests::OPTION_SEQUENCE );
		// El sitio de los tests no tiene un dominio con el que escribir un remitente válido.
		add_filter( 'wp_mail_from', array( $this, 'mail_from' ) );
		reset_phpmailer_instance();
	}

	/**
	 * A valid sender for the test site.
	 *
	 * @return string
	 */
	public function mail_from(): string {
		return 'aviso@example.org';
	}

	/**
	 * A user with a role, an email and maybe a centre.
	 *
	 * @param string $role   Role.
	 * @param string $centre Centre code.
	 * @param string $email  Email.
	 * @return int
	 */
	private function user( string $role, string $centre = '', string $email = '' ): int {
		$args = array( 'role' => $role );
		if ( '' !== $email ) {
			$args['user_email'] = $email;
		}
		$id = self::factory()->user->create( $args );
		if ( '' !== $centre ) {
			update_user_meta( $id, 'pse_centre_code', $centre );
		}
		return $id;
	}

	/**
	 * Los asuntos son una lista cerrada que el despliegue puede cambiar; una
	 * lista vacía o rota no deja al centro sin poder elegir.
	 */
	public function test_subjects_are_a_closed_list_the_deployment_can_replace() {
		$this->assertArrayHasKey( 'bullying', Vocabulary::subjects() );
		$this->assertSame( 'Acoso o ciberacoso escolar', Vocabulary::subject_label( 'bullying' ) );
		$this->assertSame( 'ya-no-esta', Vocabulary::subject_label( 'ya-no-esta' ) );

		$filter = static fn() => array(
			'Uno Dos' => ' Asunto uno ',
			'vacio'   => '  ',
		);
		add_filter( 'pse_subjects', $filter );
		$this->assertSame( array( 'unodos' => 'Asunto uno' ), Vocabulary::subjects() );
		remove_filter( 'pse_subjects', $filter );

		add_filter( 'pse_subjects', '__return_empty_array' );
		$this->assertArrayHasKey( 'other', Vocabulary::subjects() );
		remove_filter( 'pse_subjects', '__return_empty_array' );
	}

	/**
	 * Cuatro estados, con su rótulo y su plural; uno desconocido se lee como pendiente.
	 */
	public function test_states() {
		$this->assertSame( array( 'pending', 'in_progress', 'attended', 'withdrawn' ), array_keys( Vocabulary::states() ) );
		$this->assertSame( 'Bajas', Vocabulary::state_plural( 'withdrawn' ) );
		$this->assertSame( 'En atención', Vocabulary::state_label( 'in_progress' ) );
		$this->assertSame( 'Pendiente', Vocabulary::state_label( 'otro' ) );
		$this->assertSame( 'Atendidas', Vocabulary::state_plural( 'attended' ) );
		$this->assertSame( '', Vocabulary::state_plural( 'otro' ) );
	}

	/**
	 * Las listas pegadas: se quedan las líneas válidas, con «;», coma o tabulador.
	 */
	public function test_zone_lists_are_parsed_and_bad_lines_dropped() {
		$centres = Zones::parse_centres( "90000001; Zona 1\n90000002,Zona 1\n90000003\tZona 2\n123; Zona 9\nsin separador\n90000004;\n" );
		$this->assertSame(
			array(
				'90000001' => 'Zona 1',
				'90000002' => 'Zona 1',
				'90000003' => 'Zona 2',
			),
			$centres
		);

		$staff = Zones::parse_staff( "Zona 1; Uno@Example.org\nZona 1; uno@example.org\nZona 1; dos@example.org\nZona 2; no-es-un-correo\n" );
		$this->assertSame( array( 'Zona 1' => array( 'uno@example.org', 'dos@example.org' ) ), $staff );
	}

	/**
	 * Las zonas guardadas responden por centro, por correo y como texto.
	 */
	public function test_zones_answer_by_centre_and_by_email() {
		$this->assertSame( 'Zona 1', Zones::of_centre( '90000001' ) );
		$this->assertSame( '', Zones::of_centre( '90000099' ) );
		$this->assertSame( array( 'Zona 1', 'Zona 3' ), Zones::all() );
		$this->assertSame( array( 'tres@example.org' ), Zones::emails( 'Zona 3' ) );
		$this->assertSame( array(), Zones::emails( 'Zona 9' ) );
		$this->assertSame( array( 'Zona 1' ), Zones::of_email( ' UNO@example.org ' ) );
		$this->assertSame( array(), Zones::of_email( '' ) );
		$this->assertSame( "90000001; Zona 1\n90000006; Zona 3", Zones::centres_text() );
		$this->assertSame( "Zona 1; uno@example.org\nZona 3; tres@example.org", Zones::staff_text() );

		update_option( Zones::OPTION_CENTRES, 'roto' );
		update_option( Zones::OPTION_STAFF, 'roto' );
		$this->assertSame( array(), Zones::all() );
	}

	/**
	 * Sin lista pegada, la zona es el equipo de zona que dice el catálogo; la
	 * lista manda sobre él, y una zona se puede escribir por el código de su equipo.
	 */
	public function test_the_zone_comes_from_the_catalogue_unless_the_list_says_otherwise() {
		$catalogue             = CentreCatalogue::all();
		$catalogue['90000001'] = array( 'eoep' => '90000101' ) + $catalogue['90000001'];
		$catalogue['90000006'] = array( 'eoep' => '90000199' ) + $catalogue['90000006'];
		$catalogue['90000101'] = array(
			'code'   => '90000101',
			'name'   => 'Equipo de zona Norte',
			'active' => true,
		);
		update_option( CentreCatalogue::OPTION_CATALOGUE, $catalogue );

		$this->assertSame( 'Zona 1', Zones::of_centre( '90000001' ), 'la lista pegada manda' );

		Zones::save( array(), Zones::parse_staff( "90000101; norte@example.org\nOtra zona; otra@example.org" ) );
		$this->assertSame( 'Equipo de zona Norte', Zones::of_centre( '90000001' ) );
		$this->assertSame( '90000199', Zones::of_centre( '90000006' ), 'un equipo que no está en el catálogo se queda con su código' );
		$this->assertSame( '', Zones::of_centre( '90000101' ) );
		$this->assertSame( array( 'norte@example.org' ), Zones::emails( 'Equipo de zona Norte' ), 'el código del equipo se guarda como su nombre' );
		$this->assertSame( array( '90000002' => 'Equipo de zona Norte' ), Zones::parse_centres( '90000002; 90000101' ) );
		$this->assertEqualsCanonicalizing( array( 'Equipo de zona Norte', '90000199' ), Zones::from_catalogue() );
		$this->assertSame( array( '90000199', 'Equipo de zona Norte', 'Otra zona' ), Zones::all() );

		$id = Requests::create( $this->user( 'pse_school_head', '90000001' ), 'other', 'individual', 'authorized' );
		$this->assertSame( 'Equipo de zona Norte', Requests::row( get_post( $id ) )['zone'] );
	}

	/**
	 * Cada rol recibe sus capacidades, y el despliegue puede dárselas a otro.
	 */
	public function test_roles_get_their_capabilities() {
		$this->assertTrue( get_role( 'pse_school_head' )->has_cap( Access::CAP_REQUEST ) );
		$this->assertFalse( get_role( 'pse_school_head' )->has_cap( Access::CAP_OVERSEE ) );
		$this->assertTrue( get_role( 'pse_psychologist' )->has_cap( Access::CAP_ATTEND ) );
		$this->assertTrue( get_role( 'pse_coordinator' )->has_cap( Access::CAP_ZONES ) );
		$this->assertFalse( get_role( 'pse_coordinator' )->has_cap( Access::CAP_APP ) );

		$filter = static function ( $map ) {
			$map['editor']    = array( Access::CAP_REQUEST, 'manage_options' );
			$map['no-existe'] = array( Access::CAP_REQUEST );
			return $map;
		};
		add_filter( 'pse_role_caps', $filter );
		Access::grant_caps_to_roles();
		remove_filter( 'pse_role_caps', $filter );

		$this->assertTrue( get_role( 'editor' )->has_cap( Access::CAP_REQUEST ) );
		$this->assertFalse( get_role( 'editor' )->has_cap( 'manage_options' ), 'solo reparte las capacidades del aplicativo' );
		get_role( 'editor' )->remove_cap( Access::CAP_REQUEST );
	}

	/**
	 * El centro sale de la cuenta, de la meta que diga el despliegue, y tiene
	 * que ser un código de ocho cifras.
	 */
	public function test_the_centre_comes_from_the_account() {
		$head = $this->user( 'pse_school_head', '90000001' );
		$this->assertSame( '90000001', Access::centre_code( $head ) );
		$this->assertSame( '', Access::centre_code( $this->user( 'pse_school_head', 'abc' ) ) );

		update_user_meta( $head, 'codigo', '90000006' );
		$filter = static fn() => 'codigo';
		add_filter( 'pse_centre_code_meta_key', $filter );
		$this->assertSame( '90000006', Access::centre_code( $head ) );
		remove_filter( 'pse_centre_code_meta_key', $filter );

		wp_set_current_user( $head );
		$this->assertSame( '90000001', Access::centre_code() );
	}

	/**
	 * Crear una solicitud copia el centro, el municipio y la zona, la numera y
	 * la deja pendiente.
	 */
	public function test_a_request_is_created_with_the_data_of_its_centre() {
		$head = $this->user( 'pse_school_head', '90000001' );
		$id   = Requests::create( $head, 'bullying', 'individual', 'authorized' );

		$this->assertIsInt( $id );
		$row = Requests::row( get_post( $id ) );
		$this->assertSame( gmdate( 'Y' ) . '-0001', $row['number'] );
		$this->assertSame( '90000001', $row['centre_code'] );
		$this->assertSame( 'IES Ejemplo Norte', $row['centre_name'] );
		$this->assertSame( 'Municipio A', $row['municipality'] );
		$this->assertSame( 'Isla 1', $row['island'] );
		$this->assertSame( 'Zona 1', $row['zone'] );
		$this->assertSame( 'bullying', $row['subject'] );
		$this->assertSame( 'individual', $row['scope'] );
		$this->assertSame( 'authorized', $row['authorization'] );
		$this->assertSame( 'pending', $row['status'] );
		$this->assertSame( $row['number'], get_the_title( $id ) );

		$this->assertSame( gmdate( 'Y' ) . '-0002', Requests::row( get_post( Requests::create( $head, 'other', 'individual', 'authorized' ) ) )['number'] );
	}

	/**
	 * Sin permiso, sin centro, o con un asunto, un tipo o una autorización que no son de su lista, no se crea.
	 */
	public function test_a_request_needs_permission_centre_and_subject() {
		$this->assertSame( 'pse_denied', Requests::create( $this->user( 'pse_psychologist' ), 'bullying', 'individual', 'authorized' )->get_error_code() );
		$this->assertSame( 'pse_no_centre', Requests::create( $this->user( 'pse_school_head' ), 'bullying', 'individual', 'authorized' )->get_error_code() );
		$this->assertSame( 'pse_subject', Requests::create( $this->user( 'pse_school_head', '90000001' ), 'inventado', 'individual', 'authorized' )->get_error_code() );
		$this->assertSame( 'pse_scope', Requests::create( $this->user( 'pse_school_head', '90000001' ), 'bullying', '', 'authorized' )->get_error_code() );
		$this->assertSame( 'pse_authorization', Requests::create( $this->user( 'pse_school_head', '90000001' ), 'bullying', 'group', 'no' )->get_error_code() );
		$this->assertSame( 0, Requests::query()->found_posts );
	}

	/**
	 * Cada uno ve lo suyo: el centro, las de su centro; psicología, las de su
	 * zona; la coordinación, todas. Y solo quien atiende cambia el estado.
	 */
	public function test_who_sees_and_who_changes_a_request() {
		$head   = $this->user( 'pse_school_head', '90000001' );
		$other  = $this->user( 'pse_school_head', '90000006' );
		$psy    = $this->user( 'pse_psychologist', '', 'uno@example.org' );
		$psy3   = $this->user( 'pse_psychologist', '', 'tres@example.org' );
		$coord  = $this->user( 'pse_coordinator' );
		$admin  = $this->user( 'administrator' );
		$nobody = $this->user( 'subscriber' );
		$post   = get_post( Requests::create( $head, 'distress', 'individual', 'authorized' ) );

		$this->assertTrue( Access::can_view( $post, $head ) );
		$this->assertFalse( Access::can_view( $post, $other ) );
		$this->assertTrue( Access::can_view( $post, $psy ) );
		$this->assertFalse( Access::can_view( $post, $psy3 ) );
		$this->assertTrue( Access::can_view( $post, $coord ) );
		$this->assertFalse( Access::can_view( $post, $nobody ) );
		$this->assertFalse( Access::can_view( get_post( self::factory()->post->create() ), $coord ), 'solo solicitudes' );

		$this->assertTrue( Access::can_set_status( $post, $psy ) );
		$this->assertTrue( Access::can_set_status( $post, $admin ) );
		$this->assertFalse( Access::can_set_status( $post, $psy3 ) );
		$this->assertFalse( Access::can_set_status( $post, $coord ), 'la coordinación sigue, no atiende' );
		$this->assertFalse( Access::can_set_status( $post, $head ) );
		wp_set_current_user( 0 );
		$this->assertFalse( Access::can_view( $post ) );
		$this->assertFalse( Access::can_set_status( $post ) );

		$this->assertFalse( Requests::set_status( $post->ID, 'attended', $coord ) );
		$this->assertFalse( Requests::set_status( $post->ID, 'inventado', $psy ) );
		$this->assertFalse( Requests::set_status( 0, 'attended', $psy ) );
		$this->assertTrue( Requests::set_status( $post->ID, 'attended', $psy ) );
		$this->assertSame( 'attended', Requests::row( get_post( $post->ID ) )['status'] );
	}

	/**
	 * El asunto lo corrige quien ve todas y además tiene el perfil para
	 * corregirlo —ni el centro, ni quien atiende, ni la coordinación a secas—,
	 * y queda escrito quién, cuándo y qué ponía.
	 */
	public function test_only_the_subject_editors_correct_the_subject_and_it_is_logged() {
		$head  = $this->user( 'pse_school_head', '90000001' );
		$psy   = $this->user( 'pse_psychologist', '', 'uno@example.org' );
		$coord = $this->user( 'pse_coordinator' );
		$id    = Requests::create( $head, 'distress', 'individual', 'authorized' );
		$this->assertFalse( Requests::set_subject( $id, 'bullying', $coord ), 'coordinar no basta' );
		get_userdata( $coord )->add_role( 'pse_subject_editor' );

		foreach ( array( $head, $psy, $this->user( 'subscriber' ), $this->user( 'pse_subject_editor' ) ) as $user_id ) {
			$this->assertFalse( Requests::set_subject( $id, 'bullying', $user_id ) );
		}
		wp_set_current_user( 0 );
		$this->assertFalse( Requests::set_subject( $id, 'bullying' ) );
		$this->assertFalse( Requests::set_subject( $id, 'inventado', $coord ) );
		$this->assertFalse( Requests::set_subject( 0, 'bullying', $coord ) );
		$this->assertFalse( Requests::set_subject( self::factory()->post->create(), 'bullying', $coord ), 'solo solicitudes' );
		$this->assertSame( 'distress', Requests::row( get_post( $id ) )['subject'] );
		$this->assertSame( array(), Requests::subject_log( $id ) );

		$this->assertTrue( Requests::set_subject( $id, 'distress', $coord ) );
		$this->assertSame( array(), Requests::subject_log( $id ), 'guardar el mismo asunto no es corregirlo' );

		$before = Requests::row( get_post( $id ) );
		$this->assertTrue( Requests::set_subject( $id, 'bullying', $coord ) );
		$this->assertSame( array( 'subject' => 'bullying' ) + $before, array( 'subject' => 'bullying' ) + Requests::row( get_post( $id ) ), 'solo cambia el asunto' );
		$this->assertSame( 'bullying', Requests::row( get_post( $id ) )['subject'] );
		$this->assertTrue( Requests::set_subject( $id, 'other', $this->user( 'administrator' ) ) );

		$log = Requests::subject_log( $id );
		$this->assertCount( 2, $log );
		$this->assertSame( array( 'distress', 'bullying', $coord ), array( $log[0]['from'], $log[0]['to'], $log[0]['user_id'] ) );
		$this->assertEqualsWithDelta( time(), $log[0]['time'], 60 );
		$this->assertSame( 'bullying', $log[1]['from'] );
	}

	/**
	 * Quien sustituye a alguien de baja atiende en cuanto la coordinación pone
	 * su correo en «Zonas», sin que nadie tenga que darle el perfil; y deja de
	 * atender cuando lo quita.
	 */
	public function test_the_zones_list_lets_a_substitute_attend_without_the_role() {
		$head = $this->user( 'pse_school_head', '90000001' );
		$sub  = $this->user( 'subscriber', '', 'sustituta@example.org' );
		$post = get_post( Requests::create( $head, 'distress', 'individual', 'authorized' ) );

		$this->assertFalse( user_can( $sub, Access::CAP_ATTEND ) );
		$this->assertFalse( Access::can_view( $post, $sub ) );

		Zones::save( Zones::centres(), array( 'Zona 1' => array( 'sustituta@example.org' ) ) );
		$this->assertTrue( user_can( $sub, Access::CAP_ATTEND ) );
		$this->assertTrue( Access::can_view( $post, $sub ) );
		$this->assertTrue( Access::can_set_status( $post, $sub ) );
		$this->assertFalse( user_can( $sub, Access::CAP_OVERSEE ), 'solo atender' );
		$this->assertSame( 'Psicología educativa', Screen::role_label( get_userdata( $sub ) ) );

		Zones::save( Zones::centres(), array( 'Zona 1' => array( 'uno@example.org' ) ) );
		$this->assertFalse( user_can( $sub, Access::CAP_ATTEND ) );
		$this->assertFalse( Access::can_view( $post, $sub ) );
	}

	/**
	 * La consulta: el alcance —centro o zonas— y los filtros del listado.
	 */
	public function test_requests_are_queried_by_scope_and_filters() {
		$north = $this->user( 'pse_school_head', '90000001' );
		$coast = $this->user( 'pse_school_head', '90000006' );
		$a     = Requests::create( $north, 'bullying', 'individual', 'authorized' );
		$b     = Requests::create( $north, 'distress', 'individual', 'authorized' );
		$c     = Requests::create( $coast, 'bullying', 'individual', 'authorized' );
		update_post_meta( $b, Requests::STATUS, 'attended' );

		$ids = static fn( array $args ) => wp_list_pluck( Requests::query( $args )->posts, 'ID' );
		$this->assertEqualsCanonicalizing( array( $a, $b, $c ), $ids( array() ) );
		$this->assertEqualsCanonicalizing( array( $a, $b ), $ids( array( 'centre' => '90000001' ) ) );
		$this->assertSame( array(), $ids( array( 'centre' => '' ) ), 'sin centro no se ve nada' );
		$this->assertSame( array( $c ), $ids( array( 'zones' => array( 'Zona 3' ) ) ) );
		$this->assertSame( array(), $ids( array( 'zones' => array() ) ), 'sin zonas no se ve nada' );
		$this->assertSame( array( $b ), $ids( array( 'status' => 'attended' ) ) );
		$this->assertEqualsCanonicalizing( array( $a, $c ), $ids( array( 'subject' => 'bullying' ) ) );
		$this->assertSame( array( $c ), $ids( array( 'municipality' => 'Municipio D' ) ) );
		$this->assertSame( array( $c ), $ids( array( 'zone' => 'Zona 3' ) ) );
		$this->assertSame( array( $c ), $ids( array( 'search' => 'Costa' ) ) );
		$this->assertSame( array( $c ), $ids( array( 'search' => '90000006' ) ) );
		$this->assertSame( array( $b ), $ids( array( 'search' => '-0002' ) ) );
		$this->assertCount( 3, Requests::rows() );
	}

	/**
	 * La estadística cuenta por cada dimensión, y lo que no tiene valor va a «—».
	 */
	public function test_stats_count_by_each_dimension() {
		$north = $this->user( 'pse_school_head', '90000001' );
		Requests::create( $north, 'bullying', 'individual', 'authorized' );
		Requests::create( $north, 'bullying', 'individual', 'authorized' );
		$c = Requests::create( $this->user( 'pse_school_head', '90000006' ), 'distress', 'group', 'authorized' );
		update_post_meta( $c, Requests::STATUS, 'attended' );
		update_post_meta( $c, Requests::ZONE, '' );

		$stats = Stats::of( Requests::rows() );
		$this->assertSame( 3, $stats['total'] );
		$this->assertSame(
			array(
				'pending'     => 2,
				'in_progress' => 0,
				'attended'    => 1,
				'withdrawn'   => 0,
			),
			$stats['status']
		);
		$this->assertSame(
			array(
				'individual' => 2,
				'group'      => 1,
			),
			$stats['scope']
		);
		$this->assertSame(
			array(
				'bullying' => 2,
				'distress' => 1,
			),
			$stats['subject']
		);
		$this->assertSame(
			array(
				'Zona 1' => 2,
				'—'      => 1,
			),
			$stats['zone']
		);
		$this->assertSame( array( gmdate( 'Y-m' ) => 3 ), $stats['month'] );
		$this->assertSame( 0, Stats::of( array() )['total'] );
	}

	/**
	 * El aviso va a quien atiende la zona y no dice el asunto.
	 */
	public function test_the_notice_goes_to_the_zone_without_the_subject() {
		$id   = Requests::create( $this->user( 'pse_school_head', '90000001' ), 'suicidal_behaviour', 'individual', 'authorized' );
		$sent = tests_retrieve_phpmailer_instance()->get_sent();

		$this->assertNotFalse( $sent, 'crear la solicitud envía el aviso' );
		$this->assertSame( 'uno@example.org', $sent->to[0][0] );
		$this->assertStringContainsString( gmdate( 'Y' ) . '-0001', $sent->subject );
		$this->assertStringContainsString( 'IES Ejemplo Norte (90000001)', $sent->body );
		$this->assertStringNotContainsString( 'suicida', $sent->body );
		$this->assertStringNotContainsString( 'suicida', $sent->subject );

		$this->assertTrue( Mailer::notify( $id ) );
		$this->assertNull( Mailer::message( 0 ) );
		$this->assertNull( Mailer::message( self::factory()->post->create() ) );
	}

	/**
	 * Si el centro tiene profesional asignado, el aviso le llega solo a él, no a toda la zona (ADR-0011).
	 */
	public function test_the_notice_goes_only_to_whoever_attends_the_centre() {
		Zones::save(
			Zones::centres(),
			array( 'Zona 1' => array( 'uno@example.org', 'otro@example.org' ) ),
			Zones::parse_centre_staff( "90000001; Uno@Example.org # IES Ejemplo Norte\n90000002; no-es-un-correo\n" )
		);
		reset_phpmailer_instance();

		$id   = Requests::create( $this->user( 'pse_school_head', '90000001' ), 'other', 'individual', 'authorized' );
		$sent = tests_retrieve_phpmailer_instance()->get_sent();

		$this->assertNotFalse( $sent );
		$this->assertSame( array( 'uno@example.org' ), array_column( $sent->to, 0 ), 'no llega a la otra profesional de la zona' );
		$this->assertSame( array( 'uno@example.org' ), Mailer::message( $id )['to'] );
		$this->assertSame( array( 'uno@example.org', 'otro@example.org' ), Zones::recipients( '90000099', 'Zona 1' ), 'sin profesional asignado, a toda la zona' );
	}

	/**
	 * Un centro asignado fuera de la zona deja ver y atender ese centro, no la zona entera de ese centro.
	 */
	public function test_a_centre_outside_the_zone_shows_that_centre_and_not_its_zone() {
		Zones::save(
			array(
				'90000001' => 'Zona 1',
				'90000006' => 'Zona 3',
				'90000007' => 'Zona 3',
			),
			array(
				'Zona 1' => array( 'uno@example.org' ),
				'Zona 3' => array( 'tres@example.org' ),
			),
			array( '90000006' => array( 'uno@example.org' ) )
		);
		$own     = get_post( Requests::create( $this->user( 'pse_school_head', '90000001' ), 'distress', 'individual', 'authorized' ) );
		$centre  = get_post( Requests::create( $this->user( 'pse_school_head', '90000006' ), 'distress', 'individual', 'authorized' ) );
		$foreign = get_post( Requests::create( $this->user( 'pse_school_head', '90000007' ), 'distress', 'individual', 'authorized' ) );
		$psy     = $this->user( 'pse_psychologist', '', 'uno@example.org' );

		$this->assertSame( array( 'Zona 1' ), Zones::of_email( 'uno@example.org' ), 'la zona del centro asignado no se suma' );
		$this->assertSame( array( '90000006' ), Zones::centres_of_email( 'uno@example.org' ) );
		$this->assertTrue( Access::can_set_status( $own, $psy ) );
		$this->assertTrue( Access::can_set_status( $centre, $psy ) );
		$this->assertFalse( Access::can_view( $foreign, $psy ), 'otro centro de la zona ajena' );
		$this->assertFalse( Access::can_set_status( $foreign, $psy ) );

		$ids = wp_list_pluck(
			Requests::query(
				array(
					'zones'   => Access::zones( $psy ),
					'centres' => Access::centres( $psy ),
				)
			)->posts,
			'ID'
		);
		sort( $ids );
		$this->assertSame( array( $own->ID, $centre->ID ), $ids );
		$this->assertSame(
			0,
			Requests::query(
				array(
					'zones'   => array(),
					'centres' => array(),
				)
			)->found_posts,
			'sin alcance no ve nada'
		);
	}

	/**
	 * Quien solo está en la lista por centro atiende sus centros, sin zona.
	 */
	public function test_whoever_only_attends_a_centre_attends_it() {
		Zones::save( Zones::centres(), array(), array( '90000006' => array( 'centro@example.org' ) ) );
		$this->assertSame( array(), Zones::of_email( 'centro@example.org' ) );
		$this->assertSame( array( '90000006' ), Zones::centres_of_email( 'centro@example.org' ) );
		$this->assertTrue( Zones::listed( 'centro@example.org' ) );
		$this->assertFalse( Zones::listed( 'nadie@example.org' ) );
		$this->assertTrue( user_can( $this->user( 'subscriber', '', 'centro@example.org' ), Access::CAP_ATTEND ) );
	}

	/**
	 * Las listas admiten comentarios tras «#» y se guardan tal como se pegaron.
	 */
	public function test_the_lists_keep_their_comments() {
		$text = "# EOEP Norte\n90000001; Zona 1 # el catálogo no lo dice\n#90000002; Zona 9\n";
		$this->assertSame( array( '90000001' => 'Zona 1' ), Zones::parse_centres( $text ) );
		$this->assertSame( array( 'Zona 1' => array( 'uno@example.org' ) ), Zones::parse_staff( "Zona 1; uno@example.org # mañanas\n" ) );

		Zones::save(
			Zones::parse_centres( $text ),
			array(),
			array(),
			array(
				'pse_centres' => $text,
				'otro_campo'  => 'x',
			)
		);
		$this->assertSame( trim( $text ), Zones::text( 'pse_centres' ) );
		$this->assertSame( '', Zones::text( 'pse_staff' ), 'el texto de una lista no guardada sale vacío' );
		$this->assertArrayNotHasKey( 'otro_campo', get_option( Zones::OPTION_TEXTS ) );

		Zones::save( array( '90000001' => 'Zona 1' ), array(), array( '90000001' => array( 'uno@example.org' ) ) );
		$this->assertSame( '90000001; Zona 1', Zones::text( 'pse_centres' ), 'sin texto guardado, se rehace de los datos' );
		$this->assertSame( '90000001; uno@example.org', Zones::text( 'pse_centre_staff' ) );
	}

	/**
	 * Una zona sin nadie no envía nada.
	 */
	public function test_a_zone_without_staff_sends_nothing() {
		Zones::save( array( '90000001' => 'Zona 1' ), array() );
		reset_phpmailer_instance();

		$id = Requests::create( $this->user( 'pse_school_head', '90000001' ), 'other', 'individual', 'authorized' );

		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent() );
		$this->assertFalse( Mailer::notify( $id ) );
	}
}
