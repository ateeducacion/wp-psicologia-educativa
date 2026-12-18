<?php
/**
 * Zones: which zone each centre belongs to and who attends each zone.
 *
 * @package Pse
 */

namespace Pse\Centre;

use Pse\Access\Requesters;

/**
 * La zona de un centro es su equipo de orientación de zona, que dice el
 * catálogo de centros (ADR-0004, adenda). Quien coordina pega tres listas:
 * «zona; correo» dice quién ve la zona —el profesional es la cuenta del sitio
 * que tiene ese correo—, «código de centro; correo» dice qué profesional
 * atiende cada centro y es a quien se avisa (ADR-0011), y «código de centro;
 * zona» corrige o completa lo que el catálogo no dice.
 *
 * Lo que va tras «#» es un comentario: no cuenta, pero se conserva, porque el
 * texto se guarda tal como se pegó (para agrupar por equipo o anotar algo).
 */
final class Zones {

	public const OPTION_CENTRES = 'pse_centre_zones';

	public const OPTION_STAFF = 'pse_zone_staff';

	public const OPTION_CENTRE_STAFF = 'pse_centre_staff';

	public const OPTION_TEXTS = 'pse_zone_lists_text';

	public const OPTION_HISTORY = 'pse_zone_lists_history';

	/**
	 * How many replaced versions the history keeps.
	 */
	public const HISTORY_SIZE = 20;

	/**
	 * The pasted lists, by form field.
	 */
	public const FIELDS = array( 'pse_centres', 'pse_staff', 'pse_centre_staff' );

