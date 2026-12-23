<?php
/**
 * Who may do what: the single guard of the application.
 *
 * @package Pse
 */

namespace Pse\Access;

use Pse\Centre\CentreCatalogue;
use Pse\Centre\Zones;
use Pse\PostType\Requests;

/**
 * Un perfil por cada quién y una capacidad por cada cosa que se hace (ADR-0005). El centro
 * de quien solicita sale de su cuenta, nunca del formulario, y sin centro no se
 * solicita ni se ve nada. Esconder algo en un listado no es protegerlo: todo lo
 * que se pinta o se cambia pasa antes por esta clase.
 */
final class Access {

	public const CAP_REQUEST = 'pse_request_intervention';
	public const CAP_ATTEND  = 'pse_attend_requests';
	public const CAP_OVERSEE = 'pse_oversee_requests';
	public const CAP_ZONES   = 'pse_manage_zones';
	public const CAP_SUBJECT = 'pse_correct_subject';
	public const CAP_APP     = 'pse_manage_app';

	/**
	 * User option marking that the zones list gave the psychologist role.
	 */
	public const OPTION_ROLE_FROM_ZONES = 'pse_role_from_zones';

	/**
	 * User option marking that the list of authorised people gave the requester role.
	 */
	public const OPTION_ROLE_FROM_REQUESTERS = 'pse_role_from_requesters';

	/**
	 * Capabilities of each role.
	 *
	 * El filtro `pse_role_caps` deja a quien despliega dárselas a un rol que ya
	 * tenga —el de las direcciones de centro que crea su inicio de sesión—.
	 *
	 * @return array<string, string[]>
	 */
	public static function role_caps(): array {
		$map = array(
			'pse_school_head'    => array( self::CAP_REQUEST ),
			'pse_psychologist'   => array( self::CAP_ATTEND ),
			'pse_coordinator'    => array( self::CAP_OVERSEE, self::CAP_ZONES ),
			'pse_subject_editor' => array( self::CAP_SUBJECT ),
			'administrator'      => array( self::CAP_REQUEST, self::CAP_ATTEND, self::CAP_OVERSEE, self::CAP_ZONES, self::CAP_SUBJECT, self::CAP_APP ),
		);

		/**
		 * Filters which role holds which application capability.
		 *
		 * @param array<string, string[]> $map Role slug => capabilities.
		 */
		return (array) apply_filters( 'pse_role_caps', $map );
	}

