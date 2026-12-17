=== Danport Delivery Rate Calculator ===
Contributors: danportdelivery
Tags: delivery, courier, calculator, shipping, quote
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Instant delivery quotes based on real Google driving mileage, with an authoritative server-side pricing engine and a dispatch request workflow.

== Description ==

A self-contained delivery quote calculator for Danport Delivery. Customers pick a pickup and delivery address from Google autocomplete, choose a delivery type, enter weight, date, time, urgency and anticipated wait, and see a fully itemised estimate that updates instantly.

Pricing is computed by a single PHP engine that is the only source of truth. Nothing sent by the browser about price, distance, fees or percentages is ever trusted: every quote and every submitted request is recalculated on the server from the current WordPress settings.

= Features =

* Shortcode `[danport_delivery_calculator]` — place it anywhere, no template editing
* Real driving distance via the Google Routes API (not the legacy Distance Matrix API)
* Google Places (New) address autocomplete with server-side Texas validation
* Six configurable delivery types with base fee, per-mile rate and included miles
* Weekend and recognised-holiday mileage replacement, applied exactly once
* Admin-managed holiday list — no third-party holiday API
* Configurable weight brackets (none ship by default, so no charges are invented)
* Off-hours percentage plus fixed fee, with configurable active hours
* Urgency markup applied exactly once, never to the wait-time fee
* Wait-time grace period and per-minute rate
* Full itemised breakdown, clearly labelled as an estimate
* Delivery request workflow stored as a private custom post type, with email notification
* Aggressive Google API cost control: routes are only requested when an address changes
* Integer-cents money handling with half-up rounding
* Assets load only on pages that contain the shortcode

= Google Cloud APIs required =

* Maps JavaScript API (browser key)
* Places API (New) (browser key for autocomplete, server key for place details)
* Routes API (server key)

Use two separate keys: a browser key restricted by HTTP referrer, and a server key restricted by IP address. The server key is never exposed to the browser and is never logged. Both can be defined in wp-config.php as DANPORT_GOOGLE_BROWSER_KEY and DANPORT_GOOGLE_SERVER_KEY.

= Not included by design =

No payment processing. No fuel surcharge, tax, credit card fee, vehicle fee, cold-chain fee, liftgate fee, minimum-order fee, Hot Shot fee, Next Morning price, or legacy $35/hour rule. Only documented, admin-configurable charges can affect a quote.

Submitting the form creates a REQUEST for dispatch confirmation. It does not confirm a delivery.

== Installation ==

1. Upload the `danport-delivery-rate-calculator` folder to `/wp-content/plugins/`, or install the zip via Plugins > Add New > Upload Plugin.
2. Activate the plugin. Default rates are seeded on activation and are never overwritten by updates.
3. Go to Danport Delivery > Google Maps and add your browser and server API keys.
4. Review Danport Delivery > Delivery Rates, Weight Rules, Hours & Surcharges and Holidays.
5. Add `[danport_delivery_calculator]` to any page.

See README.md in the plugin folder for the full setup guide, the authoritative pricing order, documented assumptions and the test results.

== Frequently Asked Questions ==

= Does it need Node, npm or Composer? =

No. The plugin is plain PHP, vanilla JavaScript and CSS with no build step. Node is only used by the optional developer test suite.

= Will changing the weight or date cost me another Google API call? =

No. A route is requested only when a pickup or delivery Place ID changes. Every other pricing input reuses the distance already retrieved, and results are cached server-side for 12 hours by default.

= Is the server API key visible in the page source? =

No. Only the browser key appears in the page, which is unavoidable for any client-side Google Maps integration — restrict it by HTTP referrer. The server key is used by PHP only and is never printed, localised or logged.

= What happens if no weight brackets are configured? =

The weight charge is $0.00. The weight is still required, displayed and stored with the request. No weight pricing is invented.

= Can it serve states other than Texas? =

Yes. Turn off "Restrict pickup and destination to Texas" on the Google Maps tab, or widen the allowed area with the `danport_delivery_service_area` filter.

= Does it process payments? =

No, and it never claims a delivery is confirmed.

== Changelog ==

= 1.0.2 =
* Prevented theme content from overlapping the delivery request modal.

= 1.0.1 =
* Fixed modal background locking and touch scrolling.

= 1.0.0 =
* Initial release.
