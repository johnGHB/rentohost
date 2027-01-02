=== RentByHosting PMS ===
Contributors: rentbyhosting
Tags: hotel, booking, vacation-rental, channel-manager, ical
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.3.193
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Property management system and booking engine for condo units and vacation rentals.

== Description ==

RentByHosting manages each condo unit as a bookable listing.

* Condo units with featured images, photo galleries, a title line, and a details list
* Check availability on each condo page, continuing into quote and checkout
* Published condo units appear on the homepage navigation
* Airbnb-style multi-unit calendar for direct and synced channel stays, with a Settings color for reservations made in this application
* Set a nightly rate from the Unit Calendar or Month Calendar screen, including a Year view that shows three months on each row; those day prices stay in sync and do not create Pricing rules
* Date-range and weekday dynamic pricing
* Base tax from Settings plus per-unit state, county, and city rates on each reservation, starting at 6%, 6%, and 1%
* Mandatory fees and optional add-ons
* Damage protection fee and coverage amount in Settings, starting at $49 for $1000 of coverage, added at checkout when the fee is nonzero
* Ledger-backed availability search
* Two-way iCal channel manager with a calendar color for each inbound feed, defaulting to pink
* Stripe Checkout, PayPal Standard, Venmo, and Zelle
* Guest account shortcode `[rbh_account]` with login, registration, WordPress users, and reservation cancellation
* Guest reviews shortcode `[rbh_reviews]` for posting reviews saved in the WordPress Comments list and showing approved reviews with a condo unit filter. Use `[rbh_reviews form="no"]` to show the list without the form
* Post shortcodes `[rbh_posts]` and `[rbh_postshow]` for creating posts and showing published posts from the WordPress Posts list
* Condo unit shortcode `[rbh_2units]` for a two-column homepage-style grid of picture links and captions
* Text and image shortcodes `[rbh_text_image]` and `[rbh_image_text]` for homepage-style two-column text and image blocks, with media library image selection
* Contact shortcode `[rbh_contact]` for a first name, last name, email, and message form that emails the admin
* Special promotion shortcode `[rbh_promotion]` for a color-changing banner that shows the Settings promo message
* About Me shortcode `[rbh_aboutme]` that shows a circular host photo when used as a menu label, a host card on a page, and the full host profile on the About Me page. Use `view="card"` or `view="profile"` to choose, and `count` to set how many recent reviews the profile shows
* Message board on the Messages page, also available as `[rbh_messages]`, with guest threads, conversation history, photo or video attachments, and an administrator search to start a conversation
* Cancellation rules on the Cancellations submenu for return percentages if cancelled within or prior to a period since reservation or before check-in
* Coupon codes on the Coupons submenu with a percent or fixed stay-subtotal discount and a period of time, future expiry date, or date range
* Gutenberg blocks and Elementor widgets
* REST API under `/wp-json/rentbyhosting/v1/`

== Installation ==

1. Upload the `rentbyhosting` folder to `/wp-content/plugins/`
2. Activate RentByHosting PMS
3. Add condo units (featured image, gallery, title line, details, and rates)
4. Configure pricing, taxes, fees, and payment settings
5. Visit a condo unit page or add the Search Wizard block to start taking bookings

== REST API ==

* `GET /wp-json/rentbyhosting/v1/search`
* `POST /wp-json/rentbyhosting/v1/quote`
* `POST /wp-json/rentbyhosting/v1/checkout`
* `POST /wp-json/rentbyhosting/v1/checkout/pay`
* `POST /wp-json/rentbyhosting/v1/checkout/paypal-fee`
* `POST /wp-json/rentbyhosting/v1/checkout/stripe-fee`
* `POST /wp-json/rentbyhosting/v1/checkout/venmo-fee`
* `POST /wp-json/rentbyhosting/v1/checkout/discard`
* `GET /wp-json/rentbyhosting/v1/reservation/{code}`
* `POST /wp-json/rentbyhosting/v1/webhooks/stripe`
* `POST /wp-json/rentbyhosting/v1/webhooks/paypal`

Outbound iCal feeds use query-string URLs from Channel Manager (no custom rewrite rules).

== Changelog ==

= 1.3.193 =
* Add a Month or Year view on the Month Calendar, with Year showing three months on each row

= 1.3.192 =
* Filter reservations by status in the search box as well as the status list

= 1.3.191 =
* Filter reservations by condo unit name as well as code, guest, and email

