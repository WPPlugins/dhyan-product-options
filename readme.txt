=== Dhyan Product Options for WooCommerce ===
Contributors: dhyansoftware
Tags: woocommerce, product add-ons, product options, custom fields, file upload
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add custom options to WooCommerce products: text, swatches, dates and file uploads, with conditional logic and a live price total. Free.

== Description ==

Dhyan Product Options lets WooCommerce shoppers personalize what they buy: engraving text, a size dropdown, a color swatch, a delivery date or their own artwork file. Each option can add a fixed or percentage price, fields can show or hide based on earlier answers, and the product page shows the new total before the shopper adds the product to the cart. File uploads, conditional logic and live price totals are all included in the free plugin. Moving from WooCommerce Product Add-Ons? The built-in importer copies its groups and fields into drafts and lists everything that will differ before it saves anything.

**Try it first:** click **Live Preview** at the top of this page to open a demo store in your browser. [Documentation](https://dhyansoftware.com/docs/smart-addons/) | [What Pro adds](https://dhyansoftware.com/smart-addons/)

= Field types =

Ten field types:

* Text and textarea
* Dropdown, radio buttons, checkbox and checkbox group
* Image select (swatches with your own images)
* Date, with a fixed earliest and latest date
* File upload, one file per field
* Custom price (the shopper enters an amount, for example a donation or a gift card value)

= Prices =

* Fixed amount or percentage of the product price.
* Charged per quantity or once per order line (flat fee).
* The live price preview on the product page updates as the shopper chooses.
* The add-on price is added to the cart item price, so cart totals and taxes include it.

= Rules and validation =

* Required fields.
* Minimum and maximum length, a format (email, whole number or decimal number) and your own regular expression for text fields.
* Conditional logic: show or hide a field depending on other answers, with AND/OR rules.

= Where options appear =

* Option groups for one product, for every product in a category, or for the whole store.
* Several groups on the same product, in the order you choose.
* An Appearance page to match the options to your theme (colors, font sizes, spacing and density) without CSS.

= Orders =

* Every choice is saved on the order line and shown in the cart, checkout, order emails, My Account and the order screen.
* Uploaded files are stored privately and linked to the order; shop managers download them from the order screen.
* Works with the classic cart and checkout and with the cart and checkout blocks.
* Compatible with WooCommerce High-Performance Order Storage (HPOS).

= Managing groups =

* Duplicate a group, save it as a template, and create new groups from templates.
* Export a group to a file and import it on another store.
* Import option groups from WooCommerce Product Add-Ons (headings and quantity fields are not imported).
* Group, field and option texts can be translated with WPML or Polylang string translation.

= Dhyan Product Options Pro =

Everything described above is in this free plugin, with no trial period and nothing that expires. Dhyan Product Options Pro is a separate, optional add-on plugin, sold on dhyansoftware.com, for stores that need more:

* Formula pricing, for prices that depend on size or other answers.
* Show or hide an option group by user role or by date.
* Accordion layout for long option lists.
* Revenue analytics for your options.
* A/B testing of option groups.
* Priority email support.

See [what Pro adds](https://dhyansoftware.com/smart-addons/). The free plugin works on its own.

= Privacy and external services =

Dhyan Product Options does not connect to any external service. It sends no store, order or shopper data anywhere, loads nothing from a CDN, and bundles its own scripts, styles and font (Inter, SIL Open Font License 1.1).

The plugin's admin pages and its row on the Plugins screen link to pages on dhyansoftware.com (the documentation, a demo store and a page about the paid add-on plugin), to the WordPress.org support forum and to the support email address. These are ordinary links with no tracking parameters; nothing is sent unless you open them.

What the plugin stores on your site:

* Your option groups, in its own database tables.
* The shopper's choices, on the cart item and then on the order line, like other WooCommerce order data.
* Uploaded files, in `wp-content/uploads/saue-private/` under random file names. The original file name is kept only as order information. A file that is uploaded but not used in an order is deleted after 48 hours.

The plugin suggests text for your privacy policy (Settings > Privacy). WordPress's personal-data export lists the files a shopper uploaded with their orders. The personal-data eraser deletes those files when WooCommerce is set to remove personal data from orders on request (WooCommerce > Settings > Accounts & Privacy).

"Dhyan Product Options", "Dhyan" and the Dhyan Software logos are trademarks of Dhyan Software Private Limited and are not licensed under the GPL.

== Installation ==

1. Make sure WooCommerce 9.5 or later is installed and active.
2. In WordPress, go to Plugins > Add New Plugin, search for "Dhyan Product Options" and click Install Now, then Activate.
3. Open Dhyan Product Options in the admin menu and click to create your first option group.
4. Add fields, set their prices, choose where the group applies (a product, a category or the whole store) and save.
5. Open the product page in your shop to check the options and the live price.

== Frequently Asked Questions ==

= Is the free version limited or a trial? =

No. Everything in the description is in the free plugin. There is no trial period, and the plugin does not disable your options when you do not buy Pro.

= What does Pro add? =

Pro is a separate paid add-on from dhyansoftware.com. It adds formula pricing, option group visibility by user role or date, an accordion layout, revenue analytics, A/B testing and priority support. See https://dhyansoftware.com/smart-addons/ for details and prices.

= Can I try it before installing? =

Yes. Click Live Preview at the top of this page to open a demo store in your browser, with a sample product and an option group you can edit.

= Does it need WooCommerce? =

Yes. Dhyan Product Options extends WooCommerce products and does nothing without WooCommerce 9.5 or later.

= What are the minimum requirements? =

WordPress 6.6, PHP 8.0 and WooCommerce 9.5 or later. If your store runs older versions, update first or use a different product options plugin.

= Can I charge extra for an option? =

Yes. Each option can have a fixed price or a percentage of the product price, charged per quantity or once per order line. The product page shows the new total as the shopper chooses, and the cart totals and taxes include it.

= Can I show a field only when another option is chosen? =

Yes. Use conditional logic on a field: show or hide it when other fields have chosen values, with AND or OR rules.

= Where do I see what my customers chose? =

Every choice is saved on the order line and shown in the cart, checkout, order emails, My Account and the order screen. Uploaded files download from the order screen.

= Does it work with the cart and checkout blocks? =

Yes. The shopper's choices and the add-on prices appear in both the classic and the block cart and checkout.

= Can one group apply to many products? =

Yes. A group can be assigned to a single product, to all products in a category, or to the whole store. A product can show several groups.

= Can I import my add-ons from WooCommerce Product Add-Ons? =

Yes, from version 1.2.0. Keep WooCommerce Product Add-Ons (6.9.0 or newer) active, then go to Dhyan Product Options > Add-On Groups > Import and choose "From WooCommerce Product Add-Ons". A scan shows what carries over before anything is saved, every group is imported as a draft, and Product Add-Ons itself is not changed. Quantity and heading fields are not imported, and a few settings carry over with a difference; the import report lists each one. See https://dhyansoftware.com/docs/smart-addons/import-from-woocommerce-product-add-ons/ for details.

= Which files can shoppers upload? =

You choose per field: images (JPG, PNG, GIF, WebP), documents (PDF, Word, Excel, CSV, TXT, RTF, ZIP) or both. The default size limit is 5 MB per file and can be raised to 50 MB, up to your server's upload limit. Each file is checked against its extension and its real contents before it is saved.

= Are uploaded files private? =

They are saved under random names in `wp-content/uploads/saue-private/`, which the plugin protects with an `.htaccess` file on Apache and LiteSpeed. Nginx does not read `.htaccess`; on Nginx, add a rule such as `location ^~ /wp-content/uploads/saue-private/ { deny all; }` to your server configuration. Shop managers download the files from the order screen.

= Can I translate the options? =

Yes. Group names and descriptions, field labels, descriptions and placeholders, and option labels can be translated with WPML or Polylang string translation. The plugin's own interface is translatable on translate.wordpress.org.

= What happens to my data if I uninstall the plugin? =

Your option groups stay in the database, so reinstalling brings them back. Choices saved on past orders stay on those orders, and uploaded files stay in `wp-content/uploads/saue-private/`.

= Where can I get help? =

Use the support forum on WordPress.org, or see the documentation at https://dhyansoftware.com/docs/smart-addons/.

= How do I report a security issue? =

Please do not post security issues in the public support forum. Email security reports to support@dhyansoftware.com with "Security" in the subject line, the plugin version, and the steps to reproduce. We reply within 2 business days and credit reporters in the changelog if they wish.

== Screenshots ==

1. Options on the product page. The total updates as the shopper chooses.
2. A field that appears only when it is needed, using AND/OR conditions.
3. The same options on a phone.
4. Personalized gifts: engraving text, a delivery date and a price that updates.
5. Choices and prices carry through to the cart and checkout.
6. Uploaded files are stored privately and download from the order screen.
7. Ten field types, from text to file upload.
8. Fixed or percentage prices, charged per item or once per order line.
9. Match the options to your theme without writing CSS.

== Changelog ==

= 1.2.0 =
* New: import option groups from WooCommerce Product Add-Ons (version 6.9.0 or newer, while it is active), under Add-on groups → Import. A scan shows beforehand what will and will not carry over; every group arrives as a draft; groups that apply to all products there stay unassigned unless you tick them; running it again skips what is already imported. Headings and quantity fields are not imported. Product Add-Ons itself is not changed.
* Developers: new REST routes GET /saue/v1/importers/product-addons/scan and POST /saue/v1/importers/product-addons/run (manage_woocommerce).

= 1.1.0 =
* Option groups now need a product, a category or "All products" chosen on purpose. A group with nothing chosen is never shown and cannot be made live.
* New option groups start on one product. The product and category fields search as you type, so any product in the store can be chosen.
* Choosing "All products" asks for a confirmation before the group goes live on every product.
* New starter groups (gift options, engraving, upload your design) on the empty Add-on groups page and in "From template".
* After saving, a link opens the product page the group is live on.
* Groups saved before this version without a product or category are marked in the list, with one notice on the plugin's pages.
* Editing a group through the REST API without "assignments" now keeps its products and categories (before, it made the group store-wide); without "status" it keeps its status (before, it was switched live).
* The product field in the group editor also finds products that are still drafts.
* "Exclude global add-on groups" on a product now also hides groups that were made store-wide by default.
* The Help page lists what is free and what the paid add-on adds; the Plugins screen links to the documentation and the support forum.
* Developers: POST /saue/v1/addons now answers 422 with a code (for example saue_assignments_required) when "assignments" is missing or invalid.
* Cart: the price of a product in the cart now follows the product's current price, so a price change or an ended sale reaches carts that already hold the product.
* Product page: on a variable product, the add-ons total is shown only after a variation is chosen.
* Product page: the variation row, price and add-ons box keep the full form width and stay left-aligned on themes that centre the add-to-cart form.
* After an update that changes only the storefront stylesheet, visitors get the new file at once instead of a cached copy.

= 1.0.1 =
* Lower minimum versions: WordPress 6.6, PHP 8.0, WooCommerce 9.5.
* Block checkout on WooCommerce 9.5 to 9.8: a file uploaded with an order is linked to that order when it is placed, as on newer WooCommerce, also after a declined payment.

= 1.0.0 =
* First release on WordPress.org.

== Upgrade Notice ==

= 1.2.0 =
Adds an importer for WooCommerce Product Add-Ons groups. Every imported group is saved as a draft for you to review.

= 1.1.0 =
Every group now needs a product, a category or a confirmed "All products". Older groups that applied store-wide keep showing and are badged in the list for you to confirm. Cart prices now follow later price changes.

= 1.0.1 =
Lowers the minimum versions to WordPress 6.6, PHP 8.0 and WooCommerce 9.5.

= 1.0.0 =
First release on WordPress.org.
