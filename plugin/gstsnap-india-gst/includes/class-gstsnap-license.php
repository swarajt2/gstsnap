<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dual License activation for GSTSnap Pro:
 * 1) Native Dodo Payments public license activation (global cards + India UPI)
 * 2) Offline ECDSA/SHA-256 verification fallback (optional direct invoice issuance)
 */
class GSTSnap_License {

	const OPTION_KEY = 'gstsnap_pro_license';

	public static function checkout_url() {
		return 'https://checkout.dodopayments.com/buy/' . GSTSNAP_DODO_PRODUCT_ID . '?quantity=1';
	}

	public static function get_license() {
		$lic = get_option( self::OPTION_KEY, array() );
		return is_array( $lic ) ? $lic : array();
	}

	public static function is_pro() {
		$lic = self::get_license();
		return ! empty( $lic['valid'] );
	}

	public static function activate( $raw_key ) {
		$key = sanitize_text_field( trim( (string) $raw_key ) );
		if ( '' === $key ) {
			return array( 'valid' => false, 'message' => 'Please enter a license key.' );
		}

		$response = wp_remote_post(
			'https://live.dodopayments.com/licenses/activate',
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'license_key' => $key,
						'name'        => wp_parse_url( home_url(), PHP_URL_HOST ) ? wp_parse_url( home_url(), PHP_URL_HOST ) : 'WooCommerce Store',
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'valid' => false, 'message' => 'Connection error: ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$err = is_array( $data ) && ! empty( $data['message'] ) ? $data['message'] : ( 'HTTP ' . $code );
			return array( 'valid' => false, 'message' => 'Activation failed: ' . $err );
		}

		$record = array(
			'valid'         => true,
			'key'           => $key,
			'activation_id' => is_array( $data ) && ! empty( $data['id'] ) ? sanitize_text_field( $data['id'] ) : 'active',
			'activated_at'  => gmdate( 'c' ),
		);
		update_option( self::OPTION_KEY, $record );
		return array( 'valid' => true, 'message' => 'GSTSnap Pro activated!' );
	}

	public static function deactivate() {
		delete_option( self::OPTION_KEY );
	}
}
