<?php
/**
 * The screens of the application.
 *
 * @package Pse
 */

namespace Pse\PublicFront;

use Pse\Access\Access;
use Pse\Access\Requesters;
use Pse\Centre\CentreCatalogue;
use Pse\Centre\Zones;
use Pse\Domain\Stats;
use Pse\Domain\Vocabulary;
use Pse\PostType\Requests;

/**
 * Seis pantallas, una por pestaña. Cada una pone su alcance —el centro o las
 * zonas de quien mira— antes de consultar: el visitante solo aporta filtros.
 */
final class Views {

	/**
	 * Filters of the coordination's list.
	 */
	public const ALL_FILTERS = array( 'status', 'subject', 'scope', 'zone', 'municipality', 'search' );

	/**
	 * The screen of a tab.
	 *
	 * @param string $tab Tab; '' when the user has none.
	 * @return array{tab:string, title:string, subtitle?:string, actions?:string, body:string}
	 */
	public static function screen( string $tab ): array {
		$screens = array(
			'new'    => 'request_form',
			'centre' => 'centre_list',
			'zone'   => 'zone_list',
			'all'    => 'all_list',
			'stats'  => 'stats',
			'zones'  => 'zones',
		);
		if ( ! isset( $screens[ $tab ], Screen::tabs()[ $tab ] ) ) {
			// La cuenta del centro no es de nadie: no solicita, pero se le dice por qué (ADR-0010).
			$centre      = Access::centre_account_code();
			$names       = wp_roles()->role_names;
			$coordinator = translate_user_role( $names['pse_coordinator'] ?? 'pse_coordinator' );
			$body        = '' !== $centre
				? '<div class="alert alert-warning"><p>Ha entrado con la cuenta del centro educativo (' . esc_html( self::centre_label( $centre ) ) . '). Con ella no se puede solicitar.</p>'
					. '<p class="mb-0">Las solicitudes las hace la dirección del centro, cada persona con su propio usuario. Si la dirección ha delegado esta tarea en otra persona del centro, debe comunicarlo a «' . esc_html( $coordinator ) . '».</p></div>'
				: '<div class="alert alert-warning">Su cuenta no tiene ningún perfil en este aplicativo, o no tiene un centro asignado. Si cree que es un error, contacte con quien lo administra.</div>';
			return array(
				'tab'   => '',
				'title' => 'Sin acceso',
				'body'  => $body,
			);
		}
		return (array) call_user_func( array( self::class, $screens[ $tab ] ) );
	}

	/**
	 * The label of a centre: «name · code».
	 *
	 * @param string $code Centre code.
	 * @param string $name Centre name; '' takes it from the catalogue.
	 * @return string
	 */
	private static function centre_label( string $code, string $name = '' ): string {
		if ( '' === $name ) {
			$name = (string) ( CentreCatalogue::find( $code )['name'] ?? '' );
		}
		return trim( $name . ' · ' . $code, ' ·' );
	}

	/**
	 * The badge of a state.
	 *
	 * @param string $status State slug.
	 * @return string
	 */
	private static function badge( string $status ): string {
		return '<span class="pse-state pse-state-' . esc_attr( $status ) . '">' . esc_html( Vocabulary::state_label( $status ) ) . '</span>';
	}

