=== FlexExt Event Tickets, PDF Pass & QR Scanner ===
Contributors: flexext
Tags: event tickets, qr code, event registration, ticket scanner, rsvp
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Issue general-admission RSVP event tickets with 1/3 A4 portrait PDF passes, HMAC-signed QR codes, and a standalone mobile browser QR scanner.

== Description ==

Issue verifiable **event tickets** with instant **general-admission RSVP registration**, **1/3 A4 portrait vector PDF pass** downloads (`210 x 99 mm` DL voucher), cryptographic **QR code** signatures, automatic CMS language localization, and a zero-app browser camera **ticket scanner** for fast gate **check-in** right inside WordPress.

Unlike SaaS ticketing platforms that charge per-ticket commissions or force entrance staff to install native mobile apps, **FlexExt Event Tickets, PDF Pass & QR Scanner** runs 100% locally on your WordPress server with zero external API calls and zero recurring fees.

### Key Capabilities Included

* **General-Admission Event Manager:** Create, edit, and manage general-admission RSVP events with `[flexext_event id="1"]`, native calendar/time pickers, PDF header accent color, capacity tracking, and custom attendee instructions.
* **1/3 A4 Portrait PDF Pass (`210 x 99 mm` DL Voucher):** Fits cleanly into the top 1/3 of an A4 portrait page with a scissor fold/cut line, automatic 2-line word-wrapping so long event titles are never truncated, and full Central European / Polish / German diacritics (`ą ć ę ł ń ó ś ź ż ä ö ü ß`).
* **Dedicated Standalone Mobile QR Gate Scanner Page (`[flexext_ticket_scanner]` / `/qr-ticket-scanner/`):** Entrance staff open a clean, distraction-free mobile check-in terminal on any iPhone or Android browser, enter the Gate PIN, and point the rear camera at printed 1/3 A4 PDFs or phone screens for instant green/red admission feedback.
* **Automatic CMS Language Detection:** PDF ticket labels, registration forms, and scanner messages automatically follow your WordPress language (`Polski`, `English`, `Deutsch`, Polylang, WPML).
* **Cryptographic HMAC Anti-Fraud Signatures & Rate Limiting:** Every QR code encodes an HMAC-SHA256 signature (`FLXTKT1:{CODE}:{HMAC}`) so forged passes and duplicate entries are blocked immediately at the gate, backed by per-IP rate limiting and PIN brute-force protection.
* **Calendar `.ics` Export, Email Confirmation, GDPR & CSV Roster:** Attendees download an RFC 5545 `.ics` calendar invite and receive email confirmation via `wp_mail()`, organizers export formula-safe attendee CSV rosters, and WordPress Privacy Export/Erase tools are supported natively.

### Looking for Interactive Numbered Auditorium Seating, Paid Ticket Tiers & WooCommerce?

