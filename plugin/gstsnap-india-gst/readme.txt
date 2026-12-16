=== GSTSnap India GST ===
Contributors: swarajt2
Tags: woocommerce, india gst, gst invoice, gstr1, hsn code
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatic CGST/SGST vs IGST splits, Mod-36 checkout GSTIN validation, product HSN/SAC codes, printable Indian GST Tax Invoices, and GSTR-1 CSV export.

== Description ==

**GSTSnap** makes Indian GST billing simple and fast for WooCommerce stores — lightweight, WooCommerce HPOS compatible, and zero external PDF library bloat.

**Free Features:**
* Store GST Profile (Legal Name, 15-char Store GSTIN, Registered State/UT, Default HSN/SAC, Signatory)
* Optional **Buyer GSTIN** field on WooCommerce Checkout with official **ISO/Mod-36 checksum validation**
* Per-product **HSN / SAC Code** field under Product Data
* Automatic **Intra-State (CGST + SGST)** vs **Inter-State (IGST)** tax breakdown on Order Admin, Thank-You page, and Order Emails
* Clean, 1-click **Printable GST Tax Invoice (Original for Recipient)** with Place of Supply, HSN column, CGST/SGST/IGST columns, and Indian Rupees in words (`Crore / Lakh / Thousand`)

**Pro Features (Optional Upgrade):**
* 1-click monthly **GSTR-1 B2B Invoices CSV**, **GSTR-1 B2CS State-Wise Summary CSV**, and **GSTR-1 HSN Summary CSV** exports ready for your Chartered Accountant
* Custom Financial Year invoice prefixes (e.g. `FY26-27/`)

== Installation ==

1. Upload the `gstsnap-india-gst` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin (requires WooCommerce).
3. Go to **WooCommerce -> GSTSnap (India GST)** to enter your Legal Business Name, Store GSTIN, and Registered State.

== Frequently Asked Questions ==

= Is GSTSnap compatible with WooCommerce HPOS (High-Performance Order Storage)? =
Yes, GSTSnap declares full `custom_order_tables` compatibility and uses official WooCommerce CRUD order meta APIs.

= How does GSTSnap decide between CGST+SGST and IGST? =
It compares your store's Registered State/UT against the customer's shipping (or billing) state. Same state = Intra-State (50% CGST + 50% SGST); different state = Inter-State (100% IGST).

== Changelog ==

= 1.0.1 =
* Tested up to WordPress 7.2, aligned plugin slug and text domain (`gstsnap-india-gst`), and switched CSV export to pure-PHP streaming for WordPress Plugin Check compliance.

= 1.0.0 =
* Initial release with Mod-36 checkout GSTIN validation, HSN/SAC codes, automatic CGST/SGST vs IGST breakdown, printable Tax Invoices, and Pro GSTR-1 CSV exporter.