= 1.3.190 =
* Send pending booking emails when payment starts, and email the guest and admins when an unpaid reservation expires

= 1.3.189 =
* Add a footer link to the website on every guest email

= 1.3.188 =
* Add a dropdown next to Guest Reviews in [rbh_reviews] to filter reviews by condo unit

= 1.3.187 =
* Add the [rbh_aboutme] shortcode for a circular host photo in the menu and a host profile card, with About Me settings for the photo, host name, and page

= 1.3.186 =
* Rename [rbh_comments] to [rbh_reviews], with form="no" to show only the review list
* Update the review form labels to Add a Review, Review, Post Review, and Guest Reviews

= 1.3.185 =
* Show the average star rating from guest comments next to the condo unit title

= 1.3.184 =
* Convert the nine existing guest reviews to the rbh_comments format and give each a 5 star rating

= 1.3.183 =
* Add a Return to pending action for manually confirmed reservations, such as Venmo or Zelle payments confirmed by mistake

= 1.3.182 =
* Email guests Venmo payment instructions with a deadline and expire reservations when no payment is reported in time
* Ask guests for the Venmo username they paid from and remind admins about Venmo payments waiting for review
* Hide Venmo close to check-in and record manually confirmed Venmo reservations as paid by Venmo

= 1.3.181 =
* Confirm Stripe and PayPal reservations only after the payment provider verifies the payment, amount, and currency
* Reject Stripe webhook notifications that are unsigned or arrive when no webhook signing secret is set
* Keep Venmo reservations pending for manual confirmation and stop cancelling them when the guest goes Back
* Block every night of a stay when confirming a reservation whose hold expired, and alert admins when a paid reservation cannot be confirmed

= 1.3.180 =
* Mark the reservation cancelled when the guest cancels payment on PayPal, Stripe, or Venmo so it stays on the Accounts page

= 1.3.179 =
* Capitalize the Recent Reservations heading on the Dashboard screen

= 1.3.178 =
* Capitalize the Set Price heading on the Month Calendar screen

= 1.3.177 =
* Capitalize the Add Rule and Existing Rules headings on the Pricing screen

= 1.3.176 =
* Capitalize the Add Fee heading and button on the Fees & Add-ons screen

= 1.3.175 =
* Capitalize the Default Return (%) label on the Cancellation screen

= 1.3.174 =
* Capitalize the Outbound Export Links and Inbound Feeds headings in Channel Manager

= 1.3.173 =
* Capitalize the first letter of every word in Settings labels and section headings

= 1.3.172 =
* Prevent the same media file from being added more than once to a condo unit gallery

= 1.3.171 =
* Split the condo unit gallery button into Add Media, which keeps existing images, and Edit Media, which explains how selection works

= 1.3.170 =
* Add a None option to the Settings Special Promotion Time Period list to turn off the promotion

= 1.3.169 =
* Add 1 Day, 2 Days, and 3 Days options to the Settings Special Promotion Time Period list

= 1.3.168 =
* Add 1 Week and 2 Weeks options to the Settings Special Promotion Time Period list

= 1.3.167 =
* Add a Time Period and start date to the Settings Special Promotion so it applies only during that period

= 1.3.166 =
* Limit Channel Manager calendar exports to confirmed reservations made in RentByHosting

= 1.3.165 =
* Add a Copy button before Edit and Delete for Channel Manager outbound export links

= 1.3.164 =
* Keep the last submitted inbound feed color selected on the Channel Manager form

= 1.3.163 =
* Replace the Channel Manager inbound feed color picker with an alphabetical dropdown of preset colors

= 1.3.162 =
* Keep the [rbh_promotion] banner the same width as the Full Width page template content

= 1.3.161 =
* Discount checkout stays by the Settings Special Promotion percent, and keep the promotion banner hidden when the message is blank

= 1.3.160 =
* Add a Settings Special Promotion percent and message, shown by the [rbh_promotion] color-changing banner shortcode

= 1.3.159 =
* Allow 0.5 increments for the Settings Stripe, PayPal, and Venmo transaction fee fields

= 1.3.158 =
* Add a 9 months option to the Settings Max Reservation Time list

= 1.3.157 =
* Grey out unoverridden gap days on the checkout availability calendar and add a Gap day legend

= 1.3.156 =
* Show Month Calendar months for 3 years forward from the selected month

= 1.3.155 =
* Darken Month Calendar gap-day backgrounds while keeping the day prices clearly visible