	/**
	 * Zone of each centre, code => zone.
	 *
	 * @return array<string, string>
	 */
	public static function centres(): array {
		$raw = get_option( self::OPTION_CENTRES, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Who attends each zone, zone => emails.
	 *
	 * @return array<string, string[]>
	 */
	public static function staff(): array {
		$raw = get_option( self::OPTION_STAFF, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Who attends each centre, code => emails.
	 *
	 * @return array<string, string[]>
	 */
	public static function centre_staff(): array {
		$raw = get_option( self::OPTION_CENTRE_STAFF, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Emails to notify of a request from a centre.
	 *
	 * Si el centro tiene profesional asignado, solo a quien lo atiende; si no,
	 * a toda su zona, para que la solicitud no se quede sin aviso (ADR-0011).
	 *
	 * @param string $code Centre code.
	 * @param string $zone Zone of the request.
	 * @return string[]
	 */
	public static function recipients( string $code, string $zone ): array {
		$assigned = self::centre_staff()[ trim( $code ) ] ?? array();
		return is_array( $assigned ) && $assigned ? array_values( $assigned ) : self::emails( $zone );
	}

	/**
	 * Zone of a centre, or '' when neither the list nor the catalogue says.
	 *
	 * Manda la lista pegada; sin ella, el equipo de zona del catálogo.
	 *
	 * @param string $code Centre code.
	 * @return string
	 */
	public static function of_centre( string $code ): string {
		$code   = trim( $code );
		$pasted = (string) ( self::centres()[ $code ] ?? '' );
		if ( '' !== $pasted ) {
			return $pasted;
		}
		return self::label( (string) ( CentreCatalogue::find( $code )['eoep'] ?? '' ) );
	}

	/**
	 * How a zone reads: a centre code of the catalogue becomes its name.
	 *
	 * Así una zona se puede escribir por el código de su equipo o por su
	 * nombre, y se guarda siempre igual.
	 *
	 * @param string $zone Zone, as a name or as the 8-digit code of its team.
	 * @return string
	 */
	public static function label( string $zone ): string {
		$zone = trim( $zone );
		if ( ! preg_match( '/^\d{8}$/', $zone ) ) {
			return $zone;
		}
		return (string) ( CentreCatalogue::find( $zone )['name'] ?? $zone );
	}

	/**
	 * The zones the catalogue knows: the teams its centres belong to.
	 *
	 * @return string[]
	 */
	public static function from_catalogue(): array {
		$codes = array();
		foreach ( CentreCatalogue::all() as $centre ) {
			$eoep = (string) ( $centre['eoep'] ?? '' );
			if ( '' !== $eoep ) {
				$codes[ $eoep ] = true;
			}
		}
		return array_map( array( self::class, 'label' ), array_map( 'strval', array_keys( $codes ) ) );
	}

	/**
	 * Every known zone, sorted.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		$zones = array_unique( array_merge( self::from_catalogue(), array_values( self::centres() ), array_keys( self::staff() ) ) );
		sort( $zones, SORT_NATURAL | SORT_FLAG_CASE );
		return array_values( array_map( 'strval', $zones ) );
	}

	/**
	 * Emails to notify for a zone.
	 *
	 * @param string $zone Zone.
	 * @return string[]
	 */
	public static function emails( string $zone ): array {
		$emails = self::staff()[ $zone ] ?? array();
		return is_array( $emails ) ? array_values( $emails ) : array();
	}

	/**
	 * Zones an email attends.
	 *
	 * @param string $email Email of the account.
	 * @return string[]
	 */
	public static function of_email( string $email ): array {
		$email = strtolower( trim( $email ) );
		$out   = array();
		if ( '' === $email ) {
			return $out;
		}
		foreach ( self::staff() as $zone => $emails ) {
			if ( in_array( $email, (array) $emails, true ) ) {
				$out[] = (string) $zone;
			}
		}
		return $out;
	}

	/**
	 * Centres an email attends one by one, from «Profesional de cada centro».
	 *
	 * Un centro asignado da ese centro, no su zona entera: quien tiene un
	 * centro de otro equipo no ve las solicitudes del resto de ese equipo.
	 *
	 * @param string $email Email of the account.
	 * @return string[] Centre codes.
	 */
	public static function centres_of_email( string $email ): array {
		$email = strtolower( trim( $email ) );
		$out   = array();
		if ( '' === $email ) {
			return $out;
		}
		foreach ( self::centre_staff() as $code => $emails ) {
			if ( in_array( $email, (array) $emails, true ) ) {
				$out[] = (string) $code;
			}
		}
		return $out;
	}

	/**
	 * Whether an email attends anything: a zone or a centre.
	 *
	 * @param string $email Email of the account.
	 * @return bool
	 */
	public static function listed( string $email ): bool {
		return array() !== self::of_email( $email ) || array() !== self::centres_of_email( $email );
	}

	/**
	 * Split a pasted list into pairs: one per line, separated by «;», tab or «,».
	 *
	 * Lo que sigue a «#» es un comentario y no cuenta.
	 *
	 * @param string $text Pasted text.
	 * @return array<int, array{0:string, 1:string}>
	 */
	private static function pairs( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line  = explode( '#', (string) $line, 2 )[0];
			$parts = preg_split( '/\s*[;\t,]\s*/', trim( $line ), 2 );
			if ( is_array( $parts ) && 2 === count( $parts ) && '' !== $parts[0] && '' !== trim( $parts[1] ) ) {
				$out[] = array( $parts[0], trim( $parts[1] ) );
			}
		}
		return $out;
	}

	/**
	 * Read «code; zone» lines.
	 *
	 * @param string $text Pasted text.
	 * @return array<string, string> Code => zone. Lines without an 8-digit code are dropped.
	 */
	public static function parse_centres( string $text ): array {
		$out = array();
		foreach ( self::pairs( $text ) as $pair ) {
			if ( preg_match( '/^\d{8}$/', $pair[0] ) ) {
				$out[ $pair[0] ] = sanitize_text_field( self::label( $pair[1] ) );
			}
		}
		return $out;
	}

	/**
	 * Read «zone; email» lines.
	 *
	 * @param string $text Pasted text.
	 * @return array<string, string[]> Zone => emails. Lines without a valid email are dropped.
	 */
	public static function parse_staff( string $text ): array {
		$out = array();
		foreach ( self::pairs( $text ) as $pair ) {
			$zone  = sanitize_text_field( self::label( $pair[0] ) );
			$email = strtolower( sanitize_email( $pair[1] ) );
			if ( '' !== $zone && is_email( $email ) && ! in_array( $email, $out[ $zone ] ?? array(), true ) ) {
				$out[ $zone ][] = $email;
			}
		}
		return $out;
	}

	/**
	 * Read «code; email» lines.
	 *
	 * @param string $text Pasted text.
	 * @return array<string, string[]> Code => emails. Lines without an 8-digit code or a valid email are dropped.
	 */
	public static function parse_centre_staff( string $text ): array {
		$out = array();
		foreach ( self::pairs( $text ) as $pair ) {
			$email = strtolower( sanitize_email( $pair[1] ) );
			if ( preg_match( '/^\d{8}$/', $pair[0] ) && is_email( $email ) && ! in_array( $email, $out[ $pair[0] ] ?? array(), true ) ) {
				$out[ $pair[0] ][] = $email;
			}
		}
		return $out;
	}

	/**
	 * Store the lists, and the text they were pasted from.
	 *
	 * @param array<string, string>   $centres      Code => zone.
	 * @param array<string, string[]> $staff        Zone => emails.
	 * @param array<string, string[]> $centre_staff Code => emails.
	 * @param array<string, string>   $texts        Form field => pasted text, comments included.
	 * @return void
	 */
	public static function save( array $centres, array $staff, array $centre_staff = array(), array $texts = array() ): void {
		update_option( self::OPTION_CENTRES, $centres, false );
		update_option( self::OPTION_STAFF, $staff, false );
		update_option( self::OPTION_CENTRE_STAFF, $centre_staff, false );
		$texts = array_intersect_key( array_map( 'sanitize_textarea_field', array_map( 'strval', $texts ) ), array_flip( self::FIELDS ) );
		if ( $texts ) {
			update_option( self::OPTION_TEXTS, $texts, false );
		} else {
			delete_option( self::OPTION_TEXTS );
		}
	}

	/**
	 * A list as it was pasted, comments included; rebuilt from the data when there is no text.
	 *
	 * @param string $field Form field of the list.
	 * @return string
	 */
	public static function text( string $field ): string {
		$texts = get_option( self::OPTION_TEXTS, array() );
		if ( is_array( $texts ) && isset( $texts[ $field ] ) ) {
			return (string) $texts[ $field ];
		}
		if ( 'pse_staff' === $field ) {
			return self::staff_text();
		}
		return 'pse_centre_staff' === $field ? self::centre_staff_text() : self::centres_text();
	}

	/**
	 * The centre staff list, rebuilt from the data.
	 *
	 * @return string
	 */
	public static function centre_staff_text(): string {
		$lines = array();
		foreach ( self::centre_staff() as $code => $emails ) {
			foreach ( (array) $emails as $email ) {
				$lines[] = $code . '; ' . $email;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * The centres list, rebuilt from the data.
	 *
	 * @return string
	 */
	public static function centres_text(): string {
		$lines = array();
		foreach ( self::centres() as $code => $zone ) {
			$lines[] = $code . '; ' . $zone;
		}
		return implode( "\n", $lines );
	}

	/**
	 * The staff list, rebuilt from the data.
	 *
	 * @return string
	 */
	public static function staff_text(): string {
		$lines = array();
		foreach ( self::staff() as $zone => $emails ) {
			foreach ( (array) $emails as $email ) {
				$lines[] = $zone . '; ' . $email;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Every list of the «Zonas» screen as it reads now, form field => text.
	 *
	 * @return array<string, string>
	 */
	public static function lists(): array {
		$out = array();
		foreach ( self::FIELDS as $field ) {
			$out[ $field ] = self::text( $field );
		}
		$out[ Requesters::FIELD ] = Requesters::text();
		return $out;
	}

	/**
	 * The replaced versions, newest first.
	 *
	 * Cada entrada es la versión que se sustituyó, con quién la sustituyó y
	 * cuándo: la primera dice, por tanto, quién hizo el último cambio.
	 *
	 * @return array<int, array{user_id:int, user:string, time:int, texts:array<string, string>}>
	 */
	public static function history(): array {
		$raw = get_option( self::OPTION_HISTORY, array() );
		return is_array( $raw ) ? array_values( $raw ) : array();
	}

	/**
	 * Non-blank lines of a list.
	 *
	 * @param string $text List.
	 * @return int
	 */
	public static function lines( string $text ): int {
		return count( array_filter( array_map( 'trim', (array) preg_split( '/\R/', $text ) ), 'strlen' ) );
	}

	/**
	 * Lists that would be left empty or with less than half their lines.
	 *
	 * Es el aviso que pide confirmación antes de guardar: un guardado con una
	 * lista vaciada por error deja sin ver las solicitudes a quien las atiende.
	 *
	 * @param array<string, string> $texts Form field => new text.
	 * @return string[] Form fields.
	 */
	public static function shrunk( array $texts ): array {
		$current = self::lists();
		$out     = array();
		foreach ( $texts as $field => $text ) {
			$before = self::lines( (string) ( $current[ $field ] ?? '' ) );
			if ( $before > 0 && self::lines( (string) $text ) * 2 < $before ) {
				$out[] = (string) $field;
			}
		}
		return $out;
	}

	/**
	 * Store the lists of the «Zonas» screen, keeping the version they replace.
	 *
	 * Una lista que no llega se queda como estaba.
	 *
	 * @param array<string, string> $texts Form field => pasted text.
	 * @return bool Whether anything changed.
	 */
	public static function store( array $texts ): bool {
		$current = self::lists();
		$new     = array();
		foreach ( $current as $field => $text ) {
			$new[ $field ] = isset( $texts[ $field ] ) ? sanitize_textarea_field( (string) $texts[ $field ] ) : $text;
		}
		$texts = $new;
		if ( $texts === $current ) {
			return false;
		}
		$user    = wp_get_current_user();
		$history = self::history();
		array_unshift(
			$history,
			array(
				'user_id' => (int) $user->ID,
				'user'    => (string) $user->user_login,
				'time'    => time(),
				'texts'   => $current,
			)
		);
		update_option( self::OPTION_HISTORY, array_slice( $history, 0, self::HISTORY_SIZE ), false );
		self::save(
			self::parse_centres( $texts['pse_centres'] ),
			self::parse_staff( $texts['pse_staff'] ),
			self::parse_centre_staff( $texts['pse_centre_staff'] ),
			array_intersect_key( $texts, array_flip( self::FIELDS ) )
		);
		Requesters::save( $texts[ Requesters::FIELD ] );
		return true;
	}
}
