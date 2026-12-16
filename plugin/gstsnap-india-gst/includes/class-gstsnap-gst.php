<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure India GST calculations: state code mapping, official Mod-36 GSTIN checksum,
 * intra-state (CGST+SGST) vs inter-state (IGST) order split, and Indian Rupees in words.
 */
class GSTSnap_GST {

	/**
	 * Map WooCommerce India state codes (IN:XX) to official 2-digit GST state codes & names.
	 */
	public static function states_map() {
		return array(
			'JK' => array( 'code' => '01', 'name' => 'Jammu and Kashmir' ),
			'HP' => array( 'code' => '02', 'name' => 'Himachal Pradesh' ),
			'PB' => array( 'code' => '03', 'name' => 'Punjab' ),
			'CH' => array( 'code' => '04', 'name' => 'Chandigarh' ),
			'UK' => array( 'code' => '05', 'name' => 'Uttarakhand' ),
			'HR' => array( 'code' => '06', 'name' => 'Haryana' ),
			'DL' => array( 'code' => '07', 'name' => 'Delhi' ),
			'RJ' => array( 'code' => '08', 'name' => 'Rajasthan' ),
			'UP' => array( 'code' => '09', 'name' => 'Uttar Pradesh' ),
			'BR' => array( 'code' => '10', 'name' => 'Bihar' ),
			'SK' => array( 'code' => '11', 'name' => 'Sikkim' ),
			'AR' => array( 'code' => '12', 'name' => 'Arunachal Pradesh' ),
			'NL' => array( 'code' => '13', 'name' => 'Nagaland' ),
			'MN' => array( 'code' => '14', 'name' => 'Manipur' ),
			'MZ' => array( 'code' => '15', 'name' => 'Mizoram' ),
			'TR' => array( 'code' => '16', 'name' => 'Tripura' ),
			'ML' => array( 'code' => '17', 'name' => 'Meghalaya' ),
			'AS' => array( 'code' => '18', 'name' => 'Assam' ),
			'WB' => array( 'code' => '19', 'name' => 'West Bengal' ),
			'JH' => array( 'code' => '20', 'name' => 'Jharkhand' ),
			'OR' => array( 'code' => '21', 'name' => 'Odisha' ),
			'CG' => array( 'code' => '22', 'name' => 'Chhattisgarh' ),
			'MP' => array( 'code' => '23', 'name' => 'Madhya Pradesh' ),
			'GJ' => array( 'code' => '24', 'name' => 'Gujarat' ),
			'DD' => array( 'code' => '26', 'name' => 'Dadra and Nagar Haveli and Daman and Diu' ),
			'DN' => array( 'code' => '26', 'name' => 'Dadra and Nagar Haveli and Daman and Diu' ),
			'MH' => array( 'code' => '27', 'name' => 'Maharashtra' ),
			'KA' => array( 'code' => '29', 'name' => 'Karnataka' ),
			'GA' => array( 'code' => '30', 'name' => 'Goa' ),
			'LD' => array( 'code' => '31', 'name' => 'Lakshadweep' ),
			'KL' => array( 'code' => '32', 'name' => 'Kerala' ),
			'TN' => array( 'code' => '33', 'name' => 'Tamil Nadu' ),
			'PY' => array( 'code' => '34', 'name' => 'Puducherry' ),
			'AN' => array( 'code' => '35', 'name' => 'Andaman and Nicobar Islands' ),
			'TS' => array( 'code' => '36', 'name' => 'Telangana' ),
			'TG' => array( 'code' => '36', 'name' => 'Telangana' ),
			'AP' => array( 'code' => '37', 'name' => 'Andhra Pradesh' ),
			'LA' => array( 'code' => '38', 'name' => 'Ladakh' ),
		);
	}

	public static function get_settings() {
		$defaults = array(
			'legal_name'     => get_bloginfo( 'name' ),
			'store_gstin'    => '',
			'store_state'    => 'MH',
			'default_hsn'    => '9983',
			'invoice_prefix' => 'INV-',
			'signatory'      => 'Authorized Signatory',
			'next_seq'       => 1,
		);
		$saved = get_option( 'gstsnap_settings', array() );
		return is_array( $saved ) ? array_merge( $defaults, $saved ) : $defaults;
	}