= 1.3.154 =
* Add a Month Calendar Override Gap Day toggle so selected short gap days can be reserved below the default minimum nights

= 1.3.153 =
* Grey out Month Calendar gap days between reservations that are shorter than the Settings default minimum nights

= 1.3.152 =
* Rename the Month Calendar unit label to Condo Unit and add Import to copy calendar prices from another unit

= 1.3.151 =
* Focus the Unit Calendar on today when first opening that submenu

= 1.3.150 =
* Add a Clear button next to Submit on the Month Calendar screen to empty the price box

= 1.3.149 =
* Make Month Calendar date borders a little more visible

= 1.3.148 =
* Keep the last viewed condo unit when returning to the Month Calendar or Pricing submenu

= 1.3.147 =
* Clear Month Calendar date selections when clicking outside the calendar area

= 1.3.146 =
* Keep the Month Calendar title visible when opening that submenu, and clear selected dates after a price is submitted

= 1.3.145 =
* Rename the Calendar submenu to Unit Calendar

= 1.3.144 =
* Add a Monthly Calendar title above the unit selection on the Month Calendar screen, and rename the Pricing page title to Pricing Rules

= 1.3.143 =
* Let Month Calendar dates be selected individually, and apply the panel price to every selected date

= 1.3.142 =
* Add a Month Calendar submenu, keep Calendar and Month Calendar day prices in sync, and stop writing those prices as Pricing rules

= 1.3.141 =
* Sort Pricing screen rules by label, then by priority

= 1.3.140 =
* Allow Taxes screen rates and the combined rate in whole numbers and 0.5 increments

= 1.3.139 =
* Add a Lodging tax column on the Taxes screen after Property tax

= 1.3.138 =
* Add a Property tax column on the Taxes screen and show the combined rate as a whole number

= 1.3.137 =
* Add a Percent per stay fee calculation based on the nightly rate subtotal

= 1.3.136 =
* Add a Property defaults setting to delete Messages threads older than 1 week through 5 years

= 1.3.135 =
* Create a Messages thread on login only when none exist, and otherwise open the latest thread

= 1.3.134 =
* Rename the Messages New thread button to New Conversation

= 1.3.133 =
* Add a New thread button at the bottom of the Messages thread panel for every logged-in user

= 1.3.132 =
* Discard blank Messages threads when an administrator or guest logs out

= 1.3.131 =
* Keep the Messages menu opening the Messages page for logged-in guests and subscribers

= 1.3.130 =
* Highlight the Messages top menu in red while an administrator or guest has unread messages

= 1.3.129 =
* Keep the Messages menu visible after logout by refreshing the public page cache and restoring the menu item

= 1.3.128 =
* Keep the Messages page focused on the conversation after selecting a thread or sending a message

= 1.3.127 =
* Make the Messages board boundary lines more visible

= 1.3.126 =
* Start a new Messages thread when a guest logs out and logs back in

= 1.3.125 =
* Change the Messages search placeholder to Search for a user

= 1.3.124 =
* Keep the Messages menu and Messages page available when the visitor is logged out

= 1.3.123 =
* Delete a guest conversation when that non-admin user is deleted from the Users list

= 1.3.122 =
* Add a Messages page board where guests see their own conversations and administrators see every guest thread
* Add an administrator search on the Messages board so a conversation can be started with a user or guest

= 1.3.121 =
* Add a Date range option on Coupons so a code is valid from a start date through an end date

= 1.3.120 =
* Move Cancellation and Coupons from Settings to their own submenus below Fees & Add-ons

= 1.3.119 =
* Show a User account confirmed checkbox on the user profile. Checking it confirms the account, clearing it marks the account unconfirmed, and the mphb_customer capability entry is removed

= 1.3.118 =
* Confirm new Accounts-page users by email before login, and confirm checkout accounts when the reservation is paid

= 1.3.117 =
* Add an Add Reservations submenu below Reservations that opens the same Create unit picker

= 1.3.116 =
* Move the Dashboard submenu to the top of the RentByHosting menu, before Condo Units

= 1.3.115 =
* Limit Calendar and Pricing priority boxes to 0 through 100 in steps of 10

= 1.3.114 =
* Style the homepage Pending Reservation link as a blinking red and blue button

= 1.3.113 =
* Show a blinking Pending Reservation link below the home menu for a logged-in guest with a pending reservation

