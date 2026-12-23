<?php
/**
 * The intervention request: content type, fields, creation and queries.
 *
 * @package Pse
 */

namespace Pse\PostType;

use Pse\Access\Access;
use Pse\Centre\CentreCatalogue;
use Pse\Centre\Zones;
use Pse\Domain\Vocabulary;

/**
 * Una solicitud es una entrada con nueve datos y ninguno es de una persona
 * atendida (ADR-0003): número, centro, municipio, isla, zona, asunto, tipo,
 * autorización y estado (ADR-0009).
 * El centro, el municipio y la zona se copian al crearla, para que la
 * estadística no cambie si luego cambia el catálogo o el reparto de zonas.
 */
final class Requests {

	public const TYPE = 'pse_request';

	public const NUMBER        = 'pse_number';
	public const CENTRE_CODE   = 'pse_centre_code';
	public const CENTRE_NAME   = 'pse_centre_name';
	public const MUNICIPALITY  = 'pse_municipality';
	public const ISLAND        = 'pse_island';
	public const ZONE          = 'pse_zone';
	public const SUBJECT       = 'pse_subject';
	public const STATUS        = 'pse_status';
	public const SCOPE         = 'pse_scope';
	public const AUTHORIZATION = 'pse_authorization';

	/**
	 * Corrections of the subject, one meta row each. Not a field of the request.
	 */
	public const SUBJECT_LOG = 'pse_subject_log';

	public const OPTION_SEQUENCE = 'pse_sequence';

	public const PER_PAGE = 25;