	/**
	 * Official ISO/Mod-36 GSTIN checksum validation.
	 */
	public static function is_valid_gstin( $raw ) {
		$gstin = strtoupper( trim( (string) $raw ) );
		if ( ! preg_match( '/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin ) ) {
			return false;
		}
		$charset = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$factor  = 1;
		$sum     = 0;
		for ( $i = 0; $i < 14; $i++ ) {
			$cp = strpos( $charset, $gstin[ $i ] );
			if ( false === $cp ) {
				return false;
			}
			$addend = $factor * $cp;
			$factor = ( 2 === $factor ) ? 1 : 2;
			$sum   += intdiv( $addend, 36 ) + ( $addend % 36 );
		}
		$check_code = ( 36 - ( $sum % 36 ) ) % 36;
		return $charset[ $check_code ] === $gstin[14];
	}

	public static function state_info( $wc_state ) {
		$map = self::states_map();
		$key = strtoupper( trim( (string) $wc_state ) );
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
		return array( 'code' => '97', 'name' => $key ? $key : 'Other Territory' );
	}

	/**
	 * Compute CGST/SGST vs IGST split for a WooCommerce order.
	 */
	public static function analyze_order( $order ) {
		$settings   = self::get_settings();
		$store_st   = self::state_info( $settings['store_state'] );
		$cust_state = $order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state();
		$cust_info  = self::state_info( $cust_state );
		$country    = strtoupper( (string) ( $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country() ) );

		$is_intra = ( 'IN' === $country || '' === $country ) && ( $store_st['code'] === $cust_info['code'] );

		$items_out   = array();
		$taxable_sum = 0.0;
		$cgst_sum    = 0.0;
		$sgst_sum    = 0.0;
		$igst_sum    = 0.0;

		foreach ( $order->get_items() as $item ) {
			$product  = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			$hsn      = $product ? $product->get_meta( '_gstsnap_hsn_code', true ) : '';
			if ( '' === $hsn ) {
				$hsn = $settings['default_hsn'];
			}
			$taxable  = round( (float) $item->get_total(), 2 );
			$tax_tot  = round( (float) $item->get_total_tax(), 2 );
			$rate_pct = ( $taxable > 0 ) ? round( ( $tax_tot / $taxable ) * 100, 2 ) : 0.0;

			$cgst = $is_intra ? round( $tax_tot / 2, 2 ) : 0.0;
			$sgst = $is_intra ? round( $tax_tot - $cgst, 2 ) : 0.0;
			$igst = $is_intra ? 0.0 : $tax_tot;

			$taxable_sum += $taxable;
			$cgst_sum    += $cgst;
			$sgst_sum    += $sgst;
			$igst_sum    += $igst;

			$items_out[] = array(
				'name'     => $item->get_name(),
				'qty'      => (int) $item->get_quantity(),
				'hsn'      => $hsn,
				'taxable'  => $taxable,
				'rate_pct' => $rate_pct,
				'cgst'     => $cgst,
				'sgst'     => $sgst,
				'igst'     => $igst,
				'total'    => round( $taxable + $tax_tot, 2 ),
			);
		}

		// Include shipping tax cleanly in totals.
		$ship_tax = round( (float) $order->get_shipping_tax(), 2 );
		if ( $ship_tax > 0 ) {
			if ( $is_intra ) {
				$sc = round( $ship_tax / 2, 2 );
				$cgst_sum += $sc;
				$sgst_sum += round( $ship_tax - $sc, 2 );
			} else {
				$igst_sum += $ship_tax;
			}
		}

		return array(
			'supply_type'    => $is_intra ? 'intra_state' : 'inter_state',
			'store_state'    => $store_st,
			'customer_state' => $cust_info,
			'buyer_gstin'    => strtoupper( trim( (string) $order->get_meta( '_gstsnap_buyer_gstin', true ) ) ),
			'invoice_no'     => self::ensure_invoice_number( $order ),
			'items'          => $items_out,
			'taxable_total'  => round( $taxable_sum, 2 ),
			'shipping_total' => round( (float) $order->get_shipping_total(), 2 ),
			'cgst_total'     => round( $cgst_sum, 2 ),
			'sgst_total'     => round( $sgst_sum, 2 ),
			'igst_total'     => round( $igst_sum, 2 ),
			'tax_total'      => round( $cgst_sum + $sgst_sum + $igst_sum, 2 ),
			'grand_total'    => round( (float) $order->get_total(), 2 ),
		);
	}

	public static function ensure_invoice_number( $order ) {
		$existing = (string) $order->get_meta( '_gstsnap_invoice_no', true );
		if ( '' !== $existing ) {
			return $existing;
		}
		$settings = self::get_settings();
		$prefix   = GSTSnap_License::is_pro() ? sanitize_text_field( $settings['invoice_prefix'] ) : 'GST-';
		$inv_no   = $prefix . str_pad( (string) $order->get_id(), 5, '0', STR_PAD_LEFT );
		$order->update_meta_data( '_gstsnap_invoice_no', $inv_no );
		$order->save();
		return $inv_no;
	}

	/**
	 * Convert INR amount to Indian numbering words (Crore / Lakh / Thousand).
	 */
	public static function amount_in_words( $amount ) {
		$num    = (int) floor( abs( (float) $amount ) );
		$paise  = (int) round( ( abs( (float) $amount ) - $num ) * 100 );
		$ones   = array( '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen' );
		$tens   = array( '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety' );

		$two_digit = function ( $n ) use ( $ones, $tens ) {
			if ( $n < 20 ) {
				return $ones[ $n ];
			}
			return trim( $tens[ intdiv( $n, 10 ) ] . ' ' . $ones[ $n % 10 ] );
		};

		if ( 0 === $num ) {
			$words = 'Zero';
		} else {
			$parts  = array();
			$crore  = intdiv( $num, 10000000 );
			$num   %= 10000000;
			$lakh   = intdiv( $num, 100000 );
			$num   %= 100000;
			$thous  = intdiv( $num, 1000 );
			$num   %= 1000;
			$hund   = intdiv( $num, 100 );
			$rem    = $num % 100;

			if ( $crore ) { $parts[] = $two_digit( $crore ) . ' Crore'; }
			if ( $lakh )  { $parts[] = $two_digit( $lakh ) . ' Lakh'; }
			if ( $thous ) { $parts[] = $two_digit( $thous ) . ' Thousand'; }
			if ( $hund )  { $parts[] = $ones[ $hund ] . ' Hundred'; }
			if ( $rem )   { $parts[] = $two_digit( $rem ); }
			$words = implode( ' ', $parts );
		}

		$out = 'Rupees ' . $words;
		if ( $paise > 0 ) {
			$out .= ' and ' . $two_digit( $paise ) . ' Paise';
		}
		return $out . ' Only';
	}
}
