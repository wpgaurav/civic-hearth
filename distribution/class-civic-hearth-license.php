<?php
/**
 * License-gated updates for the Civic Hearth theme downloaded from GauravTiwari.org.
 * Included only in the direct-download distribution, never WordPress.org builds.
 * The key gates theme updates only; every theme feature works without it.
 *
 * @package Civic_Hearth
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Civic_Hearth_License', false ) ) {
	return;
}

final class Civic_Hearth_License {
	const SLUG          = 'civic-hearth';
	const PRODUCT_ID    = 1189180;
	const SERVER        = 'https://gauravtiwari.org/';
	const ACCOUNT       = 'https://gauravtiwari.org/account/licenses/';
	const OPTION        = 'civic_hearth_license';
	const UPDATE_CACHE  = 'civic_hearth_license_update';
	const RELEASE_CACHE = 'civic_hearth_release';
	const NOTICE        = 'civic_hearth_license_notice';
	const CRON          = 'civic_hearth_license_check';
	const PAGE          = 'civic-hearth-license';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_civic_hearth_license', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'reminder' ) );
		add_filter( 'pre_set_site_transient_update_themes', array( __CLASS__, 'updates' ) );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'refuse_download' ), 10, 4 );
		add_filter( 'auto_update_theme', array( __CLASS__, 'auto_update' ), 20, 2 );
		add_filter( 'wp_prepare_themes_for_js', array( __CLASS__, 'themes_screen' ) );
		add_action( 'in_theme_update_message-' . self::SLUG, array( __CLASS__, 'network_row' ) );
		add_action( 'admin_footer-update-core.php', array( __CLASS__, 'updates_row' ) );
		add_action( self::CRON, array( __CLASS__, 'check' ) );
		add_action( 'switch_theme', array( __CLASS__, 'unschedule' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	private static function version() {
		return (string) wp_get_theme( self::SLUG )->get( 'Version' );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function state() {
		$data = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $data ) ? $data : array(),
			array(
				'key'             => '',
				'status'          => 'unregistered',
				'activation_hash' => '',
				'expires'         => '',
				'checked_at'      => 0,
			)
		);
	}

	private static function save( $data ) {
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Call the FluentCart license API. $identify adds the site address; the public release
	 * lookup for unlicensed sites leaves it out and sends only the product and installed version.
	 *
	 * @param string $action   API action.
	 * @param array  $params   Request fields.
	 * @param bool   $identify Send this site's address.
	 * @return array|WP_Error
	 */
	private static function request( $action, $params, $identify = true ) {
		if ( ! in_array( $action, array( 'activate_license', 'check_license', 'deactivate_license', 'get_license_version' ), true ) ) {
			return new WP_Error( 'civic_hearth_license_action', __( 'Unsupported license request.', 'civic-hearth' ) );
		}
		$body = array(
			'item_id'         => self::PRODUCT_ID,
			'current_version' => self::version(),
		);
		if ( $identify ) {
			$body['site_url'] = home_url( '/' );
		}
		$response = wp_remote_post(
			add_query_arg( 'fluent-cart', $action, self::SERVER ),
			array(
				'timeout'             => 15,
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => 131072,
				'body'                => array_merge( $body, $params ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'civic_hearth_license_connection', __( 'Could not reach the license server. Your saved license has been kept.', 'civic-hearth' ) );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 422 === $code && is_array( $data ) && ! empty( $data['error_type'] ) ) {
			$messages = array(
				'license_not_found'  => __( 'This license key was not found. Copy it again from your GauravTiwari.org account.', 'civic-hearth' ),
				'key_mismatch'       => __( 'This key belongs to another product. Enter your Civic Hearth theme license key.', 'civic-hearth' ),
				'license_not_active' => __( 'This license is inactive. Contact support from your GauravTiwari.org account.', 'civic-hearth' ),
				'license_expired'    => __( 'This license has expired. Get a new free key from the Civic Hearth theme page.', 'civic-hearth' ),
			);
			return new WP_Error( 'civic_hearth_license_invalid', $messages[ $data['error_type'] ] ?? __( 'This key could not be verified for the Civic Hearth theme.', 'civic-hearth' ) );
		}
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			return new WP_Error( 'civic_hearth_license_response', __( 'The license server could not verify this request. Please try again.', 'civic-hearth' ) );
		}
		return $data;
	}

	private static function status( $data ) {
		$status = $data['status'] ?? $data['license'] ?? 'invalid';
		if ( isset( $data['success'] ) && ! $data['success'] && 'valid' === $status ) {
			return 'invalid';
		}
		return in_array( $status, array( 'valid', 'expired', 'disabled', 'invalid', 'inactive', 'unregistered' ), true ) ? $status : 'invalid';
	}

	public static function activate( $key ) {
		$key = trim( sanitize_text_field( $key ) );
		if ( '' === $key || strlen( $key ) > 512 ) {
			return new WP_Error( 'civic_hearth_license_key', __( 'Enter a valid license key.', 'civic-hearth' ) );
		}
		if ( ! empty( self::state()['key'] ) ) {
			return new WP_Error( 'civic_hearth_license_existing', __( 'Deactivate the saved license before activating a different key.', 'civic-hearth' ) );
		}
		$data = self::request( 'activate_license', array( 'license_key' => $key ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['success'] ) || 'valid' !== self::status( $data ) || empty( $data['activation_hash'] ) ) {
			return new WP_Error( 'civic_hearth_license_invalid', __( 'This key could not be activated for the Civic Hearth theme.', 'civic-hearth' ) );
		}
		self::save(
			array(
				'key'             => $key,
				'status'          => 'valid',
				'activation_hash' => sanitize_text_field( $data['activation_hash'] ),
				'expires'         => sanitize_text_field( $data['expiration_date'] ?? '' ),
				'checked_at'      => time(),
			)
		);
		self::clear_update();
		return true;
	}

	public static function check() {
		$state = self::state();
		if ( empty( $state['key'] ) ) {
			return new WP_Error( 'civic_hearth_license_missing', __( 'No license key is saved.', 'civic-hearth' ) );
		}
		$params = $state['activation_hash'] ? array( 'activation_hash' => $state['activation_hash'] ) : array( 'license_key' => $state['key'] );
		$data   = self::request( 'check_license', $params );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$state['status']     = self::status( $data );
		$state['checked_at'] = time();
		if ( isset( $data['expiration_date'] ) ) {
			$state['expires'] = sanitize_text_field( $data['expiration_date'] );
		}
		self::save( $state );
		self::clear_update();
		return 'valid' === $state['status'] ? true : new WP_Error( 'civic_hearth_license_status', __( 'The saved license is not currently valid. The theme keeps working; updates are paused.', 'civic-hearth' ) );
	}

	public static function deactivate() {
		$state = self::state();
		if ( empty( $state['key'] ) ) {
			return new WP_Error( 'civic_hearth_license_missing', __( 'No license key is saved.', 'civic-hearth' ) );
		}
		$data = self::request(
			'deactivate_license',
			array(
				'license_key'     => $state['key'],
				'activation_hash' => $state['activation_hash'],
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['success'] ) ) {
			return new WP_Error( 'civic_hearth_license_deactivate', __( 'The server could not deactivate this website. Your saved key has been kept so you can retry.', 'civic-hearth' ) );
		}
		delete_option( self::OPTION );
		self::clear_update();
		return true;
	}

	/**
	 * Drop cached releases and rebuild this theme's update entry, so it matches the license
	 * state right away. Saving the update_themes transient runs updates() again.
	 */
	private static function clear_update() {
		delete_transient( self::UPDATE_CACHE );
		delete_transient( self::RELEASE_CACHE );
		$cache = get_site_transient( 'update_themes' );
		if ( is_object( $cache ) && ! empty( $cache->checked[ self::SLUG ] ) ) {
			unset( $cache->response[ self::SLUG ], $cache->no_update[ self::SLUG ] );
			set_site_transient( 'update_themes', $cache );
		} elseif ( function_exists( 'wp_update_themes' ) ) {
			wp_update_themes();
		}
	}

	/**
	 * A valid saved key that has not passed its expiry date.
	 *
	 * @return bool
	 */
	private static function licensed() {
		$state   = self::state();
		$expires = $state['expires'] && 'lifetime' !== $state['expires'] ? strtotime( $state['expires'] ) : false;
		return 'valid' === $state['status'] && '' !== $state['key'] && ! ( $expires && $expires < time() );
	}

	/**
	 * The latest release. With an active license it carries a signed package; without one
	 * it carries only the public facts: version and changelog.
	 *
	 * @param bool $licensed Whether this site has an active license.
	 * @return array|WP_Error
	 */
	private static function release( $licensed ) {
		$cache = $licensed ? self::UPDATE_CACHE : self::RELEASE_CACHE;
		$data  = get_transient( $cache );
		if ( false !== $data ) {
			return $data;
		}
		if ( $licensed ) {
			$state  = self::state();
			$params = $state['activation_hash'] ? array( 'activation_hash' => $state['activation_hash'] ) : array( 'license_key' => $state['key'] );
			$data   = self::request( 'get_license_version', $params );
		} else {
			$data = self::request( 'get_license_version', array(), false );
		}
		if ( ! is_wp_error( $data ) ) {
			set_transient( $cache, $data, 4 * HOUR_IN_SECONDS );
		}
		return $data;
	}

	/**
	 * Why an update cannot be installed here, as plain text for update rows and upgrader errors.
	 *
	 * @return string
	 */
	private static function locked_message() {
		return self::licensed()
			? __( 'Your Civic Hearth license could not be confirmed for this update. Check it under Appearance > Civic Hearth License.', 'civic-hearth' )
			: __( 'Activate your Civic Hearth license to update. Add your free key under Appearance > Civic Hearth License.', 'civic-hearth' );
	}

	/**
	 * Offer new versions to WordPress. Every site sees them; only an active license gets a package.
	 *
	 * @param object $transient update_themes transient.
	 * @return object
	 */
	public static function updates( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked[ self::SLUG ] ) ) {
			return $transient;
		}
		$licensed = self::licensed();
		$data     = self::release( $licensed );
		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			return $transient;
		}
		$version = $data['new_version'] ?? '';
		if ( ! is_string( $version ) || ! preg_match( '/^\d+(?:\.\d+){1,3}(?:-(?:alpha|beta|rc)\.\d+)?$/D', $version ) || ! version_compare( $version, self::version(), '>' ) ) {
			unset( $transient->response[ self::SLUG ] );
			return $transient;
		}
		$package = '';
		if ( $licensed && 'valid' === ( $data['license_status'] ?? '' ) && ! empty( $data['package'] ) ) {
			$url = esc_url_raw( $data['package'] );
			if ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ) {
				$package = $url;
			}
		}
		$entry = array(
			'theme'        => self::SLUG,
			'new_version'  => $version,
			'url'          => 'https://gauravtiwari.org/product/civic-hearth/',
			'package'      => $package,
			'requires'     => sanitize_text_field( $data['requires'] ?? '6.7' ),
			'requires_php' => sanitize_text_field( $data['requires_php'] ?? '7.4' ),
		);
		if ( '' === $package ) {
			$entry['upgrade_notice'] = self::locked_message();
		}
		$transient->response[ self::SLUG ] = $entry;
		return $transient;
	}

	/**
	 * This theme's pending update entry, if WordPress has one.
	 *
	 * @return array
	 */
	private static function pending() {
		$cache = get_site_transient( 'update_themes' );
		$entry = is_object( $cache ) && isset( $cache->response[ self::SLUG ] ) ? (array) $cache->response[ self::SLUG ] : array();
		return ! empty( $entry['new_version'] ) && version_compare( $entry['new_version'], self::version(), '>' ) ? $entry : array();
	}

	/**
	 * Is a newer version listed without a package?
	 *
	 * @return bool
	 */
	private static function locked() {
		$entry = self::pending();
		return $entry && empty( $entry['package'] );
	}

	/**
	 * Stop the download of a package-less update with the license message instead of
	 * WordPress's "Update package not available".
	 *
	 * @param bool|WP_Error $reply      Short-circuit reply.
	 * @param string        $package    Package URL.
	 * @param object|null   $upgrader   Upgrader instance.
	 * @param array         $hook_extra Upgrade details.
	 * @return bool|WP_Error
	 */
	public static function refuse_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		if ( false !== $reply || ! empty( $package ) || ! is_array( $hook_extra ) || self::SLUG !== ( $hook_extra['theme'] ?? '' ) ) {
			return $reply;
		}
		return new WP_Error( 'civic_hearth_license_required', self::locked_message() );
	}

	/**
	 * Skip automatic updates that have no package.
	 *
	 * @param bool|null $update Whether to update.
	 * @param object    $item   Update offer.
	 * @return bool|null
	 */
	public static function auto_update( $update, $item ) {
		$item = (object) $item;
		return isset( $item->theme ) && self::SLUG === $item->theme && empty( $item->package ) ? false : $update;
	}

	/**
	 * The license line shown in update rows.
	 *
	 * @return string
	 */
	private static function locked_html() {
		return sprintf(
			'<strong>%s</strong> <a href="%s">%s</a>',
			esc_html__( 'Activate your Civic Hearth license to update.', 'civic-hearth' ),
			esc_url( admin_url( 'themes.php?page=' . self::PAGE ) ),
			esc_html__( 'Add your license key', 'civic-hearth' )
		);
	}

	/**
	 * Appearance > Themes: the update details say why there is no Update now button.
	 *
	 * @param array $themes Prepared themes.
	 * @return array
	 */
	public static function themes_screen( $themes ) {
		if ( isset( $themes[ self::SLUG ] ) && ! empty( $themes[ self::SLUG ]['hasUpdate'] ) && empty( $themes[ self::SLUG ]['hasPackage'] ) && self::locked() ) {
			$themes[ self::SLUG ]['update'] .= '<p>' . self::locked_html() . '</p>';
		}
		return $themes;
	}

	/**
	 * Network Admin > Themes update row.
	 */
	public static function network_row() {
		if ( self::locked() ) {
			echo ' ' . self::locked_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in locked_html().
		}
	}

	/**
	 * Dashboard > Updates prints no notice for theme rows, so add the license line to this theme's row.
	 */
	public static function updates_row() {
		if ( ! current_user_can( 'update_themes' ) || ! self::locked() ) {
			return;
		}
		?>
		<script>
		( function () {
			var box = document.querySelector( '#update-themes-table input[name="checked[]"][value="<?php echo esc_js( self::SLUG ); ?>"]' );
			var row = box && box.closest( 'tr' );
			var text = row && row.querySelector( '.plugin-title p' );
			if ( text ) {
				text.insertAdjacentHTML( 'beforeend', <?php echo wp_json_encode( '<br>' . self::locked_html() ); ?> );
			}
		}() );
		</script>
		<?php
	}

	public static function menu() {
		add_theme_page( __( 'Civic Hearth License', 'civic-hearth' ), __( 'Civic Hearth License', 'civic-hearth' ), 'edit_theme_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function reminder() {
		if ( ! current_user_can( 'edit_theme_options' ) || ! empty( self::state()['key'] ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'themes', 'update-core', 'dashboard' ), true ) ) {
			return;
		}
		$entry   = self::pending();
		$message = $entry
			/* translators: %s: new theme version */
			? sprintf( __( 'Civic Hearth %s is available. Activate your free license key to install it.', 'civic-hearth' ), $entry['new_version'] )
			: __( 'Activate your free Civic Hearth theme license key to receive theme updates.', 'civic-hearth' );
		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( $message ),
			esc_url( admin_url( 'themes.php?page=' . self::PAGE ) ),
			esc_html__( 'Add License Key', 'civic-hearth' )
		);
	}

	public static function handle() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'You cannot manage this theme license.', 'civic-hearth' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'civic_hearth_license' );
		$action = sanitize_key( wp_unslash( $_POST['license_action'] ?? '' ) );
		if ( 'activate' === $action ) {
			$result = self::activate( wp_unslash( $_POST['license_key'] ?? '' ) );
		} elseif ( 'check' === $action ) {
			$result = self::check();
		} elseif ( 'deactivate' === $action ) {
			$result = self::deactivate();
		} else {
			$result = new WP_Error( 'civic_hearth_license_action', __( 'Choose a license action.', 'civic-hearth' ) );
		}
		$labels  = array(
			'activate'   => __( 'License activated. Theme updates are on.', 'civic-hearth' ),
			'deactivate' => __( 'License deactivated on this website.', 'civic-hearth' ),
			'check'      => __( 'License verified.', 'civic-hearth' ),
		);
		$message = is_wp_error( $result ) ? $result->get_error_message() : $labels[ $action ];
		set_transient(
			self::NOTICE . '_' . get_current_user_id(),
			array(
				'error'   => is_wp_error( $result ),
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'themes.php?page=' . self::PAGE ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		$state  = self::state();
		$notice = get_transient( self::NOTICE . '_' . get_current_user_id() );
		delete_transient( self::NOTICE . '_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Civic Hearth License', 'civic-hearth' ); ?></h1>
			<?php if ( $notice ) : ?>
				<div class="notice <?php echo $notice['error'] ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Your free license key turns on theme updates. It is lifetime and works on any number of websites. The theme works fully without it.', 'civic-hearth' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Status', 'civic-hearth' ); ?></th><td><strong><?php echo esc_html( ucfirst( $state['status'] ) ); ?></strong></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Installed version', 'civic-hearth' ); ?></th><td><?php echo esc_html( self::version() ); ?></td></tr>
				<?php $latest = self::pending(); ?>
				<?php if ( $latest ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Latest version', 'civic-hearth' ); ?></th><td><?php echo esc_html( $latest['new_version'] ); ?>
						<?php if ( empty( $latest['package'] ) ) : ?>
							&middot; <?php esc_html_e( 'Activate your license to update.', 'civic-hearth' ); ?>
						<?php else : ?>
							&middot; <a href="<?php echo esc_url( admin_url( 'update-core.php' ) ); ?>"><?php esc_html_e( 'Update now', 'civic-hearth' ); ?></a>
						<?php endif; ?>
					</td></tr>
				<?php endif; ?>
				<tr><th scope="row"><?php esc_html_e( 'Website', 'civic-hearth' ); ?></th><td><?php echo esc_html( home_url( '/' ) ); ?></td></tr>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="civic_hearth_license">
				<?php wp_nonce_field( 'civic_hearth_license' ); ?>
				<?php if ( ! $state['key'] ) : ?>
					<p><label for="civic-hearth-license-key"><strong><?php esc_html_e( 'License key', 'civic-hearth' ); ?></strong></label></p>
					<p><input id="civic-hearth-license-key" name="license_key" type="password" class="regular-text" autocomplete="off" spellcheck="false" maxlength="512" required></p>
					<p class="description">
						<?php esc_html_e( 'Find your key under Licenses in your GauravTiwari.org account. It is sent securely to GauravTiwari.org to verify this website.', 'civic-hearth' ); ?>
						<a href="<?php echo esc_url( self::ACCOUNT ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open my licenses', 'civic-hearth' ); ?></a>
					</p>
					<p><button class="button button-primary" name="license_action" value="activate"><?php esc_html_e( 'Activate License', 'civic-hearth' ); ?></button></p>
				<?php else : ?>
					<p><?php esc_html_e( 'A license key is saved. It is hidden for security.', 'civic-hearth' ); ?></p>
					<p>
						<button class="button button-primary" name="license_action" value="check"><?php esc_html_e( 'Check License', 'civic-hearth' ); ?></button>
						<button class="button" name="license_action" value="deactivate"><?php esc_html_e( 'Deactivate License', 'civic-hearth' ); ?></button>
					</p>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}
}