	/**
	 * Meta keys of a request.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array( self::NUMBER, self::CENTRE_CODE, self::CENTRE_NAME, self::MUNICIPALITY, self::ISLAND, self::ZONE, self::SUBJECT, self::SCOPE, self::AUTHORIZATION, self::STATUS );
	}

	/**
	 * Register the content type and its fields.
	 *
	 * En el escritorio solo lo ve la administración: los perfiles trabajan en
	 * la portada, y ahí decide `Access`.
	 *
	 * @return void
	 */
	public static function register(): void {
		$cap = Access::CAP_APP;
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'          => 'Solicitudes de intervención',
					'singular_name' => 'Solicitud de intervención',
					'menu_name'     => 'Solicitudes',
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => false,
				'menu_icon'    => 'dashicons-heart',
				'supports'     => array( 'title' ),
				'map_meta_cap' => false,
				'capabilities' => array(
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'create_posts'           => $cap,
				),
			)
		);
		foreach ( self::keys() as $key ) {
			register_post_meta(
				self::TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => static fn() => current_user_can( Access::CAP_APP ),
				)
			);
		}
	}

	/**
	 * The next request number of a year: «2026-0001».
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function next_number( int $year ): string {
		$all          = get_option( self::OPTION_SEQUENCE, array() );
		$all          = is_array( $all ) ? $all : array();
		$next         = (int) ( $all[ $year ] ?? 0 ) + 1;
		$all[ $year ] = $next;
		update_option( self::OPTION_SEQUENCE, $all, false );
		return sprintf( '%d-%04d', $year, $next );
	}

	/**
	 * Create a request for the centre of a user.
	 *
	 * @param int    $user_id       User who asks.
	 * @param string $subject       Subject slug.
	 * @param string $scope         Scope slug: individual or group.
	 * @param string $authorization What the centre declares about the authorization.
	 * @return int|\WP_Error Request ID.
	 */
	public static function create( int $user_id, string $subject, string $scope, string $authorization ) {
		if ( ! user_can( $user_id, Access::CAP_REQUEST ) ) {
			return new \WP_Error( 'pse_denied', 'No tiene permiso para solicitar una intervención.' );
		}
		$code = Access::centre_code( $user_id );
		if ( '' === $code ) {
			return new \WP_Error( 'pse_no_centre', 'Su cuenta no tiene un centro asignado.' );
		}
		if ( ! isset( Vocabulary::subjects()[ $subject ] ) ) {
			return new \WP_Error( 'pse_subject', 'Elija un asunto de la lista.' );
		}
		if ( ! isset( Vocabulary::scopes()[ $scope ] ) ) {
			return new \WP_Error( 'pse_scope', 'Indique si la intervención es individual o grupal.' );
		}
		if ( ! isset( Vocabulary::authorizations()[ $authorization ] ) ) {
			return new \WP_Error( 'pse_authorization', 'Indique si cuenta con la autorización.' );
		}
		$centre = CentreCatalogue::find( $code );
		$number = self::next_number( (int) current_time( 'Y' ) );
		$id     = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'publish',
				'post_title'  => $number,
				'post_author' => $user_id,
				'meta_input'  => array(
					self::NUMBER        => $number,
					self::CENTRE_CODE   => $code,
					self::CENTRE_NAME   => (string) ( $centre['name'] ?? '' ),
					self::MUNICIPALITY  => (string) ( $centre['municipality'] ?? '' ),
					self::ISLAND        => (string) ( $centre['island'] ?? '' ),
					self::ZONE          => Zones::of_centre( $code ),
					self::SUBJECT       => $subject,
					self::SCOPE         => $scope,
					self::AUTHORIZATION => $authorization,
					self::STATUS        => Vocabulary::STATUS_PENDING,
				),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		/**
		 * Fires when a centre has asked for an intervention.
		 *
		 * @param int $id Request ID.
		 */
		do_action( 'pse_request_created', (int) $id );
		return (int) $id;
	}

	/**
	 * Change the state of a request, if the user may.
	 *
	 * @param int    $id      Request ID.
	 * @param string $status  State slug.
	 * @param int    $user_id User; 0 is the current one.
	 * @return bool
	 */
	public static function set_status( int $id, string $status, int $user_id = 0 ): bool {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! isset( Vocabulary::states()[ $status ] ) || ! Access::can_set_status( $post, $user_id ) ) {
			return false;
		}
		update_post_meta( $id, self::STATUS, $status );
		return true;
	}

	/**
	 * Correct the subject of a request, if the user may, and log it.
	 *
	 * @param int    $id      Request ID.
	 * @param string $subject Subject slug.
	 * @param int    $user_id User; 0 is the current one.
	 * @return bool
	 */
	public static function set_subject( int $id, string $subject, int $user_id = 0 ): bool {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! isset( Vocabulary::subjects()[ $subject ] ) || ! Access::can_set_subject( $post, $user_id ) ) {
			return false;
		}
		$before = (string) get_post_meta( $id, self::SUBJECT, true );
		if ( $before === $subject ) {
			return true;
		}
		$user = get_userdata( $user_id ? $user_id : get_current_user_id() );
		add_post_meta(
			$id,
			self::SUBJECT_LOG,
			array(
				'user_id' => (int) $user->ID,
				'user'    => (string) $user->user_login,
				'time'    => time(),
				'from'    => $before,
				'to'      => $subject,
			)
		);
		update_post_meta( $id, self::SUBJECT, $subject );
		return true;
	}

	/**
	 * The corrections of the subject of a request, oldest first.
	 *
	 * @param int $id Request ID.
	 * @return array<int, array{user_id:int, user:string, time:int, from:string, to:string}>
	 */
	public static function subject_log( int $id ): array {
		return array_values( array_filter( (array) get_post_meta( $id, self::SUBJECT_LOG, false ), 'is_array' ) );
	}

	/**
	 * The fields of a request, ready to print or export.
	 *
	 * @param \WP_Post $post Request.
	 * @return array{id:int, number:string, date:string, centre_code:string, centre_name:string, municipality:string, island:string, zone:string, subject:string, scope:string, authorization:string, status:string}
	 */
	public static function row( \WP_Post $post ): array {
		$status = (string) get_post_meta( $post->ID, self::STATUS, true );
		return array(
			'id'            => (int) $post->ID,
			'number'        => (string) get_post_meta( $post->ID, self::NUMBER, true ),
			'date'          => (string) mysql2date( 'Y-m-d', $post->post_date ),
			'centre_code'   => (string) get_post_meta( $post->ID, self::CENTRE_CODE, true ),
			'centre_name'   => (string) get_post_meta( $post->ID, self::CENTRE_NAME, true ),
			'municipality'  => (string) get_post_meta( $post->ID, self::MUNICIPALITY, true ),
			'island'        => (string) get_post_meta( $post->ID, self::ISLAND, true ),
			'zone'          => (string) get_post_meta( $post->ID, self::ZONE, true ),
			'subject'       => (string) get_post_meta( $post->ID, self::SUBJECT, true ),
			'scope'         => (string) get_post_meta( $post->ID, self::SCOPE, true ),
			'authorization' => (string) get_post_meta( $post->ID, self::AUTHORIZATION, true ),
			'status'        => isset( Vocabulary::states()[ $status ] ) ? $status : Vocabulary::STATUS_PENDING,
		);
	}

	/**
	 * Query requests.
	 *
	 * `centre`, `zones` y `centres` son el alcance de quien mira y los pone la pantalla,
	 * no el visitante; el resto son los filtros del listado. Un alcance de
	 * zonas y de centros vacío no devuelve nada.
	 *
	 * @param array{centre?:string, zones?:string[], centres?:string[], status?:string, subject?:string, scope?:string, zone?:string, municipality?:string, search?:string, paged?:int, per_page?:int} $args Scope and filters.
	 * @return \WP_Query
	 */
	public static function query( array $args = array() ): \WP_Query {
		$meta = array();
		if ( isset( $args['centre'] ) ) {
			$meta[] = array(
				'key'   => self::CENTRE_CODE,
				'value' => '' !== $args['centre'] ? $args['centre'] : '-',
			);
		}
		if ( isset( $args['zones'] ) || isset( $args['centres'] ) ) {
			// Las zonas que atiende y, sueltos, los centros que tiene asignados fuera de ellas.
			$meta[] = array(
				'relation' => 'OR',
				array(
					'key'     => self::ZONE,
					'value'   => ! empty( $args['zones'] ) ? array_values( $args['zones'] ) : array( '-' ),
					'compare' => 'IN',
				),
				array(
					'key'     => self::CENTRE_CODE,
					'value'   => ! empty( $args['centres'] ) ? array_values( $args['centres'] ) : array( '-' ),
					'compare' => 'IN',
				),
			);
		}
		$filters = array(
			'status'       => self::STATUS,
			'subject'      => self::SUBJECT,
			'scope'        => self::SCOPE,
			'zone'         => self::ZONE,
			'municipality' => self::MUNICIPALITY,
		);
		foreach ( $filters as $arg => $key ) {
			if ( ! empty( $args[ $arg ] ) ) {
				$meta[] = array(
					'key'   => $key,
					'value' => (string) $args[ $arg ],
				);
			}
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$meta[] = array(
				'relation' => 'OR',
				array(
					'key'     => self::CENTRE_NAME,
					'value'   => $search,
					'compare' => 'LIKE',
				),
				array(
					'key'     => self::CENTRE_CODE,
					'value'   => $search,
					'compare' => 'LIKE',
				),
				array(
					'key'     => self::NUMBER,
					'value'   => $search,
					'compare' => 'LIKE',
				),
			);
		}
		return new \WP_Query(
			array(
				'post_type'              => self::TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => (int) ( $args['per_page'] ?? self::PER_PAGE ),
				'paged'                  => max( 1, (int) ( $args['paged'] ?? 1 ) ),
				'orderby'                => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'meta_query'             => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- el alcance y los filtros son campos de la solicitud.
			)
		);
	}

	/**
	 * Every request of a scope, as rows: for the statistics and the export.
	 *
	 * @param array<string, mixed> $args Scope and filters, as in `query()`.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( array $args = array() ): array {
		$args['per_page'] = -1;
		$args['paged']    = 1;
		return array_map( array( self::class, 'row' ), self::query( $args )->posts );
	}
}
