<?php
/**
 * Who may request for a centre without being its head by the sign-in.
 *
 * @package Pse
 */

namespace Pse\Access;

/**
 * El inicio de sesión dice quién dirige cada centro, pero no siempre: hay
 * centros cuya dirección no reconoce, y la dirección puede delegar las
 * solicitudes en otra persona del centro. Para esos casos, quien coordina pega
 * en «Zonas» una lista «persona; código del centro» (ADR-0012). La persona es
 * su usuario o su correo; lo que va tras «#» es un comentario y se conserva.
 */
final class Requesters {

	/**
	 * Option with the parsed list, person => centre code.
	 */
	public const OPTION = 'pse_requesters';

	/**
	 * Option with the list as it was pasted, comments included.
	 */
	public const OPTION_TEXT = 'pse_requesters_text';

	/**
	 * Form field of the list.
	 */
	public const FIELD = 'pse_requesters';

	/**
	 * The list, person in lower case => centre code.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$raw = get_option( self::OPTION, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * One line of the list, without its comment.
	 *
	 * @param string $line Line.
	 * @return array{0:string, 1:string}|null Person in lower case and centre code, or null when the line is not valid.
	 */
	public static function line( string $line ): ?array {
		$parts = preg_split( '/[;,\t ]+/', trim( explode( '#', $line, 2 )[0] ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || 2 !== count( $parts ) ) {
			return null;
		}
		$person = strtolower( $parts[0] );
		if ( ! preg_match( '/^[a-z0-9._+-]+(@[a-z0-9.-]+\.[a-z]+)?$/', $person ) || ! preg_match( '/^\d{8}$/', $parts[1] ) ) {
			return null;
		}
		return array( $person, $parts[1] );
	}

	/**
	 * Read «person; code» lines. A person listed twice keeps the first code.
	 *
	 * @param string $text Pasted text.
	 * @return array<string, string> Person => code.
	 */
	public static function parse( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$pair = self::line( (string) $line );
			if ( null !== $pair && ! isset( $out[ $pair[0] ] ) ) {
				$out[ $pair[0] ] = $pair[1];
			}
		}
		return $out;
	}

	/**
	 * Store the list and the text it was pasted from.
	 *
	 * @param string $text Pasted text, comments included.
	 * @return void
	 */
	public static function save( string $text ): void {
		$text = sanitize_textarea_field( $text );
		update_option( self::OPTION, self::parse( $text ), false );
		update_option( self::OPTION_TEXT, $text, false );
	}

	/**
	 * The list as it was pasted.
	 *
	 * @return string
	 */
	public static function text(): string {
		return (string) get_option( self::OPTION_TEXT, '' );
	}

	/**
	 * What a line may say to name an account: its login and its email.
	 *
	 * @param \WP_User $user User.
	 * @return string[] In lower case.
	 */
	public static function keys( \WP_User $user ): array {
		$keys = array( strtolower( (string) $user->user_login ), strtolower( (string) $user->user_email ) );

		/**
		 * Filters how a line of the list may name an account.
		 *
		 * Quien despliega puede añadir, por ejemplo, el usuario corporativo
		 * que va antes de la arroba en el correo de su organización.
		 *
		 * @param string[] $keys Lower-case login and email.
		 * @param \WP_User $user User.
		 */
		$keys = (array) apply_filters( 'pse_requester_keys', $keys, $user );
		return array_values( array_filter( array_map( 'strtolower', array_map( 'strval', $keys ) ) ) );
	}

	/**
	 * Centre code an account may request for by the list, or ''.
	 *
	 * @param int $user_id User; 0 is the current one.
	 * @return string
	 */
	public static function code_of( int $user_id = 0 ): string {
		$list = self::all();
		$user = $list ? get_userdata( $user_id ? $user_id : get_current_user_id() ) : false;
		if ( ! $user ) {
			return '';
		}
		foreach ( self::keys( $user ) as $key ) {
			if ( isset( $list[ $key ] ) ) {
				return (string) $list[ $key ];
			}
		}
		return '';
	}

	/**
	 * People of the list that no account of the site answers to yet.
	 *
	 * Lo normal es que aún no hayan entrado nunca; si no, el dato está mal
	 * escrito.
	 *
	 * @return string[]
	 */
	public static function without_account(): array {
		$out = array();
		foreach ( array_keys( self::all() ) as $person ) {
			$person = (string) $person;
			$user   = get_user_by( 'login', $person );
			if ( ! $user && is_email( $person ) ) {
				$user = get_user_by( 'email', $person );
			}

			/**
			 * Filters the account a line of the list names, when neither its login nor its email does.
			 *
			 * @param \WP_User|false $user   Account found so far.
			 * @param string         $person Person as written in the list.
			 */
			$user = apply_filters( 'pse_requester_account', $user, $person );
			if ( ! $user instanceof \WP_User ) {
				$out[] = $person;
			}
		}
		return $out;
	}
}
