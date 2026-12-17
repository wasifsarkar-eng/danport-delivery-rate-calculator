# Danport Delivery Rate Calculator

A self-contained WordPress plugin that gives Danport Delivery customers an instant, itemised delivery quote based on real Google **driving** mileage, and lets them submit a dispatch request with the authoritative quote attached.

- **Plugin slug:** `danport-delivery-rate-calculator`
- **Namespace:** `Danport\DeliveryCalculator`
- **Shortcode:** `[danport_delivery_calculator]`
- **Requires:** WordPress 6.4+, PHP 8.0+
- **Runtime dependencies:** none. No Node, no Composer, no build step.
- **Theme dependencies:** none. Does not require or touch Elementor, WPBakery, Salient or any theme file.

---

## Table of contents

1. [Installation](#1-installation)
2. [Shortcode usage](#2-shortcode-usage)
3. [Google Cloud setup](#3-google-cloud-setup)
4. [Browser key vs server key](#4-browser-key-vs-server-key)
5. [WordPress admin configuration](#5-wordpress-admin-configuration)
6. [The pricing order](#6-the-pricing-order)
7. [Documented assumptions and interpretations](#7-documented-assumptions-and-interpretations)
8. [Google API cost control](#8-google-api-cost-control)
9. [Security model](#9-security-model)
10. [REST API](#10-rest-api)
11. [Filters and actions](#11-filters-and-actions)
12. [Tests](#12-tests)
13. [Accessibility](#13-accessibility)
14. [Uninstalling](#14-uninstalling)
15. [Open client decisions / TODOs](#15-open-client-decisions--todos)

---

## 1. Installation

1. Copy the `danport-delivery-rate-calculator` folder into `wp-content/plugins/`.
   (Or zip that folder and upload it via **Plugins → Add New → Upload Plugin**.)
2. Activate **Danport Delivery Rate Calculator**.
   Activation seeds the documented default rates. It never overwrites an existing configuration, and neither do plugin updates.
3. Go to **Danport Delivery → Google Maps** and add your API keys (see §3–4).
4. Add `[danport_delivery_calculator]` to any page.

The plugin creates no database tables. It uses six options and one private custom post type.

---

## 2. Shortcode usage

```
[danport_delivery_calculator]
```

Optional attributes:

| Attribute  | Default                                          | Purpose                                   |
|------------|--------------------------------------------------|-------------------------------------------|
| `title`    | `Delivery Rate Calculator`                       | Heading above the calculator. Pass `""` to hide. |
| `subtitle` | `Get an instant estimate for your Texas delivery.` | Sub-heading. Pass `""` to hide.           |

```
[danport_delivery_calculator title="Get a Quote" subtitle="Fast Texas courier delivery"]
```

The shortcode works in the block editor, the classic editor, WPBakery/Salient text blocks, and widgets. No PHP template editing is required.

**Asset loading.** CSS and JS load only on requests where the shortcode is present. Detection runs against the post content on `wp_enqueue_scripts`, and the shortcode callback enqueues as a fallback for builders that store content elsewhere. If your builder hides content from `post_content`, force it:

```php
add_filter( 'danport_delivery_force_assets', function ( $should ) {
    return $should || is_page( 'get-a-quote' );
} );
```

**Theme template overrides.** Copy either template into your theme to customise the markup:

```
your-theme/danport-delivery-rate-calculator/calculator.php
your-theme/danport-delivery-rate-calculator/request-modal.php
```

**Gutenberg block.** Not included by design. A block would require a JS build step (`@wordpress/scripts`), which conflicts with the "no Node in production" requirement. The shortcode block covers the same need with zero build complexity.

---

## 3. Google Cloud setup

Enable these three APIs in your Google Cloud project:

| API | Used by | Purpose |
|-----|---------|---------|
| **Maps JavaScript API** | Browser key | Loads the Places library in the visitor's browser |
| **Places API (New)** | Browser key *and* server key | Address autocomplete (browser) and place details for Texas validation (server) |
| **Routes API** | Server key | `computeRoutes` driving distance |

The **legacy Distance Matrix API is deliberately not used** and does not need to be enabled.

Billing must be enabled on the project — all three APIs require it.

### Verifying the setup

**Danport Delivery → Google Maps** shows a live configuration status panel, and a **Test Routes API connection** button that makes one uncached Routes request between two fixed Texas coordinates (Dallas → Fort Worth). A success message confirms the server key works and the Routes API is enabled.

---

## 4. Browser key vs server key

Create **two separate API keys**. Do not reuse one key for both roles.

### Browser key

- **Used by:** the visitor's browser, for the Maps JavaScript API and Places autocomplete.
- **Visibility:** this key *is* present in the page source. That is unavoidable and expected for any client-side Google Maps integration.
- **Protection: HTTP referrer restrictions.**
  - Application restrictions → **Websites**
  - Add: `https://yourdomain.com/*` and `https://www.yourdomain.com/*` (plus your staging domain if applicable)
- **API restrictions:** restrict to *Maps JavaScript API* and *Places API (New)* only.

### Server key

- **Used by:** PHP only, for the Routes API and Places details.
- **Visibility: never.** It is never printed into HTML, never localised into JavaScript, never returned by a REST endpoint, and never written to a log. The admin field is a password input that renders empty; submitting it blank keeps the stored key.
- **Protection: IP address restrictions.**
  - Application restrictions → **IP addresses**
  - Add your web server's outbound public IP(s). Ask your host if you are unsure — on many managed hosts this is a small, stable set.
  - **Never** use referrer restrictions on a server key; server-to-server requests send no referrer.
- **API restrictions:** restrict to *Routes API* and *Places API (New)* only.

### Storing keys in `wp-config.php` (recommended for the server key)

```php
define( 'DANPORT_GOOGLE_BROWSER_KEY', 'AIza...' );
define( 'DANPORT_GOOGLE_SERVER_KEY',  'AIza...' );
```

Constants take precedence over the database values. When a constant is present, the admin screen shows a read-only notice instead of the input, so nobody can overwrite it from the dashboard. This keeps the server key out of the database and out of database backups.

---

## 5. WordPress admin configuration

**Danport Delivery** in the sidebar. All screens require the `manage_options` capability, use the Settings API (nonce + capability + sanitise callback), and escape all output. The dashboard UI is plain native WordPress — no glassmorphism.

### Delivery Rates

Per delivery type: enabled, display label, base fee, per-mile rate, included miles. Seeded defaults:

| Type | Base | Per mile | Included miles |
|------|------|----------|----------------|
| Auto Parts | $20.00 | $1.75 | 5 |
| Packages | $25.00 | $2.25 | 0 |
| Floral | $25.00 | $2.00 | 0 |
| Deadlines & Arrangements | $30.00 | $2.50 | 0 |
| Medical | $35.00 | $2.50 | 0 |
| Specimen | $45.00 | $3.00 | 0 |

Disabling a type removes it from the customer dropdown and rejects it server-side.

### Weight Rules

**Empty by default — no weight charges are invented.** Each repeatable rule has: enabled, label, minimum lbs, maximum lbs (blank = open-ended), surcharge, and applicable delivery types (none checked = all types).

- Bounds are **inclusive** on both ends.
- Rules are stored sorted by ascending minimum weight, and the **first matching enabled rule** is charged.
- An inverted range (max < min) is swapped and flagged with an admin error.
- Overlapping enabled rules that share a delivery type raise an admin warning explaining that only the first match is charged.
- With no matching rule the weight charge is **$0.00** — never an error. The entered weight is still collected, displayed, and stored with the request.

### Hours & Surcharges

| Setting | Default |
|---------|---------|
| Active start time | 08:00 |
| Active end time | 17:00 |
| Weekend / holiday mileage rate | $3.50 / mile |
| Keep included miles on weekends/holidays | off |
| Off-hours percentage | 40% |
| Off-hours fixed fee | $20.00 |
| Urgency markup | 25% |
| Wait-time grace period | 10 minutes |
| Wait-time rate | $1.00 / minute |

The active window is **inclusive of the start minute and exclusive of the end minute**: with 08:00–17:00, a 08:00 delivery is in regular hours and a 17:00 delivery is off-hours. Overnight active windows (start later than end, e.g. 20:00–06:00) are supported. If start and end are identical nothing is ever treated as off-hours, and the admin is warned on save.

### Holidays

Repeatable name + date rows, managed entirely by the business. **No third-party holiday API is used or guessed at.** Tick *Repeats annually* to match the month and day in every year (so the list does not need re-entering each January).

### Google Maps

Browser key, server key, Texas restriction, autocomplete region codes, route cache duration, configuration status, and the live connection test.

### Quote Requests

Every submitted request, listed with reference number, customer, type, requested date/time, distance and estimate. Opening one shows a read-only detail panel including the exact server-recalculated breakdown that was stored.

### General

Notification email (defaults to the WordPress admin email), request-form on/off, brand colour override, estimate disclaimer text, and debug logging.

---

## 6. The pricing order

`includes/class-pricing-engine.php` is the **single source of pricing truth**. It contains no WordPress calls, so it is unit-testable in isolation, and it is the only code that decides a price. The browser's instant preview is a convenience mirror; the server always recalculates.

```
STEP 1  base_fee      = delivery type base fee
        mileage_fee   = billable_miles x per_mile_rate

        Weekday, non-holiday:
            per_mile_rate  = the type's own rate
            billable_miles = max(0, distance - type included miles)

        Weekend OR recognised holiday:
            per_mile_rate  = the weekend/holiday rate ($3.50)   <- REPLACES, never stacks
            billable_miles = all miles (see §7 for the Auto Parts note)

        Weekend and holiday on the same date is evaluated ONCE.

STEP 2  weight_fee    = first matching enabled weight rule, else $0.00

        applicable_delivery_fee = base_fee + mileage_fee + weight_fee

STEP 3  If off-hours:
            off_hours_percentage_fee = applicable_delivery_fee x off_hours_percent
            off_hours_fixed_fee      = the fixed fee
        Otherwise both are $0.00.

STEP 4  pre_urgency_subtotal = applicable_delivery_fee
                             + off_hours_percentage_fee
                             + off_hours_fixed_fee

STEP 5  If urgent:
            urgency_fee = pre_urgency_subtotal x urgency_percent
        Applied exactly once.

STEP 6  chargeable_minutes = max(0, wait_minutes - grace_period)
        wait_fee           = chargeable_minutes x per_minute_rate

        The wait fee is deliberately OUTSIDE the urgency basis.

STEP 7  total = base_fee
              + mileage_fee
              + weight_fee
              + off_hours_percentage_fee
              + off_hours_fixed_fee
              + urgency_fee
              + wait_fee
```

### Worked example (the spec's combined case)

Packages · 10 miles · Saturday · 19:00 · urgent · 25 minute wait

```
Base Delivery Fee                                   $25.00
Mileage Charge      10.0 mi at $3.50/mi (weekend)   $35.00
                                       ------------------
applicable delivery fee                             $60.00
Off-Hours Surcharge (40%)                           $24.00
Off-Hours Fee                                       $20.00
                                       ------------------
pre-urgency subtotal                               $104.00
Urgent / Immediate Delivery (25%)                   $26.00
Wait-Time Fee       15 chargeable min (10 grace)    $15.00
                                       ==================
ESTIMATED TOTAL                                    $145.00
```

### Money and rounding

Every monetary value is an **integer number of cents** internally (`includes/class-money.php`). Distance stays a float at full Google precision.

- Rate multiplications are converted to cents and rounded **half-up (away from zero)**, with a small epsilon guard so binary-float values such as `2.675` do not round down.
- Distance is **never re-rounded** between steps. `18.435` miles displays as `18.4 mi` but prices from `18.435` — at $2.50/mi that is `$46.09`, not the `$46.00` a pre-rounded 18.4 would give.
- Currency always displays to exactly two decimals; mileage to one.

---

## 7. Documented assumptions and interpretations

These are the judgement calls made where the brief was ambiguous. Each is isolated so it can be changed without touching the rest of the code.

### 7.1 The urgency-example inconsistency — **important**

The original requirements contain one illustrative price breakdown whose urgency figure is **numerically inconsistent** with the written calculation order in the same document. The two cannot both be satisfied.

**Implemented:** the *written calculation order* is authoritative, exactly as instructed.

```
urgency_fee = pre_urgency_subtotal x urgency_percent
            = (base + mileage + weight + off-hours % + off-hours fixed) x 25%
```

The wait-time fee is **not** in the basis.

**If the client later clarifies the rule**, the change is a single method: `Pricing_Engine::urgency_fee()`. There is also a filter that changes the basis with no code edit at all:

```php
// Example: charge urgency on the delivery fee only, excluding off-hours charges.
add_filter( 'danport_delivery_urgency_basis', function ( $basis_cents ) {
    // $basis_cents currently = pre_urgency_subtotal
    return $basis_cents;
} );
```

Nothing else in the codebase computes an urgency figure.

### 7.2 Auto Parts on a weekend or holiday

The spec says the weekend/holiday rate **replaces** the delivery type's normal mileage pricing while the base fee still applies. Read literally, Auto Parts' "first 5 miles included" allowance is *part of* that replaced mileage pricing.

**Default behaviour:** `base fee + ALL miles x $3.50`.
So Auto Parts, 10 miles, Saturday = `$20.00 + (10 x $3.50)` = **$55.00**.

**If the client decides the 5 included miles should survive at weekends**, tick *Keep included miles on weekends/holidays* (Hours & Surcharges). The same 10-mile Saturday job then becomes `$20.00 + (5 x $3.50)` = **$37.50**. There is also a filter:

```php
add_filter( 'danport_delivery_weekend_respects_included_miles', '__return_true' );
```

The rule lives in exactly one place: `Pricing_Engine::mileage_fee()`. Both behaviours are covered by tests.

### 7.3 Weekend + holiday on the same date

Evaluated once. A holiday that falls on a Saturday gets the weekend/holiday mileage rate a single time — the test suite asserts the total is byte-identical to the weekend-only case.

### 7.4 Weight brackets

Final brackets were not confirmed, so **none are shipped**. With no rules configured the surcharge is `$0.00` and the calculator still requires, displays and stores the weight. See §5 for the matching rules.

### 7.5 Overlapping weight rules

Overlaps are a warning, not an error, because a partial overlap is occasionally intentional. The engine is deterministic regardless: rules are sorted by ascending minimum weight and the **first** enabled match wins.

### 7.6 Off-hours boundary

The active window is `[start, end)` — see §5. Documented here because "8:00 AM through 5:00 PM" does not say which side owns 17:00.

### 7.7 Undocumented pricing is never invented

Hot Shot, Same Day, Next Morning, temperature control, liftgate, fuel surcharge, tax, card fees, vehicle fees, cold-chain, minimum order — **none of these exist in the calculator and none of them alter a price.** The legacy **$35/hour** rule is **not implemented**; a test scans the entire source tree for any hourly-rate concept and fails the build if one appears.

The only charges the engine can produce are the seven documented lines in §6. A test asserts that the breakdown key list is exactly those seven plus the two intermediate subtotals.

### 7.8 Post type name

The suggested name `danport_delivery_request` is 24 characters; WordPress caps post type names at 20. The registered name is **`ddrc_request`** — private, not publicly queryable, excluded from search, with `create_posts` denied so requests can only be created by the plugin.

### 7.9 Annual holidays

The brief specified name + date only. A *Repeats annually* checkbox was added so the business does not have to re-enter fixed-date holidays every year. It defaults to **off**, so behaviour without it is exactly as specified.

### 7.10 Places API (New) with a legacy fallback

The front end uses `PlaceAutocompleteElement` from Places API (New). If a browser or Maps release does not provide it, the plugin falls back to the classic `Autocomplete` widget bound to the same input. Both paths produce a Google Place ID, and **both are validated server-side** — the fallback changes nothing about correctness or security.

### 7.11 The instant preview mirror

For zero-latency feedback, `assets/js/calculator.js` mirrors the pricing engine in JavaScript. This is a UX affordance only: every displayed figure is replaced by the server's response, the CTA stays disabled until the server has confirmed the quote, and submissions are recalculated from scratch. `tests/test-js-parity.js` runs 66 scenarios through both engines and fails if any total, line item, formatted string or flag differs.

---

## 8. Google API cost control

A route is requested **only when a pickup or destination Place ID changes.** Specifically, no Google request is made when the customer changes:

- delivery type · weight · date · time · urgency toggle · wait time
- or types any number of characters that never resolves to a selected place

Mechanisms:

1. **Single call site.** `requestRoute()` is invoked from exactly one function, `maybeRequestRoute()`, which only runs after a place selection. `refreshQuote()` — the handler for every pricing field — cannot reach it. A test statically asserts both facts against the source file.
2. **Client-side reuse.** The last origin/destination pair is remembered; re-selecting the same pair reuses the held distance with no network call at all.
3. **Server-side transient cache**, keyed on `sha256(origin_place_id | destination_place_id | travel_mode)` and nothing else. Default TTL 12 hours, admin-editable (5 minutes – 7 days), filterable via `danport_delivery_route_cache_ttl`.
4. **Place details cached for 30 days** (`danport_delivery_place_cache_ttl`). A place's state and country do not change.
5. **Minimal field masks.** Routes requests ask for `routes.distanceMeters,routes.duration` only — no polyline, legs or steps, because the UI shows no map. Place details ask for `id,formattedAddress,addressComponents` only, keeping the request in the cheapest Places SKU.
6. **Rate limiting** on the route endpoint (25 requests / 10 minutes per client by default) so an abusive client cannot run up the bill.
7. **Debounced quotes.** Pricing changes debounce at 350 ms and hit only the local `/quote` endpoint, which reads the cached distance.

Metres convert to miles as `meters / 1609.344`, at full precision.

### Error handling

Google failures produce friendly, non-technical messages. Internal Google status codes and messages go only to the debug log, and only when debugging is enabled.

| Condition | Customer sees |
|-----------|---------------|
| No drivable route | "We could not find a driving route between those two addresses…" |
| Invalid location (HTTP 400) | "One of the selected addresses could not be used. Please re-select…" |
| Auth failure (401/403) | "Distance lookup is temporarily unavailable. Please contact us for a quote." |
| Quota exceeded (429) | "Distance lookups are busy right now. Please try again in a minute." |
| Network/timeout | "We could not reach the mapping service. Please try again in a moment." |
| Outside Texas | "The … address is outside our Texas service area…" |
| No server key configured | "Distance lookup is not available right now. Please contact us for a quote." |

---

## 9. Security model

**Every browser value is untrusted.** The server never accepts a price, fee, percentage, mileage figure or distance from the client. It loads current rates from WordPress settings and recalculates on every quote and every submission.

- Place IDs are format-validated before they reach Google, so a manually typed address can never produce a quote.
- Texas validation is a **server-side check of the selected place's `administrative_area_level_1` and `country` components** — the autocomplete's visual filtering is treated as a convenience, not a control. Toggle it off in the admin to serve other states; broaden it in code with `danport_delivery_service_area`.
- Input is sanitised with `sanitize_text_field`, `sanitize_textarea_field`, `sanitize_email`, `sanitize_key`, `absint` and explicit float normalisation. Output is escaped with `esc_html`, `esc_attr`, `esc_url` and `wp_kses`.
- Admin screens check `manage_options` and go through the Settings API (nonces handled by `settings_fields()`); the connection test uses `check_admin_referer()`.
- The single custom SQL query (the transient sweep) uses `$wpdb->prepare()` with `esc_like()`.
- Public REST endpoints do not rely on a nonce alone, because calculator users are logged out and page caching makes nonces unreliable. A `wp_rest` nonce is sent when available, and the real protections are **rate limiting**, a **honeypot** field on the request form, **route caching**, and **full server-side validation**.
- **Client IPs are never stored.** The rate limiter keys on `substr( wp_hash( 'ddrc|' . REMOTE_ADDR ), 0, 24 )` — a salted, truncated, non-reversible hash held in a short-lived transient. Forwarded headers are deliberately ignored, since trusting them would let an attacker bypass the limiter.
- **Logging** is off unless `WP_DEBUG` **and** the plugin debug setting are both on. Anything resembling a Google key (`AIza…`) or an email address is scrubbed, and a redaction list removes names, phones, addresses and instructions. API keys are never logged under any configuration.
- No payment processing. The plugin never claims a delivery is confirmed — the UI, the emails and the stored record all describe a request awaiting dispatch confirmation.

---

## 10. REST API

Namespace `danport/v1`. All endpoints are `POST` and accept a JSON body.

### `POST /wp-json/danport/v1/route`

Validates both Place IDs, enforces the service area, calls the Routes API (cached), returns normalised miles.

```json
{ "origin_place_id": "ChIJ…", "destination_place_id": "ChIJ…" }
```

```json
{
  "success": true,
  "distance": { "miles": 18.4351, "miles_display": "18.4", "meters": 29662, "duration_seconds": 1620, "cached": false },
  "origin":      { "place_id": "ChIJ…", "formatted_address": "…, Dallas, TX 75201, USA" },
  "destination": { "place_id": "ChIJ…", "formatted_address": "…, Fort Worth, TX 76102, USA" }
}
```

Rate limit: 25 / 10 minutes.

### `POST /wp-json/danport/v1/quote`

Validates pricing input, obtains the trusted distance (cache first), runs the pricing engine, returns the structured breakdown including per-line notes and formatted strings. Rate limit: 200 / 10 minutes.

### `POST /wp-json/danport/v1/request`

Validates the customer form, checks the honeypot, **recalculates the quote server-side**, stores it as a `ddrc_request` post, emails the business via `wp_mail()`, and returns a reference number. Rate limit: 6 / hour.

Validation failures return HTTP 400 with per-field messages:

```json
{ "code": "ddrc_validation_failed", "message": "…", "data": { "status": 400, "errors": { "email": "Please enter a valid email address." } } }
```

---

## 11. Filters and actions

| Hook | Type | Purpose |
|------|------|---------|
| `danport_delivery_settings` | filter | The settings array handed to the pricing engine |
| `danport_delivery_calculation_input` | filter | Normalised input before calculation |
| `danport_delivery_breakdown` | filter | The complete breakdown after calculation |
| `danport_delivery_final_total` | filter | Final total in cents (kept in sync automatically) |
| `danport_delivery_urgency_basis` | filter | The basis the urgency percentage applies to (§7.1) |
| `danport_delivery_weekend_respects_included_miles` | filter | The Auto Parts weekend edge case (§7.2) |
| `danport_delivery_service_area` | filter | Allowed states / countries |
| `danport_delivery_route_cache_ttl` | filter | Route cache lifetime |
| `danport_delivery_place_cache_ttl` | filter | Place details cache lifetime |
| `danport_delivery_routes_request` | filter | The Compute Routes request body |
| `danport_delivery_google_timeout` | filter | HTTP timeout for Google calls |
| `danport_delivery_rate_limit` | filter | `[max requests, window seconds]` per bucket |
| `danport_delivery_currency_symbol` | filter | Currency symbol |
| `danport_delivery_force_assets` | filter | Force front-end assets to load |
| `danport_delivery_debug_enabled` | filter | Debug logging on/off |
| `danport_delivery_notification_recipient` | filter | Notification email recipient(s) |
| `danport_delivery_notification_email` | filter | The whole `wp_mail()` argument set |
| `danport_delivery_request_created` | action | Fires after a request is stored (`$post_id, $customer, $quote`) |
| `danport_delivery_upgraded` | action | Fires after install/upgrade (`$to, $from`) |

---

## 12. Tests

```bash
php tests/run-all.php          # everything
php tests/test-pricing-engine.php   # pricing engine unit tests (no WordPress)
php tests/test-integration.php      # admin, sanitisers, shortcode, templates (stubbed WordPress)
node tests/test-js-parity.js        # JS preview vs PHP engine (Node optional, dev only)
```

No PHPUnit, no Composer, no database required. Node is optional and only used by the parity suite.

### Results

```
Pricing engine (unit)          112 / 112 assertions passed
WordPress integration          135 / 135 assertions passed
JS <-> PHP pricing parity       66 /  66 scenarios matched
```

### Required test cases

| # | Case | Result |
|---|------|--------|
| 1 | Auto Parts, 3 mi, weekday, regular hours, no weight, not urgent, 0 wait | **$20.00** ✓ |
| 2 | Auto Parts, 8 mi, weekday | **$25.25** ✓ (20 + 3 × 1.75) |
| 3 | Packages, 10 mi, weekday | **$47.50** ✓ (25 + 10 × 2.25) |
| 4 | Packages, 10 mi, weekend | **$60.00** ✓ (25 + 10 × 3.50); Sunday matches; asserted not stacked |
| 5 | $50 applicable delivery fee, off-hours | **$90.00** ✓ (50 + 20 + 20) |
| 6 | Wait time 25 min, 10 free | **$15.00** ✓; 10 min = $0.00; 0 min = $0.00 |
| 7 | Packages, 10 mi, Saturday 19:00, urgent, 25 min wait | **$145.00** ✓ (every intermediate subtotal asserted) |
| 8 | Holiday falling on a Saturday | ✓ Adjusted once; total identical to the weekend-only case. Weekday holidays and annual holidays also covered |
| 9 | Urgency not applied twice | ✓ Equals 25% of the pre-urgency subtotal; total equals the sum of its lines; wait time does not change it |
| 10 | Weight change triggers no Google request | ✓ Cache key depends only on the two Place IDs + travel mode; `requestRoute()` has exactly one call site, unreachable from `refreshQuote()` |
| 11 | Date/time change triggers no Google request | ✓ Same guarantees; `maybeRequestRoute()` reuses the held distance when the pair is unchanged |
| 12 | Typed address with no Google selection produces no quote | ✓ Rejected by `Validator::is_place_id()` before any pricing or Google call |
| 13 | No weight bracket → $0.00, not an error | ✓ Including a 4,200 lb shipment; bracket matching, type scoping and disabled rules also covered |
| 14 | Legacy $35/hour rule never applied | ✓ Breakdown keys audited; the whole source tree is scanned for any hourly-rate concept |

### Manual browser checklist

Automated tests do not drive a real browser. Before going live, confirm in the browser console (should be clean) that:

- selecting a pickup and a delivery address triggers exactly **one** `/route` request (Network tab);
- changing type, weight, date, time, urgency and wait time triggers `/quote` requests but **zero** `/route` requests;
- editing a confirmed address by hand clears the estimate and disables the CTA;
- the layout has no horizontal scroll at 320 px, and the modal scrolls normally on a phone;
- Esc closes the modal and focus returns to the *Schedule Delivery Now* button;
- Tab cycles within the open modal.

---

## 13. Accessibility

- Real `<label>` elements for every control; the Places autocomplete element is linked with `aria-labelledby`.
- Errors use `aria-describedby` + `aria-invalid`, and are never signalled by colour alone — every error and status carries a text label and an icon glyph.
- The quote breakdown is an `aria-live="polite"` region; the route status is `role="status"`.
- The modal is `role="dialog" aria-modal="true"` with a focus trap, Esc-to-close, and focus returned to the triggering CTA.
- Visible `:focus-visible` outlines throughout; no focus suppression.
- Touch targets are at least 44–48 px.
- `prefers-reduced-motion: reduce` disables animation and transitions; `prefers-contrast: more` raises contrast and drops the ambient glow.

---

## 14. Uninstalling

Deleting the plugin removes its six options and all cached transients. **Delivery requests are kept**, because they are business records. To delete those too, add this before uninstalling:

```php
define( 'DANPORT_DELETE_REQUESTS_ON_UNINSTALL', true );
```

Deactivating (rather than deleting) only clears the route cache; all settings survive.

---

## 15. Open client decisions / TODOs

Items that need a business decision before or shortly after launch. None block deployment — each has a safe, documented default.

1. **Urgency basis** (§7.1) — confirm that urgency applies to the pre-urgency subtotal (delivery fee + off-hours charges), matching the written spec, rather than the figure implied by the inconsistent example. *Change point: one filter or one method.*
2. **Auto Parts included miles at weekends** (§7.2) — confirm whether the 5 included miles are consumed by the weekend rate (current default) or survive it. *Change point: one admin checkbox.*
3. **Weight brackets** (§5) — supply the confirmed brackets and surcharges. Currently zero rules ship, so weight costs nothing. *Change point: admin only.*
4. **Holiday list** — supply the recognised holidays for the current and next year. Currently empty, so only Saturdays and Sundays get the premium rate. *Change point: admin only.*
5. **Weight ceiling** — the calculator currently refuses shipments over 20,000 lbs with a "contact us for freight" message. Confirm the right threshold.
6. **Same-day cutoff** — the calculator accepts today's date at any time. If a same-day cutoff exists, it needs specifying.
7. **Non-pricing service options** — Hot Shot, Same Day, Next Morning, temperature control, liftgate etc. are deliberately absent. If any of these should be *captured* (without changing the price), they can be added to the request form as metadata. If any should *change* the price, a documented rule is required first.
8. **Customer confirmation email** — the plugin emails the business only. Confirm whether the customer should also receive a copy of their request.
9. **Service area expansion** — Texas-only is on by default. The setting and the `danport_delivery_service_area` filter allow expansion with no code change.
10. **Brand colour** — `#ef111b` is a close approximation of the header red taken from the current site. Supply the exact hex if it differs; it is a single admin field.