Need interactive numbered auditorium seat selection (`Row A, Seat 4`), custom venue floorplan uploads, paid multi-tier events (VIP / Early Bird / Standard), Promo Discount Coupons, 3-per-A4 bulk order PDFs, Organizer Logo embedding in PDF headers, or WooCommerce / Stripe / Przelewy24 BLIK checkout? Upgrade anytime to [FlexExt Event Tickets, Numbered Seating & Mobile QR Scanner PRO](https://flexext.dev/en-gb/product/wordpress-event-tickets-qr-scanner-pro).

### Third-Party Bundled Open-Source Libraries & Fonts

* **jsQR (`assets/js/vendor/jsQR.js`)** by Cosmo Wolfe — licensed under the Apache License 2.0 ([https://github.com/cozmo/jsQR](https://github.com/cozmo/jsQR)). Bundled locally in human-readable form for offline browser camera QR decoding; no external CDN requests are made.
* **Montserrat (`assets/fonts/Montserrat-Regular.ttf`, `assets/fonts/Montserrat-Bold.ttf`, `assets/fonts/OFL.txt`)** by Julieta Ulanovsky et al. — licensed under the SIL Open Font License 1.1 ([https://github.com/JulietaUla/Montserrat](https://github.com/JulietaUla/Montserrat)). Embedded locally inside `%PDF-1.4` passes for crisp European typography.

== Installation ==

1. Upload the `flexext-event-tickets-pdf-pass-qr-scanner` folder to `/wp-content/plugins/` or install the archive via **Plugins -> Add New -> Upload Plugin**.
2. Activate **FlexExt Event Tickets, PDF Pass & QR Scanner**.
3. Navigate to **Event Tickets** in your WordPress Admin menu to create your RSVP events and configure each event's Gate Scanner PIN.
4. Place `[flexext_event id="1"]` on your public RSVP page and share the auto-provisioned `/qr-ticket-scanner/` page (`[flexext_ticket_scanner]`) with entrance gate staff.

== Frequently Asked Questions ==

= Does a single PDF ticket fit on 1/3 of an A4 sheet? =

Yes. Every ticket pass is rendered as a `210 x 99 mm` DL voucher in the top 1/3 of a portrait A4 page with a dashed cut/fold line, and long event titles automatically wrap across two lines without truncation.

= Does this plugin send attendee data or QR codes to any external server? =

No. QR code matrices, `%PDF-1.4` passes, and `.ics` calendar files are generated 100% locally in PHP on your own WordPress server.

= Do entrance staff need to download an app from the App Store or Google Play? =

No. Any smartphone browser with HTTPS camera permission can open your dedicated `/qr-ticket-scanner/` terminal, enter the Gate PIN, and scan tickets live.

= How do I unlock numbered auditorium seating and paid WooCommerce ticket tiers? =

This edition provides general-admission RSVP ticketing, 1/3 A4 PDF passes, and the standalone QR gate scanner. For interactive numbered auditorium seat maps, custom hall floorplan uploads, paid multi-tier pools, Promo Codes, Organizer Brand Logo PDF embedding, and WooCommerce / Stripe / Przelewy24 integration, check out the [PRO edition on flexext.dev](https://flexext.dev/en-gb/product/wordpress-event-tickets-qr-scanner-pro).

== Screenshots ==

1. WordPress Admin RSVP Event Manager, Gate Scanner PIN configuration, and live attendee roster.
2. Front-end RSVP registration box and instant 1/3 A4 vector PDF pass download.
3. Dedicated mobile browser camera QR check-in scanner subpage showing instant green admission confirmation.

== Changelog ==

= 2.4.1 =
* Updated plugin text domain and translation template to `flexext-event-tickets-pdf-pass-qr-scanner` to match the WordPress.org directory slug.
* Hardened Schema.org Event JSON-LD output with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` and direct `wp_print_inline_script_tag()` rendering.
* Refactored standalone mobile QR scanner template to output directly via late-escaped `output_scanner_card()` without raw HTML echoes.

= 2.4.0 =
* Added bounded per-IP rate limiting (single transient capped at 200 buckets) on public RSVP registration, QR gate scanning, PIN verification (lockout after 10 failed attempts / 15 min), and PDF/ICS downloads with `429 Too Many Requests` and `Retry-After` responses.
* Hardened QR gate scanner endpoint to verify Gate PIN before ticket lookup (preventing unauthenticated ticket code enumeration) and enforce the selected event filter.
* Migrated all custom table database queries to `$wpdb->prepare()` with WordPress 6.2+ `%i` identifier placeholders and moved schema checks out of frontend page loads into activation/version upgrades.
* Removed arbitrary event creation limit, removed hardcoded demo-host PIN shortcuts, removed unused CSS/PDF code paths, replaced `innerHTML` QR rendering with safe `DOMParser` SVG construction, and replaced direct `fopen()` CSV streaming with formula-safe RFC 4180 CSV output.
* Added WordPress GDPR Personal Data Exporter & Eraser integration, full admin uninstall cleanup setting, complete SIL OFL 1.1 license text, full JS/admin localization, and `languages/flexext-event-tickets.pot`.

= 2.3.5 =
* Added automatic Schema.org Event JSON-LD structured data output on `[flexext_event]` pages for Google Event Rich Snippets and AI search discovery.

= 2.3.4 =
* Removed all unused database schema fields and internal helper methods so the open-source edition contains 100% pure general-admission RSVP, single-pass vector PDF, `.ics`, and standalone mobile QR gate scanner code.

= 2.3.1 =
* Isolated the standalone Mobile QR Gate Scanner template (`templates/mobile-scanner.php`) using direct `wp_print_styles()` / `wp_print_scripts()` asset printing instead of `wp_head()` / `wp_footer()`.

= 2.3.0 =
* Added dedicated standalone Mobile QR Gate Scanner template (`templates/mobile-scanner.php`) on a separate clean `/qr-ticket-scanner/` URL with zero theme header/menu/footer clutter.
* Auto-provisions the `/qr-ticket-scanner/` page on activation or upgrade when missing, with full WCAG 2.2 AA Light and Dark mode contrast compliance.

= 2.0.0 =
* Redesigned PDF ticket pass to exact 1/3 A4 portrait (`210 x 99 mm` DL voucher) layout with dashed scissor cut/fold line and automatic 2-line word-wrapping.
* Embedded SIL OFL Montserrat Regular & Bold TrueType fonts inside `%PDF-1.4` for full Polish and European diacritics.

= 1.0.0 =
* Initial release featuring RSVP capacity management, pure-PHP ISO/IEC 18004 QR & vector `%PDF-1.4` pass generation, `.ics` calendar export, and PIN-protected browser camera QR check-in scanner.