	/**
	 * The form a centre asks with: nothing to fill in but the subject.
	 *
	 * @return array<string, string>
	 */
	private static function request_form(): array {
		$code = Access::centre_code();
		$body = '<div class="alert alert-warning pse-warn"><strong>No escriba datos del alumnado.</strong> Aquí solo se indica el asunto. La información necesaria se la pedirá directamente el profesional que atienda la solicitud.</div>';

		$body .= '<form method="post" action="' . esc_url( home_url( '/' ) ) . '">' . Actions::fields( 'create' );
		$body .= '<div class="pse-card"><h2>Centro que solicita</h2><div class="row g-3">';
		$body .= '<div class="col-md-8"><label class="form-label" for="pse-centre">Centro</label><input class="form-control" id="pse-centre" value="' . esc_attr( self::centre_label( $code ) ) . '" readonly></div>';
		$body .= '<div class="col-md-4"><label class="form-label" for="pse-date">Fecha de la solicitud</label><input class="form-control" id="pse-date" value="' . esc_attr( wp_date( 'd/m/Y' ) ) . '" readonly></div>';
		$body .= '</div><p class="form-text mb-0">El centro y la fecha se rellenan solos a partir de la cuenta con la que ha entrado.</p></div>';

		$body .= '<div class="pse-card"><h2>Motivo de la solicitud</h2><label class="form-label" for="pse-subject">Asunto <span class="text-danger" aria-hidden="true">*</span></label>';
		$body .= '<select class="form-select" id="pse-subject" name="pse_subject" required><option value="">Elija un asunto de la lista…</option>';
		foreach ( Vocabulary::subjects() as $slug => $label ) {
			$body .= '<option value="' . esc_attr( $slug ) . '">' . esc_html( $label ) . '</option>';
		}
		$body .= '</select><p class="form-text">Lista cerrada: no hay ningún campo de texto libre. Si encaja en más de un asunto, elija el primero de la lista.</p>';
		$body .= self::radios( 'scope', 'Tipo de intervención', Vocabulary::scopes() ) . '</div>';

		$body .= '<div class="pse-card"><h2>Autorización</h2>';
		$body .= self::radios( 'authorization', 'Autorización de la familia o de quien ejerce la tutela', Vocabulary::authorizations() );
		$body .= '<p class="form-text mb-0">' . esc_html( Vocabulary::authorization_statement() ) . '</p></div>';
		$body .= '<button class="btn btn-primary pse-btn" type="submit">Enviar solicitud</button></form>';

		return array(
			'tab'      => 'new',
			'title'    => Screen::TITLES['new'],
			'subtitle' => 'Indique el asunto, el tipo y la autorización. El profesional de psicología educativa de su zona se pondrá en contacto con el centro.',
			'body'     => $body,
		);
	}

	/**
	 * A required group of radio buttons of a closed list.
	 *
	 * @param string                $name    Field, without the prefix.
	 * @param string                $legend  Legend.
	 * @param array<string, string> $options Slug => label.
	 * @return string
	 */
	private static function radios( string $name, string $legend, array $options ): string {
		$out = '<fieldset class="mt-3"><legend class="form-label">' . esc_html( $legend ) . ' <span class="text-danger" aria-hidden="true">*</span></legend>';
		foreach ( $options as $slug => $label ) {
			$id   = 'pse-' . $name . '-' . $slug;
			$out .= '<div class="form-check"><input class="form-check-input" type="radio" id="' . esc_attr( $id ) . '" name="' . esc_attr( 'pse_' . $name ) . '" value="' . esc_attr( $slug ) . '" required><label class="form-check-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></div>';
		}
		return $out . '</fieldset>';
	}

