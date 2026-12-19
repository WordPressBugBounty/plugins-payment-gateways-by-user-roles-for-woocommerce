<?php
/**
 * Version summary for the opt-in usage report.
 *
 * @package pgur
 */

defined( 'ABSPATH' ) || exit;

final class Alg_WC_PGUR_Usage_Report {
	const INSTALLATION_ID = 'alg_wc_pgur_usage_installation_id';

	public static function build( $edition, $plugin_version ) {
		global $wp_version;

		$id = self::installation_id();
		if ( ! $id ) {
			return array();
		}

		$report = array(
			'schema'            => 1,
			'plugin_slug'       => 'payment-gateways-by-user-roles-for-woocommerce',
			'installation_id'   => $id,
			'edition'           => $edition,
			'plugin_version'    => $plugin_version,
			'wordpress_version' => self::major_minor( $wp_version ),
			'php_version'       => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
		);
		if ( defined( 'WC_VERSION' ) ) {
			$report['woocommerce_version'] = self::major_minor( WC_VERSION );
		}

		return $report;
	}

	private static function installation_id() {
		$id = get_option( self::INSTALLATION_ID );
		if ( false === $id && function_exists( 'wp_generate_uuid4' ) ) {
			add_option( self::INSTALLATION_ID, wp_generate_uuid4(), '', false );
			$id = get_option( self::INSTALLATION_ID );
		}

		return is_string( $id ) && preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $id ) ? $id : '';
	}

	private static function major_minor( $version ) {
		return preg_match( '/\A[0-9]{1,3}\.[0-9]{1,3}(?![0-9])/', (string) $version, $matches ) ? $matches[0] : 'unknown';
	}
}