= 1.3.112 =
* Show the PayPal email or Venmo ID on the checkout transaction fee notice

= 1.3.111 =
* Add a Priority field to the Calendar Set Rate popup, defaulting to 100

= 1.3.110 =
* Add Import Prices and Delete All Rules on the Pricing submenu

= 1.3.109 =
* Add a 3% Venmo transaction fee in Settings and apply it at checkout with the same notice used for Stripe and PayPal

= 1.3.108 =
* Add a Flat Rate description on the Pricing submenu explaining that taxes and fees are skipped except Stripe, PayPal, and Venmo transaction fees

= 1.3.107 =
* Arrange the pricing rule form so Label and Type, the dates and yearly checkbox, and Nightly price each sit on their own line

= 1.3.106 =
* Add a yearly recurrence checkbox for pricing rules and apply those dates every year

= 1.3.105 =
* Set the default Max Reservation Time to 1 year

= 1.3.104 =
* Add a Max Reservation Time setting and block stays that extend past that date

= 1.3.103 =
* Keep the pricing calendar on the current month after a pricing rule is added

= 1.3.102 =
* Set the pricing rule end date to the start date when the start date is chosen

= 1.3.101 =
* Make weblinks in condo details active after the condo unit is updated

= 1.3.100 =
* Mark the checkout calendar check-out date blue as soon as it is tapped on a phone

= 1.3.99 =
* Keep the checkout calendar check-out date highlighted on phone screens right after it is tapped

= 1.3.98 =
* Keep checkout calendar check-in and check-out dates highlighted while the pointer is on them

= 1.3.97 =
* Step the condo default nightly rate by whole numbers and block negative rates

= 1.3.96 =
* Step Calendar and Pricing price fields by whole numbers and show Calendar prices without decimals

= 1.3.95 =
* Step Taxes, Fees, and Settings number fields by whole numbers, including rates and percents

= 1.3.94 =
* Make number field up and down arrows larger

= 1.3.93 =
* Step non-price and non-rate number fields by whole numbers

= 1.3.92 =
* Narrow the Condo Units title column while keeping the hover actions on one line

= 1.3.91 =
* Remove the Comments column from the Condo Units list and show unit comments on the condo edit screen

= 1.3.90 =
* Keep the Condo Units list hover actions on one line

= 1.3.89 =
* Record Reservations Refund amounts on a Guest satisfaction refund line and leave Refund due for cancellation refunds

= 1.3.88 =
* Add a Reservations Refund action that records the amount and description and emails the guest and admins

= 1.3.87 =
* Fit the Accounts checkout payment buttons on one line on desktop screens

= 1.3.86 =
* Add a Zelle bank notice under the checkout Pay Now (Zelle) instructions

= 1.3.85 =
* Center the Calendar view on today's date when the Today button is clicked

= 1.3.84 =
* Add a Calendar Sync All Feeds button and allow nightly rates to be changed on reserved future dates

= 1.3.83 =
* Show synced channel reservation details when clicking those reserved dates on the Calendar screen

= 1.3.82 =
* Add a Pay Now button on the Accounts page for pending reservations that reopens checkout payment

= 1.3.81 =
* Delete an unpaid PayPal, Stripe, or Venmo reservation and return to Check Availability when the guest uses the browser Back button

= 1.3.80 =
* Make the checkout availability calendar previous and next arrows larger and higher contrast

= 1.3.79 =
* Open Venmo checkout with the payment-link page and treat a Venmo ID ending in .com as the username

= 1.3.78 =
* Add a Venmo ID in Settings and a checkout Pay Now button that opens Venmo, then returns to continue processing or cancels the reservation if payment is unsuccessful

= 1.3.77 =
* Add a cancellation rule option to return a percent if cancelled prior to a period, and keep the shortest matching period when rules overlap

= 1.3.76 =
* Make the check-in and check-out fields the same length as the adults and children fields on small phone screens

= 1.3.75 =
* Align the [rbh_text_image] and [rbh_image_text] grid size with [rbh_2units]

= 1.3.74 =
* Fit the Check Availability form and availability calendar on small phone screens

= 1.3.73 =
* Show the availability calendar on a condo unit checkout screen even when the unit inventory status is not Active

= 1.3.72 =
* Scroll the Calendar screen between months when a rate selection is dragged to the left or right edge of the screen

= 1.3.71 =
* Show the coupon start date in a box before Remove when Period of time is selected

