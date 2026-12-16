<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout GSTIN field (Mod-36 validated), Product HSN/SAC meta field,
 * and automatic CGST/SGST vs IGST summary on Order Admin, Thank-You & Emails.
 */
class GSTSnap_Checkout {

	public static function init() {
		// Checkout GSTIN input + validation + save (HPOS compatible).
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'add_billing_gstin_field' ) );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_checkout_gstin' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_checkout_gstin' ), 10, 2 );

		// Product HSN/SAC field.
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'render_product_hsn_field' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_hsn_field' ) );

		// Display GST breakdown & Print Invoice button in Admin & Customer views.
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'render_admin_order_gst' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_thankyou_gst' ), 20 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'render_email_gst' ), 15, 4 );
	}

	public static function add_billing_gstin_field( $fields ) {
		$fields['billing_gstsnap_gstin'] = array(
			'label'       => __( 'GSTIN (Optional — for B2B Tax Invoice)', 'gstsnap-india-gst' ),
			'placeholder' => '27AAPFU0939F1ZV',
			'required'    => false,
			'class'       => array( 'form-row-wide' ),
			'priority'    => 35,
			'maxlength'   => 15,
		);
		return $fields;
	}

	public static function validate_checkout_gstin() {
		// Nonce is verified by WooCommerce core during checkout submission.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['billing_gstsnap_gstin'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = strtoupper( sanitize_text_field( wp_unslash( $_POST['billing_gstsnap_gstin'] ) ) );
		if ( '' !== $raw && ! GSTSnap_GST::is_valid_gstin( $raw ) ) {
			wc_add_notice( __( 'The GSTIN you entered failed official checksum validation. Please check all 15 characters or leave it blank.', 'gstsnap-india-gst' ), 'error' );
		}
	}

	public static function save_checkout_gstin( $order, $data ) {
		if ( ! empty( $data['billing_gstsnap_gstin'] ) ) {
			$gstin = strtoupper( sanitize_text_field( $data['billing_gstsnap_gstin'] ) );
			if ( GSTSnap_GST::is_valid_gstin( $gstin ) ) {
				$order->update_meta_data( '_gstsnap_buyer_gstin', $gstin );
			}
		}
	}

	public static function render_product_hsn_field() {
		woocommerce_wp_text_input(
			array(
				'id'          => '_gstsnap_hsn_code',
				'label'       => __( 'HSN / SAC Code (India GST)', 'gstsnap-india-gst' ),
				'placeholder' => 'e.g. 9983 or 6109',
				'desc_tip'    => true,
				'description' => __( '4-digit to 8-digit HSN/SAC code printed on GST Tax Invoices and GSTR-1 HSN summaries.', 'gstsnap-india-gst' ),
			)
		);
	}

	public static function save_product_hsn_field( $post_id ) {
		// Nonce verified by WooCommerce product save handler.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['_gstsnap_hsn_code'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$hsn = preg_replace( '/[^0-9A-Za-z]/', '', sanitize_text_field( wp_unslash( $_POST['_gstsnap_hsn_code'] ) ) );
			$product = wc_get_product( $post_id );
			if ( $product ) {
				$product->update_meta_data( '_gstsnap_hsn_code', substr( $hsn, 0, 12 ) );
				$product->save();
			}
		}
	}

	public static function render_admin_order_gst( $order ) {
		$gst = GSTSnap_GST::analyze_order( $order );
		$url = GSTSnap_Invoice::invoice_url( $order->get_id() );

		echo '<div style="margin-top:12px;padding:10px;border:1px solid #dcdcde;border-radius:4px;background:#f9f9f9;">';
		echo '<strong>' . esc_html__( 'GSTSnap India GST Summary', 'gstsnap-india-gst' ) . '</strong><br/>';
		echo esc_html__( 'Invoice #:', 'gstsnap-india-gst' ) . ' <code>' . esc_html( $gst['invoice_no'] ) . '</code><br/>';
		if ( '' !== $gst['buyer_gstin'] ) {
			echo esc_html__( 'Buyer GSTIN:', 'gstsnap-india-gst' ) . ' <code>' . esc_html( $gst['buyer_gstin'] ) . '</code><br/>';
		}
		echo esc_html__( 'Place of Supply:', 'gstsnap-india-gst' ) . ' ' . esc_html( $gst['customer_state']['name'] . ' (' . $gst['customer_state']['code'] . ')' ) . '<br/>';
		if ( 'intra_state' === $gst['supply_type'] ) {
			echo 'CGST: ' . wp_kses_post( wc_price( $gst['cgst_total'] ) ) . ' | SGST: ' . wp_kses_post( wc_price( $gst['sgst_total'] ) ) . '<br/>';
		} else {
			echo 'IGST: ' . wp_kses_post( wc_price( $gst['igst_total'] ) ) . '<br/>';
		}
		echo '<p style="margin:8px 0 0;"><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( $url ) . '">' . esc_html__( 'Print / Save GST Tax Invoice (PDF)', 'gstsnap-india-gst' ) . '</a></p>';
		echo '</div>';
	}

	public static function render_thankyou_gst( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$gst = GSTSnap_GST::analyze_order( $order );
		echo '<section class="woocommerce-gstsnap-summary" style="margin:20px 0;padding:14px;border:1px solid #e2e8f0;border-radius:8px;">';
		echo '<h2 style="margin-top:0;font-size:18px;">' . esc_html__( 'GST Tax Breakdown', 'gstsnap-india-gst' ) . '</h2>';
		echo '<p><strong>' . esc_html__( 'Invoice #:', 'gstsnap-india-gst' ) . '</strong> ' . esc_html( $gst['invoice_no'] );
		if ( '' !== $gst['buyer_gstin'] ) {
			echo ' &nbsp;|&nbsp; <strong>' . esc_html__( 'Buyer GSTIN:', 'gstsnap-india-gst' ) . '</strong> ' . esc_html( $gst['buyer_gstin'] );
		}
		echo '</p>';
		if ( 'intra_state' === $gst['supply_type'] ) {
			echo '<p><strong>CGST:</strong> ' . wp_kses_post( wc_price( $gst['cgst_total'] ) ) . ' &nbsp;|&nbsp; <strong>SGST:</strong> ' . wp_kses_post( wc_price( $gst['sgst_total'] ) ) . '</p>';
		} else {
			echo '<p><strong>IGST:</strong> ' . wp_kses_post( wc_price( $gst['igst_total'] ) ) . '</p>';
		}
		echo '</section>';
	}

	public static function render_email_gst( $order, $sent_to_admin, $plain_text, $email ) {
		$gst = GSTSnap_GST::analyze_order( $order );
		if ( $plain_text ) {
			echo "\nGST Invoice: " . esc_html( $gst['invoice_no'] ) . "\n";
			if ( 'intra_state' === $gst['supply_type'] ) {
				echo 'CGST: ' . esc_html( $gst['cgst_total'] ) . ' | SGST: ' . esc_html( $gst['sgst_total'] ) . "\n";
			} else {
				echo 'IGST: ' . esc_html( $gst['igst_total'] ) . "\n";
			}
			return;
		}
		echo '<p style="font-size:13px;color:#475569;"><strong>GST Invoice #:</strong> ' . esc_html( $gst['invoice_no'] ) . ' &middot; ';
		if ( 'intra_state' === $gst['supply_type'] ) {
			echo '<strong>CGST:</strong> ' . wp_kses_post( wc_price( $gst['cgst_total'] ) ) . ' &middot; <strong>SGST:</strong> ' . wp_kses_post( wc_price( $gst['sgst_total'] ) );
		} else {
			echo '<strong>IGST:</strong> ' . wp_kses_post( wc_price( $gst['igst_total'] ) );
		}
		echo '</p>';
	}
}