	/**
	 * The filters the visitor chose, limited to those a screen offers.
	 *
	 * @param string[] $allowed Filter names.
	 * @return array<string, string>
	 */
	private static function filters( array $allowed ): array {
		$out = array();
		foreach ( $allowed as $name ) {
			$value = Screen::arg( 'pse_f_' . $name );
			if ( '' !== $value ) {
				$out[ $name ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The state chips of a list, each with its count.
	 *
	 * @param string               $tab     Tab.
	 * @param array<string, mixed> $scope   Scope and filters, without the state.
	 * @param string               $current Current state filter.
	 * @return string
	 */
	private static function chips( string $tab, array $scope, string $current ): string {
		unset( $scope['status'], $scope['paged'] );
		$keep = array( Screen::ARG_TAB => $tab );
		foreach ( array( 'subject', 'scope', 'zone', 'municipality', 'search' ) as $name ) {
			$keep[ 'pse_f_' . $name ] = (string) ( $scope[ $name ] ?? '' );
		}
		$states = array( '' => 'Todas' );
		foreach ( array_keys( Vocabulary::states() ) as $state ) {
			$states[ $state ] = Vocabulary::state_plural( $state );
		}
		$out = '<div class="pse-chips" role="group" aria-label="Filtrar por estado">';
		foreach ( $states as $state => $label ) {
			$count = Requests::query( $scope + array_filter( array( 'status' => $state ) ) + array( 'per_page' => 1 ) )->found_posts;
			$on    = $state === $current;
			$out  .= '<a class="pse-chip' . ( $on ? ' is-on' : '' ) . '"' . ( $on ? ' aria-current="true"' : '' ) . ' href="' . esc_url( Screen::url( $keep + array( 'pse_f_status' => $state ) ) ) . '">' . esc_html( $label ) . ' <b>' . esc_html( number_format_i18n( $count ) ) . '</b></a>';
		}
		return $out . '</div>';
	}

	/**
	 * A table of requests.
	 *
	 * @param \WP_Post[] $posts   Requests.
	 * @param string[]   $columns Columns to show, in order.
	 * @param string     $back    State filter to come back to after changing a state; only for the `change` column.
	 * @param string[]   $here    Query args of the screen; only for the `correct` column.
	 * @return string
	 */
	private static function table( array $posts, array $columns, string $back = '', array $here = array() ): string {
		$heads = array(
			'number'        => 'N.º',
			'date'          => 'Fecha',
			'centre'        => 'Centro',
			'municipality'  => 'Municipio',
			'zone'          => 'Zona',
			'subject'       => 'Asunto',
			'correct'       => 'Asunto',
			'scope'         => 'Tipo',
			'authorization' => 'Autorización',
			'status'        => 'Estado',
			'change'        => 'Cambiar estado',
		);
		if ( ! $posts ) {
			return '<p class="pse-empty">No hay solicitudes que mostrar.</p>';
		}
		$out = '<div class="table-responsive"><table class="table pse-table"><thead><tr>';
		foreach ( $columns as $column ) {
			$out .= '<th scope="col">' . esc_html( $heads[ $column ] ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		foreach ( $posts as $post ) {
			$row   = Requests::row( $post );
			$cells = array(
				'number'        => '<strong>' . esc_html( $row['number'] ) . '</strong>',
				'date'          => esc_html( mysql2date( 'd/m/Y', $post->post_date ) ),
				'centre'        => esc_html( $row['centre_name'] ) . ' <small class="text-secondary">' . esc_html( $row['centre_code'] ) . '</small>',
				'municipality'  => esc_html( $row['municipality'] ),
				'zone'          => esc_html( $row['zone'] ),
				'subject'       => esc_html( Vocabulary::subject_label( $row['subject'] ) ),
				'correct'       => in_array( 'correct', $columns, true ) ? self::subject_form( $post, $row, $here ) : '',
				'scope'         => esc_html( Vocabulary::label_in( Vocabulary::scopes(), $row['scope'] ) ),
				'authorization' => esc_html( Vocabulary::label_in( Vocabulary::authorizations(), $row['authorization'] ) ),
				'status'        => self::badge( $row['status'] ),
				'change'        => in_array( 'change', $columns, true ) ? self::status_form( $post, $row, $back ) : '',
			);
			$out  .= '<tr>';
			foreach ( $columns as $column ) {
				$out .= '<td>' . $cells[ $column ] . '</td>';
			}
			$out .= '</tr>';
		}
		return $out . '</tbody></table></div>';
	}

	/**
	 * The form that changes the state of a request.
	 *
	 * @param \WP_Post             $post Request.
	 * @param array<string, mixed> $row  Its fields.
	 * @param string               $back State filter to come back to.
	 * @return string
	 */
	private static function status_form( \WP_Post $post, array $row, string $back ): string {
		if ( ! Access::can_set_status( $post ) ) {
			return '';
		}
		$id   = 'pse-status-' . $row['id'];
		$out  = '<form class="pse-status-form" method="post" action="' . esc_url( home_url( '/' ) ) . '">' . Actions::fields( 'status' );
		$out .= '<input type="hidden" name="pse_id" value="' . esc_attr( (string) $row['id'] ) . '"><input type="hidden" name="pse_back" value="' . esc_attr( $back ) . '">';
		$out .= '<label class="visually-hidden" for="' . esc_attr( $id ) . '">' . esc_html( 'Estado de la solicitud ' . $row['number'] ) . '</label>';
		$out .= '<select class="form-select form-select-sm" id="' . esc_attr( $id ) . '" name="pse_status" data-pse-autosubmit>';
		foreach ( Vocabulary::states() as $state => $label ) {
			$out .= '<option value="' . esc_attr( $state ) . '"' . selected( $state, $row['status'], false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $out . '</select><button class="btn btn-sm btn-outline-primary" type="submit">Guardar</button></form>';
	}

	/**
	 * The subject, who corrected it last and the form that corrects it.
	 *
	 * Va plegado y con su botón, sin guardarse al elegir: que un asunto cambie
	 * por un clic sin querer es justo lo que se corrige aquí.
	 *
	 * @param \WP_Post             $post Request.
	 * @param array<string, mixed> $row  Its fields.
	 * @param array<string, mixed> $here Query args to come back to.
	 * @return string
	 */
	private static function subject_form( \WP_Post $post, array $row, array $here ): string {
		$out  = esc_html( Vocabulary::subject_label( $row['subject'] ) );
		$log  = Requests::subject_log( $post->ID );
		$last = end( $log );
		if ( $last ) {
			$user = get_userdata( $last['user_id'] );
			$out .= '<small class="d-block text-secondary">' . esc_html( 'Corregido el ' . wp_date( 'd/m/Y', $last['time'] ) . ' por ' . ( $user ? $user->display_name : $last['user'] ) . '. Antes: ' . Vocabulary::subject_label( $last['from'] ) ) . '</small>';
		}
		if ( ! Access::can_set_subject( $post ) ) {
			return $out;
		}
		$id   = 'pse-subject-' . $row['id'];
		$out .= '<details class="pse-correct"><summary>Corregir<span class="visually-hidden">' . esc_html( ' el asunto de la solicitud ' . $row['number'] ) . '</span></summary>';
		$out .= '<form class="pse-status-form" method="post" action="' . esc_url( home_url( '/' ) ) . '">' . Actions::fields( 'subject' );
		$out .= '<input type="hidden" name="pse_id" value="' . esc_attr( (string) $row['id'] ) . '">';
		foreach ( $here as $name => $value ) {
			$out .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		$out .= '<label class="visually-hidden" for="' . esc_attr( $id ) . '">' . esc_html( 'Asunto de la solicitud ' . $row['number'] ) . '</label>';
		$out .= '<select class="form-select form-select-sm" id="' . esc_attr( $id ) . '" name="pse_subject" required><option value="">Elija un asunto de la lista…</option>';
		foreach ( Vocabulary::subjects() as $slug => $label ) {
			$out .= '<option value="' . esc_attr( $slug ) . '"' . selected( $slug, $row['subject'], false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $out . '</select><button class="btn btn-sm btn-outline-primary" type="submit">Guardar</button></form></details>';
	}

	/**
	 * Previous and next page links.
	 *
	 * @param \WP_Query            $query Query.
	 * @param array<string, mixed> $args  Query args of the current screen.
	 * @return string
	 */
	private static function pagination( \WP_Query $query, array $args ): string {
		$pages = (int) $query->max_num_pages;
		$page  = max( 1, (int) $query->get( 'paged' ) );
		if ( $pages < 2 ) {
			return '';
		}
		$out = '<nav class="pse-pages" aria-label="Páginas"><span>' . esc_html( 'Página ' . $page . ' de ' . $pages ) . '</span>';
		if ( $page > 1 ) {
			$out .= '<a class="btn btn-sm btn-outline-secondary" href="' . esc_url( Screen::url( $args + array( 'pse_p' => $page - 1 ) ) ) . '">Anterior</a>';
		}
		if ( $page < $pages ) {
			$out .= '<a class="btn btn-sm btn-outline-secondary" href="' . esc_url( Screen::url( $args + array( 'pse_p' => $page + 1 ) ) ) . '">Siguiente</a>';
		}
		return $out . '</nav>';
	}

	/**
	 * The requests of the user's centre.
	 *
	 * @return array<string, string>
	 */
	private static function centre_list(): array {
		$scope = array( 'centre' => Access::centre_code() );
		$query = Requests::query( $scope + array( 'paged' => absint( Screen::arg( 'pse_p' ) ) ) );
		$body  = '';

		$created = get_post( absint( Screen::arg( 'pse_created' ) ) );
		if ( $created instanceof \WP_Post && Access::can_view( $created ) ) {
			$row   = Requests::row( $created );
			$told  = Zones::recipients( $row['centre_code'], $row['zone'] ) ? 'Se ha avisado por correo al profesional que atiende el centro, que se pondrá en contacto con ustedes.' : 'Queda registrada y a la vista de la coordinación.';
			$body .= '<div class="alert alert-success" role="status"><strong>' . esc_html( 'Solicitud n.º ' . $row['number'] . ' registrada.' ) . '</strong> ' . esc_html( $told ) . '</div>';
		}
		$body .= self::table( $query->posts, array( 'number', 'date', 'subject', 'scope', 'status' ) );
		$body .= self::pagination( $query, array( Screen::ARG_TAB => 'centre' ) );
		$body .= '<p class="pse-note">Solo se muestran las solicitudes de su centro.</p>';
		return array(
			'tab'      => 'centre',
			'title'    => Screen::TITLES['centre'],
			'subtitle' => 'Un centro puede hacer tantas solicitudes como necesite. Aquí ve en qué estado está cada una.',
			'body'     => $body,
		);
	}

	/**
	 * The requests of the zones the user attends.
	 *
	 * @return array<string, string>
	 */
	private static function zone_list(): array {
		$zones   = Access::zones();
		$centres = Access::centres();
		$filters = self::filters( array( 'status' ) );
		$scope   = array(
			'zones'   => $zones,
			'centres' => $centres,
		) + $filters;
		$query   = Requests::query( $scope + array( 'paged' => absint( Screen::arg( 'pse_p' ) ) ) );
		$status  = (string) ( $filters['status'] ?? '' );

		$body = '';
		if ( ! $zones && ! $centres ) {
			$body .= '<div class="alert alert-warning">Su correo no figura en ninguna zona todavía. La coordinación asigna las zonas en «Zonas».</div>';
		}
		$body .= self::chips( 'zone', $scope, $status );
		$body .= self::table( $query->posts, array( 'number', 'date', 'centre', 'municipality', 'subject', 'scope', 'authorization', 'status', 'change' ), $status );
		$body .= self::pagination(
			$query,
			array(
				Screen::ARG_TAB => 'zone',
				'pse_f_status'  => $status,
			)
		);
		$body .= '<p class="pse-note">Solo ve las solicitudes de los centros de su zona y de los que tenga asignados. El resto de la información del caso se la solicita usted directamente al centro, fuera de este aplicativo.</p>';
		return array(
			'tab'      => 'zone',
			'title'    => Screen::TITLES['zone'],
			'subtitle' => $zones ? implode( ', ', $zones ) . '. Lo único que se cambia aquí es el estado.' : 'Lo único que se cambia aquí es el estado.',
			'body'     => $body,
		);
	}

	/**
	 * A filter select of the full list.
	 *
	 * @param string                $name    Filter name.
	 * @param string                $all     Label of the empty option.
	 * @param array<string, string> $options Value => label.
	 * @param string                $current Current value.
	 * @return string
	 */
	private static function select( string $name, string $all, array $options, string $current ): string {
		$out = '<select class="form-select" name="' . esc_attr( 'pse_f_' . $name ) . '" aria-label="' . esc_attr( $all ) . '"><option value="">' . esc_html( $all ) . '</option>';
		foreach ( $options as $value => $label ) {
			$out .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $current, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $out . '</select>';
	}

	/**
	 * Every request, with filters and the export: the coordination's list.
	 *
	 * @return array<string, string>
	 */
	private static function all_list(): array {
		$filters = self::filters( self::ALL_FILTERS );
		$query   = Requests::query( $filters + array( 'paged' => absint( Screen::arg( 'pse_p' ) ) ) );
		$args    = array( Screen::ARG_TAB => 'all' );
		foreach ( $filters as $name => $value ) {
			$args[ 'pse_f_' . $name ] = $value;
		}

		$municipalities = array_keys( Stats::of( Requests::rows() )['municipality'] );
		sort( $municipalities, SORT_LOCALE_STRING );
		$zones = Zones::all();

		$body  = '<form class="pse-filters" method="get" action="' . esc_url( home_url( '/' ) ) . '"><input type="hidden" name="' . esc_attr( Screen::ARG_TAB ) . '" value="all">';
		$body .= '<input type="hidden" name="pse_f_status" value="' . esc_attr( (string) ( $filters['status'] ?? '' ) ) . '">';
		$body .= '<input class="form-control" type="search" name="pse_f_search" value="' . esc_attr( (string) ( $filters['search'] ?? '' ) ) . '" placeholder="Centro, código o n.º de solicitud" aria-label="Buscar por centro, código o número de solicitud">';
		$body .= self::select( 'municipality', 'Todos los municipios', array_combine( $municipalities, $municipalities ), (string) ( $filters['municipality'] ?? '' ) );
		$body .= self::select( 'zone', 'Todas las zonas', array_combine( $zones, $zones ), (string) ( $filters['zone'] ?? '' ) );
		$body .= self::select( 'subject', 'Todos los asuntos', Vocabulary::subjects(), (string) ( $filters['subject'] ?? '' ) );
		$body .= self::select( 'scope', 'Todos los tipos', Vocabulary::scopes(), (string) ( $filters['scope'] ?? '' ) );
		$body .= '<button class="btn btn-outline-primary" type="submit">Filtrar</button></form>';

		$body .= self::chips( 'all', $filters, (string) ( $filters['status'] ?? '' ) );
		$body .= self::table( $query->posts, array( 'number', 'date', 'centre', 'municipality', 'zone', 'correct', 'scope', 'authorization', 'status' ), '', $args + array( 'pse_p' => max( 1, (int) $query->get( 'paged' ) ) ) );
		$body .= '<div class="pse-list-foot">' . self::pagination( $query, $args );
		$body .= '<a class="btn btn-primary pse-btn ms-auto" href="' . esc_url( Screen::url( $args + array( Screen::ARG_CSV => '1' ) ) ) . '">Exportar resultados como CSV</a></div>';
		$body .= '<p class="pse-note">La exportación incluye todas las páginas del listado filtrado.</p>';
		return array(
			'tab'      => 'all',
			'title'    => 'Solicitudes de intervención',
			'subtitle' => 'Todas las solicitudes de los centros, con su estado. Sin datos del alumnado.',
			'body'     => $body,
		);
	}

	/**
	 * The filtered list as CSV text.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from `Requests::rows()`.
	 * @return string
	 */
	public static function csv( array $rows ): string {
		$lines = array( array( 'Número', 'Fecha', 'Código de centro', 'Centro', 'Municipio', 'Isla', 'Zona', 'Asunto', 'Estado', 'Tipo', 'Autorización' ) );
		foreach ( $rows as $row ) {
			$lines[] = array( $row['number'], $row['date'], $row['centre_code'], $row['centre_name'], $row['municipality'], $row['island'], $row['zone'], Vocabulary::subject_label( (string) $row['subject'] ), Vocabulary::state_label( (string) $row['status'] ), Vocabulary::label_in( Vocabulary::scopes(), (string) ( $row['scope'] ?? '' ) ), Vocabulary::label_in( Vocabulary::authorizations(), (string) ( $row['authorization'] ?? '' ) ) );
		}
		$out = '';
		foreach ( $lines as $line ) {
			$cells = array();
			foreach ( $line as $cell ) {
				// Una celda que empieza por «=», «+», «-» o «@» la ejecutaría la hoja de cálculo.
				$cell    = preg_replace( '/^([=+\-@])/', "'$1", (string) $cell );
				$cells[] = '"' . str_replace( '"', '""', (string) $cell ) . '"';
			}
			$out .= implode( ';', $cells ) . "\r\n";
		}
		return $out;
	}

	/**
	 * Send the filtered list as a CSV download.
	 *
	 * @return void
	 */
	public static function send_csv(): void {
		if ( ! current_user_can( Access::CAP_OVERSEE ) ) {
			return;
		}
		$csv = self::csv( Requests::rows( self::filters( self::ALL_FILTERS ) ) );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="solicitudes-' . wp_date( 'Y-m-d' ) . '.csv"' );
		// El BOM es para que la hoja de cálculo lea las tildes.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, no HTML; las celdas van entrecomilladas en csv().
		echo "\xEF\xBB\xBF" . $csv;
	}

	/**
	 * Horizontal bars of a count.
	 *
	 * @param array<string, int>    $counts Value => count.
	 * @param array<string, string> $labels Value => label; missing ones show the value.
	 * @return string
	 */
	private static function bars( array $counts, array $labels = array() ): string {
		if ( ! $counts ) {
			return '<p class="pse-empty">Sin datos todavía.</p>';
		}
		$max = max( 1, max( $counts ) );
		$out = '<dl class="pse-bars">';
		foreach ( $counts as $value => $count ) {
			$out .= '<dt>' . esc_html( $labels[ $value ] ?? (string) $value ) . '</dt><dd><span style="width:' . esc_attr( (string) round( 100 * $count / $max ) ) . '%"></span><b>' . esc_html( number_format_i18n( $count ) ) . '</b></dd>';
		}
		return $out . '</dl>';
	}

	/**
	 * How many requests, by each thing the coordination asks about.
	 *
	 * @return array<string, string>
	 */
	private static function stats(): array {
		$stats = Stats::of( Requests::rows() );

		$body = '<div class="pse-figures"><div class="pse-figure"><b>' . esc_html( number_format_i18n( $stats['total'] ) ) . '</b><span>Solicitudes</span></div>';
		foreach ( Vocabulary::states() as $state => $label ) {
			$body .= '<div class="pse-figure"><b>' . esc_html( number_format_i18n( $stats['status'][ $state ] ?? 0 ) ) . '</b><span>' . esc_html( Vocabulary::state_plural( $state ) ) . '</span></div>';
		}
		$body .= '</div><div class="row g-3">';

		$months = array();
		foreach ( $stats['month'] as $month => $count ) {
			$months[ $month ] = ucfirst( (string) wp_date( 'F Y', (int) strtotime( $month . '-01' ) ) );
		}
		$cards = array(
			'Por mes'       => self::bars( $stats['month'], $months ),
			'Por asunto'    => self::bars( $stats['subject'], Vocabulary::subjects() ),
			'Por tipo'      => self::bars( $stats['scope'], Vocabulary::scopes() ),
			'Por zona'      => self::bars( $stats['zone'] ),
			'Por municipio' => self::bars( $stats['municipality'] ),
			'Por isla'      => self::bars( $stats['island'] ),
		);
		foreach ( $cards as $title => $card ) {
			$body .= '<div class="col-lg-6"><div class="pse-card h-100"><h2>' . esc_html( $title ) . '</h2>' . $card . '</div></div>';
		}
		$body .= '</div><p class="pse-note">Las cifras cuentan solicitudes, no alumnado: el aplicativo no guarda ningún dato que identifique a una persona atendida.</p>';
		return array(
			'tab'      => 'stats',
			'title'    => Screen::TITLES['stats'],
			'subtitle' => 'Número de solicitudes por mes, asunto, tipo, zona, municipio e isla.',
			'body'     => $body,
		);
	}

	/**
	 * Labels of the lists of «Zonas», by form field.
	 */
	private const LIST_LABELS = array(
		'pse_staff'        => 'Profesionales de cada zona',
		'pse_centre_staff' => 'Profesional de cada centro',
		'pse_centres'      => 'Centros con otra zona',
		'pse_requesters'   => 'Personas autorizadas a solicitar',
	);

	/**
	 * Who changed the zone lists last, and the versions they replaced.
	 *
	 * @return string
	 */
	private static function zones_history(): string {
		$history = Zones::history();
		if ( ! $history ) {
			return '';
		}
		$who  = static function ( array $entry ): string {
			$user  = get_userdata( (int) ( $entry['user_id'] ?? 0 ) );
			$name  = $user ? $user->display_name : '';
			$login = (string) ( $entry['user'] ?? '' );
			return '' === $name || $name === $login ? $login : $name . ' (' . $login . ')';
		};
		$when = static function ( array $entry ): string {
			return (string) wp_date( 'd/m/Y H:i', (int) ( $entry['time'] ?? 0 ) );
		};
		$out  = '<p class="pse-note">' . esc_html( 'Última modificación: ' . $who( $history[0] ) . ', ' . $when( $history[0] ) . '.' ) . '</p>';
		$out .= '<details class="pse-note mb-3"><summary>' . esc_html( 'Versiones anteriores (' . count( $history ) . ')' ) . '</summary><ol class="list-unstyled">';
		foreach ( $history as $entry ) {
			$counts = array();
			foreach ( self::LIST_LABELS as $field => $label ) {
				$counts[] = $label . ': ' . Zones::lines( (string) ( $entry['texts'][ $field ] ?? '' ) );
			}
			$out .= '<li class="mb-2">' . esc_html( 'La sustituyó ' . $who( $entry ) . ' el ' . $when( $entry ) . '. Líneas — ' . implode( '; ', $counts ) . '.' );
			$out .= '<form method="post" class="d-inline ms-2" action="' . esc_url( home_url( '/' ) ) . '">' . Actions::fields( 'restore' ) . '<input type="hidden" name="pse_version" value="' . esc_attr( (string) (int) ( $entry['time'] ?? 0 ) ) . '"><button class="btn btn-sm btn-outline-secondary" type="submit">Restaurar esta versión</button></form></li>';
		}
		return $out . '</ol></details>';
	}


	/**
	 * The lists that say where each request goes, who sees it and who may ask.
	 *
	 * @return array<string, string>
	 */
	private static function zones(): array {
		$draft = get_transient( Actions::draft_key() );
		delete_transient( Actions::draft_key() );
		$lists = Zones::lists();
		$draft = is_array( $draft ) ? array_intersect_key( $draft, $lists ) : array();
		$lists = array_map( 'strval', $draft + $lists );
		$body  = self::zones_history();
		$body .= '<form method="post" action="' . esc_url( home_url( '/' ) ) . '">' . Actions::fields( 'zones' );
		$held  = $draft ? Zones::shrunk( $draft ) : array();
		if ( $held ) {
			$body .= '<div class="alert alert-warning" role="alert"><p>' . esc_html( 'Estas listas se quedan vacías o pierden más de la mitad de sus líneas: ' . implode( ', ', array_intersect_key( self::LIST_LABELS, array_flip( $held ) ) ) . '. Si alguien deja de figurar en ellas, deja de ver sus solicitudes.' ) . '</p>';
			$body .= '<div class="form-check"><input class="form-check-input" type="checkbox" id="pse-confirm" name="' . esc_attr( Actions::CONFIRM ) . '" value="1"><label class="form-check-label" for="pse-confirm">Sí, quiero sustituir la lista</label></div></div>';
		}
		$body   .= '<div class="row g-3">';
		$body   .= '<div class="col-lg-6"><div class="pse-card h-100"><h2><label for="pse-staff">Profesionales de cada zona</label></h2><p class="form-text">Una línea por profesional: la zona, punto y coma y su correo, el de la cuenta con la que entra. Ve las solicitudes de toda la zona.</p>';
		$body   .= '<textarea class="form-control font-monospace" id="pse-staff" name="pse_staff" rows="14" placeholder="Zona 1; profesional@example.org">' . esc_textarea( $lists['pse_staff'] ) . '</textarea></div></div>';
		$body   .= '<div class="col-lg-6"><div class="pse-card h-100"><h2><label for="pse-centre-staff">Profesional de cada centro</label></h2><p class="form-text">Una línea por centro y profesional: código del centro, punto y coma y su correo. El aviso de una solicitud llega solo a quien atiende el centro; si el centro no está aquí, llega a toda su zona.</p>';
		$body   .= '<textarea class="form-control font-monospace" id="pse-centre-staff" name="pse_centre_staff" rows="14" placeholder="90000001; profesional@example.org">' . esc_textarea( $lists['pse_centre_staff'] ) . '</textarea></div></div>';
		$body   .= '<div class="col-lg-6"><div class="pse-card h-100"><h2><label for="pse-centres">Centros con otra zona</label></h2><p class="form-text">La zona de cada centro sale del catálogo de centros. Aquí solo van los que no la tienen o la tienen distinta. Una línea por centro: código del centro, punto y coma y la zona.</p>';
		$body   .= '<textarea class="form-control font-monospace" id="pse-centres" name="pse_centres" rows="14" placeholder="90000001; Zona 1">' . esc_textarea( $lists['pse_centres'] ) . '</textarea></div></div>';
		$body   .= '<div class="col-lg-6"><div class="pse-card h-100"><h2><label for="pse-requesters">Personas autorizadas a solicitar</label></h2><p class="form-text">Quien no tiene el perfil de dirección y puede solicitar por un centro: la dirección de un centro que el acceso no reconoce, o la persona en quien la dirección delega. Una línea por persona: su usuario o su correo, punto y coma y el código del centro. Para dar de baja, se borra su línea.</p>';
		$body   .= '<textarea class="form-control font-monospace" id="pse-requesters" name="pse_requesters" rows="14" placeholder="usuario; 90000001 # Orientación, delegación de la dirección">' . esc_textarea( $lists[ Requesters::FIELD ] ) . '</textarea>';
		$missing = Requesters::without_account();
		if ( $missing ) {
			$body .= '<details class="form-text mt-2"><summary>' . esc_html( 'Sin cuenta en el sitio todavía (' . count( $missing ) . ')' ) . '</summary><p>Lo normal es que aún no hayan entrado nunca; si ya han entrado, revise cómo está escrito su usuario o su correo.</p><p class="font-monospace">' . esc_html( implode( ' · ', $missing ) ) . '</p></details>';
		}
		$body .= '</div></div>';
		$body .= '</div><button class="btn btn-primary pse-btn mt-3" type="submit">Guardar</button></form>';
		$known = Zones::from_catalogue();
		sort( $known, SORT_NATURAL | SORT_FLAG_CASE );
		$body .= '<p class="pse-note">La zona se puede escribir por su nombre o por el código de su equipo. Lo que va tras # es un comentario y se conserva: sirve para agrupar por equipo o anotar algo (# EOEP Norte). Las líneas sin un código de ocho cifras, o sin un correo o un usuario válido, no cuentan. Cambiar el reparto no mueve las solicitudes ya registradas.</p>';
		if ( $known ) {
			$body .= '<details class="pse-note"><summary>' . esc_html( 'Zonas del catálogo de centros (' . count( $known ) . ')' ) . '</summary><p>' . esc_html( implode( ' · ', $known ) ) . '</p></details>';
		}
		return array(
			'tab'      => 'zones',
			'title'    => Screen::TITLES['zones'],
			'subtitle' => 'Quién atiende cada zona y cada centro, los centros cuya zona no dice el catálogo y quién más puede solicitar.',
			'body'     => $body,
		);
	}
}
