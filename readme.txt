=== RentoHost PMS ===
Contributors: rentohost
Tags: hotel, booking, vacation-rental, channel-manager, ical
Requires at least: 6.4
Tested up to: 6.6
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Property management system and booking engine for hotels, vacation rentals, B&Bs, and guest houses.

== Description ==

RentoHost separates what a guest books (an accommodation type) from the physical room assigned at checkout.

* Accommodation types with galleries, amenities, occupancy limits, and public presentation
* Hidden physical room units for exact inventory
* Date-range and weekday dynamic pricing
* Mandatory fees and optional add-ons
* Ledger-backed availability search (no slow post-meta scans on the hot path)
* Atomic unit assignment during checkout
* Two-way iCal channel manager
* Stripe Checkout and PayPal Standard
* Gutenberg blocks and Elementor widgets
* REST API under `/wp-json/rentohost/v1/`

== Installation ==

1. Upload the `rentohost` folder to `/wp-content/plugins/`
2. Activate RentoHost PMS
3. Create Accommodation Types, then Physical Rooms mapped to those types
4. Configure pricing, fees, and payment settings
5. Add the Search Wizard block (or `[rentohost_search]`) to a page

== REST API ==

* `GET /wp-json/rentohost/v1/search`
* `POST /wp-json/rentohost/v1/quote`
* `POST /wp-json/rentohost/v1/checkout`
* `POST /wp-json/rentohost/v1/checkout/pay`
* `GET /wp-json/rentohost/v1/reservation/{code}`
* `POST /wp-json/rentohost/v1/webhooks/stripe`
* `POST /wp-json/rentohost/v1/webhooks/paypal`

Outbound iCal feeds: `/rentohost-ical/{unit_id}/{token}.ics`

== Changelog ==

= 1.0.0 =
* Initial release
