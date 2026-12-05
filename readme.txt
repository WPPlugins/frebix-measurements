=== Frebix Measurements ===
Contributors: frebix
Tags: woocommerce, measurements, tailoring, made to measure, clothing
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Made-to-measure clothing for WooCommerce: customers enter body measurements in a measuring drawer, saved to each order line.

== Description ==

Frebix Measurements is for tailors and fashion stores that make clothes to measure.

On the product page, customers choose "Standard size" or "Made to measure". Made to measure opens a measuring drawer with the fields you set up (bust, waist, hips, or anything else). The values are attached to that cart line, so the order, the order emails and the admin order screen show exactly what the customer entered for each item.

The drawer shows a tailor's dress form with the tape drawn where each measurement goes; the line lights up for the field in focus, with how-to text beside it.

* Your own fields: name, picture (where the tape goes), placeholder, help text, required, and a lowest and highest value.
* When made to measure, the size is either still asked (as the closest standard size) or not asked at all; orders say "Made to measure" either way.
* After saving, the measurements show under the choice with an Edit link.
* On phones the drawer is a bottom sheet with the Save button always in reach.
* Show the button on every product, on chosen categories, or product by product.
* "Measurements required to buy" per product, and required fields that are checked before the item goes in the cart.
* Centimetres or inches, with an optional cm / in switch for customers. Values are saved in the unit the customer chose and always shown with it.
* Signed-in customers keep their measurements in their account and see or delete them under My account > My measurements.
* Measurements under each order line on the thank-you page, in HTML and plain-text emails, and in the admin order screen, plus a box with a Print button.
* A Customers screen with search, pages and a CSV export.
* Works with the Cart and Checkout blocks and with High-Performance Order Storage.

= Measurements Pro =

Pro adds two more drawer styles (One at a time and Tape), ready field sets, a check for values typed in the wrong unit, fit preference and a note for the tailor, and more saved sets per customer. Pro is a separate download from [frebix.com](https://frebix.com/measurements/). This free plugin works on its own and never needs it.

== Installation ==

1. Upload the plugin and activate it. WooCommerce must be active.
2. Go to Frebix > Measurements to choose the unit and where measurements show.
3. Open the Fields tab and set up the measurements you need.

== Frequently Asked Questions ==

= Why does adding the same product twice give two cart lines? =

On purpose. Each time a customer adds an item with measurements, it gets its own cart line, so two dresses for two different people are never merged into one line with one set of measurements. Products without measurements stack as usual.

= Can I rename a field? =

Yes. Each field has a fixed id, and values are saved under that id, so renaming a field keeps every value customers already saved and older orders keep their values.

= Where do customers manage their saved measurements? =

Under My account > My measurements (when customer profiles are switched on). If your theme already has its own "My measurements" page, the plugin leaves that page to the theme.

== Screenshots ==

1. The product page: Standard size or Made to measure.
2. The measuring drawer: a dress form with the tape drawn where each measurement goes.
3. On phones the drawer is a bottom sheet with Save always in reach.
4. After saving, the measurements show under the choice with an Edit link.
5. The admin order screen: measurements under the order line and in their own box with a Print button.
6. Your own fields: name, group, lowest and highest value, picture, help text and required.
7. Show the button on every product, on chosen categories, or product by product.

== Privacy ==

Body measurements are personal data. This plugin:

* stores measurements on order lines, in the visitor's shopping session until checkout, and, for signed-in customers who choose "Save to my account", on their account;
* adds them to WordPress's personal data export (Tools > Export Personal Data);
* removes the ones saved on the account with Tools > Erase Personal Data. Measurements on orders are removed too when WooCommerce is set to remove personal data from orders on request (WooCommerce > Settings > Accounts & Privacy); otherwise they are kept with the order;
* suggests text for your privacy policy (Settings > Privacy > Policy guide).

Deleting the plugin keeps all data, unless you switch on "Delete settings and saved customer measurements when the plugin is deleted" under Settings > Advanced. Measurements on orders are always kept.

The plugin sends no data to other sites.

== Changelog ==






= 2.2.6 =
* Fixed: "1 sets of measurements" in the drawer and in the cart message when customers can keep one set.
* Readme: screenshot captions.

= 2.2.5 =
* Safer output and input handling throughout (escaping and cleaning).

= 2.2.4 =
* The drawer's reassurance line now reads "We check every set before cutting…" by default (no mention of a tailor). It stays editable under Settings → On the product page.

= 2.2.3 =
* The made-to-measure choice also keeps its gap below a variable product's buttons.

= 2.2.2 =
* The Standard size / Made to measure choice keeps a gap when a theme shows it after the Add to cart and Buy now buttons.

= 2.2.1 =
* Three drawer styles (Dress form, One at a time, Tape), a Standard size or Made to measure choice, fit and tailor notes, and the shared kit security update. A shop moving over from Frebix Panel's built-in Measurements keeps its settings.

= 2.2.0 =
* Settings, actions, classes and file handles renamed to frebix_measurements_ names; existing settings move over by themselves the first time 2.2.1 runs.
* The free version no longer carries code or notes for Pro features.

= 2.2.0 =
* Measurements Pro: One at a time and Tape drawers, ready field sets, the wrong-unit check, fit preference and tailor notes, and more saved sets per customer. Everything else stays free.
* Three drawer styles to choose from: Dress form, One at a time, Tape (the last two with Pro).
* "Standard size or Made to measure" choice on the product page, with the saved measurements and an Edit link under it.
* When made to measure, the size can stay as "closest standard size" or not be asked at all.
* Fit preference and a note for the tailor, shown on the cart, order, emails, admin and in the personal data export.
* Each field can have a picture (where the tape goes on the dress form); ready-made field sets.
* "Did you mean…?" for values that look like the other unit.
* Phones: the drawer is a bottom sheet; the Save button stays in reach; the page behind no longer scrolls.
* Fixed: a theme's number-field styles could push the number under the unit, and the browser's arrows sat on top of it.
* Fixed: with "Made to measure" chosen, a signed-in customer's saved profile was used even when they never confirmed it for that item.
* After saving, the drawer closes at once and the page announces it; a "frebix:measurements-saved" event lets themes react.
* Default button colour is now near-black.

= 2.1.2 =
* New Frebix logo in the footer, signature and WordPress menu icon.

= 2.1.1 =
* The Frebix page in your dashboard is now a home for your plugins: what needs you, which plugins have updates, and each plugin's state.

= 2.1.0 =
* Customer unit switch (cm / in) in the panel; values are saved and shown in the unit the customer chose.
* Saved measurement sets for signed-in customers: pick one in the panel, manage them under My account > My measurements.
* Values are checked on the server: known fields only, numbers, lowest and highest value, required fields.
* Panel width setting now applies. Panel is a proper dialog: focus moves in and back, stays inside while open, Escape closes, labels are translated.
* Fields keep a fixed id, so renaming a field keeps saved values and profiles (existing data needs no change).
* Default texts (field names, help text, button labels) show in the visitor's language.
* Personal data export and erase, suggested privacy policy text, and an optional clean-up when the plugin is deleted.
* Customers screen: pages, search and CSV export.
* Button colours and sizes are checked before use; admin styles load on order screens only; Print button no longer writes a new window.
* Removed old backup files and unused code.

= 2.0.0 =
* Current release.
