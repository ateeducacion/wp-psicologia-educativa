<?php
/**
 * Read-only export of the data of the application, for a copy before each deploy.
 *
 * @package Pse
 */

namespace Pse\Domain;

use Pse\PostType\Requests;

/**
 * Antes de publicar una versión nueva se guarda una copia de los datos del
 * aplicativo: sus opciones, sus solicitudes con sus campos y lo que guarda en
 * las cuentas. Solo lectura y solo para la administración del sitio.
 */
final class Backup {

	public const REST_NAMESPACE = 'pse/v1';

	/**
	 * Hook the route.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register `GET /pse/v1/backup`.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/backup',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'export' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Everything the application stores on the site.
	 *
	 * @return array<string, mixed>
	 */
	public static function export(): array {
		global $wpdb;
		$prefix = $wpdb->esc_like( 'pse_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off export, by name prefix.
		$names   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_name", $prefix ) );
		$options = array();
		foreach ( (array) $names as $name ) {
			// Los candados de la sincronización no son datos.
			if ( ! str_ends_with( (string) $name, '_lock' ) ) {
				$options[ (string) $name ] = get_option( (string) $name );
			}
		}

		$posts = array();
		$found = get_posts(
			array(
				'post_type'        => Requests::TYPE,
				'post_status'      => array_keys( get_post_stati() ),
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		foreach ( $found as $post ) {
			$meta = array();
			foreach ( (array) get_post_meta( $post->ID ) as $key => $values ) {
				$meta[ $key ] = array_map( 'maybe_unserialize', (array) $values );
			}
			$posts[] = $post->to_array() + array( 'meta' => $meta );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off export, by key prefix.
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT m.user_id, u.user_login, m.meta_key, m.meta_value FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key LIKE %s OR m.meta_key LIKE %s ORDER BY m.user_id, m.meta_key", $prefix, $wpdb->esc_like( $wpdb->get_blog_prefix() . 'pse_' ) . '%' ), ARRAY_A );
		$user_meta = array();
		foreach ( (array) $rows as $row ) {
			$user_meta[] = array(
				'user_id'    => (int) $row['user_id'],
				'user_login' => (string) $row['user_login'],
				'meta_key'   => (string) $row['meta_key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- an array key, not a query.
				'meta_value' => maybe_unserialize( $row['meta_value'] ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- an array key, not a query.
			);
		}

		return array(
			'version'   => defined( 'PSE_VERSION' ) ? (string) constant( 'PSE_VERSION' ) : '',
			'date'      => gmdate( 'c' ),
			'site'      => home_url( '/' ),
			'options'   => $options,
			'posts'     => $posts,
			'user_meta' => $user_meta,
		);
	}
}
