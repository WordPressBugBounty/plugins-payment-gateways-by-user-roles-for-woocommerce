<?php
/**
 * Opt-in consent and weekly reporting shared by Lite and Pro.
 *
 * @package pgur
 */

defined( 'ABSPATH' ) || exit;

final class Alg_WC_PGUR_Usage_Tracking {
	const CONSENT_OPTION = 'alg_wc_pgur_allow_usage_tracking';
	const EVENT          = 'alg_wc_pgur_send_usage_report';

	const INTERVAL       = 'alg_wc_pgur_weekly';
	const LAST_ACCEPTED  = 'alg_wc_pgur_usage_last_accepted';
	const CONSENT_ACTION = 'alg_wc_pgur_usage_choice';
	const ENDPOINT       = 'https://imaginate-solutions.com/?rest_route=/imaginate-usage/v1/usage';

	private $plugin_file;
	private $edition;
	private $version;

	public function __construct( $plugin_file, $edition, $version ) {
		$this->plugin_file = $plugin_file;
		$this->edition     = $edition;
		$this->version     = $version;

		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) );
		add_action( self::EVENT, array( $this, 'send_report' ) );
		add_action( 'add_option_' . self::CONSENT_OPTION, array( __CLASS__, 'sync_schedule' ), 10, 0 );
		add_action( 'update_option_' . self::CONSENT_OPTION, array( __CLASS__, 'sync_schedule' ), 10, 0 );
		add_action( 'delete_option_' . self::CONSENT_OPTION, array( __CLASS__, 'cancel_reports' ), 10, 0 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::CONSENT_OPTION, array( $this, 'validate_settings_choice' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'sync_schedule' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_notice_styles' ) );
			add_action( 'all_admin_notices', array( $this, 'show_notice' ) );
			add_action( 'admin_post_' . self::CONSENT_ACTION, array( $this, 'save_choice' ) );
		}
	}

	public static function add_schedule( $schedules ) {
		$schedules[ self::INTERVAL ] = array(
			'interval' => WEEK_IN_SECONDS,
			'display'  => __( 'Weekly Payment Gateways by User Roles usage report', 'payment-gateways-by-user-roles-for-woocommerce' ),
		);
		return $schedules;
	}

	public static function activate( $network_wide ) {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) );
		self::for_affected_sites( $network_wide, array( __CLASS__, 'sync_schedule' ) );
	}

	public static function deactivate( $network_wide ) {
		self::for_affected_sites( $network_wide, array( __CLASS__, 'cancel_reports' ) );
	}

	private static function for_affected_sites( $network_wide, $callback ) {
		if ( ! $network_wide || ! is_multisite() || ! function_exists( 'get_sites' ) ) {
			call_user_func( $callback );
			return;
		}

		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			call_user_func( $callback );
			restore_current_blog();
		}
	}

	public static function cancel_reports() {
		wp_clear_scheduled_hook( self::EVENT );
	}

	public static function sync_schedule() {
		$next = wp_next_scheduled( self::EVENT );
		if ( 'yes' !== get_option( self::CONSENT_OPTION ) ) {
			if ( false !== $next ) {
				self::cancel_reports();
			}
			return;
		}

		if ( false === $next ) {
			// Round simultaneous settings requests to the same first run.
			$now        = time();
			$interval   = 5 * MINUTE_IN_SECONDS;
			$first_run  = $now + $interval - ( $now % $interval );
			$last_sent  = (int) get_option( self::LAST_ACCEPTED, 0 );
			wp_schedule_event( max( $first_run, $last_sent + WEEK_IN_SECONDS ), self::INTERVAL, self::EVENT );
		}
	}

	/** Provide the opt-in checkbox on the WooCommerce General settings section. */
	public static function settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array();
		}

		return array(
			array(
				'title' => __( 'Usage Tracking', 'payment-gateways-by-user-roles-for-woocommerce' ),
				'id'    => 'alg_wc_pgur_usage_settings',
				'type'  => 'title',
			),
			array(
				'title'    => __( 'Allow Usage Tracking', 'payment-gateways-by-user-roles-for-woocommerce' ),
				'desc'     => __( 'Send weekly plugin and software version reports to Imaginate Solutions. Uncheck and save to stop reporting.', 'payment-gateways-by-user-roles-for-woocommerce' ),
				'id'       => self::CONSENT_OPTION,
				'default'  => 'no',
				'autoload' => false,
				'type'     => 'checkbox',
			),
			array(
				'id'   => 'alg_wc_pgur_usage_settings',
				'type' => 'sectionend',
			),
		);
	}

	/** Check the same request nonce WooCommerce uses to save its settings. */
	public function validate_settings_choice( $value ) {
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'woocommerce-settings' ) ) {
			return null;
		}
		return 'yes' === $value ? 'yes' : 'no';
	}

	private function should_show_notice() {
		return current_user_can( 'manage_options' ) && ! in_array( get_option( self::CONSENT_OPTION ), array( 'yes', 'no' ), true );
	}

	public function enqueue_notice_styles() {
		if ( $this->should_show_notice() ) {
			wp_enqueue_style( 'alg-wc-pgur-usage-notice', plugins_url( 'includes/css/usage-notice.css', $this->plugin_file ), array(), $this->version );
		}
	}

	public function show_notice() {
		if ( ! $this->should_show_notice() ) {
			return;
		}
		?>
		<div class="notice notice-info alg-wc-pgur-usage-notice" role="region" aria-labelledby="alg-wc-pgur-usage-title">
			<div class="alg-wc-pgur-usage-brand">
				<img src="<?php echo esc_url( plugins_url( 'includes/images/imaginate-solutions-logo.png', $this->plugin_file ) ); ?>" alt="<?php esc_attr_e( 'Imaginate Solutions', 'payment-gateways-by-user-roles-for-woocommerce' ); ?>" width="180" height="50">
			</div>
			<div>
				<h2 id="alg-wc-pgur-usage-title"><?php esc_html_e( 'Help improve Payment Gateways by User Roles for WooCommerce', 'payment-gateways-by-user-roles-for-woocommerce' ); ?></h2>
				<p>
					<?php esc_html_e( 'Allow optional weekly reports to Imaginate Solutions. Reports include a random installation ID, the plugin edition and version, and your WordPress, WooCommerce, and PHP versions.', 'payment-gateways-by-user-roles-for-woocommerce' ); ?>
					<a href="https://imaginate-solutions.com/privacy-policy/"><?php esc_html_e( 'Privacy policy', 'payment-gateways-by-user-roles-for-woocommerce' ); ?></a>
				</p>
				<p><?php esc_html_e( 'You can turn tracking off anytime under WooCommerce > Settings > Payment Gateways by User Roles > General.', 'payment-gateways-by-user-roles-for-woocommerce' ); ?></p>
				<form class="alg-wc-pgur-usage-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CONSENT_ACTION ); ?>">
					<?php wp_nonce_field( self::CONSENT_ACTION ); ?>
					<button type="submit" class="button button-primary" name="pgur_usage_choice" value="yes"><?php esc_html_e( 'Allow Usage Tracking', 'payment-gateways-by-user-roles-for-woocommerce' ); ?></button>
					<button type="submit" class="button" name="pgur_usage_choice" value="no"><?php esc_html_e( 'No thanks', 'payment-gateways-by-user-roles-for-woocommerce' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	public function save_choice() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'You cannot change this setting.', 'payment-gateways-by-user-roles-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CONSENT_ACTION );
		$choice = isset( $_POST['pgur_usage_choice'] ) && is_string( $_POST['pgur_usage_choice'] ) ? sanitize_key( wp_unslash( $_POST['pgur_usage_choice'] ) ) : '';
		if ( ! in_array( $choice, array( 'yes', 'no' ), true ) ) {
			wp_die( esc_html__( 'Invalid usage tracking choice.', 'payment-gateways-by-user-roles-for-woocommerce' ), '', array( 'response' => 400 ) );
		}

		update_option( self::CONSENT_OPTION, $choice, false );
		if ( $choice !== get_option( self::CONSENT_OPTION ) ) {
			wp_die( esc_html__( 'Your tracking preference could not be saved.', 'payment-gateways-by-user-roles-for-woocommerce' ), '', array( 'response' => 503 ) );
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url(), 303 );
		exit;
	}

	public function send_report() {
		if ( 'yes' !== get_option( self::CONSENT_OPTION ) ) {
			self::cancel_reports();
			return;
		}
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		// Avoid resending an accepted report after overlapping cron runs or an edition change.
		if ( (int) get_option( self::LAST_ACCEPTED, 0 ) > time() - DAY_IN_SECONDS ) {
			return;
		}

		require_once __DIR__ . '/class-alg-wc-pgur-usage-report.php';
		$report = Alg_WC_PGUR_Usage_Report::build( $this->edition, $this->version );
		$body   = $report ? wp_json_encode( $report ) : false;
		if ( false === $body || 'yes' !== get_option( self::CONSENT_OPTION ) ) {
			return;
		}

		$response = wp_safe_remote_post(
			self::ENDPOINT,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'headers'             => array( 'Content-Type' => 'application/json' ),
				'user-agent'          => 'Imaginate-PGUR/1',
				'body'                => $body,
				'limit_response_size' => 2048,
			)
		);
		if ( is_wp_error( $response ) || 202 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return;
		}

		$result = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( true === ( $result['accepted'] ?? false ) ) {
			update_option( self::LAST_ACCEPTED, time(), false );
		}
	}
}