= 1.3.70 =
* Show a checkout availability calendar for each condo unit, with reserved or blocked dates in pink and available future dates in green

= 1.3.69 =
* Add a Max Reservation Nights setting, defaulting to 180, and block stays that exceed it during availability and checkout
* Enforce each condo unit minimum nights during availability, booking, and payment

= 1.3.68 =
* Show a Continue hint next to Cancel after a condo unit is selected for Create

= 1.3.67 =
* Delete the unpaid reservation when the guest cancels PayPal or Stripe Checkout

= 1.3.66 =
* Add a Max guests limit on condo units and check adults, children, and guests on Check Availability and Confirm reservation

= 1.3.65 =
* Send the reservation name, email, and phone with PayPal Checkout

= 1.3.64 =
* Create or update the Stripe Customer from the reservation name, email, and phone before Checkout

= 1.3.63 =
* Align Amount and Calculation with Name and Applies to on the Fees & Add-ons form

= 1.3.62 =
* Send reservation admin emails from the Settings admin email and allow Resend admin email

= 1.3.61 =
* Add a Create action on the Reservations list that opens a condo unit Check Availability screen

= 1.3.60 =
* Keep Settings admin email and From name/email editable and save the changed values
* Allow Settings to save when a hidden coupon amount field is unused

= 1.3.59 =
* Allow multiple comma-separated admin emails in Settings

= 1.3.58 =
* Add reservation list checkboxes and bulk Confirm, Cancel, and Delete actions

= 1.3.57 =
* Enable editing of existing fees on the Fees & Add-ons list

= 1.3.56 =
* Keep the Pricing submenu at the same scroll position after clicking Edit

= 1.3.55 =
* Highlight reserved dates in pink on the Pricing calendar and leave all other dates white

= 1.3.54 =
* Allow adding, editing, and deleting pricing rules from the Pricing submenu even when the dates are reserved

= 1.3.53 =
* Align the Pricing submenu Flat Rate checkbox with the nightly price box

= 1.3.52 =
* Keep every weekday checked and locked for Date range pricing rules

= 1.3.51 =
* Enable editing of pricing rules in the Pricing submenu, while reserved dates still cannot be changed

= 1.3.50 =
* Block calendar and pricing rate changes on reserved dates and show a popup error when saving

= 1.3.49 =
* Make Channel Manager Edit open the iCal URL for outbound export links and inbound feeds

= 1.3.48 =
* Enable editing and deletion of Channel Manager outbound export links, and show each inbound feed color after the iCal URL

= 1.3.47 =
* Default Channel Manager calendar color pickers to pink

= 1.3.46 =
* Add a Property defaults color picker in Settings, defaulting to orange, and use that color for reservations made in this application on the calendar

= 1.3.45 =
* Add a Channel Manager color picker for each inbound feed and use that color on the calendar

= 1.3.44 =
* Add a Coupons section in Settings with a percent or fixed stay-subtotal discount, defaulting new coupons to 10%

= 1.3.43 =
* Add a Flat Rate checkbox for calendar and pricing rules, and skip taxes and fees when every stay night is a flat rate

= 1.3.42 =
* Delete the unpaid reservation when Back or Cancel is selected during checkout and payment

= 1.3.41 =
* Add a Stripe transaction fee setting, defaulting to 3%, and apply it at checkout after Stripe is chosen

= 1.3.40 =
* Add a PayPal transaction fee setting, defaulting to 3%, and apply it at checkout after PayPal is chosen
* Add a Cancel button next to Continue that returns to the Check availability screen

= 1.3.39 =
* Set the default check-in to 4 PM and the default check-out to 10 AM CST

= 1.3.38 =
* Move the Featured image block to the top and the Publish block to the bottom on the Add Condo Unit screen

= 1.3.37 =
* Add [rbh_contact] to send a first name, last name, email, and message to the admin

= 1.3.36 =
* Allow [rbh_text_image] and [rbh_image_text] to select an image from the media library

= 1.3.35 =
* Add [rbh_text_image] and [rbh_image_text] for homepage-style text and image columns, with the image above the text on small screens

= 1.3.34 =
* Add [rbh_2units] to display condo units as two-column picture links with captions like the homepage

= 1.3.33 =
* Rename all shortcodes from the [rentbyhosting_] prefix to [rbh_]

= 1.3.32 =
* Add [rbh_posts] and [rbh_postshow] so posts can be created and shown in alignment with the WordPress Posts list

