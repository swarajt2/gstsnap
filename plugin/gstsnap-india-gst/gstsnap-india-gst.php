<?php
/**
 * Plugin Name: GSTSnap — India GST Invoice & GSTR-1 Exporter for WooCommerce
 * Plugin URI:  https://swarajt2.github.io/gstsnap/
 * Description: Automatic CGST/SGST vs IGST tax splits, checkout GSTIN Mod-36 validation, product HSN/SAC codes, printable Indian GST Tax Invoices, and 1-click GSTR-1 CSV exports for WooCommerce.
 * Version:     1.0.0
 * Author:      SwarajT2 Labs
 * Author URI:  https://swarajt2.github.io/
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: gstsnap-india-gst
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 9.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GSTSNAP_VERSION', '1.0.0' );
define( 'GSTSNAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GSTSNAP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GSTSNAP_DODO_PRODUCT_ID', 'pdt_0NuBFQHFARZp54r8sbsge' );

// Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once GSTSNAP_PLUGIN_DIR . 'includes/class-gstsnap-gst.php';
require_once GSTSNAP_PLUGIN_DIR . 'includes/class-gstsnap-license.php';
require_once GSTSNAP_PLUGIN_DIR . 'includes/class-gstsnap-checkout.php';
require_once GSTSNAP_PLUGIN_DIR . 'includes/class-gstsnap-invoice.php';
require_once GSTSNAP_PLUGIN_DIR . 'includes/class-gstsnap-admin.php';

function gstsnap_boot_plugin() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-warning"><p><strong>GSTSnap</strong> requires <strong>WooCommerce</strong> to be installed and active.</p></div>';
			}
		);
		return;
	}

	GSTSnap_Checkout::init();
	GSTSnap_Invoice::init();
	GSTSnap_Admin::init();
}
add_action( 'plugins_loaded', 'gstsnap_boot_plugin' );

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( 'gstsnap_settings' ) ) {
			add_option(
				'gstsnap_settings',
				array(
					'legal_name'     => get_bloginfo( 'name' ),
					'store_gstin'    => '',
					'store_state'    => 'MH',
					'default_hsn'    => '9983',
					'invoice_prefix' => 'INV-',
					'signatory'      => 'Authorized Signatory',
					'next_seq'       => 1,
				)
			);
		}
	}
);