	/**
	 * Give each role its capabilities. Additive and idempotent.
	 *
	 * @return void
	 */
	public static function grant_caps_to_roles(): void {
		$known = array( self::CAP_REQUEST, self::CAP_ATTEND, self::CAP_OVERSEE, self::CAP_ZONES, self::CAP_SUBJECT, self::CAP_APP );
		foreach ( self::role_caps() as $slug => $caps ) {
			$role = get_role( (string) $slug );
			if ( ! $role ) {
				continue;
			}
			foreach ( array_intersect( (array) $caps, $known ) as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Let whoever is in the zones list attend, even without the role.
	 *
	 * Así una baja la resuelve la coordinación desde «Zonas»: cambia el correo
	 * de quien está de baja por el de quien la sustituye, y esa cuenta atiende
	 * sin que la administración le dé el perfil. Solo atender: lo demás sigue
	 * saliendo del rol.
	 *
	 * @param array<string, bool> $allcaps Capabilities the user has.
	 * @param string[]            $caps    Capabilities being checked.
	 * @param array<int, mixed>   $args    Arguments of the check.
	 * @param \WP_User            $user    User.
	 * @return array<string, bool>
	 */
	public static function attend_by_zones_list( array $allcaps, array $caps, array $args, \WP_User $user ): array {
		if ( in_array( self::CAP_ATTEND, $caps, true ) && empty( $allcaps[ self::CAP_ATTEND ] ) && Zones::listed( (string) $user->user_email ) ) {
			$allcaps[ self::CAP_ATTEND ] = true;
		}
		return $allcaps;
	}

	/**
	 * Let whoever is in the list of authorised people request, even without the role.
	 *
	 * Como con «Zonas»: el alta y la baja las hace la coordinación desde la
	 * lista, sin pasar por Usuarios (ADR-0012). Solo solicitar, y por el centro
	 * que dice la lista.
	 *
	 * @param array<string, bool> $allcaps Capabilities the user has.
	 * @param string[]            $caps    Capabilities being checked.
	 * @param array<int, mixed>   $args    Arguments of the check.
	 * @param \WP_User            $user    User.
	 * @return array<string, bool>
	 */
	public static function request_by_list( array $allcaps, array $caps, array $args, \WP_User $user ): array {
		if ( in_array( self::CAP_REQUEST, $caps, true ) && empty( $allcaps[ self::CAP_REQUEST ] ) && '' !== Requesters::code_of( (int) $user->ID ) ) {
			$allcaps[ self::CAP_REQUEST ] = true;
		}
		return $allcaps;
	}

	/**
	 * Give the psychologist role to whoever is in the zones list, and take it
	 * back when they leave it.
	 *
	 * El permiso para atender ya sale de la lista (`attend_by_zones_list`);
	 * el perfil es para que en Usuarios se vea quién es quién. Se aplica al
	 * entrar, cuando la cuenta existe seguro. Solo se quita el perfil que dio
	 * la lista: el dado a mano en Usuarios no se toca. La marca va en una
	 * opción de usuario porque es de este sitio (ADR-0008, ADR-0010).
	 *
	 * @return void
	 */
	public static function sync_zone_role(): void {
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			self::sync_role( $user, 'pse_psychologist', Zones::listed( (string) $user->user_email ), self::OPTION_ROLE_FROM_ZONES );
		}
	}

	/**
	 * Give the requester role to whoever is in the list of authorised people,
	 * and take it back when they leave it (ADR-0012).
	 *
	 * @return void
	 */
	public static function sync_requester_role(): void {
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			$in_list = '' !== Requesters::code_of( (int) $user->ID );
			self::sync_role( $user, 'pse_school_head', $in_list, self::OPTION_ROLE_FROM_REQUESTERS );
		}
	}

	/**
	 * Add a role when a list names the account; remove it when it no longer
	 * does, but only if the list gave it.
	 *
	 * @param \WP_User $user    User.
	 * @param string   $role    Role slug.
	 * @param bool     $in_list Whether the list names the account.
	 * @param string   $option  User option marking that the list gave the role.
	 * @return void
	 */
	private static function sync_role( \WP_User $user, string $role, bool $in_list, string $option ): void {
		$marked = (bool) get_user_option( $option, $user->ID );
		$has    = in_array( $role, (array) $user->roles, true );

		if ( $in_list && ! $has ) {
			$user->add_role( $role );
			update_user_option( $user->ID, $option, 1 );
		} elseif ( ! $in_list && $marked ) {
			if ( $has ) {
				$user->remove_role( $role );
			}
			delete_user_option( $user->ID, $option );
		}
	}

	/**
	 * Code of the centre whose shared account is in use, or ''.
	 *
	 * Cada centro tiene una cuenta propia cuyo usuario, o la parte de su
	 * correo antes de la arroba, es su código. Esa cuenta no es de nadie: no
	 * solicita (instrucción de quién solicita, ADR-0010), pero se le dice por
	 * qué. Solo cuenta si el código está en el catálogo.
	 *
	 * @param int $user_id User; 0 is the current one.
	 * @return string
	 */
	public static function centre_account_code( int $user_id = 0 ): string {
		$user = get_userdata( $user_id ? $user_id : get_current_user_id() );
		if ( ! $user ) {
			return '';
		}
		$email = (string) $user->user_email;
		foreach ( array( (string) $user->user_login, (string) strtok( $email, '@' ) ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( preg_match( '/^\d{8}$/', $candidate ) && null !== CentreCatalogue::find( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Centre code of a user, or '' when the account has none.
	 *
	 * @param int $user_id User; 0 is the current one.
	 * @return string
	 */
	public static function centre_code( int $user_id = 0 ): string {
		$user_id = $user_id ? $user_id : get_current_user_id();

		// Manda la lista de personas autorizadas: quien delega dice por qué centro se solicita (ADR-0012).
		$listed = Requesters::code_of( $user_id );
		if ( '' !== $listed ) {
			return $listed;
		}

		/**
		 * Filters the user meta key that holds the centre code.
		 *
		 * @param string $key Meta key.
		 */
		$key  = (string) apply_filters( 'pse_centre_code_meta_key', 'pse_centre_code' );
		$code = trim( (string) get_user_meta( $user_id, $key, true ) );
		return preg_match( '/^\d{8}$/', $code ) ? $code : '';
	}

	/**
	 * Zones a user attends: those listed with the email of the account.
	 *
	 * @param int $user_id User; 0 is the current one.
	 * @return string[]
	 */
	public static function zones( int $user_id = 0 ): array {
		$user = get_userdata( $user_id ? $user_id : get_current_user_id() );
		return $user ? Zones::of_email( (string) $user->user_email ) : array();
	}

	/**
	 * Centres a user attends one by one, outside the zones list.
	 *
	 * @param int $user_id User; 0 is the current one.
	 * @return string[] Centre codes.
	 */
	public static function centres( int $user_id = 0 ): array {
		$user = get_userdata( $user_id ? $user_id : get_current_user_id() );
		return $user ? Zones::centres_of_email( (string) $user->user_email ) : array();
	}

	/**
	 * Whether a user may see a request.
	 *
	 * @param \WP_Post $post    Request.
	 * @param int      $user_id User; 0 is the current one.
	 * @return bool
	 */
	public static function can_view( \WP_Post $post, int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( Requests::TYPE !== $post->post_type || ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, self::CAP_OVERSEE ) ) {
			return true;
		}
		if ( self::attends( $post, $user_id ) ) {
			return true;
		}
		$centre = self::centre_code( $user_id );
		return user_can( $user_id, self::CAP_REQUEST ) && '' !== $centre && (string) get_post_meta( $post->ID, Requests::CENTRE_CODE, true ) === $centre;
	}

	/**
	 * Whether a user may change the state of a request.
	 *
	 * Solo quien atiende la zona; la administración, cualquiera.
	 *
	 * @param \WP_Post $post    Request.
	 * @param int      $user_id User; 0 is the current one.
	 * @return bool
	 */
	public static function can_set_status( \WP_Post $post, int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( Requests::TYPE !== $post->post_type || ! $user_id ) {
			return false;
		}
		return user_can( $user_id, 'manage_options' ) || self::attends( $post, $user_id );
	}

	/**
	 * Whether a user may correct the subject of a request.
	 *
	 * Solo quien ve todas y además tiene permiso para corregirlo: coordinar no
	 * basta (ADR-0005, adenda).
	 *
	 * @param \WP_Post $post    Request.
	 * @param int      $user_id User; 0 is the current one.
	 * @return bool
	 */
	public static function can_set_subject( \WP_Post $post, int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		return Requests::TYPE === $post->post_type && $user_id && user_can( $user_id, self::CAP_OVERSEE ) && user_can( $user_id, self::CAP_SUBJECT );
	}

	/**
	 * Whether the request is in one of the zones the user attends.
	 *
	 * @param \WP_Post $post    Request.
	 * @param int      $user_id User.
	 * @return bool
	 */
	private static function attends( \WP_Post $post, int $user_id ): bool {
		if ( ! user_can( $user_id, self::CAP_ATTEND ) ) {
			return false;
		}
		$zone   = (string) get_post_meta( $post->ID, Requests::ZONE, true );
		$centre = (string) get_post_meta( $post->ID, Requests::CENTRE_CODE, true );
		return ( '' !== $zone && in_array( $zone, self::zones( $user_id ), true ) )
			|| ( '' !== $centre && in_array( $centre, self::centres( $user_id ), true ) );
	}
}