= 1.3.31 =
* Rename the guest reviews shortcode to [rbh_reviews]

= 1.3.30 =
* Align [rbh_comments], [rbh_reviews], and the WordPress Comments list on the same approved guest comments, condo units, and ratings

= 1.3.29 =
* Add the [rbh_comments] shortcode so guests can post comments and reviews that are recorded in the WordPress Comments list

= 1.3.28 =
* Add the [rbh_reviews] shortcode to display guest comments and reviews on a page

= 1.3.27 =
* Add a Settings damage protection fee and coverage amount, defaulting to $49 for $1000 of coverage, charged at checkout when the fee is nonzero and cancelled like other fees

= 1.3.26 =
* After check-in, only administrators can cancel a reservation, and fees and taxes are left out of the refund

= 1.3.25 =
* Let guests cancel reservations from My Account using Settings cancellation rules, and let administrators override the return percent

= 1.3.24 =
* Collect first name and last name at checkout and account registration

= 1.3.23 =
* Allow administrators to change a user role from the WordPress Users screen

= 1.3.22 =
* Leave PayPal sandbox unchecked by default and use live PayPal checkout

= 1.3.21 =
* Remove an unpaid reservation when checkout payment fails so it does not stay in Reservations

= 1.3.20 =
* Change the availability result button from Select to Book Now

= 1.3.19 =
* Label the reservation ID on the checkout payment and confirmation screens

= 1.3.18 =
* Always show Pay now (Zelle) at checkout and report an error when the Zelle identity has not been set

= 1.3.17 =
* Set pricing rule start and end dates by clicking the calendar on the Pricing screen

= 1.3.16 =
* Explain next to the pricing rule Priority field that 20, 30, 40, and similar values are higher than 10

= 1.3.15 =
* Start each condo unit at 6% state tax, 6% county tax, and 1% city tax, with those rates still editable on the Taxes screen

= 1.3.14 =
* Set state, county, and city taxes separately for each condo unit

= 1.3.13 =
* Add a Delete reservation button on the reservation detail screen

= 1.3.12 =
* Set the checkout date to the selected check-in date so guests can choose checkout more easily

= 1.3.11 =
* Show payment errors below the Pay now buttons instead of under Check availability

= 1.3.10 =
* Use the guest email as the WordPress username when checkout creates a new account

= 1.3.9 =
* Require guest name and email on checkout for visitors who are not logged in

= 1.3.8 =
* Hide checkout name, email, and phone when the guest is already logged in as a WordPress user

= 1.3.7 =
* Add the [rbh_account] shortcode with a login form, account page, and WordPress user linking

= 1.3.6 =
* Add Pay now (Zelle) with payment instructions from the Zelle identity in Settings
* Keep Zelle reservations pending until they are confirmed manually

= 1.3.5 =
* Enable Stripe Checkout and PayPal Standard by default

= 1.3.4 =
* Expand checkout fees to show each fee name, type, and calculation

= 1.3.3 =
* Remove the Book this condo unit button. Check availability continues into quote and checkout

= 1.3.2 =
* Show nightly rates on the Calendar screen
* Set a flat rate for one date or a dragged date range, with a popup to save the price
* Scroll the calendar when a rate selection reaches the left or right edge

= 1.3.1 =
* Keep the Settings tax as the base rate for every reservation, including 0
* Add a nonzero base tax to quotes, booking totals, and checkout with the location taxes

= 1.3.0 =
* Add a Taxes submenu below Pricing for state, county, and city rates
* Apply those rates to each reservation and show the amounts with the other booking costs

= 1.2.0 =
* Add Airbnb-style Calendar menu item under Dashboard
* Show spanning guest bookings per condo unit for direct and synced channel stays
* Store iCal SUMMARY labels on imported channel blocks

= 1.1.0 =
* Replace accommodation types and physical rooms with condo units
* Add featured image, gallery, title line, details list, and book button on each unit
* Show published condo units on the homepage menu
* Remove the Resort Suits / Resort Suites menu item

= 1.0.2 =
* Rebrand the plugin and UI from RentoHost to RentByHosting

= 1.0.1 =
* Stop rewriting .htaccess on activation (fixes Bitnami / AWS Lightsail outages)
* Fail-safe boot so a plugin error cannot take WordPress down
* Serve iCal and confirmation pages via query strings instead of custom rewrite rules

= 1.0.0 =
* Initial release
