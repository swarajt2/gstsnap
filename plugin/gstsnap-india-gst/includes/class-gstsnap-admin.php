<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce -> GSTSnap admin page:
 * Store GST settings, Monthly GSTR-1 CSV exporter (B2B, B2CS, HSN Summary), and Pro License activation.
 */
class GSTSnap_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_gstsnap_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_gstsnap_export_gstr1', array( __CLASS__, 'handle_export_gstr1' ) );
		add_action( 'admin_post_gstsnap_license_action', array( __CLASS__, 'handle_license_action' ) );
	}

	public static function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'GSTSnap — India GST & GSTR-1', 'gstsnap-india-gst' ),
			__( 'GSTSnap (India GST)', 'gstsnap-india-gst' ),
			'manage_woocommerce',
			'gstsnap-india-gst',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'gstsnap-india-gst' ), 403 );
		}
		check_admin_referer( 'gstsnap_save_settings_nonce' );

		$gstin = isset( $_POST['store_gstin'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['store_gstin'] ) ) ) : '';
		$msg   = 'saved';
		if ( '' !== $gstin && ! GSTSnap_GST::is_valid_gstin( $gstin ) ) {
			$msg = 'bad_gstin';
		}

		$new_settings = array(
			'legal_name'     => isset( $_POST['legal_name'] ) ? sanitize_text_field( wp_unslash( $_POST['legal_name'] ) ) : get_bloginfo( 'name' ),
			'store_gstin'    => $gstin,
			'store_state'    => isset( $_POST['store_state'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['store_state'] ) ) ) : 'MH',
			'default_hsn'    => isset( $_POST['default_hsn'] ) ? preg_replace( '/[^0-9A-Za-z]/', '', sanitize_text_field( wp_unslash( $_POST['default_hsn'] ) ) ) : '9983',
			'invoice_prefix' => isset( $_POST['invoice_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_prefix'] ) ) : 'INV-',
			'signatory'      => isset( $_POST['signatory'] ) ? sanitize_text_field( wp_unslash( $_POST['signatory'] ) ) : 'Authorized Signatory',
		);
		update_option( 'gstsnap_settings', $new_settings );

		wp_safe_redirect( admin_url( 'admin.php?page=gstsnap-india-gst&gstsnap_msg=' . rawurlencode( $msg ) ) );
		exit;
	}

	public static function handle_license_action() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'gstsnap-india-gst' ), 403 );
		}
		check_admin_referer( 'gstsnap_license_nonce' );

		$op = isset( $_POST['license_op'] ) ? sanitize_text_field( wp_unslash( $_POST['license_op'] ) ) : 'activate';
		if ( 'deactivate' === $op ) {
			GSTSnap_License::deactivate();
			$note = 'License removed.';
		} else {
			$key  = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
			$res  = GSTSnap_License::activate( $key );
			$note = $res['message'];
		}
		wp_safe_redirect( admin_url( 'admin.php?page=gstsnap-india-gst&gstsnap_lic=' . rawurlencode( $note ) ) );
		exit;
	}

	public static function handle_export_gstr1() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'gstsnap-india-gst' ), 403 );
		}
		check_admin_referer( 'gstsnap_export_gstr1_nonce' );

		if ( ! GSTSnap_License::is_pro() ) {
			wp_die( esc_html__( 'Monthly GSTR-1 CSV export requires GSTSnap Pro. Upgrade inside WooCommerce -> GSTSnap.', 'gstsnap-india-gst' ), 403 );
		}

		$month = isset( $_POST['gstr_month'] ) ? preg_replace( '/[^0-9-]/', '', sanitize_text_field( wp_unslash( $_POST['gstr_month'] ) ) ) : gmdate( 'Y-m' );
		$kind  = isset( $_POST['gstr_kind'] ) ? sanitize_text_field( wp_unslash( $_POST['gstr_kind'] ) ) : 'b2b';
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = gmdate( 'Y-m' );
		}

		$start = $month . '-01';
		$end   = gmdate( 'Y-m-t', strtotime( $start ) );

		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => array( 'wc-processing', 'wc-completed' ),
				'date_created' => $start . '...' . $end,
			)
		);

		$filename = 'gstr1-' . $kind . '-' . $month . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$csv_rows = array();

		if ( 'b2b' === $kind ) {
			$csv_rows[] = array( 'GSTIN/UIN of Recipient', 'Receiver Name', 'Invoice Number', 'Invoice Date', 'Invoice Value', 'Place Of Supply', 'Supply Type', 'Taxable Value', 'CGST', 'SGST', 'IGST' );
			foreach ( $orders as $order ) {
				$gst = GSTSnap_GST::analyze_order( $order );
				if ( '' === $gst['buyer_gstin'] ) {
					continue;
				}
				$dt         = $order->get_date_created() ? $order->get_date_created()->date( 'd-M-Y' ) : '';
				$csv_rows[] = array(
					$gst['buyer_gstin'],
					trim( $order->get_formatted_billing_full_name() ),
					$gst['invoice_no'],
					$dt,
					number_format( $gst['grand_total'], 2, '.', '' ),
					$gst['customer_state']['code'] . '-' . $gst['customer_state']['name'],
					$gst['supply_type'],
					number_format( $gst['taxable_total'], 2, '.', '' ),
					number_format( $gst['cgst_total'], 2, '.', '' ),
					number_format( $gst['sgst_total'], 2, '.', '' ),
					number_format( $gst['igst_total'], 2, '.', '' ),
				);
			}
		} elseif ( 'hsn' === $kind ) {
			$buckets = array();
			foreach ( $orders as $order ) {
				$gst = GSTSnap_GST::analyze_order( $order );
				foreach ( $gst['items'] as $it ) {
					$k = $it['hsn'] . '|' . $it['rate_pct'];
					if ( ! isset( $buckets[ $k ] ) ) {
						$buckets[ $k ] = array( 'hsn' => $it['hsn'], 'rate' => $it['rate_pct'], 'qty' => 0, 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'total' => 0.0 );
					}
					$buckets[ $k ]['qty']     += $it['qty'];
					$buckets[ $k ]['taxable'] += $it['taxable'];
					$buckets[ $k ]['cgst']    += $it['cgst'];
					$buckets[ $k ]['sgst']    += $it['sgst'];
					$buckets[ $k ]['igst']    += $it['igst'];
					$buckets[ $k ]['total']   += $it['total'];
				}
			}
			$csv_rows[] = array( 'HSN/SAC', 'GST Rate %', 'Total Quantity', 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Total Value' );
			foreach ( $buckets as $b ) {
				$csv_rows[] = array( $b['hsn'], $b['rate'], $b['qty'], number_format( $b['taxable'], 2, '.', '' ), number_format( $b['cgst'], 2, '.', '' ), number_format( $b['sgst'], 2, '.', '' ), number_format( $b['igst'], 2, '.', '' ), number_format( $b['total'], 2, '.', '' ) );
			}
		} else {
			// B2CS State-wise summary (orders without buyer GSTIN).
			$states = array();
			foreach ( $orders as $order ) {
				$gst = GSTSnap_GST::analyze_order( $order );
				if ( '' !== $gst['buyer_gstin'] ) {
					continue;
				}
				$pos = $gst['customer_state']['code'] . '-' . $gst['customer_state']['name'];
				if ( ! isset( $states[ $pos ] ) ) {
					$states[ $pos ] = array( 'pos' => $pos, 'type' => $gst['supply_type'], 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0 );
				}
				$states[ $pos ]['taxable'] += $gst['taxable_total'];
				$states[ $pos ]['cgst']    += $gst['cgst_total'];
				$states[ $pos ]['sgst']    += $gst['sgst_total'];
				$states[ $pos ]['igst']    += $gst['igst_total'];
			}
			$csv_rows[] = array( 'Place Of Supply', 'Supply Type', 'Taxable Value', 'CGST', 'SGST', 'IGST' );
			foreach ( $states as $s ) {
				$csv_rows[] = array( $s['pos'], $s['type'], number_format( $s['taxable'], 2, '.', '' ), number_format( $s['cgst'], 2, '.', '' ), number_format( $s['sgst'], 2, '.', '' ), number_format( $s['igst'], 2, '.', '' ) );
			}
		}

		// UTF-8 BOM for clean Excel opening.
		echo "\xEF\xBB\xBF";
		foreach ( $csv_rows as $csv_row ) {
			$escaped = array();
			foreach ( $csv_row as $cell ) {
				$str       = str_replace( '"', '""', (string) $cell );
				$escaped[] = '"' . $str . '"';
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo implode( ',', $escaped ) . "\r\n";
		}
		exit;
	}

	public static function render_page() {
		$settings = GSTSnap_GST::get_settings();
		$states   = GSTSnap_GST::states_map();
		$is_pro   = GSTSnap_License::is_pro();
		$lic      = GSTSnap_License::get_license();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg      = isset( $_GET['gstsnap_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['gstsnap_msg'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lic_msg  = isset( $_GET['gstsnap_lic'] ) ? sanitize_text_field( wp_unslash( $_GET['gstsnap_lic'] ) ) : '';
		?>
		<div class="wrap">
			<h1>GSTSnap — India GST Invoices &amp; GSTR-1 Exporter <?php echo $is_pro ? '<span style="background:#10b981;color:#fff;padding:2px 8px;border-radius:12px;font-size:12px;">PRO</span>' : '<span style="background:#64748b;color:#fff;padding:2px 8px;border-radius:12px;font-size:12px;">FREE</span>'; ?></h1>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success"><p>GSTSnap store settings saved.</p></div>
			<?php elseif ( 'bad_gstin' === $msg ) : ?>
				<div class="notice notice-warning"><p>Settings saved, but your Store GSTIN failed official Mod-36 checksum validation — please double-check all 15 characters.</p></div>
			<?php endif; ?>
			<?php if ( '' !== $lic_msg ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $lic_msg ); ?></p></div>
			<?php endif; ?>

			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:20px;margin-top:16px;">
				<div class="card" style="max-width:none;margin:0;padding:18px;">
					<h2 style="margin-top:0;">1. Store GST Profile</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="gstsnap_save_settings" />
						<?php wp_nonce_field( 'gstsnap_save_settings_nonce' ); ?>
						<table class="form-table">
							<tr>
								<th><label for="legal_name">Legal Business Name</label></th>
								<td><input id="legal_name" name="legal_name" type="text" class="regular-text" value="<?php echo esc_attr( $settings['legal_name'] ); ?>" required /></td>
							</tr>
							<tr>
								<th><label for="store_gstin">Store GSTIN (15 chars)</label></th>
								<td><input id="store_gstin" name="store_gstin" type="text" class="regular-text" maxlength="15" placeholder="27AAPFU0939F1ZV" value="<?php echo esc_attr( $settings['store_gstin'] ); ?>" /></td>
							</tr>
							<tr>
								<th><label for="store_state">Registered State / UT</label></th>
								<td>
									<select id="store_state" name="store_state">
										<?php foreach ( $states as $wc_code => $st ) : ?>
											<option value="<?php echo esc_attr( $wc_code ); ?>" <?php selected( $settings['store_state'], $wc_code ); ?>>
												<?php echo esc_html( $st['code'] . ' — ' . $st['name'] . ' (' . $wc_code . ')' ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th><label for="default_hsn">Default HSN / SAC Code</label></th>
								<td><input id="default_hsn" name="default_hsn" type="text" value="<?php echo esc_attr( $settings['default_hsn'] ); ?>" /></td>
							</tr>
							<tr>
								<th><label for="invoice_prefix">Invoice Prefix <?php echo $is_pro ? '' : '(PRO)'; ?></label></th>
								<td><input id="invoice_prefix" name="invoice_prefix" type="text" value="<?php echo esc_attr( $settings['invoice_prefix'] ); ?>" <?php disabled( ! $is_pro ); ?> /></td>
							</tr>
							<tr>
								<th><label for="signatory">Authorized Signatory</label></th>
								<td><input id="signatory" name="signatory" type="text" value="<?php echo esc_attr( $settings['signatory'] ); ?>" /></td>
							</tr>
						</table>
						<?php submit_button( 'Save GST Settings' ); ?>
					</form>
				</div>

				<div style="display:flex;flex-direction:column;gap:20px;">
					<div class="card" style="max-width:none;margin:0;padding:18px;">
						<h2 style="margin-top:0;">2. Monthly GSTR-1 CSV Exporter <?php echo $is_pro ? '' : '<span style="color:#d97706;font-size:13px;">(PRO)</span>'; ?></h2>
						<p>Export CA-ready monthly GSTR-1 CSV files directly from your WooCommerce orders (Processing &amp; Completed).</p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="gstsnap_export_gstr1" />
							<?php wp_nonce_field( 'gstsnap_export_gstr1_nonce' ); ?>
							<p>
								<label><strong>Filing Month:</strong><br/>
								<input type="month" name="gstr_month" value="<?php echo esc_attr( gmdate( 'Y-m' ) ); ?>" /></label>
							</p>
							<p>
								<label><strong>Report Type:</strong><br/>
								<select name="gstr_kind">
									<option value="b2b">GSTR-1 B2B Invoices (Orders with Buyer GSTIN)</option>
									<option value="b2cs">GSTR-1 B2CS State-Wise Summary (B2C Orders)</option>
									<option value="hsn">GSTR-1 HSN/SAC Summary</option>
								</select></label>
							</p>
							<?php if ( $is_pro ) : ?>
								<?php submit_button( 'Download GSTR-1 CSV', 'primary', 'submit', false ); ?>
							<?php else : ?>
								<a class="button button-primary" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( GSTSnap_License::checkout_url() ); ?>">Unlock GSTR-1 Exporter — GSTSnap Pro ($39)</a>
							<?php endif; ?>
						</form>
					</div>

					<div class="card" style="max-width:none;margin:0;padding:18px;">
						<h2 style="margin-top:0;">3. GSTSnap Pro License</h2>
						<p>Unlock monthly <strong>GSTR-1 B2B, B2CS &amp; HSN CSV exports</strong> + custom Financial Year invoice prefixes. Global cards &amp; India UPI supported.</p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="gstsnap_license_action" />
							<?php wp_nonce_field( 'gstsnap_license_nonce' ); ?>
							<p><input type="text" name="license_key" class="regular-text" placeholder="Paste your GSTSnap Pro license key..." value="<?php echo esc_attr( ! empty( $lic['key'] ) ? $lic['key'] : '' ); ?>" /></p>
							<p>
								<button type="submit" name="license_op" value="activate" class="button button-primary">Activate Key</button>
								<?php if ( $is_pro ) : ?>
									<button type="submit" name="license_op" value="deactivate" class="button">Remove Key</button>
								<?php else : ?>
									<a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( GSTSnap_License::checkout_url() ); ?>">Get Pro Key ($39)</a>
								<?php endif; ?>
							</p>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
