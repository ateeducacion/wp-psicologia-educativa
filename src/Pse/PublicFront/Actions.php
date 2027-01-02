<?php
/**
 * What the forms of the application do.
 *
 * @package Pse
 */

namespace Pse\PublicFront;

use Pse\Access\Access;
use Pse\Access\Requesters;
use Pse\Centre\Zones;
use Pse\Domain\Vocabulary;
use Pse\PostType\Requests;

/**
 * Cuatro formularios y los cuatro por POST, con su nonce y su permiso comprobado
 * aquí, no en la pantalla que los pinta. Cada uno devuelve adónde volver:
 * POST → redirección → GET.
 */
final class Actions {

	public const FIELD = 'pse_action';

	public const NONCE = '_pse_nonce';

	/**
	 * Checkbox that confirms replacing a list with a much shorter one.
	 */
	public const CONFIRM = 'pse_confirm';

	/**
	 * The hidden fields every form carries.
	 *
	 * @param string $action Action slug.
	 * @return string
	 */
	public static function fields( string $action ): string {
		return wp_nonce_field( 'pse_' . $action, self::NONCE, true, false ) . '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="' . esc_attr( $action ) . '">';
	}

	/**
	 * A posted field.
	 *
	 * @param string $name Field.
	 * @return string
	 */
	private static function posted( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle() verifies the nonce before any handler reads.
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST[ $name ] ) ) : '';
	}

	/**
	 * Run the posted action.
	 *
	 * @return string Where to go next.
	 */
	public static function handle(): string {
		$action   = sanitize_key( self::posted( self::FIELD ) );
		$handlers = array(
			'create'  => 'create',
			'status'  => 'status',
			'subject' => 'subject',
			'zones'   => 'zones',
			'restore' => 'restore',
		);
		$nonce    = self::posted( self::NONCE );
		if ( ! isset( $handlers[ $action ] ) || ! wp_verify_nonce( $nonce, 'pse_' . $action ) ) {
			return Screen::url( array( Screen::ARG_NOTICE => 'denied' ) );
		}
		return (string) call_user_func( array( self::class, $handlers[ $action ] ) );
	}

	/**
	 * A centre asks for an intervention.
	 *
	 * @return string
	 */
	private static function create(): string {
		$id = Requests::create( get_current_user_id(), sanitize_key( self::posted( 'pse_subject' ) ), sanitize_key( self::posted( 'pse_scope' ) ), sanitize_key( self::posted( 'pse_authorization' ) ) );
		if ( is_wp_error( $id ) ) {
			$notices = array(
				'pse_subject'       => 'subject',
				'pse_scope'         => 'scope',
				'pse_authorization' => 'authorization',
				'pse_no_centre'     => 'centre',
			);
			return Screen::url(
				array(
					Screen::ARG_TAB    => 'new',
					Screen::ARG_NOTICE => $notices[ $id->get_error_code() ] ?? 'denied',
				)
			);
		}
		return Screen::url(
			array(
				Screen::ARG_TAB => 'centre',
				'pse_created'   => $id,
			)
		);
	}

	/**
	 * Whoever attends the zone changes the state of a request.
	 *
	 * @return string
	 */
	private static function status(): string {
		$done = Requests::set_status( absint( self::posted( 'pse_id' ) ), sanitize_key( self::posted( 'pse_status' ) ) );
		return Screen::url(
			array(
				Screen::ARG_TAB    => 'zone',
				'pse_f_status'     => sanitize_key( self::posted( 'pse_back' ) ),
				Screen::ARG_NOTICE => $done ? 'saved' : 'denied',
			)
		);
	}

	/**
	 * The coordination corrects the subject a centre chose.
	 *
	 * @return string
	 */
	private static function subject(): string {
		$subject = sanitize_key( self::posted( 'pse_subject' ) );
		$notice  = 'subject';
		if ( isset( Vocabulary::subjects()[ $subject ] ) ) {
			$notice = Requests::set_subject( absint( self::posted( 'pse_id' ) ), $subject ) ? 'saved' : 'denied';
		}
		$back = array( Screen::ARG_TAB => 'all' );
		foreach ( Views::ALL_FILTERS as $name ) {
			$back[ 'pse_f_' . $name ] = self::posted( 'pse_f_' . $name );
		}
		$back['pse_p'] = self::posted( 'pse_p' );
		return Screen::url( $back + array( Screen::ARG_NOTICE => $notice ) );
	}

	/**
	 * The coordination pastes the zone lists and the list of authorised people.
	 *
	 * @return string
	 */
	private static function zones(): string {
		if ( ! current_user_can( Access::CAP_ZONES ) ) {
			return Screen::url( array( Screen::ARG_NOTICE => 'denied' ) );
		}
		$texts = array();
		foreach ( Zones::FIELDS as $field ) {
			$texts[ $field ] = self::posted( $field );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle() verified the nonce.
		if ( isset( $_POST[ Requesters::FIELD ] ) ) {
			$texts[ Requesters::FIELD ] = self::posted( Requesters::FIELD );
		}
		// Una lista que se vacía o pierde más de la mitad de sus líneas no se
		// guarda sin confirmarlo: lo que se pegó vuelve al formulario.
		if ( '' === self::posted( self::CONFIRM ) && Zones::shrunk( $texts ) ) {
			set_transient( self::draft_key(), $texts, 10 * MINUTE_IN_SECONDS );
			return Screen::url(
				array(
					Screen::ARG_TAB    => 'zones',
					Screen::ARG_NOTICE => 'shrunk',
				)
			);
		}
		Zones::store( $texts );
		return Screen::url(
			array(
				Screen::ARG_TAB    => 'zones',
				Screen::ARG_NOTICE => 'saved',
			)
		);
	}

	/**
	 * The coordination stores again a version of the zone lists, found by when it was replaced.
	 *
	 * @return string
	 */
	private static function restore(): string {
		$done = false;
		$time = absint( self::posted( 'pse_version' ) );
		foreach ( current_user_can( Access::CAP_ZONES ) ? Zones::history() : array() as $entry ) {
			if ( (int) ( $entry['time'] ?? 0 ) === $time && is_array( $entry['texts'] ?? null ) ) {
				// Pasa por el mismo guardado: la restauración también queda en el historial.
				Zones::store( $entry['texts'] );
				$done = true;
				break;
			}
		}
		return Screen::url(
			array(
				Screen::ARG_TAB    => 'zones',
				Screen::ARG_NOTICE => $done ? 'restored' : 'denied',
			)
		);
	}

	/**
	 * Transient with the lists a user posted and the guard held back.
	 *
	 * @return string
	 */
	public static function draft_key(): string {
		return 'pse_zones_draft_' . get_current_user_id();
	}
}
