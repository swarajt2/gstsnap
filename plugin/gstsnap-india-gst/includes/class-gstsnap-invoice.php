<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clean, print-to-PDF Indian GST Tax Invoice renderer (nonce & capability protected).
 */
class GSTSnap_Invoice {

	public static function init() {
		add_action( 'admin_post_gstsnap_print_invoice', array( __CLASS__, 'handle_print_invoice' ) );
	}

	public static function invoice_url( $order_id ) {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=gstsnap_print_invoice&order_id=' . absint( $order_id ) ),
			'gstsnap_print_' . absint( $order_id )
		);
	}

	public static function handle_print_invoice() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! $order_id || ! wp_verify_nonce( $nonce, 'gstsnap_print_' . $order_id ) ) {
			wp_die( esc_html__( 'Invalid or expired invoice link.', 'gstsnap-india-gst' ), 403 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'gstsnap-india-gst' ), 404 );
		}

		$can_manage = current_user_can( 'manage_woocommerce' );
		$is_owner   = is_user_logged_in() && ( (int) $order->get_user_id() === (int) get_current_user_id() );
		if ( ! $can_manage && ! $is_owner ) {
			wp_die( esc_html__( 'You do not have permission to view this invoice.', 'gstsnap-india-gst' ), 403 );
		}

		$settings = GSTSnap_GST::get_settings();
		$gst      = GSTSnap_GST::analyze_order( $order );
		$is_intra = ( 'intra_state' === $gst['supply_type'] );
		$date_str = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd-M-Y' ) : gmdate( 'd-M-Y' );

		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title><?php echo esc_html( 'Tax Invoice ' . $gst['invoice_no'] ); ?></title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #111827; margin: 24px; font-size: 13px; }
    .inv-box { max-width: 820px; margin: 0 auto; border: 1px solid #cbd5e1; padding: 24px; }
    .hdr { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; }
    .hdr h1 { margin: 0; font-size: 22px; }
    .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 18px; }
    .box { background: #f8fafc; border: 1px solid #e2e8f0; padding: 10px 12px; border-radius: 4px; }
    table { width: 100%; border-collapse: collapse; margin: 14px 0; }
    th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
    th { background: #f1f5f9; font-weight: 700; }
    .num { text-align: right; }
    .totals { width: 320px; margin-left: auto; }
    .words { margin: 14px 0; padding: 8px 10px; background: #f8fafc; border: 1px solid #e2e8f0; font-weight: 600; }
    .sign { margin-top: 32px; display: flex; justify-content: space-between; align-items: flex-end; }
    .no-print { margin-bottom: 14px; text-align: right; }
    .btn { background: #0f172a; color: #fff; border: 0; padding: 8px 16px; border-radius: 6px; cursor: pointer; font-weight: 600; }
    @media print { .no-print { display: none; } body { margin: 0; } .inv-box { border: 0; } }
  </style>
</head>
<body>
  <div class="inv-box">
    <div class="no-print">
      <button class="btn" onclick="window.print()">Print / Save as PDF</button>
    </div>
    <div class="hdr">
      <div>
        <h1>TAX INVOICE</h1>
        <div>Original for Recipient</div>
      </div>
      <div style="text-align:right;">
        <div><strong><?php echo esc_html( $settings['legal_name'] ); ?></strong></div>
        <?php if ( ! empty( $settings['store_gstin'] ) ) : ?>
          <div>GSTIN: <strong><?php echo esc_html( strtoupper( $settings['store_gstin'] ) ); ?></strong></div>
        <?php endif; ?>
        <div>State: <?php echo esc_html( $gst['store_state']['name'] . ' (' . $gst['store_state']['code'] . ')' ); ?></div>
      </div>
    </div>

    <div class="meta-grid">
      <div class="box">
        <strong>Billed To:</strong><br/>
        <?php echo esc_html( trim( $order->get_formatted_billing_full_name() ) ); ?><br/>
        <?php if ( $order->get_billing_company() ) : ?>
          <?php echo esc_html( $order->get_billing_company() ); ?><br/>
        <?php endif; ?>
        <?php echo esc_html( $order->get_billing_address_1() . ' ' . $order->get_billing_city() . ' ' . $order->get_billing_postcode() ); ?><br/>
        Place of Supply: <strong><?php echo esc_html( $gst['customer_state']['name'] . ' (' . $gst['customer_state']['code'] . ')' ); ?></strong><br/>
        <?php if ( '' !== $gst['buyer_gstin'] ) : ?>
          Buyer GSTIN: <strong><?php echo esc_html( $gst['buyer_gstin'] ); ?></strong>
        <?php endif; ?>
      </div>
      <div class="box">
        <div>Invoice No: <strong><?php echo esc_html( $gst['invoice_no'] ); ?></strong></div>
        <div>Invoice Date: <strong><?php echo esc_html( $date_str ); ?></strong></div>
        <div>Order ID: <strong>#<?php echo esc_html( (string) $order->get_order_number() ); ?></strong></div>
        <div>Supply Type: <strong><?php echo esc_html( $is_intra ? 'Intra-State (CGST + SGST)' : 'Inter-State (IGST)' ); ?></strong></div>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Item Description</th>
          <th>HSN/SAC</th>
          <th class="num">Qty</th>
          <th class="num">Taxable</th>
          <th class="num">GST %</th>
          <?php if ( $is_intra ) : ?>
            <th class="num">CGST</th>
            <th class="num">SGST</th>
          <?php else : ?>
            <th class="num">IGST</th>
          <?php endif; ?>
          <th class="num">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ( $gst['items'] as $idx => $it ) : ?>
          <tr>
            <td><?php echo esc_html( (string) ( $idx + 1 ) ); ?></td>
            <td><?php echo esc_html( $it['name'] ); ?></td>
            <td><?php echo esc_html( $it['hsn'] ); ?></td>
            <td class="num"><?php echo esc_html( (string) $it['qty'] ); ?></td>
            <td class="num"><?php echo esc_html( number_format( $it['taxable'], 2 ) ); ?></td>
            <td class="num"><?php echo esc_html( number_format( $it['rate_pct'], 2 ) ); ?>%</td>
            <?php if ( $is_intra ) : ?>
              <td class="num"><?php echo esc_html( number_format( $it['cgst'], 2 ) ); ?></td>
              <td class="num"><?php echo esc_html( number_format( $it['sgst'], 2 ) ); ?></td>
            <?php else : ?>
              <td class="num"><?php echo esc_html( number_format( $it['igst'], 2 ) ); ?></td>
            <?php endif; ?>
            <td class="num"><?php echo esc_html( number_format( $it['total'], 2 ) ); ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <table class="totals">
      <tr><td>Taxable Subtotal</td><td class="num"><?php echo esc_html( number_format( $gst['taxable_total'], 2 ) ); ?></td></tr>
      <?php if ( $gst['shipping_total'] > 0 ) : ?>
        <tr><td>Shipping</td><td class="num"><?php echo esc_html( number_format( $gst['shipping_total'], 2 ) ); ?></td></tr>
      <?php endif; ?>
      <?php if ( $is_intra ) : ?>
        <tr><td>Total CGST</td><td class="num"><?php echo esc_html( number_format( $gst['cgst_total'], 2 ) ); ?></td></tr>
        <tr><td>Total SGST</td><td class="num"><?php echo esc_html( number_format( $gst['sgst_total'], 2 ) ); ?></td></tr>
      <?php else : ?>
        <tr><td>Total IGST</td><td class="num"><?php echo esc_html( number_format( $gst['igst_total'], 2 ) ); ?></td></tr>
      <?php endif; ?>
      <tr><th>Grand Total (<?php echo esc_html( $order->get_currency() ); ?>)</th><th class="num"><?php echo esc_html( number_format( $gst['grand_total'], 2 ) ); ?></th></tr>
    </table>

    <div class="words">Amount in Words: <?php echo esc_html( GSTSnap_GST::amount_in_words( $gst['grand_total'] ) ); ?></div>

    <div class="sign">
      <div style="font-size:11px;color:#64748b;">Computer-generated GST Tax Invoice via GSTSnap.</div>
      <div style="text-align:right;">
        <div>For <strong><?php echo esc_html( $settings['legal_name'] ); ?></strong></div>
        <div style="margin-top:26px;border-top:1px solid #94a3b8;padding-top:4px;"><?php echo esc_html( $settings['signatory'] ); ?></div>
      </div>
    </div>
  </div>
</body>
</html>
		<?php
		exit;
	}
}
