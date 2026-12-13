# Changelog

All notable changes to Kere are recorded here, newest first.

Kere deploys continuously from `main`, so entries are dated (`YYYY-MM-DD`) rather than versioned. Each entry says what changed and why, how it was verified, and what was noticed but left alone. Add an entry at the top for every feature or fix you ship (see [Contributing](README.md#contributing) in the README).

Until 2026-10-04 this history lived in the README as its "Project Evolution & Logic Log". It moved here with its wording intact, except that entries are now strictly newest first, headings share one style, and five "the entry above/below" references now name the entry they mean, since the new order would have made them wrong.

## 2026-12-14 — Marketplace strip taken off the home page for a recording, then put back

**What was done**
- The owner asked to hide the marketplace strip (`MarketplaceCarousel`) from the home page so they could record the page scrolling without it. `Landing.tsx` stopped rendering it, then was restored exactly as before the same day, once the recording was done. The component itself is unchanged, and so are the shop, the header's Marketplace menu and `/marketplace`.

**Verified**
- `npm run typecheck`, `npx eslint resources/js/pages/Landing.tsx`, `npm run build`. Home page checked in headless Chrome with the strip hidden (ka 390px, en 1280px: no `#categories` section, no console errors, no overflow), and again after it was restored.

**Not covered / Noticed**
- While the strip was hidden, the footer's "Categories" link (`/#categories`) had no section to scroll to. The header's Marketplace menu and the closing section's shop button stayed visible, because the shop is open.

## 2026-12-13 — Security check: SVG uploads refused, browser security headers added

**What was done** (after a read-only security check of the live site and the git history, at the owner's request):
- **Customers can no longer upload SVG files** (`POST /api/uploads`, and the design upload's file picker and wording). Production keeps uploads on a Railway volume and serves them from kereforyou.com itself, not from R2 as CLAUDE.md said, so the "download, don't open" header that protected SVGs never applied there: a customer could upload an SVG carrying script and send its link to an admin. JPG, PNG, WebP and PDF still go through. The now-unused SVG branch in `UploadController::storePublic` was removed.
- **Browser security headers on every page and API answer** (`App\Http\Middleware\SecurityHeaders`, global): `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` and CSP `frame-ancestors 'self'` (other sites cannot frame Kere), `Referrer-Policy: strict-origin-when-cross-origin`, a `Permissions-Policy` that turns off camera, microphone, location and payment APIs on Kere's own pages, `Strict-Transport-Security` for a year over HTTPS, and no `X-Powered-By` (the live site was announcing PHP 8.2.36). There is deliberately no full Content-Security-Policy yet: the shell loads Google Fonts, inline JSON-LD and images from several hosts.
- CLAUDE.md corrected where the check showed it wrong: production is not on R2 (uploads live on the volume `lara-react-crud-volume`, and the private documents disk is not on it), production is built from the `Dockerfile` with PHP 8.2 (security support ends 2026-12-31), not from `nixpacks.toml`, the Resend key is read as `RESEND_API_KEY`, and the admin password is no longer the one in git history.

**Security check results** (GET and HEAD only against production; nothing written): debug mode is off and errors show only "Server Error"; twenty well-known secret paths (`.env`, `.git`, logs, the database file, `phpinfo`) return the app shell; session cookies are `secure`, `httponly` and `samesite`; Resend's DKIM and SPF are set. All 359 commits were scanned: no `.env`, key or database file was ever committed, and none of the live Railway secrets or local `.env` secrets appear in history. One real Resend key sat in the README from 2026-06-27 to 2026-07-22; the commit that removed it says it was revoked, and the live key differs.

**Verified:** `php artisan test`: 677 passed, 1 skipped (Linux only). New: `SecurityHeadersTest` (headers on the shell, the API and a 404; no HSTS over plain HTTP; HSTS when Railway's edge forwards HTTPS) and an `UploadStorageTest` case (an SVG with script is refused with 422 and nothing is stored; a PDF still uploads). `tsc` clean, ESLint clean on the changed file, locales 2,129 keys each, `npm run build` passes. Against a real local `php artisan serve` (as production runs), with PHP's `expose_php` on: the headers are on `/` and `/api/platform/stats`, HSTS appears with `X-Forwarded-Proto: https`, and no `X-Powered-By` is sent. In headless Chrome, `/`, `/remodel`, `/design?upload=1`, `/login/customer` and `/terms` load in Georgian at 390 px and English at 1280 px with fonts loaded, no console errors and no horizontal overflow.

**Not covered / Noticed:**
- Not deployed. The headers cannot be seen on production until it is.
- No SVG had been uploaded before this change: the owner searched the production volume (`find /app/storage/app/public -iname '*.svg'` over `railway ssh`) and it found none.
- Files under `public/` (built assets, uploads) are served by PHP's built-in server without passing through Laravel, so they carry none of these headers. HSTS from any page still covers the whole site.
- Open from the check, for the owner: PHP 8.2's security support ends 2026-12-31 (the Dockerfile's base image); the site is reachable directly at its `*.up.railway.app` address, skipping Cloudflare; there is no DMARC record for kereforyou.com; unused secrets (`MAIL_PASSWORD`, Redis) are still set in Railway and `LOG_LEVEL` is `debug`; `?min_price=abc` on `/api/products` answers 500 instead of a validation error.

## 2026-12-10 — On a remodel, the tailor sees their own price, never Kere's

**What was done** (owner's request, for remodels only: Kere may price its offer above a tailor's estimate, and the tailor should not learn that):
- `Order::priceForTailor()` is the one rule for the price a tailor is shown. On a remodel it is the tailor's own estimate for that order (the accepted one first), so Kere's margin never shows; when the tailor never estimated it (an admin reassigned it to them) there is no price, rather than Kere's. Marketplace and design orders show their total as before.
- The tailor's order list and detail (`formatOrder`: `total`; `subtotal` and `shipping`, which nothing read, are no longer sent), the dashboard's "total order value", and the new-order email (`NewOrderAlert`) all use it. Without a price, the order detail leaves out the price box, the phone card shows none and the table shows "—".
- No notification or SMS to a tailor names an amount, so nothing else changed.

**Verified**
- New test in `KereOfferTest`: estimate ₾80, Kere's offer ₾100 (₾115 with delivery), accepted; `/api/tailor/orders` answers `total` 80 with no `subtotal` or `shipping`; the email shows ₾80.00 and neither ₾100.00 nor ₾115.00; a tailor reassigned the order without an estimate gets `total` null.
- `php artisan test`: 671 passed, 1 skipped. `npm run typecheck` clean, `npx eslint` on the two changed files clean, `npm run build` succeeds.

**Not covered / Noticed**
- The dashboard change (hiding the price when there is none) was not driven in a browser.
- Design orders (paused) still show the tailor Kere's total; the owner limited this to remodels.
- A tailor's chat with Kere is free text: an admin must not quote Kere's price there.

## 2026-12-10 — Listing fees: review fixes before deploying

**What was done** (review of the listing-fee commit, still switched off):
- **Months no longer drift shorter.** A product first paid on the 31st used to end on 28 February and then on the 28th of every month after. Each product now keeps the day of the month it started on (`products.listing_anchor_day`, in the same unreleased migration): 31 January → 28 February → 31 March → 30 April. A product that lapses takes the day it is paid again.
- **The dashboard asks nothing while fees are off.** The page shell states the switch (`<meta name="kere-listing-fees">`, `lib/listingFees.ts`), so `ListingFeesCard` neither fetches nor shows an error box when the request fails.
- **Adding a product no longer says it is live when it is not.** While fees are on, the add-product dialog says "Product added — it goes on sale once its first month is paid"; while off, it reads as before.
- Reminder SMS go only to tailors who can take work, never to a suspended or unapproved one.
- The card's wording says months run from the first payment (normally the upload day) and end on the same day each month, and its Georgian addresses the tailor formally throughout (განაახლეთ, სცადეთ).

**Verified:** `php artisan test`: 670 passed, 1 skipped (Linux only); the same 670 passed on a scratch PostgreSQL database (dropped afterwards). Three new `ListingFeesTest` cases: the 31st kept through February, March and April; no SMS to suspended or pending tailors; the meta tag on and off. `tsc` clean, ESLint clean on the changed files, locales 2,129 keys each, `npm run build` passes. In headless Chrome against two local servers (fees off and on, mail and SMS logged only, Flitt unset) with a temporary tailor and three products, Georgian at 390 px and English at 1280 px: off, there is no card, no `/api/tailor/listing-fees` request, and adding a product says it is live; on, the card lists each state with the new wording and "2 products due · ₾10", and adding a product (the save answered by the test, so nothing was stored) says it goes on sale once paid. No console errors, no horizontal overflow. The temporary tailor and products were deleted.

**Not covered / Noticed:** the rest of the tailor dashboard still mixes formal and informal Georgian (`tailorComponents`, `tailorCare`); left alone.

## 2026-12-10 — Monthly listing fees for tailors' products, built and switched off

**What was done** (the owner's request: "5 lari per month for each product", each from its own upload date; built but not active):
- **The engine**, `App\Services\ListingFees`, behind `LISTING_FEES_ON` (default off) and `LISTING_FEE` (default 5). While on, a tailor's product is on sale only while its paid month runs (`products.listed_until`, read by `Product::onSale()`), so the catalogue, product pages, bag, sitemap and "is the shop open" all follow it. Kere's own products need no fee. The first month is paid at upload, so each product's months run from its upload date; renewing up to three days early keeps that date; a product that lapsed starts its next month on the day it is paid again, so no tailor pays for days off sale.
- **One payment for everything due.** `ListingFeesCard` on the tailor dashboard lists each product (not on sale, on sale until a date, renew, off sale) and the total due, paid in one Flitt checkout (`POST /tailor/listing-fees/checkout`). The callback routes `LST-` references to `ListingFees::settle()`, which credits a payment once, checks its amount and currency, and records each month bought (`listing_payments`, `listing_periods`). The return page (`/checkout/complete?listing=…`) confirms it for the tailor and leads back to the dashboard; tailors may now open that page.
- **Reminders.** `listings:remind`, daily at 09:00 Tbilisi time, sends each tailor one SMS three days before products' months end and one when products leave the shop unpaid, each once per month and within one Georgian SMS segment.
- `FlittService::requestToken()` now starts a checkout for any reference and amount; customer orders use it through `createCheckoutToken()` as before.
- **Off means off.** The card renders nothing, `GET /tailor/listing-fees` answers `{enabled: false}`, checkout answers 409 `listing_fees_off`, the reminder job does nothing, and every product is on sale as before.

**Verified:** `php artisan test`: 667 passed, 1 skipped (Linux only). New `ListingFeesTest` (8 tests): nothing changes while off; a new product off sale until paid, then on sale for a month and off again after it; ₾5 × products charged; a payment credited once; a wrong amount never credited; early renewal keeps the cycle and a lapse restarts it; only a tailor's own due products can be paid; the return page's check is the payer's alone; a pending tailor refused; one reminder and one lapse SMS per tailor, never repeated. The existing payment tests passed unchanged after the Flitt refactor. `tsc` clean, ESLint clean on the changed files, locales 2,127 keys each, `npm run build` passes. In headless Chrome, against two local servers (fees off and on) with a temporary tailor and three products, in Georgian at 390 px and English at 1280 px: with fees off the dashboard has no listing card; with fees on the card shows each state with Georgian dates and "2 products due · ₾10", and Pay shows the translated "payment unavailable" message (Flitt is not configured locally, so nothing was charged); the return page confirms a paid listing and links to the tailor dashboard. No console errors, no horizontal overflow. The temporary data was deleted.

**Not covered / Noticed:**
- Not switched on, by the owner's choice. Before it is: the tailor agreement (never written, CLAUDE.md §15 #33) must state the fee and tailors accept it; `/partners` still says joining is free (`partners.faq1q`/`faq1a`, `vp3Title`, `freeToJoin`); and a lawyer should confirm the fee fits the terms Flitt reviewed, where Kere is the seller.
- Switching it on takes every tailor product that has not been paid off sale until it is (production has none today).
- Admins have no screen for listing payments yet; they appear in Flitt's portal. A refund of a listing fee is done in the portal.
- A product deleted between checkout and payment is logged for a refund of its share; the other products in the payment are credited.

## 2026-12-10 — Design orders can be paid online in two halves, ready for when they reopen

**What was done** (the owner's request; design orders stay paused):
- **A design order (upload or studio) is paid like a remodel, in two halves,** but only while `CUSTOM_ORDERS_OPEN` is on: half the price plus delivery when the customer accepts Kere's offer, the other half once the tailor finishes, before it ships. Until now a design order was always settled offline. While design orders stay paused nothing changes: one placed before the pause and accepted now is still settled offline, as it was placed (`Order::paysInHalvesOnAccepting()`).
- **One rule for orders paid in halves**, `Order::isPaidMadeToOrder()` (a remodel or a design order not settled offline). It now drives the payment stages, the pay endpoint, the tailor starting only after the first half (409 `first_payment_due`), finishing with photos, the second half, and the courier's ship and deliver steps. `isPaidRemodel()` keeps only the steps that belong to a customer's own garment, the pickup and the arrival photos.
- **A design order has no garment to collect.** Its first payment tells the tailor to start sewing (in-app and SMS or email) and asks no courier for a pickup. The second half asks for a courier to bring the garment to the customer, not "back". The customer's progress block (`PaidOrderProgress`, formerly `RemodelProgress`) shows "სამოსი იკერება" instead of collection and arrival. The final-payment line, the payment-return page and the notifications word it as a new garment. The tailor sees "მუშაობას დაიწყებ, როცა მომხმარებელი პირველ ნახევარს გადაიხდის" with Accept disabled until then. The admin panel shows the first payment for either kind.
- `/api/orders/{id}/verify-payment` also answers `order_type`, so the return page can say which kind of half was paid.
- **Review fixes before pushing.** The admin's direct "assign tailor" (`PATCH /admin/orders/{id}/assign`) refused only remodels, so once design orders reopen it would have handed a design order to a tailor with no price and no payment. It now refuses every order that is paid in halves (409 `use_offer`); while design orders are paused, an old one can still be assigned and settled offline. The admin panel titled a design order waiting for its first half "Waiting for the customer to pay"; it now reads "Waiting for the first payment", as a remodel does. A paid remodel that is not yet paid now answers the tailor with `first_payment_due` rather than `garment_not_received`; both refuse the start.

**Verified:** `php artisan test`: 659 passed, 1 skipped (Linux only), on SQLite and again on a fresh local PostgreSQL 18 database (34 tables and 76 migrations created, 659 passed). New `CustomOrderPaymentTest` (10 tests): the halves on accepting, the first payment shown on Kere's offer, the whole flow from first half to delivery with no pickup, refusals before each payment, the return page's `order_type` and stage, direct assignment refused while open and allowed while paused (this test fails with the fix undone), only the customer may pay and only the half that is due, a wrong amount never credited, an accepted order still payable if design orders are paused again, cancelling after the first half tells the admins to refund, and a design order accepted while paused staying offline. `PaymentControllerTest` now describes an offline design order by its real `not_required` status. `tsc` clean, ESLint clean on the changed files, locales 2,107 keys each, `npm run build` passes. In headless Chrome, with temporary local data (a customer, a tailor, and two design orders, one waiting for its first half and one finished waiting for its second), in Georgian at 390 px and English at 1280 px: the customer's dashboard shows the Pay chips (₾115 and ₾100) and the progress steps without pickup or arrival; the tailor's order shows the first-payment message with Accept disabled; the admin panel titles it "Waiting for the first payment"; no console errors, no horizontal overflow. Nothing was paid: Flitt was not configured on the local server. The temporary accounts and orders were deleted.

**Not covered / Noticed:**
- The terms still do not describe design orders or how they are paid. They must before `CUSTOM_ORDERS_OPEN` is switched on.
- In Georgian, a design order's title on the customer dashboard reads "ინდივიდუალური dress": the garment is left as its English key. This predates this change.
- The customer's order window does not close on Escape (seen while testing); unchanged.

## 2026-11-08 — What tailors want to work on, their sent estimates, and two answers in the tailor FAQ

**What was done** (the CEO's requests, passed on by the owner):
- **Two new questions at the top of the tailor FAQ on /partners**: "როგორ არის Kere-სთან თანამშრომლობა?" (how working with Kere goes, from a shared order to Kere settling with the tailor) and "შეკვეთის დეტალების დაზუსტება" (questions go in the order's chat, and Kere asks the customer). The Georgian is the CEO's text as given; the English is a translation. An answer can now hold paragraphs, split on a blank line (`partners.faqWorkingA`).
- **Fixed: saving the tailor profile wiped it and switched remodel work off.** `TailorProfileEditor` loaded the profile from `/api/tailors/{id}`, the public endpoint removed on 2026-10-28. The request fell through to the page shell, the error was swallowed, and the editor opened empty. Saving then wrote that empty form over the profile: bio, specialty, photo and experience blank, and `does_remodeling` false, so the tailor stopped receiving remodel requests without being told. The editor now loads `GET /api/tailor/profile` (`TailorController::show`, approved tailors only) and shows the form only once the profile has loaded; a failed load shows an error with Retry instead (`tailorComponents.profileLoadFailed`). Any tailor who saved the profile between 2026-10-28 and this deploy may have lost those fields and stopped getting remodel requests; the questionnaire below asks every existing tailor again, which restores the remodel answer.
- **What tailors want to work on: a questionnaire on registration and in the dashboard.** "რა შეკვეთებზე გსურთ მუშაობა Kere-სთან?", in the CEO's words: which remodel work (several kinds, "all", "other" with text, or none at all), whether they sew new garments from a customer's photo or sketch, and if so which garments and what complexity, plus two optional comments. Registration gains a page for it (now four pages), replacing the old remodel yes/no. The dashboard shows a card that asks every tailor who has not answered and lets them change the answers. Stored on `users.work_preferences`; the choices are shared between PHP and React in `resources/js/data/tailorWork.json`. Two answers decide what reaches a tailor: "I don't take remodel orders" stops remodel requests (`does_remodeling`), and only "yes, and I want such orders" brings design requests once they reopen (`does_new_garments`; tailors who have not answered keep receiving them). The rest is for Kere: admins see it on an application and on every tailor's panel. A sign-up begun before this deploy still completes with its old remodel answer. The profile editor lost its remodel checkbox, and six translation keys that only it and the old radio used were removed.
- **The tailor dashboard's work in three tabs, with the estimates a tailor sent.** "ახალი შეთავაზებები" (new requests, where the open requests were), "გაშვებული შეთავაზებები" (new) and "ჩემი შეკვეთები" (their orders), the CEO's names, each with a count. The new list shows every estimate the tailor sent Kere: the price and days they gave, the date, and what became of it: Kere is reviewing, Kere made the customer an offer based on it, the order is theirs (with a link to My orders), another tailor was chosen, or the request was cancelled. Until now an estimate simply disappeared from the open feed once Kere chose someone. It is served by `GET /api/tailor/requests`, which shares the open feed's privacy-stripped view of an order (first name only, a count of measurements), now one helper (`unassignedOrderView`). The open feed's heading reads "ახალი შეთავაზებები" to match its tab.

**Verified:** `php artisan test`: 649 passed, 1 skipped (Linux only). New: `SentEstimatesTest` (each state, only the tailor's own estimates, no customer details, approved tailors only), `TailorProfileTest` (the profile endpoint and who may read it) and `TailorWorkPreferencesTest` (answers stored and switches set, "other" alone counts, incomplete or unknown answers refused, answers that do not apply dropped, dashboard changes, design requests only to willing or unasked tailors, admins see the answers). Older registration and remodel tests now send the questionnaire. `tsc` clean, ESLint clean on every changed file, locales 2,102 keys each, `npm run build` passes. In headless Chrome:
- /partners in Georgian and English, at 390 and 1280 px: the two questions come first (7 in all), and the first opens into its two paragraphs.
- The profile editor with a temporary local tailor: it shows the saved bio, specialty and experience, and when the load fails it shows an error and Retry with no form.
- Registration page 3, in Georgian at 390 px and English at 1280 px: the step reads "3 / 4"; Next with nothing answered names both gaps; "all" ticks the five kinds and "I don't take remodels" clears them; "other" opens its text box; "yes" adds questions 3 and 4; the form moves on to page 4. Submitting was blocked in the test, since this dev server sends real SMS.
- The dashboard card: it prompts, the dialog saves, and the summary appears.
- The dashboard tabs, with a temporary local tailor and `/api/tailor/requests` answered with one sample estimate per state, in Georgian at 390 px and English at 1280 px: counts on every tab; each state's wording, with Georgian dates; "See in My orders" switches tab; the arrow keys move between tabs; the empty list reads correctly against the real endpoint. The local database had no open request, so no real estimate was shown.
None of these showed console errors or horizontal overflow. The temporary tailor was deleted, with nothing attached to it.

**Not covered / Noticed:** Two older answers no longer fit the model where Kere is the only seller: `partners.faq3a` tells tailors to publish clothing they make, and `partners.faq4a` says a full profile and three products bring the first request sooner. They were left for the owner to decide.

## 2026-11-08 — Fixes from the pre-launch security and readiness review

**What was done:** The owner asked for a full pre-launch review (QA_REPORT.md, issues QA-01 to QA-59) and approved its list. The Blockers and Criticals are fixed here, one commit each, each with a regression test.
- **Unlimited password guessing (QA-01).** The `login` rate limit was keyed on an `email` field that the controller never reads. Changing that field on each request opened a fresh bucket, so guessing was unlimited. Admins could also sign in through `/api/login`, which skipped the 5-per-hour admin limit. The limit now keys on the account the attempt names (`User::loginThrottleKey()`: the account's id, so its email and phone share one bucket), with three limits: 10 a minute per account and IP, 50 an hour per account, 60 a minute per IP. `/api/login` now answers an admin account with the wrong-password 401 before checking the password, so it never confirms an admin password. `/admin/auth` matches the email in any letter case and allows 20 tries an hour per email across IPs as well as 5 per email and IP. `Login.tsx` lost its unreachable admin redirect.
- **Every visitor looked like Cloudflare (QA-02).** `trustProxies(at: '*')` trusts only the hop that connects, which is Railway's edge, so `$request->ip()` was the Cloudflare address in front of it. Every per-IP limit (sign-in, registration, codes, password reset) was therefore shared by everyone on the same Cloudflare edge, and `legal_acceptances.ip_address` recorded Cloudflare instead of the person agreeing. Now the app believes `X-Forwarded-For` from Railway's hop, private ranges and Cloudflare's published ranges (`App\Support\TrustedProxies`). If the chain still ends at Cloudflare, `UseCloudflareVisitorIp` reads `CF-Connecting-IP`, but only then, so a request that skips Cloudflare cannot set it. Forwarded host and port are no longer believed, so the Flitt callback and return URLs can no longer be pointed at another host (QA-37).
- **Queued mail stopped an hour after every deploy (QA-03).** `start.sh` started `queue:work --max-time=3600` in the background, and nothing restarted it, so after an hour support requests and new-registration alerts sat in `jobs` until the next deploy. The scheduler (nightly `privacy:purge`) was unguarded in the same way. Both now run under `keep_running`, a loop that restarts the command 5 seconds after it exits, including when it fails under `set -e`. The no-op `--daemon` flag is gone.
- **Unvetted and suspended tailors could sell (QA-04, CLAUDE.md §15 #7 and #3).** A pending or rejected tailor, who has passed nothing but a phone code, could list products through the API, and they went on sale at once. A suspended tailor's products stayed on sale. In both cases a customer could pay for an order that its tailor could never see. Product writes and the tailor image uploads now sit behind `tailor.active` (`EnsureTailorCanTakeWork`, 403 `pending_approval`). `Product::onSale()` (no tailor, or one who can take work, `User::ableToTakeWork()`) filters the catalogue, product page, related products, category counts and images, the sitemap and `/product/{id}`. An order for anything else is refused with 409 `product_unavailable`, which the product page and bag show as "This piece is no longer available" (`productCustomization.errorNoLongerAvailable`). `randomTailor()` uses the same rule. The ID-document upload stays open to pending tailors, since it is part of being vetted. `/api/products/{id}` takes numeric ids only.
- **The empty shop is hidden (QA-12, owner's decision).** Production has nothing on sale, yet the header listed six empty categories. `Product::shopIsOpen()` is now stated in a `kere-shop` meta tag of the page shell, as the design studio's pause is. While nothing is on sale, every link to the shop hides (header menu and search, footer, home CTA, About, customer dashboard, bag, payment page), `/marketplace` redirects home, hero images lead to `/remodel` instead, and the sitemap leaves `/marketplace` out. The bag stays, and everything comes back by itself with the first product on sale. Checked in headless Chrome with the tag closed and open, in Georgian and English at 390 and 1280 px: no shop links or search while closed, everything back while open, no console errors, no horizontal overflow. The closed state was simulated by flipping the tag in the page, because the local database has products.
- **Tailors hear about new requests on their phone (the CEO's request).** A new remodel request reached tailors only in the bell of a dashboard they might not have open. Every approved, unsuspended tailor who takes remodel work now also gets an SMS, "Kere: ახალი გადაკეთების მოთხოვნა — kereforyou.com/tailor-dashboard" (66 characters, one Georgian SMS, no customer details). It goes through the queue (`App\Jobs\SendSms`, 3 tries, 1 and 5 minutes apart) once the order is saved, so the customer does not wait for it and a failed message is retried. Custom design requests get the same when they reopen. `SmsService` gained a 5 s connect and 10 s overall timeout, and `sendOrFail()` for the job; `send()`, used for sign-up codes, still never throws. Each request costs one SMS per matching tailor.
- **Free delivery, for now (the CEO's request).** Delivery is free once `SHIPPING_COST` is 0 in Railway; the server already charged whatever that says. Pages now read the fee from a `kere-delivery-fee` meta tag in the page shell instead of starting at a hardcoded ₾15, and a fee of 0 reads "Free" / "უფასო": on the product page, in the bag, in Kere's offer, and in a remodel's first-payment line, which no longer says "half the price plus delivery". An order keeps the fee it was created with. Checked in headless Chrome against a local server with `SHIPPING_COST=0`, in Georgian and English at 390 and 1280 px: the product page and bag show free delivery and totals equal to the price, no ₾15 anywhere, no console errors, no horizontal overflow. Kere's offer and the first-payment line were not driven in a browser (they need a signed-in customer with a remodel); typecheck and tests cover them.
- **A suspended account's requests now say why (part of QA-16).** `BearerTokenAuth` refused them with a bare 403. It now sends `code: account_suspended`, as sign-in already did, so pages can translate it. Sending a signed-out or suspended person back to sign-in, and a server-side logout, are still open under QA-16.

**Verified:** Each fix has regression tests. QA-01, QA-04 and QA-42 are in `tests/Feature/QaSecurityFindingsTest.php` ("guards SEC-n") and `QaJourneysTest.php` (JRN-1, JRN-3). QA-02 is in `VisitorIpTest.php`. QA-03 is in `StartScriptTest.php`, whose loop test runs on Linux only; on Windows it was run by hand in Git Bash, where a failing command was restarted twice under `set -e`. `php artisan test`: 615 passed, 1 skipped (that Linux-only test), and 1 failed by design (`BUG JRN-2`) until the next fix below made it pass. `npm run typecheck` is clean, ESLint on the changed files is clean, and the locales match at 2,024 keys each. Nothing was checked in a browser. The one frontend change is a new error mapping, reached only when an order's product has just left sale.

**Not covered / Noticed:** Production's real headers could not be observed (read-only review). After deploying, register once and check that the new `legal_acceptances.ip_address` is your own public IP, not 104.x, 172.64–71.x or 162.158.x. The 50-an-hour limit per account means someone who knows a customer's email can lock that customer out of signing in for up to an hour. That is the accepted price of stopping distributed guessing.

## 2026-11-08 — Pre-launch QA of registration and paid remodels, and the fixes it called for

**What was done:** Customers start registering and ordering remodels on 2026-11-09, so the owner asked for the whole path to be tested: registration, payment, and the rules before and after paying. The pass found five problems customers would have hit, fixed here.
- **A registration abandoned after the code could never be finished.** The account exists once the code is checked, but age and terms were asked only on that one screen; a reload or closed tab left an account that was refused every order, with no way back (CLAUDE.md §15.13). `LegalUpdateGate`, which already reads `/api/me` once per sign-in, now sends a signed-in customer whose `registration_complete` is false to `/register/customer?finish=1`, from any page except the legal ones. That page opens on the age step with a line saying the account exists (`register.finishIntro`) and, when done, clears the gate's memory (`forgetAccountCheck`) and goes to the dashboard. The gate now reads its shared answer on every render and re-checks on page changes: React keeps one gate across pages, so the copy in its state outlived a cleared answer and sent the customer back. `CustomerProfileSteps` treats `already_complete` (finished in another tab) as done.
- **An email was a different account in different letter case.** `Nino@gmail.com` at sign-up and `nino@gmail.com` at sign-in answered "wrong details or password", the lower-case address could register a second account, and "forgot password" quietly sent nothing (PostgreSQL compares case-sensitively). `User::whereEmail()` compares in lower case; sign-in, the availability check, the "already registered" check and password reset all use it, and new addresses are stored lower-case. Existing rows are left as they are.
- **The remodel form showed the server's English sentence** for any refusal ("Please finish setting up your account first."). It now translates the code (`registration_incomplete` and `guardian_consent_pending` joined `serverMessage.ts`), sends an unfinished account to the finish step, and sends an expired session to sign in.
- **A tailor cancelling an accepted remodel before it was paid told no one at Kere.** `Order::cancel` now always tells the admins when the tailor cancels (`order_cancelled`, or `refund_due` when money or a garment must go back). The customer's notices of a tailor's status change were English with the database id ("Order #44 Status Updated"); they are Georgian and name the order number, and a paid remodel's finish no longer sends a second, generic notice. The admins' "finished" notice is Georgian and, for a paid remodel, says the second half is still to come rather than "ready for delivery".
- **The code step showed the server's English sentence** on a wrong, expired or exhausted code. The code-check answers now carry `code_incorrect`, `code_expired` or `too_many_attempts`, and `OtpStep` translates them (new `register.tooManyAttempts`, `register.resendLimit`), sending the customer back to start again when the attempt is gone (CLAUDE.md §15.17).
- The customer dashboard's Pay button names the amount due (the row shows the order total, ₾90.55, while the first payment was ₾52.78), and the order panel is titled with the order number (`#RMD-…`) used in every email and notification, not the database id. The now-unused `customerDashboard.payNow` key was removed.

**Verified:** On a separate server (port 8001) with mail and SMS sent to the log and Flitt pointed at its public sandbox merchant (1549901), with real test-card payments through Flitt's sandbox checkout and 3-D Secure page:
- Registration by email and by SMS code (a tailor too), wrong code, every age rule (future date, under 16, 16–17 without a guardian, adult), terms required, `already_complete`; Georgian at 390 px and English at 1,366 px, no horizontal overflow.
- A remodel from request to review: estimate, Kere's offer from the admin panel with a Georgian note, a replaced offer refused, accept (₾75.55 → first payment ₾52.78, second ₾37.77), both halves paid in the sandbox and credited once with Flitt's payment id, courier pickup, arrival photos, a later date accepted, finish with photos, ship, deliver, review. Every early step was refused: paying before an offer, the tailor starting before the garment arrived, a pickup before payment, the second half before finish, shipping or delivering before the second half, cancelling once work began, a return of a remodel.
- Paying the same first half again from an older checkout tab: Flitt's signed status delivered to the callback was recorded, not credited, all admins were told once (a repeated callback added nothing), and the admin refund reversed that payment; Flitt's status then read `reversed`. Cancelling after the first half told the admins ₾35.00 was owed, and the refund went through once. A forged callback and one with an array field were ignored.
- After the fixes, in Chrome: the stuck account signs in, is taken to the finish step, cannot reach `/remodel` until done, then lands on the dashboard and can order; a reload mid-sign-up returns to the age step; a mixed-case account signs in in lower case; the Pay button reads "₾47.50-ის გადახდა".
- A wrong code on the code step reads "არასწორი კოდი. სცადე თავიდან." in Georgian.
- `php artisan test`: 274 passed (1,343 assertions), 4 new in `LaunchReadinessTest`. `npm run typecheck` clean; ESLint on the seven changed frontend files clean; `npm run build` succeeds; locales 2,023 keys each, in parity. All QA accounts, orders, payments, notifications and uploads were deleted afterwards.

**Not covered / Noticed:**
- Production was not touched. Before opening: top up the SMSOffice balance (it read 0 on 2026-09-24, and customers who choose SMS get their code that way), make sure at least one approved tailor takes remodel work (without an estimate an admin cannot send an offer), and confirm `FLITT_SECRET_KEY` and `REGISTRATION_ALERT_EMAIL` in Railway.
- A declined or abandoned card payment still lands on "payment not confirmed yet" after ten seconds rather than saying it failed; the dashboard keeps its Pay button, so the customer can try again (CLAUDE.md §13).
- Flitt's page labels the first payment "(first 50%)", though it also carries the delivery fee, and it is English; Flitt's page cannot show Georgian (§12).
- Once a tailor cancels an accepted remodel, the request is closed; Kere can only contact the customer. Reopening it for another tailor's estimate would be a product decision.
- The order panel's own date and the list dates still use `toLocaleDateString` and show English (§15.18).
- Email addresses that differ only in case may already exist in production as two accounts; sign-in now finds the first.

## 2026-11-06 — Tell phones which registration field is the sign-in name

**What was done:** A tailor registering on an iPhone was shown Safari's yellow "Strong Password" suggestion and found it confusing. The suggestion is the iPhone's own: it appears on any field marked as a new password. But the forms did not say which field is the sign-in name, so a password the iPhone saved could be filed without the phone number the tailor signs in with, and not offered on the sign-in page later. The customer form did not mark its password fields at all.
- `PhoneInput` takes an `autoComplete` hint: `username` on the tailor form (tailors sign in by phone), `tel-national` elsewhere (the field holds the number without the country code).
- The customer form marks the email as `username`, both password fields as `new-password`, and the names as `given-name` and `family-name`.

**Verified:** `npm run typecheck` clean; ESLint on the three files clean. In Chrome at 390 px in Georgian, both registration pages carry the hints (customer: given-name, family-name, username, tel-national, new-password ×2; tailor: given-name, family-name, email, username, new-password ×2), with no console errors and no horizontal overflow. Safari's password saving itself could not be tested here.

**Not covered / Noticed:** The suggestion cannot and should not be switched off from the site. A tailor who does not want it taps the field and chooses their own password from the iPhone's options.

## 2026-11-05 — Set the admin sign-in from Railway, with no password in the code

**What was done:** The owner wanted to change the admin's email and password and asked for the safest way. The admin account was `admin@kere.ge`, and on every deploy `start.sh` set its password from `ADMIN_PASSWORD`, or, when that was unset, from a short password written in `start.sh` itself, which anyone can read in the public repository.
- **`php artisan admin:sync`** (`SyncAdminAccount`) replaces the inline tinker block in `start.sh`. It reads `ADMIN_EMAIL` and `ADMIN_PASSWORD` (`config('services.admin')`):
  - a new email renames the existing admin, so the old address stops working and there is still one admin;
  - the password must be at least 12 characters; a change signs the admin out everywhere; the same password leaves the session alone;
  - with no password set it creates nothing and keeps the current password; there is no fallback any more;
  - an email that already belongs to a customer or tailor is refused, so the variable can never make someone else an admin;
  - problems are printed to the deploy log and never stop the deploy.
- The admin sign-in page no longer shows `admin@kere.ge` as its placeholder.

**Verified:** `php artisan test`: 270 passed (1,316 assertions), 6 of them new in `AdminAccountSyncTest`, including signing in through `/api/admin/auth` with the new email and being refused with the old one. `npm run typecheck` clean; ESLint on `AdminLogin.tsx` clean. `start.sh` itself was not run (it only runs on Railway).

**Not covered / Noticed:**
- If `ADMIN_PASSWORD` was ever unset in Railway, the live admin password is the one that was in `start.sh`, and it stays in git history. Setting a new `ADMIN_PASSWORD` before this deploy replaces it.
- There is still no second factor (a code by email or SMS) on the admin sign-in.
- Admin emails are matched exactly; `admin:sync` stores the address in lower case, so sign in with it in lower case.

## 2026-11-05 — Make "change password" a quiet link instead of a card

**What was done:** The owner found the dashboards' "Password" card too prominent. `ChangePassword` is now a small, muted "Change password" text link at the very bottom of the customer and tailor dashboards. It opens the same form (current password, new one twice) in a dialog (`kere-modal`, Radix). After a change the dialog closes and "Your password has been changed." shows under the link.

**Verified:**
- `npm run typecheck` clean, ESLint on the three files clean.
- In Chrome with mail and SMS logged only, on both dashboards in Georgian at 390 px and English at 1440 px: the link is the last thing on the page; the dialog refused a wrong current password; the change went through and the confirmation showed.
- No horizontal overflow. The only console error was the deliberate 422. The QA accounts were deleted.

**Not covered / Noticed:** On the tailor dashboard the link is 16px, not 12px, because that page sets all text and buttons to 16px for readability (`.tailor-dashboard-page button`). It was left matching the page.

## 2026-11-05 — Let people reset a forgotten password and change it, and preview links in Georgian

**What was done:** The owner asked for a "forgot password" option on the sign-in page, a way to change the password from the profile, and Georgian text when a kereforyou.com link is shared on Facebook, WhatsApp or elsewhere. Until now an account whose password was lost could not be recovered at all (CLAUDE.md §15 item 8).
- **Forgot password.** The sign-in page links to `/forgot-password` (`ForgotPassword.tsx`), carrying the login already typed. The person enters the email or phone they sign in with:
  - `POST /api/password/forgot` sends a six-digit code to that email (`PasswordResetCodeMail`, Georgian, on the shared layout), or by SMS to that phone (`OtpService::sendPasswordResetSms`). A tailor with no email resets by phone.
  - The answer is the same whether or not an account exists, so the form cannot be used to find out who has one. Admins are never sent a code: `start.sh` resets the admin password from `ADMIN_PASSWORD` on every deploy.
  - Codes live in the new `password_reset_codes` table (SHA-256 hash only, 15 minutes, five wrong guesses). Laravel's `password_reset_tokens` is keyed by email, which phone-only tailors lack. Asking again replaces the code. An account, or an unknown login, gets at most three codes in 15 minutes (`reset_too_many`), and the route allows five requests a minute per IP.
  - `POST /api/password/reset` sets the new password (at least 8 characters with a digit, as at registration) and clears `api_token`, signing the account out everywhere. The person lands back on the sign-in page for their role, told the password changed, with their login filled in.
- **Change password.** A "Password" card at the bottom of the customer and tailor dashboards (`ChangePassword.tsx`) asks for the current password and the new one twice. `PATCH /api/me/password` is for customers and tailors only, has its own bucket (`api-password`, five per ten minutes) to bound guesses at the current password, and keeps the session signed in. A wrong current password answers 422 `current_password_wrong`.
- **Shared pieces.** `PasswordField` (input with a show/hide toggle) is used by the sign-in page and both new forms. `User::findByLogin()` moved from `AuthController` to the model so sign-in and reset find accounts the same way.
- **Link previews in Georgian.** Facebook, WhatsApp and Messenger read the page's built-in tags without running the app, and those were English. `app.blade.php`'s title, description, Open Graph and Twitter tags are now Georgian. The home page's own title and description, which were hardcoded English, now come from `seo.homeTitle` and `seo.homeDescription` in both locales.

**Verified:**
- `php artisan test`: 264 passed (1,293 assertions), 8 of them new in `PasswordResetTest`. They cover a reset by email and by SMS, the same answer for unknown accounts and admins, five wrong codes, expiry, the per-account limit, the password rules, and changing the password (wrong current password, staying signed in, no session, admins refused).
- `npm run typecheck` clean. ESLint on the changed files: no problems. `npm run build` succeeded. Locales: 2,020 keys each, in parity.
- The migration ran locally.
- In Chrome with mail and SMS sent only to the log (`MAIL_MAILER=log SMSOFFICE_KEY=`), Georgian at 390 px and English at 1440 px:
  - the sign-in link carried the typed email over;
  - the code arrived by mail;
  - a wrong code and mismatched passwords each showed their translated error;
  - the reset landed on sign-in with the notice and the login kept;
  - signing in with the new password worked;
  - on the dashboard a wrong current password was refused, and the change held (the API signed in with it).
- A phone-only QA tailor reset by SMS at 390 px in Georgian and reached the dashboard, where the card shows.
- No horizontal overflow anywhere. The only console errors were the two deliberate 422s. The QA accounts were deleted.

**Not covered / Noticed:**
- The link preview needs a deploy, and Facebook keeps its old preview until someone presses "Scrape Again" in its Sharing Debugger. WhatsApp refreshes on its own after a while.
- Email lookup is case-sensitive, at sign-in as well as here: `Nino@…` does not find `nino@…`.
- There is still no way to change one's email or phone, or to delete an account.

## 2026-11-04 — Keep proof of what each person agreed to, and ask again when the terms change

**What was done:** The owner asked how Kere could prove, in a legal dispute, that someone agreed to the terms and policies. Until now a ticked box left only `users.terms_accepted_at`. That timestamp recorded no version and no text. It covered several boxes at once. It was overwritten in place. For customers who signed up before the terms step existed, it was invented by a 2026-09 migration. The owner chose the fix: a permanent record, links in the boxes, asking again when a document changes, and a notice at checkout.
- **One place for version numbers.** `resources/js/data/legalVersions.json` (`terms` 1.1, `privacy` 1.2) is read by PHP (`App\Support\LegalDocuments`) and by the terms and privacy pages, whose "Version" line now comes from it. Raising a number there is how a change is announced.
- **The exact text is kept.** The first time a version is accepted, `legal_document_versions` stores the document's source file (both languages) and its SHA-256 fingerprint. The fingerprint matches the file in git at that version.
- **An append-only record.** `legal_acceptances` gets one row per box, holding:
  - the user and the document;
  - the version and its stored text (no version for marketing, the tailor's partnership terms and the tailor's accuracy declaration, which have no document behind them);
  - whether the box was ticked (only marketing can be "no");
  - `registration` or `update`;
  - the language the page was in, the IP address, the browser, and when the box was ticked.

  The model refuses edits and deletes, and a user with acceptances cannot be deleted (`restrictOnDelete`). The privacy policy already lists IP, device and "consent record" (§4.1, §6) and keeps account records for five years after an account closes (§13).
- **At registration.** A customer's last step records terms, privacy and the marketing choice, in the same transaction as `terms_accepted_at`. A tailor's three boxes are timestamped when they are ticked (`register/initiate`), kept with the pending registration, and written when the code creates the account.
- **Links in the boxes.** The customer's terms and privacy boxes, and the tailor's "personal data processing rules" box, link to `/terms` and `/privacy` in a new tab (`legalLink` in `components/LegalConsent.tsx`). Clicking a link does not tick its box.
- **Asking again.** `/api/me` now returns `legal_pending`: each required document with no acceptance at its current version. Customers must have terms and privacy; tailors privacy. Admins, and customers still signing up, are never asked. `LegalUpdateGate` is mounted on every route and shows a dialog that can only be answered or left by signing out. It is hidden on the legal pages so they stay readable. It asks the server once per sign-in, not on every page. `POST /api/legal/accept` takes the versions the dialog showed, and answers 409 `legal_version_changed` if one changed meanwhile. Every account on the live site has no acceptances yet, so everyone, the backfilled customers included, will be asked on their next visit.
- **Ordering waits on it.** `User::orderRefusal()` replaces the inline check in `OrderController::store`. Terms not accepted at the current version answer 403 `legal_acceptance_required`, and accepting Kere's offer now passes the same gate.
- **The order names its terms.** `orders.terms_version_id` is set when an order is placed, and set again when Kere's offer is accepted, the moment a request becomes an order (terms §8).
- **The notice.** `OrderTermsNotice` names the terms version, linking the terms (and the refund policy where money changes hands), beside:
  - "Place order" on the product page's customize view;
  - "Place order" in the bag;
  - "Post remodel request";
  - Kere's offer;
  - the paused design-review page.

**Verified:**
- `php artisan test`: 256 passed (1,225 assertions). `LegalAcceptanceTest` (10) covers:
  - each registration box recorded with version, exact text, fingerprint, IP, browser and language;
  - a tailor's boxes dated from when they were ticked, ten minutes before the code;
  - an account with no record refused an order until it accepts;
  - an older version not counting;
  - a stale version refused, with nothing written;
  - only a role's own documents accepted;
  - nobody asked while signing up, and admins never;
  - an order and an accepted offer naming their terms;
  - the record refusing edits, deletes and the account's deletion.
- The same 256 passed on PostgreSQL (a scratch database on the local install, dropped afterwards). The first run caught a test that kept querying after the refused account deletion, which PostgreSQL does not allow inside the same transaction; the deletion now runs in a savepoint.
- `npm run typecheck` is clean. `npx eslint .` shows 0 errors and the 4 old warnings. `npm run build` succeeds. Locales: 1,982 keys each, in parity.
- In Chrome, against a local server with mail and SMS to the log and the Flitt key blanked:
  - **The dialog**, for a customer with no record, in Georgian at 390 px and English at 1440 px: it opens after sign-in, and Esc or an outside click does not close it. Agree stays disabled until both boxes are ticked. The terms link opens `/terms` (showing 1.1) in a new tab without ticking its box, and no dialog appears there. Agreeing closes it and writes two `update` rows with language, IP and browser. A later page load asked `/api/me` once and showed nothing. "Sign out" clears the session and returns home.
  - **A real customer sign-up**, in Georgian at 390 px and English at 1440 px: both required boxes link to their documents, and the privacy link opens in a new tab without ticking. The account was created with terms 1.1, privacy 1.2 and marketing "no" recorded in the page's language, and no dialog appeared afterwards.
  - **The notices** in the bag, on the remodel form, on the product page's customize view and in Kere's offer, in both languages and widths, with working links. The terms and privacy pages show 1.1 and 1.2 from the shared file.
  - No horizontal overflow and no console errors anywhere.
- The QA accounts, order, estimate and stored texts were deleted afterwards; the local database is back to its 14 users.

**Not covered / Noticed:**
- **There are no tailor partnership terms to agree to.** Tailors tick "I agree to Kere's partnership terms", but no such document exists. The box is recorded with no version, so the record shows what was ticked and that nothing stood behind it. Once the owner supplies the text, add it to `SOURCES` and `REQUIRED['tailor']` in `LegalDocuments`, and to `DOCUMENTS` in `LegalUpdateGate`, and every tailor will be asked.
- The refund policy is locale strings, not a versioned document, so the notice links it but only the terms version is recorded.
- The record is evidence, not a legal opinion. A Georgian lawyer should confirm it is what a court here would expect.
- No order was placed from the browser, because that starts a real Flitt checkout; feature tests cover the order gate and the recorded version. The design-review page is paused, so its notice was only typechecked.
- If the terms change while a tab is open, an order is refused with "reload the page"; the dialog does not reopen by itself.
- A `<Trans>` tag named `link` renders an empty link, because react-i18next treats `link` as a void HTML element. The dialog's tag is `<doc>` for that reason.
- On the sign-up terms screen the "Back" button sits clipped beside "Create account" in Georgian at 390 px. That markup is unchanged since 2026-10-11 and was left alone.
- No admin screen shows the record yet; a dispute means querying `legal_acceptances`.

## 2026-10-30 — Admins hear about each new tailor application in the bell

**What was done:**
- A new tailor's application now reaches every admin's notification bell (type `tailor_application`, in Georgian, naming the applicant) as soon as the SMS code is verified and the account exists. Until now only the `REGISTRATION_ALERT_EMAIL` email and the admin panel's "Needs your attention" list said so, and the email depends on that variable being set.
- `KereNotification::tailorApplied()` sends it and never throws, like the order notifications, so a failure cannot break the registration. It is called from `AuthController::announceRegistration()`, which both verification routes already use. Customers who register do not notify the bell.

**Verified:** `php artisan test`: 246 passed (1,166 assertions). The new test registers a customer (no notification), then a tailor, and checks that every admin, including the migration-seeded one, got one notification naming the tailor with `{tailor_id}` as its data, without an alert address set. Pint reports the same style findings on both PHP files as before the change, and none new.

**Not covered / Noticed:** The bell's items are not links, so the notification cannot open the application; it names the People section instead. Not checked in a browser: the bell renders stored titles and bodies as it does for every other admin notification.

## 2026-10-30 — The admin panel becomes the "Platform Control" workspace

**What was done:** The owner supplied a design for the admin panel ("Kere Admin Panel – Platform Control", a prototype with sample data). It is now the real admin panel at `/admin-dashboard`. As with design imports, the design decides layout and styling, and every function the old panel had is kept.
- **Three sections instead of six tabs.**
  - **Orders**: "Needs your attention" comes first. It lists open returns and problem reports, refunds due on cancelled orders, requests whose estimates are in (or orders with no tailor), courier steps, unread messages, tailor applications and reviews waiting. Then the order list: views (all, needs a tailor, in progress, completed), search, a filter popover (status, tailor, dates, unread, open problem), sortable columns, "show more" and CSV export.
  - **People**: applications waiting for approval, then customers and tailors.
  - **Reviews**: waiting, all, low ratings and hidden.
  - A dot on a section name says something there is waiting.
- **Every record opens in a side panel.**
  - An order has three tabs.
    - **Details**: open problems, answered with a note the customer is told. The next step: Kere's offer from the tailors' estimates; a tailor picker for an order without one, or "Change tailor"; or the courier step. Then the customer, the items or remodel request with photos, and delivery and payment with the refund form.
    - **Messages**: both conversations.
    - **Activity**: a timeline from the order's own dates, plus internal notes.
  - People can be suspended (with Undo) or reactivated.
  - Applications can be approved, or declined with a reason that is sent to the applicant.
  - Reviews can be published or hidden, with Undo between those two.
- **Statuses are in plain words.** These are "Needs a tailor", "Offer sent", "Awaiting payment", "Waiting to start", "In progress", "Ready to ship", "With courier", "Delivered" and "Cancelled". They are worked out from the order's status, payment and offer.
- **New: internal notes on an order.** The new `order_notes` table and `POST /api/admin/orders/{id}/notes` (3–500 characters) store them. They come back in `/api/admin/orders` as `admin_notes`, and only admins ever see them. The relation is `Order::adminNotes()`, because `notes` is already the customer's own note column.
- **More detail for the panel.** `/api/admin/orders` now also sends the amounts, payment dates, the customer's phone, `custom_design_data`, a remodel's return address and the customer's note. `/api/admin/tailors/pending` now sends the registration answers an approval rests on (business type, remodel work, workspace, experience band, legal status), but never the national ID.
- **Unread messages are counted per browser** (`kere_admin_chat_seen`), because the API keeps no read state for Kere. The first visit takes everything as read.
- **Left out on purpose:**
  - The design's admin buttons to start, finish, cancel and reopen an order. Those steps belong to the customer and the tailor.
  - Its outcome list and priorities for problems, and its portfolio pictures. Nothing stores them.
  - Its Undo on assigning or courier steps. The API cannot reverse those.
  - The design's sample notifications. The real notification bell is used instead.
- **Clean-up:** `OrderOperations`, `KereOffer` and `ReviewsTab` were replaced and removed. `OrderChat` lost its admin-only branch. 85 translation keys that only the old panel used were removed. The new `adminDesk` namespace (391 keys) is in both languages, Georgian using მომხმარებელი and შეთავაზება.
- The page loads DM Sans and Instrument Serif from Google Fonts itself; no other page loads them. The brand wine `#631e26` stands in for the design's `#6B1D2A`, and its animations were trimmed to 0.2 s.

**Verified:**
- `php artisan test`: 245 passed (1,158 assertions). The new `AdminWorkspaceTest` (6) covers:
  - notes: newest first, admins only, validation, and never shown to the customer;
  - the detail the order panel reads;
  - an application's answers, without the national ID.
- `npm run typecheck` is clean. `npx eslint .` reports 0 errors and the 4 old warnings. `npm run build` succeeds. The locales have 1,969 keys each and match.
- Drove the built page in headless Chrome, in Georgian and English, at 1440px and 390px. Every section and panel was checked: there is no horizontal overflow and there are no console errors.
- Then, as a QA admin against QA fixtures, every action was run in Chrome and confirmed in the database:
  - a note;
  - Kere's offer from an estimate (₾85, 6 days);
  - the courier pickup on a paid remodel;
  - answering a problem report;
  - a message to the customer;
  - search, the filter and the CSV file;
  - publish, hide and Undo on a review;
  - approving an applicant;
  - suspend and Undo on a customer.
- The server ran with `MAIL_MAILER=log SMSOFFICE_KEY=`, so the offer email went to the log. All QA users, orders and notifications were deleted afterwards (19 orders and 14 users, as before).
- Found and fixed during QA:
  - a reset rule that overrode the section titles' serif font and the buttons' colours;
  - clicking a toast's Undo closed the open panel;
  - on phones, attention rows were squeezed by their action label, and the offer form's fields did not line up.

**Not covered / Noticed:**
- The design's suspension reason is not stored (the API has no column for it), so suspending asks only for confirmation.
- The admin API's limit is 30 requests a minute per admin. Opening the page makes 5, each action reloads orders and claims, and an open conversation polls every 6 seconds. During the fast scripted QA run the limit was hit once; the page then shows "Couldn't load the orders" with a retry button. Raise `api-admin` if real use hits it.
- Not run on PostgreSQL this time; the new table and queries use nothing specific to either database.

## 2026-10-30 — Remodel leads the home page, For Tailors stands out, and the header names who is signed in

**What was done:** Three changes the owner asked for.
- **Remodel is the home page's main button.** Remodelling is the only service customers can order right now, so "Remodel a garment" now sits in the filled wine button and "Create a design" takes its place as the underlined text link below. "Upload a design" stays where it was. The link style's class was renamed from `kere-button-remodel` to `kere-button-text`, because it no longer belongs to the remodel link.
- **"For Tailors" stands apart in the header**, so tailors notice it. On desktop a thin vertical rule separates it from the shopping links, and it is set in the brand wine at a heavier weight. In the phone menu it has a rule above it and the same colour.
- **The header names who is signed in.** Since Mariami's redesign the account link had been a bare person icon, whether or not anyone was signed in. Now a signed-in customer or tailor sees their first name beside the icon, and an admin sees "Admin" / "ადმინი" (new key `nav.admin`). Admins are labelled by role because the production admin has no first name. Below 768px the header has no room for a name, so phones show the icon only; their menu already has "My account". The link's screen-reader label used to read "null null" for that admin. It now reads "My account: <name>".

**Verified:**
- `npm run typecheck` is clean. `npx eslint` on `HeroSection.tsx` and `Navigation.tsx` reports nothing. `npm run build` succeeds. The locales have 1,663 keys each and match.
- Drove the built site in headless Chrome, in Georgian and English. The hero was checked at 390px and 1440px. The header was checked at 390px, 900px and 1440px, signed out and as a customer (Georgian first name), an approved tailor and an admin without a first name.
- Each link points where it should, and the name shows from 900px and is hidden at 390px. There is no horizontal overflow and there are no console errors.
- The three QA accounts were created with tokens for the check and deleted afterwards. No notifications were attached to them.

**Not covered / Noticed:**
- The home page's "Upload a design" button still leads to the "opens soon" page while custom orders are paused (CLAUDE.md §15).
- A very long first name is cut off with an ellipsis at 14 characters.

## 2026-10-29 — Kere is emailed whenever someone registers

**What was done:** The owner asked to be told by email of every new registration.
- **When it goes out:** once an account exists, after the customer's email or SMS code, or the tailor's SMS code, is verified. Both places call `AuthController::announceRegistration()`, which queues the new `NewRegistration` mail to the address in `REGISTRATION_ALERT_EMAIL`. It is queued like the support email, so it never slows the registration. A failure is logged and never shown to the person registering. With the variable blank, nothing is sent.
- **The address lives in Railway, not in the code.** The repository is public, so a personal inbox does not belong in it. `.env.example` and the README list the variable empty.
- **What it says, in Georgian:**
  - The subject names the role and the person.
  - The body gives the name, the role and the time in Tbilisi, and links to the admin panel. For a tailor it adds that the application is waiting for approval.
  - It leaves out the email address and phone number, which stay in the admin panel.
  - It uses the shared email layout, with its own footer explaining why the reader gets it.

**Verified:**
- `php artisan test`: 239 passed (1,120 assertions). The new `RegistrationAlertTest` covers:
  - a customer is announced once, only after the code is verified;
  - a tailor is announced by the SMS route;
  - nothing goes out without an address;
  - the rendered mail is Georgian, names the person and role, and contains neither their email nor their phone.
- Both versions were rendered and looked at in headless Edge: the tailor's at 390px and the customer's at 900px. There is no horizontal overflow. A first render had the button sitting against the last row; it now has space. The time shown was checked against the clock: 16:03 UTC appeared as 20:03 in Tbilisi.
- No real email was sent: the tests fake the mailer, and the renders used unsaved users.

**Not covered / Noticed:**
- Sent through Resend from `noreply@kereforyou.com`, the first alerts may land in Gmail's spam folder until they are marked as not spam.
- One email goes out per registration, with no daily digest. That suits today's numbers; a digest would be the next step if registrations grow.
- A registration abandoned before the code is verified creates no account and sends no alert.

## 2026-10-29 — The header's Marketplace menu gets its categories back on the live site

**What was done:** While the deploy of `54d304a` was being checked, `GET /api/categories` answered 500 on kereforyou.com. The header's Marketplace menu reads that endpoint on every page, so its category links were missing. The cause predates the deploy: `CategoryController` picked a sample picture with `where('images', '!=', '[]')`, and PostgreSQL has no `<>` operator for a `json` column. SQLite allows the comparison, so it failed only in production, most likely since the move to PostgreSQL in April. The comparison is now `CAST(images AS TEXT) <> '[]'`, which both databases accept.

**Verified:**
- The new `CategoryListTest` failed on the local PostgreSQL with production's error (`operator does not exist: json <> unknown`), then passed after the fix.
- The whole suite passes: 235 tests on PostgreSQL and 235 on SQLite.
- The scratch database was dropped and PostgreSQL stopped.

**Not covered / Noticed:**
- The test suite had run only on SQLite, which is how this survived. Running it on PostgreSQL before a deploy is now described in CLAUDE.md §14.
- The live catalogue has no marketplace products (`/api/products` answers with none), so the menu will list categories, each with a count of 0.

## 2026-10-29 — Refunds cannot go out twice, late payments can be returned, and fourteen other review fixes

**What was done:** A code review of the uncommitted 2026-10-13 and 2026-10-28 work found fifteen problems. Each was checked against the code and fixed.
- **Money.**
  - `FlittService::reverse` and `PaymentController::announcePaidOrder` caught `Throwable` without importing it. Inside their namespaces that name means a class that does not exist, so both blocks caught nothing. A Flitt timeout during a refund became a 500, with the refund row stuck at `pending`. A failed tailor notification after a payment broke the callback, and the tailor's alert was lost for good. Both now catch `\Throwable`.
  - **A refund whose answer is lost is no longer sent again.** Every attempt used to get a fresh `reverse_id`, and an unanswered one counted as nothing refunded. So a second click could return the same money twice. Now a request Flitt did not answer stays `pending`. Before anything new is sent on that order, it is asked about again with its own `reverse_id`, which Flitt cannot carry out twice. If that shows it went through, the money is counted and the admin is told, with nothing new sent (`refund_confirmed_earlier`, 409). With still no clear answer, the admin is told the outcome is unknown (`refund_unresolved`, 502). Only an explicit decline settles a repeated request as failed. The customer now hears about money that did go back even when a run stops part way.
  - **A payment that lands after the order moved on is kept on record.** That covers a cancelled order, an expired one, or a second tab paying an order that was already paid. Such a payment was only written to the log, so the refund button could not return it. It is still never credited, but `recordLatePayment` now stores it as an `OrderPayment`, and the admins get `refund_due`.
- **Orders.**
  - **An answer names the offer it answers.** Accept and decline send the offer's `sent_at`, and the server refuses with 409 `offer_changed` if Kere has replaced the offer since. Before, a customer could accept ₾100 and be sent straight to pay the first half of a ₾150 offer they never saw. The dashboard then shows the new offer and says it changed.
  - **An unpaid marketplace order is not the tailor's anywhere.** It was hidden from the tailor's list only. The tailor could still move it to processing and finished through the API, and chat about it. `Order::isReleasedToTailor()` and its scope are now the one rule, used by the list, every tailor step (`tailorOrder()`, which `updateStatus` now uses too), the chat and the unread counts.
  - **Orders a tailor took on before card payment existed are settled offline.** Marketplace orders from before 2026-09-25 still read `unpaid`, so the rule above would have hidden them from their tailors. A finished one would also have lost its courier step. Migration `2026_10_29_000001_settle_pre_payment_marketplace_orders_offline` marks them `not_required`, as `2026_09_15_000001` did for custom and remodel orders. It touches only orders already past `pending` (processing, finished, shipped or delivered). An order still `pending` may be waiting for its customer to pay online (the owner's call), so it stays `unpaid` and keeps its Pay button.
  - **Cancelling puts the stock back, once.** A customer could otherwise drain any product's stock by ordering and cancelling. `Order::cancel($by)` now holds what the customer's and the tailor's cancel each did separately, in two drifting copies:
    - It cancels only from the status it read, so two cancels cannot both go through.
    - It turns `unpaid` into `expired` in SQL, so a payment credited in between stays `paid`.
    - It returns a marketplace order's stock.
    - It tells the admins about money or a garment that has to go back.

    A tailor cancelling now returns stock too.
  - `returnable_until` is sent only while the 14 days last, so the Return button no longer outlives them.
- **Chat.**
  - Each participant sees only their own messages and Kere's (`Message::visibleTo`), and unread counts count Kere's only. After a reassignment, the new tailor used to read the previous tailor's messages labelled "Kere".
  - The unread badge reads a new key, `kere_chat_seen_<orderId>`. Counts kept under the old key came from the shared chat, and were usually higher than Kere's new count, which hid new messages. Both dashboards now use `countOthersMessages` instead of their own copy of it.
- **Tailors.**
  - The estimate form asks for a price and days on custom orders too, not only on remodels. The server has required both since 2026-10-28, so no custom-order estimate could be sent. For a new piece the days are counted "from the order". Send stays off until the price is 1–99,999 and the days 1–120, where the price field used to allow 0.
  - `PhotoPicker` updates the parent's list through its state setter. A photo removed while others were uploading used to come back with the next upload.
- **Tidying.** `User::canTakeWork()` and `Order::clearOffer()` replace duplicated checks in `acceptOffer`, `sendOffer` and `declineOffer`. `TailorController::updateProfile` no longer works out a second, different rating from product reviews that nothing read.

**Verified:**
- `php artisan test`: 234 passed (1,098 assertions). New tests:
  - a product's stock comes back on cancel, and only once;
  - a tailor's cancel tells the admins;
  - the dashboard stops offering a return after 14 days;
  - an unanswered refund is asked about again with the same `reverse_id`: a timeout, then an error answer, then a confirmation, then a normal refund under a new key;
  - a tailor cannot change status on, chat about or count an unpaid marketplace order;
  - the migration settles only pre-go-live orders the tailor had taken on, which stay with the tailor and the courier, while a pre-go-live `pending` order keeps its Pay button;
  - a replaced offer is refused for accept and decline;
  - a custom order's estimate is accepted with a price and days;
  - a reassigned tailor sees only Kere's messages;
  - a late payment is recorded once and the admins are told;
  - a failing tailor notification does not stop the payment being announced.

  Changed tests: the existing remodel test for a double first payment now expects it recorded, and the offer tests send `sent_at`. Putting the unimported `Throwable` back makes both of its new tests fail.
- `npm run typecheck` is clean. `npx eslint .` reports 0 errors and the 4 known warnings. `npm run build` is clean. Locales are in parity at 1,662 keys.
- **On PostgreSQL, the production database**, using the local install in `E:\tools\pgsql` and a throwaway `kere_test` database, both since removed:
  - The whole suite passes: 234 tests. Two tests in `TailorCustomerBoundaryTest` failed at first. They created a product with `'id' => 1`, but `id` is not fillable, and PostgreSQL does not restart its counter between tests the way SQLite's numbering does. The test now forces the id. The app was not at fault.
  - The five new migrations were rolled back and run again over production-shaped data, as the next deploy will run them. The results:
    - A paid October order kept `paid`, and its payment was backfilled.
    - Pre-go-live orders that were processing or delivered became `not_required`.
    - A pre-go-live `pending` order and an October `processing` one stayed `unpaid`.
    - The old messages split into the customer's and the tailor's conversations.
    - The existing review became pending.
  - No new order status is added, so the PostgreSQL check constraint that SQLite ignores is not touched.
- Locally, the first version of the migration had marked four `pending` August orders `not_required`. They were put back to `unpaid` and the migration re-run under the final rule, which leaves them as they are.
- In headless Edge against a QA server on port 8001 (mail to the log, SMS and Flitt unconfigured), with a QA customer, tailor and admin, in Georgian and English at 390px and 1280px:
  - The tailor's dialog on a custom order showed the price and days fields with the new label. Send stayed off when empty and at a ₾0 price, then came on. A real send answered 201.
  - The customer's order showed the unread badge although the old key held a higher count.
  - With the offer replaced while open, Accept answered 409. The panel showed the new ₾150 offer with the "changed" message, Accept was usable again, and the order stayed open.
  - No horizontal overflow and no console errors from our code. The only console line is the browser's own network entry for the expected 409.
- All QA accounts, orders, estimates, messages and the notifications they caused, including those to the real local admins, were deleted. The QA server was stopped.

**Not covered / Noticed:**
- The retry relies on Flitt treating a repeated `reverse_id` as the same request, as `FlittService` and CLAUDE.md already state. This was not re-tested against the sandbox in this round. If Flitt answers a repeat with an error, the request stays pending and refunds on that order stop with "Flitt did not answer". There is no admin control to settle it by hand: after checking the Flitt portal, that takes a database edit.
- When an earlier refund turns out to cover everything still refundable, the refund form disappears with the refreshed totals, so its explanation is not seen. The refunded amount on the order is.
- After a reassignment, the new tailor still sees Kere's earlier messages to the previous tailor, without the messages they answered.
- Unpaid marketplace orders that are still `pending`, or that were placed after go-live and that a tailor had already started under the old visibility, are hidden from the tailor until they are paid. The cut-off is 2026-09-25 00:00 UTC, so an order placed that morning before the switch-on stays `unpaid`.
- A payment whose amount does not match is still only logged, like late payments used to be.
- The `PhotoPicker` race was not reproduced in the browser, because it depends on upload timing. The fix is in the update form, which the type of `onChange` now enforces.
- In the screenshots taken after the refused accept, the "Accept and pay" button looks pale, with dark text, though it is enabled. The pointer was still over it after the click, so this may be its hover style. It was not investigated.
- The local database holds older QA accounts that this round did not create (`qa.customer@example.test`, `qa.tailora@example.test` and five more). They were left alone.

## 2026-10-28 — Reviews come back: Kere publishes them anonymously, and tailors have internal scores

**What was done:** The owner asked to bring back tailors' review scores, which the Flitt revision had removed along with every public mention of a tailor. Terms §20 and the privacy policy now say that customer feedback concerns Kere's service and that no public rating or review of a tailor is created. The owner's design fits those texts: reviews are visible but read as reviews of Kere, with no customer and no tailor named, and each tailor's score is internal.
- **Nothing is public until Kere publishes it.**
  - `reviews.status` is new (pending, published or hidden), with migration `2026_10_28_000003_add_status_to_reviews`. Every existing review became pending.
  - A new review notifies the admins (`review_received`, in Georgian).
  - The new "Reviews" tab in the admin panel (`ReviewsTab`, with a badge for waiting reviews) lists each review with its order, what was made, the customer and the tailor. Publish and hide can each be undone.
  - New endpoints: `GET /api/admin/reviews` and `PATCH /api/admin/reviews/{id}`.
  - Free text can name a tailor or carry a phone number, so this step is what keeps the published reviews within §20.
- **Public reviews name no one.**
  - The home page section shows published reviews only. Where the customer's name used to be, it says what was made: the product's name, "Remodel" or "Custom design".
  - The product page lists published reviews by rating and text. Its average and count still cover every review, since they are anonymous.
  - `/api/reviews/landing` and `/api/products/{id}/reviews` no longer send a name.
- **What the old version leaked, and what it made up.**
  - The home page published the latest 5-star reviews automatically with the customer's **full name**.
  - With none, it showed three invented testimonials, with names, cities and stock photos, as if they were real customers. They and their locale keys (`guarantee.review1–3`) are gone, and the section is not rendered until something is published.
  - `GET /api/products/{id}/reviews` gave anyone the full name of every reviewer, and the product page printed it beside each review. CLAUDE.md said review text appeared nowhere, which was no longer true.
- **The review form tells the customer.** One line says Kere may show the review on kereforyou.com without their name, and asks them to leave out names and contact details. Its five hard-coded English messages are now translated in both languages. It no longer shows the server's English message: the API sends `review_not_delivered` and `review_exists`, which `serverMessage.ts` maps.
- **Each tailor's score is internal.** `Review::scoresForTailors()` is the one query behind every score: average and count over all of a tailor's reviewed orders, hidden ones included. Admins see it beside every estimate in Kere's offer form and in the users list. The tailor sees it on their dashboard; until now that counted only reviews of their marketplace products, so remodels never counted. Customers never see it.

**Verified:**
- `php artisan test`: 225 passed (1,026 assertions). The new `ReviewModerationTest` has 6 tests, covering:
  - a new review is pending and the admins are told;
  - a published review names neither the customer nor the tailor (checked against their names, the email and the word "tailor");
  - product reviews are published-only and anonymous, while the average counts all;
  - only admins moderate;
  - the refusal codes;
  - a tailor's score counts a marketplace and a hidden remodel review, and reaches the tailor, the users list and the estimate.
- `npm run typecheck` is clean. ESLint on the changed files reports nothing. `npm run build` is clean. Locales are in parity at 1,658 keys.
- In a real browser (headless Edge), with a QA customer, tailor and admin:
  - The customer (Georgian, 390px) wrote a review. The form showed the notice and the Georgian placeholder, and an empty rating gave the Georgian message. After sending, the order read "reviewed".
  - The home page had no review section while nothing was published.
  - The admin (English, 1440px and 390px) saw the "Reviews 2" badge, published the dress review and hid the remodel review that named the tailor and a phone number. The badge went 2 → 1 → none.
  - The estimate read "Eka QA · 4.5★ (2)", as did the users list. The tailor's dashboard read 4.5★ from 2 reviews.
  - The home page (Georgian 1440px, English 390px) showed the published review over "QA Linen Dress", with no customer name, tailor name, phone number or hidden review. The product page listed "5/5" and the text.
  - No console errors and no horizontal overflow anywhere.
- All QA accounts, orders, the product, the reviews and the notifications they caused, including those sent to the real local admins, were deleted.

**Not covered / Noticed:**
- On deploy, reviews already on production become pending and leave the home page until an admin publishes them.
- Terms §20 says feedback is used for quality control but does not mention publishing it. The form now tells customers, and the owner may want the lawyer to add a sentence at the next revision.
- `GET /api/platform/stats` still publishes an overall average rating across all reviews; it is anonymous and about Kere.
- Four of the admin panel's English tab labels are lower case in `en.json` ("orders", "unassigned", "pending tailors", "users"), beside "Returns & problems" and "Reviews". They were left as they are.

## 2026-10-28 — The sleeveless tank leaves the women's design studio

**What was done:** `sleeveless-tank` is photographed on a man but was seeded `unisex`. The studio shows each section its own garments plus unisex ones, so the women's Tops heading listed it beside the women's T-shirt. It is menswear now, at the owner's request.
- New migration `2026_10_28_000002_make_sleeveless_tank_menswear` sets its gender to `men`. A migration is needed because `start.sh` does not run `SleevelessTankSeeder`, so a seeder change alone would never reach production. Migrations run on every deploy. The step is a no-op where the row does not exist, and it reverses cleanly.
- `SleevelessTankSeeder` now says `men` too, so a fresh database agrees.
- New test in `StudioCatalogueTest`: the tank is in the men's list and not in the women's. It fails with the seeder's old value.

**Verified:**
- `php artisan migrate` ran the new migration locally, and the tank now reads `men`.
- In a real browser (headless Edge; Georgian at 1440px, English at 390px), women's Tops offers only the T-shirt. Men's Shirt / Top offers the elbow-sleeve shirt, the short-sleeve tee and the sleeveless tank.
- No console errors and no horizontal overflow.
- `php artisan test`: 219 passed (979 assertions).

**Not covered / Noticed:** women's Tops now holds a single garment, the T-shirt. Saved designs and orders for the tank are unaffected, because they reference it by ID.

## 2026-10-28 — The colour step offers only colours the design was photographed in

**What was done:** The design studio's colour step listed all 24 palette colours whichever sleeve was chosen. A colour that sleeve was never photographed in (Emerald on anything but Cap, Navy on Bell, Red on Rolled Cuff) turned the stage into a "preview coming soon" placeholder. The owner's rule now is that a colour we have no photograph of is not offered. This reverses the colour half of the 2026-09-01 decision that photography is a preview and not a gate. Cuts are unaffected.
- `garmentColors()` returns the colours every option painting the canvas was photographed in, rather than the union of every option's colours. On the T-shirt that means the chosen sleeve's own set: Cap and Raglan 23, Rolled Cuff 22, Dropped Shoulder 20, Bell 14. Each colour keeps its palette position.
- **Changing sleeve keeps the colour coherent.** `useCustomizer` now derives `colorName`: the customer's pick while the shown sleeve has it, otherwise the colour that sleeve's photograph resolves to, which is the latest pick it carries or its cover. For example, a customer picks Navy and then Emerald on Cap, then moves to Rolled Cuff: the garment is Navy. Going back to Cap restores Emerald. The colour stage, the review and the saved design's `color_name` and `Colour` spec line all use the derived colour, so they agree. Sessions and saved designs that hold a colour the sleeve lacks fall back the same way, with no special case.
- `colors` and `shownOptions` moved from `DesignerWizard` into the hook that decides the colour. The wizard's own copies, and the comments that described the old rule, were removed or rewritten, including the seeder's palette docblock.

**Verified** in a real browser (headless Edge; Georgian and English; 1440px and 390px; 74 checks, 0 failures):
- Each sleeve offers exactly its own colours: Cap has Emerald and not Green; Rolled Cuff has neither Red nor Emerald; Bell has neither Navy nor Emerald.
- Navy then Emerald on Cap, then Rolled Cuff, paints `rolled-navy-front` with Navy selected and no placeholder. The review says Rolled Cuff in Navy, and returning to Cap shows `cap-emerald-front` again.
- Red on Cap, then Rolled Cuff, opens on Rolled Cuff's Burgundy cover, and a reload holding that stored Red pick still shows a photograph.
- `mens-elbow-shirt` and `sleeveless-tank` still offer all 9 of their colours.
- No horizontal overflow, broken images, console errors or failed requests.

`npm run typecheck` is clean. ESLint on the three changed files reports nothing. `npm run build` is clean. No locale keys changed.

**Not covered / Noticed:** the placeholder still exists for garments or cuts with no photograph. No garment in the live catalogue reaches it today, because availability is already filtered to the photography. Designs saved before `color_name` was stored can still show a colour mismatch, as they did before this change.

## 2026-10-28 — Raglan and Rolled Cuff join the T-shirt

**What was done:** A 230-file drop (`drive-download-20261028T185146Z-1-001.zip`) brought two more sleeve constructions of the cropped crew T-shirt. Raglan comes in 23 colourways and Rolled Cuff in 22, each with four stored angles. The tee now offers ten sleeves, and the derived set grows from 688 photographs to 868.
- **The drop arrived without its outer folders.** It held only `05. Raglan/` and `06. Rolled/`, each split into colour folders. Every file name states the rest (`T-shirt_Fit_Above_Crew_Cap_…`), and the numbering continues the Fitted drop's Cap Sleeve shapes (01 Classic Straight, 02 Puff, 03 Balloon, 04 Bell). So the extracted copy was nested under `01. Fitted/01. Above the waist/01. Crew Neck/02. Cap Sleeve/` and imported by the unchanged walk. The importer learned the two shape names (`raglan`, `rolled`, both on a plain closed back). The extracted drop is in the gitignored `garment-masters/`.
- **Rolled Cuff has no Red.** Its Red front and left are byte-identical to Raglan's Red front and left (md5). The front shows raglan seams, while the back and right show a rolled cuff. A colourway cannot exist without its own front, so the folder is set aside in `garment-masters/withheld/rolled-red-2026-10-28/` and not imported. Since the colour-step change recorded in the entry above, Rolled Cuff is simply not offered in Red.
- **One frame had no name.** Rolled Charcoal's right view came as `6dc7163f-….png`, with no view prefix, so the importer would have refused it. It shows a rolled cuff with the chest facing right, like every other right view and unlike its own left. It was the only empty slot in that folder, so it was renamed `05.…_Right.png` in the extracted copy. The zip is unchanged.
- Every frame was checked by eye on contact sheets: 23 per view, per sleeve. The Rolled file names all say `Reglan`. That is copy-paste naming; the importer reads the sleeve from the folder.
- **Seeder:** `raglan` (Raglan) and `rolled` (Rolled Cuff) are new Sleeves options, placed after Cap. They cost +₾0 on the T-shirt, like every photographed sleeve, so the total stays ₾45. The line-wide modifier of ₾5 each applies only to the 16 Tops that are not yet photographed. `TSHIRT_SLEEVES` gains both colour sets. Hexes come from `prepare-tshirt-photos.mjs --hexes`, and `TSHIRT_PALETTE` is unchanged. The docblocks that counted six or eight sleeves now say ten, and they record which sleeve lacks which colour.
- **Same body as Cap.** Measured across the hem, below the sleeves, at the common garment height: Raglan's median is 280px and Rolled Cuff's 274px, against Cap's 286 and Puff's 254. Switching from Cap changes the sleeve, not the body.

**Verified:** All 688 existing photographs re-derived byte-identically (git shows no modified file), with no clipping. All 868 seeded photo references resolve on disk, at four angles per colourway. `/api/customizer/products/womens-t-shirt` serves Sleeveless, Cap, Raglan (23), Rolled Cuff (22), Wide, Dropped Shoulder, Oversized, Puff, Bell and Balloon, and nothing unphotographed. In a real browser (headless Edge, Georgian and English, 1440px and 390px; 62 checks): Raglan and Rolled Cuff each paint only their own Burgundy front, and all four angles on desktop. Rolled Cuff in Red shows the placeholder, and Navy brings the photograph back. The renamed Charcoal right view shows. The review lists Rolled Cuff and Charcoal at ₾45.00. No horizontal overflow, broken images, console errors or failed requests. `php artisan test`: 218 passed. `npm run build` is clean. No frontend code changed.

**Not covered / Noticed:**
- Production needs the 180 new files in `public/assets/garments/WomanTshirtStudio/` committed. `start.sh` re-seeds `WomensTopsSeeder` on deploy, so nothing else is needed.
- **The swatch sampler is biased on ruched fronts.** It takes the modal colour of a window across the chest. Several Raglan fronts are gathered there, and when the vote splits across a bucket boundary the shadowed half can win. Raglan Red samples `#9f0b14`, while the same window's median is `#ad0e18` and the flat back gives `#b6141e`. Raglan Camel is about 15 levels dark too. Balloon already ships swatches off by the same 12–16 levels, in both directions, so the new hexes were kept as sampled for consistency. Switching the sampler to a median would fix all of them, but it re-samples every swatch, so that is left for the owner to decide.
- Ask the studio for a correct Rolled Red front and left. Its back, three-quarter and right are already in the withheld folder.
- The previous drop's extracted copy (Bell and Balloon) still sits in the gitignored `public/assets/garments/01. Fitted-…/` rather than `garment-masters/`. It was left where it is.

## 2026-10-28 — Kere is the only seller: Flitt's revised terms and privacy policy, and the site to match

**What was done:** Flitt asked for revised legal texts before taking the merchant live, and the owner supplied them: Terms and Conditions v1.1 ("for customers") and Privacy Policy v1.2 of 26 October 2026, kept in `.claude/Flit terms and conditions and privacy policy/`. Both say one new thing. The customer's contract is with Kere alone. Tailors are Kere's contractors: they are not published and the customer cannot choose one. A tailor's price is an internal estimate, and Kere makes the customer its own offer. The customer talks to Kere, never to the tailor. Tailors get no public ratings. The site sets no analytics cookies. The owner decided four questions: remove Clarity; keep the profile-measurements row; an admin sends Kere's offer; pause custom orders.
- **The legal texts** are published word for word in Georgian, with the English translation updated to match. Terms §2, §3, §7, §8, §14, §15, §18, §19 and §20 changed; the version is 1.1 and the subtitle "for customers" is new (`LegalDocument.subtitle`). The privacy policy changed in the overview, §4.1, §4.2, §6, §8.1, §8.4, §9, §10 and §13, dated 26 October. One deviation, at the owner's request: §13 keeps the row for measurements saved on the profile, and the row before it still says "given for an order" so the two do not contradict.
- **Microsoft Clarity is gone**: the script, the consent banner, the footer's "Cookie settings" link and their CSS. `App.tsx` expires the `_clck`/`_clsk` cookies and the stored answer left with returning visitors.
- **No tailor is published.**
  - The public `GET /api/tailors` and `/tailors/{id}`, the `/our-tailors` and `/tailor/:id` pages, the partner page's tailor list, and the footer link are removed.
  - Products no longer carry their tailor (`PUBLIC_TAILOR_COLUMNS` is gone), and search no longer matches tailor names.
  - The marketplace cards, home carousel, wishlist, cart, product page and customer dashboard name no tailor.
  - The cart labels its groups "Delivery 1/2" rather than "Made by …".
- **Kere's offer** (terms §8).
  - A tailor's offer is now an estimate: price and days are both required, and it goes to the admins (`estimate_received`), not the customer.
  - On the admin's "unassigned" tab, an admin picks an estimate, sets the customer's price and days with an optional note, and sends Kere's offer (`POST /api/admin/orders/{id}/offer`). The customer gets an in-app notice and the new Georgian `OfferSent` email, which replaces `TailorRequestReceived` and names no tailor.
  - The customer sees one offer (price, delivery, total, time, and for a remodel the first payment) and accepts or declines it (`accept-offer`, `decline-offer`). Accepting assigns the tailor behind the estimate at Kere's price and goes straight to the first payment.
  - Declining clears the offer and tells the admins. If that tailor became unavailable meanwhile, accepting is refused and Kere is asked for a new offer.
  - New columns: `orders.offer_request_id`, `offer_price`, `offer_days`, `offer_note`, `offer_sent_at`. A pending remodel can no longer be assigned straight to a tailor (`use_offer`), because that would skip the price and the payment.
  - `choose-tailor` and `GET /customer/orders/{id}/requests` are gone.
- **Two conversations per order** (terms §18, privacy §9): customer ↔ Kere and tailor ↔ Kere (`messages.channel`).
  - Each side sees only its own, with Kere's messages labelled "Kere". Admins read and answer both from the orders tab (`AdminOrderChat`, `POST /api/admin/orders/{id}/messages`).
  - A message from either side notifies the admins, not the other party.
  - Existing messages went to the conversation of whoever wrote them.
- **Custom orders are paused** (terms §5 lists remodels and ready-made only).
  - The switch is `config('app.custom_orders_open')` (`CUSTOM_ORDERS_OPEN`, default off). The server refuses with `custom_orders_paused`, and the page shell states the switch in `<meta name="kere-custom-orders">`, which `lib/customOrders.ts` reads.
  - The studio's last step says ordering opens soon (designing and saving still work), and the upload page says so with a link to remodels.
  - The tailor-select step is deleted. When custom orders reopen they go to the open pool and Kere's offer, never to a tailor the customer picked.
- **Marketplace orders** take their tailor from the product; the request's `tailor_id` is ignored.
- **Site copy** that spoke of choosing tailors, tailors' offers, "independent tailors" or contacting the tailor now speaks of Kere, in both languages: about 50 strings. This covers the about, help, FAQ, how-it-works, remodel and partner pages, the cart, and the payment page. The tailor's open-order form now says "send estimate to Kere". The default SEO title, description and structured data no longer say "marketplace connecting customers with tailors". The notice of a later date comes from Kere, not the tailor.
- **Fixed on the way:**
  - The product page crashed for any product whose `required_measurements` is `null`, as products from before 2026-09-28 and seeded ones are (`fieldsFor` defaulted only `undefined`).
  - Assigning a tailor in the admin panel left the button stuck on "Saving…" on any error; it now shows the translated error.
  - A failed chat message vanished silently; it now says so.
  - The order review, cart and product page no longer show the server's raw English error message.

**Verified:**
- `php artisan test` passes 218 tests (975 assertions). `KereOfferTest` is new (14 tests): estimates reach admins, not the customer; the offer names no tailor; accept, decline and a lapsed tailor; only admins send offers; no direct remodel assignment; the custom-order pause and the meta tag; no customer-chosen tailor on custom or marketplace orders; the two conversations. `CatalogueTailorPrivacyTest`, `GeorgianEmailsTest`, `RemodelPaymentFlowTest`, `MeasurementsTest`, `TailorRemodelingTest` and `TailorCustomerBoundaryTest` were updated to the new rules.
- `npm run typecheck` is clean. `npx eslint resources/js` reports 0 errors and 4 warnings (the 3 in the deleted tailor-select page are gone). `npm run build` passes. Locales are in parity at 1,634 keys, and every key the code uses exists.
- The published Georgian texts were diffed paragraph by paragraph against Flitt's Word documents: identical, except the one intended row.
- In headless Chrome against a separate server on port 8010 (mail to the log, SMS off, Flitt's public sandbox merchant), in Georgian and English at 390px and 1280px, 161 checks passed:
  - the terms and privacy pages show the new versions; there is no banner, and old Clarity cookies are expired;
  - the footer, marketplace, product, partner pages and every customer view show no tailor; `/our-tailors` is not found;
  - the studio and upload pages say ordering opens soon;
  - customer, admin and tailor ran the whole remodel flow: estimate, Kere's offer at a different price, decline, new offer, accept to Flitt's sandbox checkout (not paid), and both conversations, each seen only by its side;
  - the offer email went to the log;
  - no console errors from Kere's code and no horizontal overflow on any page. Screenshots were checked by eye.
- All QA accounts, the order, the product and the notifications they caused were removed.

**Not covered / Noticed:**
- Production runs the migration on deploy. Open requests keep their pending estimates, but their customers will see "Kere is reviewing" until an admin sends an offer. Chat history on live orders is split by who wrote each message.
- A bag with products from two tailors still becomes two orders, two delivery fees and two payments. It is now labelled by delivery, but the customer is not told why.
- Tailors still see the order total, which is Kere's price, on their dashboard and in the new-order email. If Kere prices above an estimate, the tailor sees the difference.
- The ready-made section is still called "Marketplace" (navigation, page title), which a reviewer may read as many sellers. Renaming it is a brand and design choice for the owner and Mariami. The home page's "Upload your design" button now leads to the "opens soon" page.
- The English translations of the changed paragraphs are mine, not the owner's lawyer's.
- The CSS for the removed partner list and its secondary button sits inside shared selector lists and was left in place.
- From the Flitt read-through, not fixed: two `catch (Throwable $e)` without the leading backslash (`FlittService::reverse`, `PaymentController::announcePaidOrder`) catch nothing, and a refund that times out can be refunded again under a new `reverse_id`.
- Old QA accounts from 2026-07-19 (`qa.*@example.test`) are still in the local database.

## 2026-10-14 — "Available orders" for tailors, and შეთავაზება instead of შემოთავაზება

**What was done:**
- The tailor dashboard's open-requests section is now titled "ხელმისაწვდომი შეკვეთები", with the owner's text: "აქ ნახავ შეკვეთებს, რომელთა აღებაც შეგიძლია. აირჩიე სასურველი შეკვეთა, გაეცანი დეტალებს და გაუგზავნე მომხმარებელს შენი შეთავაზება." The English counterpart now matches ("Available orders").
- "შემოთავაზება" became "შეთავაზება" everywhere, in every form: 16 strings in `ka.json` and the SMS a tailor gets when their offer is accepted. The forms were შეთავაზებები, შეთავაზების, შეთავაზებებისთვის and შეთავაზებული. No file in the project contains "შემოთავაზ" any more.
- Recorded in CLAUDE.md §2.2 as a wording rule.

**Verified:**
- Locales in parity at 1,678 keys; `php artisan test` passes 204.
- Headless Chrome on `/tailor-dashboard` as a throwaway tailor with two open requests, one already offered on, in Georgian at 390px and English at 1280px: the new heading and text show, "შეთავაზება" appears on the cards, the old word appears nowhere, and there is no overflow and no console errors. The QA accounts and orders were deleted.

**Not changed:** the verb forms შემოგთავაზებენ / შემოგთავაზათ ("they will offer you" / "offered you") are a different word. They appear in the remodel page's hints, the offer email's subject and heading, and the SMS about a remodel offer.

## 2026-10-14 — Every email to customers and tailors is in Georgian

**What was done:** The owner asked that every email to customers and tailors be in Georgian.
- **Eight emails rewritten in Georgian**, subjects included: the registration code, order confirmation, new order (to the tailor), order status, a tailor's offer (to the customer), tailor approved, tailor rejected, and the guardian's consent request. They share one new layout, `emails/layout.blade.php` (`lang="ka"`), instead of eight copies of the same styles. Status words match the dashboards (პროცესშია, გაიგზავნა, დამთავრდა, ჩამოვიდა, გაუქმებულია). The footer says replies are not read (mail comes from `noreply@`) and gives kereforyou@gmail.com. Before, three emails told people to "reply to this email".
- **The wording now follows the order type.**
  - The order confirmation said "a tailor has been assigned" even to remodel and open custom requests that were waiting for offers. It now says what actually happens for each kind of order; for a remodel, that includes the two-half payment.
  - The tailor's new-order email for a remodel tells them the courier will bring the garment and to photograph it on arrival.
  - A finished paid remodel's status email asks for the second half by amount.
  - The offer email now shows the offered price and the days.
- **Two bugs fixed:**
  - The rejection email never showed the reason the admin typed: the template read `$tailor->reason`, which does not exist.
  - The code email said "expires in 10 minutes" while codes last 30. Both now read `Verification::LIFETIME_MINUTES`.
- The order confirmation no longer prints each item's colour as a hex code (`#1E293B`), which means nothing to a reader.
- `SupportRequest` goes to Kere's own support inbox, not to customers, and is left in English.

**Verified:**
- `php artisan test` passes 204 tests. `GeorgianEmailsTest` (5) renders all 16 variants: each has a Georgian subject, `lang="ka"`, Georgian body text and none of the old English phrases. It also checks the rejection reason, the 30 minutes, the offer's price and days, and the second-half amount.
- I rendered ten of the emails with sample data (inside a rolled-back transaction) and checked them in Chrome at 390px and 800px. No horizontal overflow; screenshots checked by eye. That check caught a serif fallback for Latin text in the first font order, now fixed.
- No email was sent.

**Not covered:** How the emails look in real mail clients (Gmail, Outlook) was not tested; the layout keeps the `<style>` block and flexbox the old templates used, which older Outlook ignores. In-app notifications are not emails and are unchanged; older ones are stored in English.

## 2026-10-13 — The site now does what the new terms and privacy policy say

**What was done:** The owner asked for five things after the new legal texts were published. They decided the open questions as follows: refunds go through a button that calls Flitt, Kere books the courier by hand, the delivery fee is paid with the first half, and measurements saved on a profile stay until the customer deletes them. They also decided that the terms keep saying tailors act on Kere's behalf, and that custom orders stay outside the terms for now.
- **The privacy policy describes Microsoft Clarity** (version 1.2, updated 13 October). This is an owner-requested change to their text, made in both languages. §10 now says Clarity runs only with consent and what it records. §6 and §8.4 name it, and §13 gives its retention (Microsoft's own: recordings 30 days, heatmaps and click data 13 months) and the profile-measurements rule. Visitors can withdraw consent through a new **Cookie settings** link in the footer, which reopens the banner. Declining tells Clarity consent is denied, expires its `_clck`/`_clsk` cookies and reloads the page without the script.
- **The 90 days are kept.** A new command, `php artisan privacy:purge` (with `--dry-run`), runs nightly from the scheduler, and `start.sh` now starts `schedule:work`. It deletes the measurements copied onto an order 90 days after the order was delivered or cancelled, unless a return or problem report on it is still open, and records `measurements_purged_at`; the dashboards then say the measurements were deleted. It also deletes pending sign-ups older than 90 days, and customer accounts that verified their code but never accepted the terms and have no orders.
- **Remodels are paid online and follow the terms' steps** (§7, §8, §12, §13, §17).
  - A tailor's offer now names a final price and how many days the work takes.
  - Accepting an offer makes the first half plus delivery due and sends the customer straight to Flitt.
  - That payment tells the tailor and asks admins to book the courier.
  - The admin records the pickup. The tailor confirms arrival with photos and any damage already there, which starts the agreed completion date. The tailor can only start work after that, and finishes with photos of the result.
  - The customer pays the second half; the admin records handing it to the courier, then delivery.
  - A tailor can ask for a later date; it applies only if the customer accepts.
  - Remodels accepted before today stay settled offline.
- **Payments are recorded one by one** (`order_payments`). Each Flitt reference names its stage (`_d-`, `_b-`), so a late payment is credited to the half it was for. A second payment under a different reference on an order already past that stage is never credited; it is logged for a manual refund. Before, it was silently ignored. Existing paid marketplace orders were backfilled.
- **After the order** (§9, §14–§16):
  - Customers can cancel until work begins.
  - A ready-made item (no measurements or note) can be returned within 14 days of delivery.
  - Any delivered order can get a problem report with photos.
  - Admins answer returns and reports in a new "Returns & problems" tab.
  - Admins refund from the order with a **Refund** button. `RefundService` reverses the amount across the order's payments, latest first, each by its own reference and idempotency key, under a lock; every attempt is kept in `order_refunds`. When a paid order is cancelled, admins are told money is owed.
- **A tailor sees a marketplace order only once it is paid** (§6). This fixes the known issue where unpaid orders sat in the tailor's list.
- **Site copy that contradicted the terms now follows them.** This covers:
  - the refund policy page, rewritten from §9–§16, now with a page title and a support link that goes to `/contact` instead of the home page;
  - the FAQ and help-centre answers about returns and fit (no "free adjustment", 24 hours, 14 days);
  - the features card;
  - the tailor FAQ on getting paid (only through Kere);
  - the product page note ("pay by card when you place the order");
  - the product page and cart messages that said an unpaid order was "sent to the tailor";
  - the remodel page hints (photos from all sides; how payment works).

  The cart's success screen now lists each order with a Pay button. The chat shows the §18 note about not sharing contact or card details.
- **The address** shown on `/contact`, in the footer and in the merchant box is now the one in the terms. The footer and the merchant box used two copies of it; there is now one key, `company.address`.
- New shared pieces: `PhotoPicker` (and `lib/photoUpload.ts`, now also used by the remodel form), `formatTimestampDay`, and `KereNotification::aboutOrder`/`toAdmins`. The admin tabs wrap on phones.

**Verified:**
- `php artisan test` passes 199 tests, 26 of them new: `RemodelPaymentFlowTest` 9, `OrderAftercareTest` 12, `PrivacyPurgeTest` 5. Two existing tests changed to the new rules (an unpaid order is hidden from the tailor; remodel offers need days).
- `npm run typecheck` is clean, `npx eslint` reports nothing on every changed and new file, the locales are in parity at 1,678 keys, and `npm run build` passes.
- `php artisan privacy:purge --dry-run` runs, and `schedule:list` shows it at 03:30.

In headless Chrome, with throwaway QA accounts, against **Flitt's sandbox** (merchant 1549901), in Georgian at 390px and English at 1280px:
- a tailor offered ₾100 over 5 days through the dashboard (Send stays disabled until both are filled)
- the customer saw the work days and the payment note, accepted, and was sent to Flitt's page, which read "Kere order RMD-… (first 50%)", 65 GEL
- paying with the sandbox test card returned to `/checkout/complete`: "First payment received". The tailor and admins were notified, and one ₾65 payment was recorded.
- the admin's "Courier collected" step; the tailor's Start stayed disabled until arrival was confirmed with a photo and a note, which set the date to five days later
- Finish refused to submit without a photo
- the second ₾50 was paid the same way: "Final payment received"
- "Handed to courier" and "Delivered"
- a **real sandbox refund** of ₾10 from the admin row, after which the admin and customer both showed it
- a problem report with a photo, answered by the admin, with the answer reaching the customer
- a tailor's proposed date, accepted by the customer
- cancelling an unpaid order
- a 14-day return on a ready-made item
- the cart's Pay button
- Cookie settings: Clarity's script (blocked from leaving the PC) loaded with consent; after Decline the consent was "denied" and the reloaded page had no script
- the privacy, refund, contact and terms pages show the new text and address

No horizontal overflow and no console errors from Kere's own code on any of these. Screenshots were checked by eye. All QA accounts, orders, notifications, photos and the stock the cart order took were removed afterwards.

**Not covered / Noticed:**
- On the owner's PC, the dev server's connection to Flitt sometimes stalls on IPv6 ("SSL connection timeout"), while IPv4 answers in about 2 s. Paying worked on later tries; this is the local network, not the code, and production was not affected.
- The courier is booked by hand; nothing books it automatically.
- The terms say Kere uploads the arrival and finished photos; on the site the tailor does, on Kere's behalf.
- The Georgian wording added to the privacy policy (§6, §8.4, §10, §13) is mine, not the owner's lawyer's, and should be reviewed. The same applies to the English translations.
- Custom orders still settle offline; the terms do not cover them yet (owner's decision).
- Site copy still calls tailors "independent" (About, partners, features card); the owner plans to change it.
- The emails at the new steps are the existing English templates (`NewOrderAlert` at the first payment, `OrderStatusUpdated` "shipped"). The new in-app notifications are in Georgian.
- Dates in the dashboards' order headers still use `toLocaleDateString` and appear in English (known issue).
- The admin order table shows "—" in the items column for remodels.

## 2026-10-13 — New Terms and Conditions and Privacy Policy

**What was done:** The owner supplied new legal texts, in Georgian, as two HTML files: the Terms and Conditions (version 1.0, effective 20 September 2026) and the Privacy Policy (version 1.1, effective 20 September 2026, updated 12 October 2026). They replace the old texts on `/terms` and `/privacy`.
- **The Georgian is the supplied text, unchanged.** It was lifted from the HTML by a script rather than retyped, and a second script checked that every word of each source document appears, in order, in the data. The English is a translation written for this change. Both documents say the Georgian prevails, and the English pages say so under the title.
- **Both documents are data**: `data/termsOfService.ts` (new) and `data/privacyPolicy.ts` (rewritten), typed by `types/legal.ts`. One shared page, `components/LegalDocumentPage.tsx`, draws them with the title, version and dates, a contents list and the sections. It handles paragraphs, subheadings, bulleted and numbered lists, and tables. The contents list is pinned beside the text on wide screens and folds into a "Contents" disclosure on phones. Every section has an anchor, so a link such as `/terms#section-15` opens on that section, below the fixed header. E-mail and web addresses in the text become links.
- `/terms` keeps the merchant details box (name, ID code, address, phone, e-mail), now after the appendix, because the card scheme needs the seller reachable and the new terms do not give the phone number.
- Both pages now set a `<Helmet>` title and description.
- The old texts are gone: the `terms` (41 keys) and `privacy` (40 keys) locale namespaces are removed. The old terms page asked for nine keys that did not exist and showed them raw. The `privacy` keys were already unused. One key was added, `legal.contents`. In English, "Terms of Service" became "Terms and Conditions" in the footer and on the sign-in page, matching the document. The Georgian labels already matched.

**Verified:** `npm run typecheck` is clean, `npx eslint` reports nothing on the six changed source files, the locales are in parity at 1,553 keys, and `npm run build` passes. Headless Chrome on `/terms` and `/privacy`, in Georgian and English, at 390 and 1280px (8 runs):
- the right document in the right language, 30 sections on the terms and 21 on the privacy policy, and the page title set
- no horizontal overflow, no console errors and no raw translation keys
- a contents link lands its section 80px from the top, below the 50px header. On wide screens the contents list stays pinned while scrolling.
- a fresh load of a `#section-…` link opens on that section
- the privacy policy's three-column table scrolls inside its own box on a phone

Screenshots were checked by eye. No backend code changed, so `php artisan test` was not run.

**Noticed, not changed.** These are places where the new texts describe something the site does not do. They are recorded in CLAUDE.md §15.
- Privacy §10 says Kere uses no analytics cookies "at this stage". The site runs Microsoft Clarity after consent, and the consent banner links to this policy.
- Privacy §13 promises retention periods that nothing enforces. Measurements and body photos are to be kept 90 days after an order and unfinished registrations at most 90 days, but there is no scheduler and nothing deletes them.
- The terms describe paid remodels (50% up front and 50% on completion), a courier chosen by Kere, intake and finished photos uploaded by Kere, and a 14-day return right on ready-made clothing. Remodels are settled offline, there is no courier, and none of the photo or return steps exist. The terms mention only remodels and ready-made clothing, not the design studio's custom orders, and describe tailors as working on Kere's behalf rather than as independent sellers.
- `/refund-policy` contradicts the new terms in places. For example, it says every garment is made to order and that problems must be reported within 7 days.
- The terms give the legal address as "სამგორის რაიონი, ნაკადულის II ჩიხი, N 92". `company.address`, used by the merchant box and `/contact`, says "ნაკადულის ქუჩა, მეორე ჩიხი 92".

## 2026-10-11 — Fixes from the code review of the day's changes

**What was done:** A code review of the 2026-10-11 changes reported 15 findings. Each was checked against the code, all 15 held, and all are fixed.
- **Uploads are named by what they are.** `storePublic` and the ID-document upload took the stored extension from the browser's file name, while validation read the content. A PNG named `page.html` was saved, and served, as `.html`. Files are now named by `$file->extension()`, the extension of the detected type. An SVG, which can carry script, is stored on R2 with `Content-Disposition: attachment`; inside an `<img>` it still shows.
- **Upload limits are lower:** `api-uploads` went from 30 to 20 a minute, plus a new `api-uploads-daily` cap of 100 a day per account. Nothing removes an upload that never reaches an order, so the cap is what bounds it.
- **Sign-in never shows the server's English.** `POST /login` now sends `code` `account_suspended` or `wrong_role` with its 403s. `Login.tsx` maps those, a 429, and anything else to new translated `signIn.*` messages (`errorSuspended`, `errorWrongRoleCustomer`, `errorWrongRoleTailor`, `errorThrottled`).
- **One rule for invalid fields.** The global focus rule now skips `[aria-invalid="true"]`. A single site-wide rule paints any flagged input, textarea or select red, with a red underline when focused. This replaces the page-scoped rules added earlier the same day, and also fixes the measurement fields and the remodel "needed by" date, which turned beige while focused. `.kere-login-page input:focus` was removed: the global rule always beat it, so it never applied.
- **The code boxes go red only for a wrong code.** `OtpStep` tracks a refused code separately, so a failed resend, a lost connection or an expired session no longer mark the six boxes invalid.
- **Too young for the server.** A server `below_minimum_age` answer now appears under the date of birth instead of bouncing back to the age screen with nothing said. The server counts age in Tbilisi and the form in local time, so this can happen.
- **Design studio:**
  - `useSectionGarments` tags each result with the section and attempt it belongs to. The render right after a switch therefore shows loading instead of the other section's catalogue.
  - A failed load can be retried: picking a heading asks again.
  - `/api/customizer/products` drops the attribute tree it loads to judge what is showable. The women's list went from 88,135 bytes to 520, so headings appear almost at once.
- **Remodel photos:**
  - `shrinkPhoto` falls back to decoding through an `<img>` when the browser refuses `imageOrientation: 'from-image'`. Before, such browsers sent photos full size.
  - Refused file types no longer use up free places.
  - Every problem in a batch stays listed.
  - A 401 sends the customer to sign in, returning to `/remodel`, and a 429 stops the batch with the new `remodel.errorUploadThrottled`.
  - The page's error messages are red (`text-destructive`) instead of wine, matching the red invalid field.
- **Smaller fixes:**
  - The tailor wizard's general banner and consent message have `role="alert"`.
  - Two references to known issues by number in the ten-photos entry now name the issue, since that same change renumbered the list.

**Verified:** `php artisan test` passes 173 tests, 4 of them new. Each new test fails against the previous code, and the webp test now uses a real WebP file:
- a PNG named `page.html` is stored as `.png`
- a suspended login and a wrong-role login carry their codes
- the studio list carries no attribute tree, while `show` still does

`npm run typecheck` is clean, `npx eslint` reports nothing on the 15 changed frontend files, the locales are in parity at 1,633 keys, and `npm run build` passes. In headless Chrome at 390px in Georgian, every finding was checked, 21 checks in all:
- wrong-role, suspended and rate-limited sign-ins show the new Georgian messages
- an invalid login field stays red while focused and goes back to normal on typing
- a wrong code marks the boxes, and a failed resend does not
- a forced `below_minimum_age` shows its reason, red, under the date
- the women's list is 520 bytes
- no DOM state after switching to men lists Trousers as coming soon
- after a forced 500, picking Tops loads its two garments
- with `imageOrientation` refused, a 4000×3000 photo still arrives at 2000px
- with nine photos in, a HEIC plus a JPEG ends at ten photos and a red type message
- a forced 429 stops after one request
- a past "needed by" date is red at rest and focused
- a forced 401 lands on sign-in with `/remodel` saved
- an out-of-range measurement stays red while focused

The earlier 114-check sign-in and registration suite was re-run against the site-wide rule and passes. All QA accounts and uploaded files were deleted.

**Not covered:** the SVG `Content-Disposition` header applies only on R2, which a local run cannot exercise, and no test asserts it. On the local `public` fallback an SVG is still served inline from the site's own origin.

## 2026-10-11 — The remodel form no longer asks for measurements

**What was done:** By the owner's request, the "Your measurements" section ("თქვენი ზომები": six body measurements, "how to measure", and the "not provided yet" note) was removed from `/remodel`.
- **`RemodelRequest.tsx`:** the `OrderMeasurements` section, `useOrderMeasurements(PROFILE_KEYS)`, the "save to my profile" step before posting, and the measurement check on the submit button are gone. A remodel request is now posted without `custom_design_data.measurements`.
- **Tailor views:** both showed a measurements block on every remodel, and an empty one reads "No measurements provided — ask the customer in the chat", which would have sent tailors after something the customer was never asked for. `OpenDesignDialog` (the offer window) and `OrdersList` (the assigned order window) now show the block on a remodel only when it has measurements, so remodels placed earlier still show theirs. Custom orders are unchanged. The customer dashboard already showed the block only when there were measurements.
- **Server:** unchanged. `storeRemodelOrder` still accepts optional measurements, so older clients and existing orders stay valid.

**Verified:** `php artisan test` passes 169 tests, `npm run typecheck` is clean, `npx eslint` reports nothing on the three changed files, and `npm run build` passes. Headless Chrome, signed in as a throwaway customer:
- `/remodel` in Georgian and English, at 390 and 1280px, no longer shows "თქვენი ზომები" / "Your measurements" or "how to measure", with no horizontal overflow and no console errors.
- A request posted through the form sent only `change_request` and `remodel_images`.
- A second remodel was posted straight to the API with measurements, as older ones were.
- A throwaway remodel tailor's offer window, and the order window after assignment at 390 and 1280px, showed no measurements block for the new request, and showed it for the one with measurements. There were no console errors.

The QA orders, their 16 notifications, both QA accounts and the uploaded photo were deleted.

**Noticed, not changed:** the tailor's order window (`OrdersList`) does not close with Escape; only its close button and the backdrop close it.

## 2026-10-11 — Remodel requests take up to ten photos, shrunk before they upload

**What was done:** By the owner's request, a remodel request now takes up to ten photos instead of six. The six had been set with the remodel service on 2026-08-04, with no recorded reason. Three things stood in the way of simply changing the number, and all three are fixed.
- **Photos were uploaded full size.** Each one, up to 10 MB, went up one at a time. The new `lib/shrinkPhoto.ts` redraws each photo in the browser as a JPEG at most 2000px on its long side (quality 0.85, the camera's rotation applied, transparency filled white) before it is sent. A photo the browser cannot decode, or one that would not come out smaller, is sent as it was, and the server still checks it. This also keeps uploads well under the possible 2 MB PHP default described below.
- **Uploads shared the 10-a-minute write limit with placing the order.** Ten photos would have used it up, and the order itself would have been refused with 429. `POST /uploads` now has its own bucket, `api-uploads` (30 a minute per user).
- **WebP photos were refused** (the CLAUDE.md known issue "Remodel webp photos fail", now removed from that list): the form offered them, but `UploadController::design` did not accept them. It now accepts `webp` as well as jpg, jpeg, png, pdf and svg.
- **The form:** `MAX_IMAGES` is 10, mirroring the new `remodel_images` rule `max:10` in `storeRemodelOrder`. A photo that fails to upload is now skipped with the translated `remodel.errorUploadFailed`, and the rest of the batch still arrives. Before, the first failure stopped the batch and printed the server's English message.

**Verified:** `php artisan test` passes 169 tests, including the new `RemodelPhotosTest`: ten photos accepted, an eleventh refused with 422, a webp upload accepted, and ten uploads followed by the order inside a minute. Run against the old routes, that last test fails with 429, as it should. `npm run typecheck` is clean, `npx eslint` reports nothing on the changed files, and `npm run build` passes. In headless Chrome, signed in as a throwaway customer at 390px in Georgian:
- Eleven 4000×3000 photos of about 6.6 MB each, including a webp, were chosen at once. Ten were kept, with "შეგიძლია დაამატო მაქსიმუმ 10 ფოტო.", and the add tile disappeared.
- Every photo arrived at 2000×1500 or 1500×2000, stored at about 700 KB. The test images were noise-filled, close to the worst case for compression.
- One upload forced to answer 500 was skipped with "ატვირთვა ვერ მოხერხდა. სცადე თავიდან.", while the next photo still arrived.
- The request posted with all ten photos. The customer's order window (390 and 1280px) and a throwaway remodel tailor's offer window (390 and 1280px) showed all ten loaded, with no horizontal overflow and no console errors. Screenshots were checked by eye.

The QA order, its eight `open_order` notifications to local remodel tailors, both QA accounts and the 22 uploaded test files were deleted.

**Not covered / Noticed:**
- Nothing in the repository sets PHP's upload limits for production (`php artisan serve` under Nix php83). PHP's own defaults are 2 MB per file and 8 MB per request, against the app's 10 MB rule. Shrunk photos stay well under that, but a photo the browser cannot shrink could still be refused, so check with `php -i | grep -E 'upload_max|post_max'` in a Railway shell.
- Rotation was not checked with a real rotated phone photo; `createImageBitmap(…, { imageOrientation: 'from-image' })` is what applies it.
- The remodel submit error and the designer's upload panel still print the server's English message (the CLAUDE.md known issue about raw server messages reaching the page).

## 2026-10-11 — The remodel page no longer repeats its subtitle under the breadcrumb

**What was done:** By the owner's request, the line "ატვირთე ფოტოები, მიიღე შეთავაზებები და შეუკვეთე კურიერის წაღება-დაბრუნება." ("Upload photos, receive tailor offers, and arrange courier pickup and return.") was removed from `/remodel`, between the breadcrumb and the form.
- `remodel.subtitle` stays in both locales, because it is still the page's meta description, which search engines and link previews show.
- The wrapper's `text-center`, and the breadcrumb's `text-left` and `mb-5`, only served that line and went with it.

**Verified:** `npm run typecheck` is clean, `npx eslint` reports nothing on `RemodelRequest.tsx`, and `npm run build` passes. Headless Chrome on `/remodel`, in Georgian and English, at 390 and 1280px: the line no longer renders, the meta description still carries it, the breadcrumb is left-aligned with 32px (phone) and 80px (desktop) before the form as before, and there is no horizontal overflow and no console errors. Screenshots were checked by eye.

## 2026-10-11 — The customer dashboard's logo is the same size as the site header's

**What was done:** The KERE wordmark in the customer dashboard's top bar was tiny. The page put the `kere-nav-logo` class straight on the link, which still contained the word "Kere" set at 16px, and gave it no height. The class paints the wordmark as a mask sized by its aspect ratio, so the mark was only as wide as that small text.
- The link now uses the same markup as the storefront header and the tailor dashboard: a `.store-logo` link (labelled "Kere", 44px tall) around an empty `kere-nav-logo` span. The wordmark is 77×17px on desktop and 54×12px below 768px, like the main header.
- `.kere-refined-page > nav .kere-nav-logo { font-size: 16px; }` was removed. Only this dashboard's `<nav>` matched it (the storefront header is a `<header>`), and it no longer had anything to size.

**Verified:** `npm run typecheck` is clean, `npx eslint` reports nothing on `CustomerDashboard.tsx`, and `npm run build` passes. Headless Chrome on `/customer-dashboard`, signed in as a throwaway customer, in Georgian and English, at 390 and 1280px: the mark measures 54×12px and 77×17px in `rgb(42, 20, 24)`, the link is 44px tall and goes home when clicked, and there is no horizontal overflow and no console errors. Screenshots were checked by eye. The QA customer was deleted.

**Noticed, not changed:** a typed "Kere" still stands in for the wordmark on `TailorSelectStep`, `OrderReview`, `MyDesignsPage`, the admin dashboard, the tailor's pending and rejected screens and both registration pages.

## 2026-10-11 — The design studio offers only headings it can design, and names the rest as coming soon

**What was done:** Step 01 of `/design` listed every heading in `garmentTaxonomy.ts`, eight for women and four for men, although women can design only tops and men only shirts and trousers today. The other headings opened onto "No styles available yet". By the owner's request, a heading is now offered only when the section's catalogue has a garment filed under it. The rest are named in one line under the grid, headed "Coming soon" / "მალე დაემატება" (the existing, unused `design.comingSoon`), so customers can see the range will grow.
- **Read from the catalogue, not hardcoded:** `/api/customizer/products` already lists only photographed garments (`isShowable`), so a heading comes back on its own once one of its garments is shot. Today women see Tops plus "Upload my design", with Bottoms, Skirts, Dresses, Evening & Formal Dresses, Jumpsuits & Playsuits, Suits & Sets and Blazers & Jackets coming soon. Men see Shirt / Top, Trousers and "Upload my design", with Jacket and Coat coming soon.
- **`useCategoryProducts` became `useSectionGarments`:** it already fetched the whole section and narrowed by heading, refetching on every heading change. It now fetches once per section and returns everything. `DesignerApp` works out the offered and upcoming headings and the open heading's garments from that one request, and passes the headings to `DesignerWizard`, which no longer reads the taxonomy itself. The previous section's garments are cleared when a new one starts loading.
- **Loading:** the grid shows a spinner until the catalogue arrives, rather than an empty grid or a "coming soon" list of everything.
- **If the catalogue fails:** every heading stays offered, as before, with the existing load error, and no "coming soon" line, since nothing can be ruled out.
- **An open heading is always shown,** so an old `?cat=dresses` link still shows its heading and the "no styles yet" message, with "Change category".
- **Upload your own design is unchanged:** its heading picker (`UploadTypeStep`) still lists every heading, because a customer's own design does not depend on photography.

**Verified:** `npm run typecheck` is clean, `npx eslint` reports nothing on the three changed files, and `npm run build` passes. There are no locale changes. Headless Chrome on `/design`, in Georgian and English, at 390 and 1280px, 44 checks. Women show Tops and upload, with the seven others under "coming soon". Opening Tops lists the T-shirt and the tank and hides the line, and "Change category" brings both back. Switching to Men in the page shows Shirt / Top, Trousers and upload, with Jacket · Coat. There is no horizontal overflow and no console errors. Also checked: an old `?cat=dresses` link, a catalogue answering 500 (all nine tiles and the error, with no "coming soon" line), a catalogue delayed by 1.5 s (spinner, no "coming soon" line), and `?upload=1` (all women's headings). Screenshots were checked by eye.

**Noticed, not changed:** with only two tiles, the shared grid (`auto-fit`) stretches them to half the row each on desktop.

## 2026-10-11 — "Customer" and "მომხმარებელი" replace "client" and "კლიენტი"

**What was done:** The person who orders is now called a customer everywhere the site says it, by the owner's request. Georgian already used მომხმარებელი 30 times alongside 32 uses of კლიენტი, so the two words no longer compete.
- **`ka.json`:** all 32 forms of კლიენტი, each in its own case: მომხმარებელი, მომხმარებლის, მომხმარებლისა, მომხმარებელს, მომხმარებელმა, მომხმარებლად, მომხმარებელთან, and the plurals მომხმარებლები, მომხმარებლების, მომხმარებლებს and მომხმარებლებსა. The stem drops its ე before a vowel ending (მომხმარებლის), so a plain find-and-replace would have been wrong. The changes cover the role choice and sign-in links, the partner page, the terms, privacy and refund policies, the tailor registration question about remodel work, and the tailor dashboard. In the refund policy's `n4`, "სადაც კლიენტი … არ გასცა პასუხი" was in the wrong case for its verb, and now reads "სადაც მომხმარებელმა … არ გასცა პასუხი".
- **`en.json`:** the partner page headline reads "Get More Customers for Your Tailoring Business". It was the only English text that said "client".
- Uses of "client" in code comments, tests and documentation were left alone. They mean the browser or HTTP client, not a person.

**Verified:** no კლიენტ remains in `resources`, `app`, `routes` or `database`. Locale parity holds at 1,628 keys each, and `npm run build` passes. Headless Chrome, in Georgian and English, at 390 and 1280px, on `/signin`, `/login/customer`, `/register/customer`, `/register/tailor`, `/partners`, `/terms`, `/privacy` and `/refund-policy`: none of them shows the old word, there is no horizontal overflow, and there are no console errors. The 390px role-choice screenshot was checked by eye.

**Not covered:** the tailor dashboard's order table header (`customerCol`) and the admin's role label (`roleCustomer`) sit behind sign-in and were not opened. The header is in a horizontally scrollable table.

## 2026-10-11 — Sign-in and registration errors are red again

**What was done:** When a sign-in or registration field has an error, its box and its message are red again, as they were made on 2026-07-12. The storefront redesign had turned both into the page's ink and beige: the error branch of each input's class was the same `#d8d0c7` as the normal one. The tailor wizard had used wine (`#6F1D24`), which reads as brand rather than error.
- **Why it needed CSS, not just classes:** `.kere-auth-page input` and `.kere-login-page input` set border colours outside a cascade layer, so they beat any Tailwind border utility. That is why `PhoneInput`'s and `OtpStep`'s own `border-destructive` never showed on the customer page. The global focus rule (`input:not(…):focus`, `#b8afa4 !important`) also repainted every focused field, red ones included.
- **One mechanism:** a flagged field now carries `aria-invalid`, and `app.css` turns `[aria-invalid="true"]` inputs and selects red inside `.kere-auth-page` and `.tailor-registration-page`. A second rule keeps them red, with a red underline, while focused; its `:not()` pair lifts it above the global focus rule. Screen readers now hear that the field is invalid as well.
- **Login:** a wrong email, phone or password (401) now marks both fields as well as showing the banner, and typing in either clears all three. Other failures (network, 403) still show only the banner.
- **Customer registration:** name, email, phone, password and confirmation fields, the code boxes after a wrong code, and the date of birth, guardian fields and relationship select in `CustomerProfileSteps`. Field messages and banners use `text-destructive`, and banners use `border-destructive/30 bg-destructive/10`.
- **Tailor registration:** `inputClass` is now one string, and each field has `aria-invalid`. Field messages, the consent message, the general banner and the "do you take remodel work" choice use the red token instead of wine. The progress bar, checked radios and checkboxes stay wine.
- Banners and the terms-step message have `role="alert"`.

**Verified:** `npm run typecheck` is clean, `npx eslint` on the six changed files reports nothing, and `npm run build` passes. There are no locale or backend changes. Headless Chrome against `MAIL_MAILER=log SMSOFFICE_KEY= php artisan serve --no-reload`, in Georgian and English, at 390 and 1280px: 114 checks passed. A field measures `rgb(239, 68, 68)` after an empty submit, after a wrong password, and with an email or phone already registered, on both registration pages. It stays red while focused, returns to its normal colour on typing, and its message is red. The checks cover all three tailor pages, a wrong one-time code (all six boxes), the age and guardian steps (three inputs and the select), and the unticked-terms message. There is no horizontal overflow against `document.documentElement.clientWidth`, and no console errors apart from the deliberate 401 and 422 responses. Screenshots were checked by eye. The one-time code was read from the mail log, so no real email was sent. The two QA customer accounts and one pending verification were deleted.

**Noticed, not changed:** `OtpStep` shows the server's English `message` for a wrong or expired code ("Incorrect code. Please try again." on the Georgian page), and the code step still uses the old slate card. Measurement fields (`MeasurementFields`) have the same focus problem: the global focus rule turns their red border beige while focused. `AdminLogin` marks no field, only its banner, which was already red.

## 2026-10-09 — Mariami's taller home page slider on phones

**What was done:** Mariami's commit `e5e4c31` ("Update Kere UI", 2026-09-30) was taken from `origin/mariam-october` onto `main` as `74ce814`, under her name. It was the only change on any branch that `main` did not already have.
- It changes only `resources/css/app.css`, inside the `max-width: 640px` block. The hero card's middle row and the gallery band grow from 235px to `clamp(320px, 82vw, 400px)`. Gallery photos grow from 148px wide to `clamp(190px, 54vw, 280px)`, and as tall as the band. The top, depth and bottom ellipses move outward to frame the taller band. Desktop is unchanged.
- Only that one commit was taken. The rest of `mariam-october` is a copy of the code from about 2026-09-27, so merging the branch would have undone fifteen later commits on `main`.
- Afterwards `main` was merged into `mariam-october` with `main`'s tree, so the branch now matches `main` and her next pull brings her fully up to date. This is a fast-forward for the branch, so nothing she pushed was overwritten.

**Verified:** `npm run build` passes. Headless Chrome on the home page, in Georgian and English, at 360, 390, 640 and 1440px: the gallery measures 320px tall with 194.4px and 210.6px photos at 360 and 390px, and 400px tall with 280px photos at 640px, as her CSS specifies. At 1440px it is 422px tall, as before. All 8 photos load, there is no horizontal overflow against `document.documentElement.clientWidth`, and there are no console errors. The 390px screenshots were checked by eye in both languages.

**Noticed, not changed:** `<html lang>` stays `ka` when the site is switched to English, because the blade shell hardcodes it and the language toggle does not update it.

## 2026-10-04 — A knowledge base in CLAUDE.md, a conventional README, and this changelog

**What was done:** the project's documentation was reorganised. No application behaviour changed.
- **`CLAUDE.md`** was rewritten from a full review of the codebase into a knowledge base: architecture, the repository map with dead code marked, every table and API endpoint, business flows end to end, the design studio, the design system, third-party services, deployment, tests, and a verified list of known issues. The engineering rules from the previous version are carried forward in condensed form.
- **`README.md`** is now a conventional project introduction, following GitHub's guidance ("what the project does, why it is useful, how to get started, where to get help, who maintains it") and common practice: Standard Readme, makeareadme.com, the widely used Best-README-Template, and the READMEs of open-source Laravel applications such as BookStack and Monica. It covers the overview, features, stack, setup, commands, testing, configuration, structure, deployment, documentation, a contributing checklist, support, maintainers and license status.
- **The README's "Project Evolution & Logic Log" moved here** as `CHANGELOG.md`, newest first as Keep a Changelog recommends. Headings now share one style, and five "entry above/below" references name the entry they mean.
- Pointers to the old log were updated in `CLAUDE.md`, in a `PaymentController` comment (which also still claimed live payments were waiting on approval; they went live on 2026-09-25) and in `scripts/prepare-tshirt-photos.mjs`.

**Verified:** a script compared the old log with this file: all 135 entries and all 1,641 content lines are present, with no differences apart from the five reworded references, and the dates run newest first. Tables, relative links and anchors validate in `README.md`, `CHANGELOG.md` and `CLAUDE.md`. `php -l` is clean on `PaymentController`.

**Noticed, not changed:** `composer.json` still declares `"license": "MIT"` from the Laravel starter kit, while no license file is published.

## 2026-10-04 — Remodel requests take an optional "needed by" date

**What was done:** A customer posting a remodel can now say when they need the garment back. The field is optional, and tailors see the date before they send an offer.
- **Database:** `orders.needed_by`, a nullable `date` placed after `expected_price`. Existing orders keep `null`, meaning no preference. The model casts it as `date:Y-m-d`, so any serialization gives a plain calendar day, never a UTC timestamp.
- **API:** `POST /api/orders` (remodel) validates `needed_by` as `nullable|date_format:Y-m-d|after:today`. The app runs in UTC and Georgia is UTC+4, so the server's "today" is never later than the customer's. The client offers tomorrow at the earliest, so the server rule never rejects a date the form allowed. The date is returned by `GET /api/tailor/open-orders`, `GET /api/tailor/orders` and `GET /api/customer/orders`.
- **Form (`RemodelRequest.tsx`):** a date input under the budget, styled like it. `min` is tomorrow. A typed earlier date shows an error and disables submit, and "Clear date" empties the field.
- **Shown in:** the tailor's offer dialog (`OpenDesignDialog`), the assigned tailor's order modal (`OrdersList`) and the customer's order detail (`CustomerDashboard`).
- **New `lib/dates.ts` (`formatCalendarDay`):** builds the date from month names in `calendar.*` in `en.json`/`ka.json`. It doesn't use `toLocaleDateString`, because Chrome ships no Georgian date data and silently writes `ka-GE` dates in English. The helper also avoids `new Date('YYYY-MM-DD')`, which is UTC midnight and so the previous day west of UTC.

**Verified:**
- `tsc`, `eslint` and `vite build` are clean.
- All 165 PHP tests pass. 7 of them are new in `TailorRemodelingTest`:
  - the date is stored and reaches all three views;
  - the date is optional;
  - today, yesterday, free text and a datetime are rejected with 422.
- Headless Chrome against the dev server, in Georgian and English, using a throwaway customer and remodel tailor:
  - the form's `min` is tomorrow;
  - a past date shows the error and disables submit;
  - "Clear date" empties the field;
  - a future date submits and is stored as typed;
  - the customer modal, the tailor's offer dialog and the assigned-order modal show "14 ოქტომბერი, 2026" / "14 October 2026";
  - at 390px there is no horizontal overflow;
  - no console errors.
  - The QA accounts and their 6 orders were deleted afterwards.

**Note:** the other dates in these views (order created dates) still use `toLocaleDateString` and so show in English in Georgian Chrome. Moving them to `formatCalendarDay` is a separate change.

## 2026-09-29 — The storefront navbar stays light over dark sections, as Mariami designed it

**What was done:** Mariami's header is single-tone: it stays cream (`--store-paper`) with dark text on every page. She made that change on 2026-09-21 (`9bfa33a`). Two imports treated it as a lost function and put the inversion back: `e26d743` on 2026-09-22 and `11f263f` on 2026-09-28. So on `/partners` the bar turned black (`#1c1c1c`) over the olive benefits section. She has confirmed the single tone is intentional, so it is now her design:
- `Navigation.tsx`: the dark-section probe is removed (`isDarkElement`, `updateTone`, the scroll/resize listeners, `data-nav-tone`, `data-scrolled`). The header is a plain `<header className="store-header">`.
- `app.css`: the `.store-header[data-nav-tone]` and `[data-scrolled]` rules and the header transition are removed. The `.store-header` line now matches her branch exactly. That drops the hairline shadow on scroll too, which she had also removed.
- `data-nav-theme` is no longer read by anything. No page set it.

**Verified:**
- `tsc` and `eslint` are clean.
- Headless Chrome on `/partners` at 1440px and 390px, in Georgian, scrolled into the benefits section: the header is `rgb(250, 245, 239)` with `rgb(42, 20, 24)` text and no shadow.
- No console errors.

**Note:** the `.kere-site-header` rules in `app.css` (about lines 602–698, including their own `data-nav-tone` selectors) style a header class that no component renders any more. They were left for a separate cleanup.

## 2026-09-28 — The home page hides its product strip when the marketplace is empty

**What was done:** With no products in the marketplace, `MarketplaceCarousel` on the home page still rendered its category bar ("All" and nothing else), the KERE tile, "No products found" and a "View all products" button leading to an empty page. It now renders nothing once the products have loaded and the list is empty. A failed load still shows the section with its error message, so an outage is not mistaken for an empty shop. The "No products found" line was removed, since that case no longer reaches it.

**Verified:**
- `tsc` and `eslint` are clean.
- Headless Chrome on `/` at 1280px and 390px, in Georgian:
  - real products show the strip with 8 cards;
  - an empty `/api/products` response leaves no `#categories` section at all;
  - a 500 shows the section with "Couldn't load products".
  - No console errors.

**Note:** the footer's "Categories" link points at `/#categories`. When the section is hidden, that link opens the top of the home page.

## 2026-09-28 — Mariami's tailor studio redesign, taken without the fixes it undid

**What was done:** Mariami's `mariam-latest-update` (b6e6ae6, "Update tailor dashboard and visual improvements") redesigns the tailor dashboard as a studio and restyles the footer and cookie banner. It was cherry-picked onto `main` under her name, with a follow-up commit restoring what her copies of the files had undone.

**Kept from her work:**
- **Dashboard:**
  - the profile card up front, showing name, specialty, status and an Edit Profile button;
  - a compact "Start here" checklist replacing `OnboardingPanel` and `SetupChecklist`;
  - product actions labelled Pause, Edit Product and Delete;
  - order rows that open on click or Enter.
- **Revenue card:** relabelled "Total order value — all orders; not a payout balance", which is what the number sums.
- **Profile editor:** labels tied to their inputs. On a 401, the typed details are kept in the tab and a sign-in link appears.
- **Footer and cookie banner:** the footer's new layout, and the cookie banner re-measuring itself with a `ResizeObserver` plus shorter copy on phones.

**Restored, because her versions of the files predated these fixes:**
- **Tailor boundary** (2026-09-24):
  - The header's new Home, Marketplace and Remodel links were removed. Each sent a tailor straight back to the dashboard, which a browser check confirmed.
  - A rejected tailor again gets "Sign out and go home" instead of a link to `/`, which looped back to the rejected screen.
  - The logo links go to `TAILOR_HOME`.
- **Merchant identity** (2026-09-24):
  - The footer's address and copyright lines use her own keys (`footer.streetAddress`, `footer.registeredName`, `footer.companyId`). Her commit never added them, so the raw keys showed on the page; they now exist in both languages with the registered name, ID code and address.
- **Footer otherwise hers, by decision (same day):** her footer file is kept exactly as written apart from the payment marks (the real images, via `PaymentMarks`) and the wordmark's height. That includes her hardcoded phone and email, no Contact Us or Email Support links, and no tailor filtering, so a signed-in tailor again sees links that return them to the dashboard.
- **Payment marks:** `PaymentMarks` with the real Visa and Mastercard images, instead of hand-drawn SVGs.
- **Remodel work** (2026-09-24): the "I take remodel work" checkbox is back in the profile editor, loaded and saved.
- **Cookie banner:** ✕ records a refusal again rather than only hiding the banner. The two short-copy keys she used (`consent.shortMessage`, `consent.shortPreferences`) were added in both languages.
- **CSS:**
  - The storefront header's inversion over dark sections (`data-nav-tone`) is back.
  - `bg-brand` is removed again from the CTA-sizing selector, where it resized selected tabs, chips and designer tiles.
  - The dead `.tailor-studio-nav` rules and their three strings are gone.
- **Conventions:**
  - The checklist's raw `<button>` is now a `<Button variant="link">`.
  - `#631e26` is replaced by `text-brand` in the product rows.
  - `SetupChecklist.tsx`, now unused, is deleted.
- **Footer logo:** her brand row used `.kere-nav-logo` outside the headers that size it, so the mask-painted wordmark collapsed to 0×0 and the row showed only the tagline. It now has `height: 20px` there, rendering at 90×20 at 1280px and 390px.
- **Kept deliberately:** she dropped the footer's language switch (the header has one) and narrowed a registration-form label rule. Both are design choices, not regressions.

**Verified:**
- `tsc`, `eslint` on the touched files, `vite build`, locale parity with no missing keys, and 142 tests.
- **Headless Chrome, before and after:**
  - the dashboard at 1280px (English) and 390px (Georgian), no horizontal overflow and no console errors;
  - the tailor's header offering no bouncing link;
  - the footer on `/about` as a tailor showing only permitted pages (since reverted to her unfiltered footer, see above);
  - the guest footer in both languages with the company ID, real payment marks, and no raw keys;
  - the remodel checkbox in the profile dialog;
  - the header inverting over a dark section;
  - a rejected tailor signed out and sent home.
- QA data deleted afterwards.

**Not covered:** the cookie banner did not appear locally, since no analytics project is configured, so its ✕ fix is verified by reading the code only.

## 2026-09-28 — Tailors can delete products from a phone, and deleting one no longer erases customers' orders

**What was done:** A tailor reported she couldn't delete her uploaded products. Three faults were involved.
- **The Delete button was off-screen on phones.** The confirmation (a full sentence plus Delete/Cancel) sat beside the product in a column that couldn't shrink, inside a card with `overflow-hidden`. At 390px the Delete button rendered at x≈453–511 in a card ending at 374, so it was clipped and couldn't be tapped. It worked on desktop. `ProductManager` now puts the confirmation on its own full-width line at every width, and the rows use the header's `px-4 sm:px-6` padding.
- **A refused delete looked like success.** `deleteProduct` never checked the response: it removed the product from the list regardless, and the product came back on reload. It now keeps the product and shows "Couldn't delete this product", disables the buttons while the request runs, and treats a 404 as already gone.
- **Deleting an ordered product erased the customer's order lines.** `order_items.product_id` was `cascadeOnDelete`, so a successful delete also deleted those lines from customers' orders. Migration `2026_09_28_000001_keep_order_items_when_product_deleted` makes the column nullable with `nullOnDelete`. A line already stores its own name, price, size, colour and measurements, so it outlives the product with no data lost. `CustomerOrderController` now reads the line's stored `product_name` rather than the live product's name, which fell back to "Custom Design" once the product was gone. The tailor's order view already used the stored name and a null-safe image.

**Verified:**
- **Tests:** `ProductDeletionTest` covers the owner deleting, another tailor getting a 404, and an ordered product's line surviving with `product_id` null and its name and price intact in both the customer's and the tailor's order views. Full suite on `main`: 142 passed. `tsc`, `eslint` on the file, `vite build` and locale parity are clean.
- **Migration:** up, rollback and up again on the local SQLite database. The 12 existing order lines survived; the FK now reads `SET NULL`.
- **Headless Chrome:**
  - Delete button inside the card at 390px (Georgian and English), 768px and 1280px;
  - a forced 500 showing the error with the product kept;
  - a real delete of an ordered product: gone after reload, product page 404, and the customer's order still showing the line.
  - No console errors. QA data deleted afterwards.

**Not covered / noticed:**
- The product row's meta line shows "orders" with no number: `GET /api/tailor/products` never returns the `orders` count that `ProductManager` reads. This predates the change.
- The row's pause, edit and delete icons are raw styled `<button>`s rather than `<Button>`. Also pre-existing.

## 2026-09-25 — Payment switched on for merchant 4057819, and the 405 that met every paying customer

**What was done:** Flitt's go-live thread asks for a test payment by card, Google Pay and Apple Pay before the merchant is moved to real money. Getting there surfaced two faults — one configuration, one in the code.

- **The gateway was never configured in production.** Railway carried none of the `FLITT_*` variables, so `FlittService::isConfigured()` was false on kereforyou.com and `POST /api/orders/{id}/pay` answered 502 to everyone. Payment had not been half-working on the live site; it had never worked. Locally, `.env` still held Flitt's shared public sandbox merchant `1549901` rather than kereforyou.com's `4057819`, so the wallet methods enabled on 4057819 could not have appeared either. Both now carry the real merchant and its Payment key.
- **The checkout page came up in English.** Flitt accepts a `lang` parameter and lists `ka` among its languages, but `createCheckoutToken` never sent one — so the gateway chose for itself and a Georgian-default storefront handed its customers an English card form, seen on screen during this round of testing. The client now sends the locale it is displaying with `POST /api/orders/{id}/pay`, and `FlittService::languageFor()` decides whether that is a language this site speaks: `ka` and `en` pass, anything else falls back to `ka`. It falls back rather than refusing because the language is cosmetic and the payment is not — a junk value should cost the customer a Georgian page, not the order they are trying to pay for. The value is signed with the rest of the request, so it was never going to be passed through as it arrived.
- **The customer's return from the gateway answered 405.** Flitt returns the payer to `response_url` with a **POST**, and `routes/web.php` held only the GET catch-all — so Laravel refused the method and the customer met "Oops! An Error Occurred — 405 Method Not Allowed", *after* the money had gone. There is now an explicit `POST /checkout/complete` rendering the same app shell, and `bootstrap/app.php` exempts that one path from CSRF because the gateway carries no token. The query string survives the POST, so `PaymentComplete` reads the order and confirms it through `verify-payment` exactly as before — the page still does not believe itself.

- **The card marks now stand where the customer decides, not only in the footer.** `PaymentMarks` is a small shared component — the row is all it owns, the label and surrounding type come from the caller, because the footer and the cart summary sit on different backgrounds. The footer renders byte-for-byte what it did before; the cart summary gains the same row under a hairline, beneath "place order". It shares `footer.weAccept` deliberately rather than taking a `cart.*` copy of the same sentence, since two copies of "We accept:" are two things that can drift. **The checkout page itself cannot be styled from here** — it is Flitt's own page on `pay.flitt.com`, served in FONDY green, and the portal's `პერსონალიზაცია` tab is the only place that changes.

**The backend was never at fault, and the production incident is what proves it.** `ORD-8QXYYJGF` was paid on kereforyou.com for ₾327 while the return page was still broken: the server callback reached the live site, `markPaid` credited the order, and the customer's "Order Confirmed" email arrived. Only the page the customer was looking at was wrong.

**Verified.** Against the real merchant: a checkout token mints; `fetchOrderStatus` answers `approved`/`GEL` for an order that exists and "Order not found" for one that does not — the same answer Flitt's public sandbox gives, which is what rules out our signature rather than assuming it. Through the real HTTP kernel, outside the test harness so CSRF genuinely runs: `POST /checkout/complete` is 200 with the app shell where it was 405, `GET` unchanged at 200, `/marketplace` unchanged, and `POST /marketplace` still 405 — the exemption did not spread. `php artisan test` 155/155, eight of them new: three pinning the 405 and five the language — that an unknown value falls back instead of failing the payment, that an array where a string was expected does the same, and that `lang` sits inside the signed set rather than beside it. `tsc --noEmit` and `eslint` clean on both changed pages. Observed on Flitt's page for 4057819: card fields and a Google Pay button, Google Pay itself reporting "won't be charged because you're in a test environment"; Apple Pay completed from an iPhone; a card payment completed and recorded as `payment_system: card`, `payment_id 1017638341`.

**Not verified:** that the checkout page actually comes back in Georgian. The deployed bundle was read back from kereforyou.com and does send `body: {lang}` from both call sites, and `lang` is in the gateway's documented order parameters with the signature covering it — but the one checkout observed after the deploy was still rendered in English, on a session whose language could not be established after the fact. Minting a token to watch it was not something this session could do. One payment with the site set to `ქართ` settles it.

**All three methods are confirmed on merchant 4057819**, each carrying its own mark in Flitt's payment list: card `1017645723` (ORD-JDEUP70C, ₾138, Visa), Google Pay `1017642722` (ORD-HREYDSJ3, ₾315) and Apple Pay `1017632236` (₾1). Every one `approved`. Flitt's API reports `payment_system: card` for all of them — the wallet shows in the portal's icon and the masked card (`543035…7000` for Apple Pay against `411111…1111` for the rest), not in that field, which is worth knowing before reading anything into it.

**Still open.**

- Google Pay is still on the portal's TEST environment and has to be switched at go-live.
- The Payment key has been on screen repeatedly and should be regenerated once live approval clears — go-live step 1 below.

**Noticed, not acted on:** ordering from the cart lands on "Order placed" with no mention that payment is still owed, while the customiser route goes straight to the gateway. The two flows disagree about whether checkout includes paying, and a customer has to find the Pay button on the dashboard unaided.

## 2026-09-25 — Catalogue descriptions that read as descriptions

**What was done:** `catalogue:enrich-descriptions`, a one-off command for the last of Flitt's five go-live requirements — every product must carry a description and a price in GEL. The prices were always right. The descriptions were mostly one or two words, and several were just the product's own name repeated: "Kaba" described as "Kaba", "ქვედაბოლო" as "ქვედაბოლო". Technically present, and not what the requirement is for.

- **It appends rather than rewrites.** A tailor's own words about their own garment are the part worth keeping, so what they wrote stays at the front and the facts the catalogue already holds are added behind it: fabric, sizes, and that the piece is cut to measure in 7–14 business days. "ლამაზი შარვალი" becomes "ლამაზი შარვალი. მასალა — აბრეშუმი. ზომები — S, M, L. იკერება ინდივიდუალური ზომებით და მზადდება 7–14 სამუშაო დღეში."
- **Nothing is invented.** Every clause comes from a column, which is why a product with neither fabric nor sizes is skipped and left for a human rather than padded with something agreeable. Fabrics translate through a small map and anything unlisted passes through as written rather than being guessed at; `Custom` is dropped from the size list because the closing clause already says the piece is made to measure.
- **Georgian**, because `description` is one column rather than one per locale, the site's default is Georgian, and all but one existing description already is.
- **Dry run by default.** `--apply` writes; `--threshold` sets what counts as thin (40 characters). Each write is its own transaction, and the closing phrase doubles as the idempotency marker, so a second run is a no-op rather than a second helping of the same sentence.

**Verified against the real catalogue, not the local seed.** The 12 live products were pulled from `kereforyou.com/api/products` into a transaction that was always rolled back, and the actual command run against them: 11 enriched, 1 left alone — "ყვითელი კაბა" already had a real sentence and was correctly untouched — and a second `--apply` reported nothing to do. The local database was confirmed unchanged afterwards. `php -l` clean; the command registers under `catalogue`.

**Run on production, 2026-09-25**, from the app container's console — the dry run first to read the diff, then `--apply`. Confirmed afterwards against `kereforyou.com/api/products`: 12 products, 11 enriched, none left thin, none missing a price. `ყვითელი კაბა` was the one skipped and should have been; it already carried a real sentence. Flitt's first requirement is now met in substance rather than on a technicality.

## 2026-09-25 — Customers save their measurements once; every fitted order starts filled in

**What was done:** Customers now keep their body measurements on their profile. Every order that needs a fit (studio and uploaded designs, remodels, and marketplace pieces bought "to measure") is prefilled from them. The customer can change the values for that order alone, or save them back to the profile deliberately. Each order stores its own snapshot, so later profile edits never change orders already placed. Tailors see the values only once the order is theirs, and are told plainly when none were given.

**Before:** studio designs collected no measurements at all ("your tailor confirms measurements after the order is placed"). Remodels collected none. The upload panel and the product page each had their own hardcoded list of four fields. Products' `required_measurements` was stored but never enforced or read by any customer page. The open-requests feed sent every design's measurements, and the customer's full name, to every tailor, while the privacy policy promises both only to "the selected tailor/atelier".

- **One definition:** `resources/js/data/measurements.json`, read by `App\Support\Measurements` (validation rules, normalising values for storage, known keys) and by `lib/measurements.ts` (forms, range messages, labels). It holds the fields and their accepted ranges:
  - chest 55–175, waist 45–165, hips 55–175, shoulder 30–65, sleeve 40–90, inseam 25–110 (body fields, saved to the profile);
  - `length` 25–155 (garment length, asked per order only, because a cropped top and full trousers differ).

  It also says which garments ask for which fields (tops, trousers, skirts, dresses, jumpsuits and suits); a product's own required list wins when its tailor set one. It replaces the lists in `DesignerApp`, `ProductCustomization`, the tailor's product form, the unused `DesignCanvas` (deleted) and `utils/measurementSanity.ts` (deleted), plus 32 translation keys per locale that only those used.
- **Profile:** `users.measurements`, a nullable JSON column. Existing users start empty; nothing is backfilled. It's in the User model's `$hidden`, so it never serializes by accident. `GET`/`PUT /api/customer/measurements` sit behind `role:customer`; an empty set clears. There is no route to anyone else's.
- **Snapshots, no new format:** `order_items.cm_measurements` (marketplace) and `custom_design_data.measurements` (custom designs, and now remodels). All three order types validate with the same rules and store normalised numbers, with the key left out when nothing was given. `OrderController::withMeasurementSnapshot` copies the values; the profile is never referenced.
- **Made to measure:** a product whose tailor marked fields required cannot be ordered without them (422 `measurements_required`, listing what's missing). Cart lines carry no measurements, so such a product is bought from its measure page:
  - the product page shows "Made to your measurements" instead of the bag button;
  - quick-buy opens the measure page;
  - the cart translates the error if one gets through.

  Tailors can only require fields a customer can enter; `head_circumference` is gone from the form, and stored values are ignored rather than enforced.
- **Privacy, enforced in the API:** `GET /tailor/open-orders` strips the measurements and sends only `measurements_count`, plus the customer's first name. A bidding tailor sees "3 measurements provided — shown once you're chosen". The assigned tailor's order view carries the full snapshot. That matches the privacy policy as written, so the policy text did not change.
- **UI:**
  - `MyMeasurements` card on the customer dashboard: empty state, view, edit, clear, per-field range errors, saved/failed feedback.
  - `OrderMeasurements` step on the order review page (studio and upload designs share it; the upload panel's own inputs are gone), the remodel form, and the product measure page. Each prefills from the profile and offers "save these to my profile" or "also update my profile" only when the values differ. Save-back merges just the fields this garment asked for, so a trouser order never wipes a saved chest. If the save fails, the order stops rather than going ahead without it.
  - `MeasurementList` shows snapshots everywhere, with "No measurements provided — ask the customer in the chat" when there are none. A marketplace item with a standard size is not flagged.
  - The studio wizard's note now says measurements come at review.
- **Also fixed:** an **assigned remodel** showed the tailor nothing. `OrdersList` treated every non-custom order as marketplace and rendered its (nonexistent) item lines. It now shows the photos (with the missing-file fallback), the change request and the measurements.

**Verified:**
- **Tests:** 16 new feature tests (profile read, update and clear; unknown, out-of-range, non-number and garment-length values refused; tailor 403, guest 401; `$hidden`; the snapshot surviving a later profile edit; no empty snapshot stored; invalid snapshots refused on custom and remodel; remodels keeping theirs; required fields enforced on single orders and the cart; tailors unable to require unknown fields; the feed with a count and first name but no values or surname; the assigned tailor seeing the values). Full suite: 147 passed. `tsc`, `vite build` and locale parity clean; `eslint` shows only two warnings on effects in `OrderReview` that predate this change.
- **Customer, in Chrome** (Georgian at 1280px, English at 390px), through the real forms:
  - the profile card's empty state, a rejected 12 cm chest with Save disabled, then save, edit and clear;
  - the review page prefilled with the trouser fields and a waist changed to 74 for that order only (the profile kept 70);
  - a remodel with a real photo upload, prefilled with body fields;
  - "update my profile" changing only waist and shoulder;
  - the made-to-measure dress: no bag button, refused without hips, placed with it.
- **Tailor, in both languages and widths:** "3 measurements provided — shown once you're chosen" and "Nino" (no surname) in the feed; once assigned, the snapshot in the order view, the remodel's brief and measurements, and "No measurements provided" on an order without any. No console errors throughout.
- **Cleanup:** the QA accounts and their 8 orders were deleted, and product 14's stock restored.

**Review follow-up (2026-09-28):**
- **Released to production on 2026-09-28.** It was first taken back off `main` (454e2a2) while unreviewed, then released by reverting that and applying these fixes. It merged with the same day's tailor studio redesign and product-delete fix without losing either: 159 tests pass, and the 19 browser checks below were re-run on the combined code. The `users.measurements` migration was already recorded as run in production, so the deploy adds no schema change.
- **Data loss fixed:** if the profile failed to load, an order still offered "save these to my profile", and the save merged into an empty set, wiping every saved field the garment didn't ask about. `useOrderMeasurements` now offers and commits the save only once the profile has loaded. The order step says "Couldn't load your saved measurements" instead of pretending the profile is empty.
- **Privacy:** the open-requests feed fell back to the full `name` for accounts without a `first_name`, sending the surname to bidders. It now sends the first word only; a feature test covers it.
- The cart's error handling reads the server code once instead of twice with a non-null assertion.
- Verified: 156 tests, `tsc`, `vite build`, locale parity; headless Chrome drove the dashboard card, the made-to-measure dress (refused without hips, placed with it, profile untouched), the review page with the profile request forced to 500, the remodel prefill, the tailor feed, and Georgian at 390px. QA data deleted afterwards.

**Not covered:** the "how to measure" guide has diagrams for chest, waist, hips and length only. For shoulder, sleeve and inseam it opens at its first step. The empty "Colours" box in a studio order's tailor view predates this change.

## 2026-09-24 — Open requests are pictures a tailor opens, not lists they read

**What was done:** The tailor dashboard's "ხელმისაწვდომი დიზაინები" (Available designs) section listed every open request as a full text dump. Studio designs had no picture at all, just a sparkle icon over a table of every attribute. The section is now a grid of picture cards. Tapping a card opens a pop-up with the picture large, the details, and the offer form.

- **Cards** (2 across on phones, 3 on wider screens): a square picture, the garment name, customer and date, and one status line. That line reads "Offer sent" once the tailor has offered; otherwise the customer's expected ₾ for a remodel, or the offer count. Remodels carry a badge on the picture.
- **Pop-up** (`OpenDesignDialog`, Radix, `.kere-modal`, the same shell as the profile editor): the picture, extra remodel photos, a link for a non-image design file, the change request and expected price, the design specification, measurements, the customer's request and notes, then the offer form. The form logic is moved over unchanged; it is keyed per order, so a half-written offer never carries into another request. Focus returns to the card on close, because Radix cannot restore focus to a card it did not open itself.
- **The picture:**
  - a remodel shows the customer's photo;
  - an uploaded image shows itself;
  - a **studio design is photographed again from its stored choices**. `custom_design_data.customization` already carried the option ids, product slug and colour. The card loads that product once per slug and draws it with the designer's own `PreviewCanvas`.

  It draws only when the photographs still show what was ordered: every stored option still offered, and the same test the designer applied when the customer saw it. Otherwise the placeholder shows, rather than a garment nobody ordered.
- **One definition of "this design can be pictured".** The resolvers (sub-selected child over parent, colour variant) and the designer's inline `showPhoto` test moved into `components/customizer/designPhoto.ts`. `useCustomizer`, `DesignerWizard` and the tailor card all read it, so the designer and the tailor cannot disagree about what a design looks like.
- **Fixed after deploy: live studio orders showed only placeholders.** `storeCustomOrder` validates each key of `customization` separately, and `color_name` had no rule, so `validate()` silently dropped it from every studio order. With no colour name, the "photographed in the chosen colour" test failed and every card fell back to the placeholder. My pre-deploy check had inserted orders directly, skipping validation, so it never saw this. Now the rule exists, so new orders keep the colour. Orders already placed recover it from the spec's colour line (`COLOUR_SPEC_ATTRIBUTE`, shared with `useCustomizer`'s spec builder so the two cannot drift). A regression test posts a studio order through the API and fails without the rule. Verified in Chrome: an order stored without `color_name` renders its photograph.
- **Uploads that outlived their files** (lost to deploys before storage moved to R2) now show `ProductImage`'s "image unavailable" mark instead of a broken image with alt text.
- An offer that fails shows the translated "couldn't send" message. Before, it could print the server's English sentence into the Georgian page.
- The cards are `<button>` tiles, the same pattern as the filter chips and designer tiles. They are selection surfaces, not actions, and the site-wide button rules would turn a `<Button>` into an underlined link.

**Verified:** `tsc`, `eslint`, `vite build` and locale parity clean; 130 tests pass. In Chrome I seeded a studio T-shirt (choices taken from the product endpoint's own response), a remodel with a missing photo, and an existing uploaded-file request:
- The T-shirt rendered on its card and in the pop-up, in the chosen Burgundy.
- The remodel showed the "image unavailable" mark; the uploaded-file request showed its garment-name placeholder.
- A remodel offer could not be sent without a price. Sending it returned 201; the pop-up and the card both switched to "Offer sent".
- Esc closed the pop-up and returned focus to the card.
- Checked at 1280px and 390px, in Georgian and English, with no console errors.
- The designer at `/design?gender=women&garment=womens-t-shirt` still shows its photograph after the refactor.

The seeded data was deleted afterwards.

## 2026-09-24 — Tailors say whether they take remodel work, and remodels follow the answer

**What was done:** Tailor registration now asks "Do you take remodeling work, altering garments customers already own?" (Yes / No, required) on page 2, "Your work", after the business type. Until now every remodel request went to every approved tailor. Now it reaches only tailors who said yes.

- **Schema:** `users.does_remodeling`, a nullable boolean. It is `null` for anyone who is not a tailor. The migration sets every tailor who registered before the question to `true`: all of them were receiving remodels, and no one decided to shrink that pool. It runs on deploy (`start.sh` → `migrate --force`).
- **Registration:** `does_remodeling` is required and boolean for tailors, excluded for customers, and carried through the verification record to the account like the other trade answers.
- **Routing:** the answer governs all three ways a remodel reaches a tailor:
  - the `open_order` notification sent when a remodel is created;
  - the `GET /tailor/open-orders` feed;
  - `POST /tailor/orders/{id}/request`, which refuses a remodel offer from a tailor who said no, answering 409 like any order not open to them.

  The feed and the offer read the same `openOrderTypesFor()`, so the feed can never show an order the offer would refuse. Offers sent before a tailor switches off are untouched, and admins can still assign a remodel to anyone.
- **Changing it later:** a checkbox, "I take remodeling work", in the dashboard's profile editor. `PATCH /tailor/profile` accepts `does_remodeling` as `sometimes|boolean`, so a save without it leaves it alone. The value is in the tailor payload (`GET /tailors/{id}`), which is where the editor loads from.
- **Typing fix the new field exposed:** `RegisterTailor` typed its error map as `Partial<FormState>`, which claimed an error message had the same type as the field's value. That only held while every field was a string. Errors are now `FormErrors`, a string per field.
- **Styling:** the answer is a radio group, like the customer verification choice. On this page `[class~="bg-white"]` is forced to the panel colour with `!important`, which hid the selected fill, so the tiles use `--kere-panel` directly. The page's mobile rule that shrinks `label` to 10px now covers `legend` too, so the question matches the questions around it.
- **Tests:** `tailorPayload()` moved to `tests/Pest.php`, since two files now use it and each must run on its own.

**Verified:** 6 new feature tests: the answer is saved either way; only yes-tailors are notified of a new remodel; the feed shows remodels only to them; a no-tailor's offer is refused while a yes-tailor's succeeds; the profile toggle changes the answer and a save without the field leaves it. Full suite: 130 passed. `tsc`, `eslint` and locale parity clean. In Chrome at 390px, pressing Next unanswered stays on page 2 with "required"; answering "No" and completing registration with the SMS code created a pending tailor with `does_remodeling = false`. Once approved, that tailor's profile editor showed the box unticked; ticking and saving persisted through a reload and in the database. Both widths were checked for the question's styling. No failed requests.

## 2026-09-24 — A tailor signed in as a tailor cannot shop

**What was done:** A tailor could do everything a customer could: order from the marketplace, design, request a remodel, pay, review, keep a wishlist and save designs. Nothing stopped them. `User::registrationComplete()` returns `true` for every non-customer, so `mayPlaceOrders()` let tailors through, and no customer endpoint checked role. A signed-in tailor may now open only their dashboard, About, and For Tailors (`/partners`, plus its alias `/become-a-tailor`).

- **The API enforces it.** A new `role` middleware (`EnsureRole`, used as `role:customer`) guards every route that buys or follows from buying: `POST /orders`, `/customer/orders*` and choose-tailor, pay / verify-payment, `POST /reviews`, `POST /uploads`, the wishlist, and saved designs under `/customizer/designs`. A refused request gets 403 `{ code: "role_not_allowed" }`. Chat, notifications, `/me`, the tailor's own routes and `support-email` are unchanged. Hiding the storefront in the UI would not have stopped a direct API call; this does.
- **One list decides what a tailor may open:** `resources/js/lib/tailorAccess.ts`. The router, header and footer all read it:
  - **Router:** `TailorScope` wraps every route in `routes.tsx` and sends a tailor anywhere else to `/tailor-dashboard`. That includes the landing page, the legal and help pages, and unknown URLs. It wraps everything rather than the storefront routes one by one, so a page added later is closed to tailors until someone adds it to the list.
  - **Header:** a tailor sees About and For Tailors, plus account, notifications and language. The marketplace menu, search, the bag and the cart drawer are not rendered for them.
  - **Footer:** a tailor is shown only links they can follow. Columns and the legal row with nothing left are hidden; the email-support and size-guide modals stay.
- **In-page links** that would only bounce to the dashboard are hidden for tailors: About's "browse the marketplace" / "join as a tailor", and For Tailors' "see our tailors" (×2) and "have a question".
- **Also fixed:** the mobile menu's account link said "Sign in" to people who were already signed in. It now says "My account" (`nav.myAccount`) for anyone signed in. For a tailor it is the menu's only link to their dashboard.

**Not changed:** admins and guests behave exactly as before. Orders, wishlists and saved designs that tailors created before this change stay in the database; the tailor just can no longer reach them.

**Verified:** 29 new feature tests. All 14 customer routes refuse a tailor, the gate lets a customer through, and the tailor's own endpoints still answer. Full suite: 124 passed. `tsc` clean, `eslint` clean, locales in sync. In headless Chrome, a tailor signed in through the real login form was redirected to the dashboard from all 22 storefront, info, auth and unknown paths tried; About, both For Tailors URLs and the dashboard stayed open. Header, footer and mobile menu were checked at 1280px and 390px, and a direct `POST /api/orders` from the tailor's session returned 403. A signed-in customer and a guest were checked on the same pages with no change. A normal tailor session produced no failed requests.

**Fixed after QA: a rejected tailor's only button went nowhere.** "Back to Home" linked to `/`, and `TailorScope` sent it straight back to the page it was on. A rejected tailor can do nothing while signed in, so the button now signs them out and goes to the homepage, and says so: "Sign out and go to the homepage" (`tailorDashboard.rejectedSignOutHome`). The wordmark on the pending and rejected screens, and the "Back to Home" on the post-registration pending screen, now link to `TAILOR_HOME` directly instead of relying on the redirect. Verified in Chrome at 390px: the rejected tailor lands on `/` as a guest with their user and token cleared, and the button is brand wine at rest.

**Decided after QA:** the legal pages stay readable. `/terms`, `/privacy` and `/refund-policy` are in `TAILOR_PAGES`, because tailors agreed to these terms when they registered; the footer's Legal row comes back for them automatically. Help and Contact stay closed to tailors. Their home stays the dashboard, not `/partners`: QA had assumed the For Tailors page, but that page is written to recruit, not for a tailor who has already joined. Verified in Chrome: a tailor opens all three legal pages, is still redirected from `/help`, `/contact`, `/marketplace` and `/`, and the footer offers About, the dashboard and the three legal links.

## 2026-09-24 — Customers choose how to verify: email or SMS

**What was done:** A customer registering now picks where their verification code goes, email or SMS. Email is still mandatory either way, because it is the only channel a customer is reached on afterwards. The phone number is used for that one code and nothing else.

- **API:** `POST /api/register/initiate` takes `verify_via: "email" | "phone"`. It is required for customers and excluded for tailors, who still always verify by SMS. The response's existing `channel` field says which one was used. Nothing else in the contract changed.
- **The chosen channel is the only channel.** `register/resend` refuses a `type` whose code was never issued (422). Without that, a phone-verified registration could have been switched to email halfway through, or the other way round. No schema change: the channel is whichever of `otp_email` / `otp_phone` is set.
- **"Everything else by email" already held.** Customer notifications go by email; the one SMS fallback, in `TailorRequestReceived`, fires only for a customer with no email, and that can no longer happen.
- **UI:** an email / SMS radio group under the phone field, with a line saying the phone is used only for this code. It is a real radio group, not a pair of `<Button>`s: the site-wide button rules turn every `outline` Button into an underlined text link, so a selected option could not be told apart. It follows the filter-rail chips (hairline border, filled `bg-brand` when selected), and arrow keys work natively. The verify step shows the channel the server reports, not the one the form asked for. Step 2 of the progress bar is now "Verification", not "Email".

**Fixed along the way: a tailor who filled in the optional email could not finish registering.** `verify-phone` and phone `resend` both rejected any registration with an email until that email was verified ("Email not yet verified." / "Verify your email first."). Those checks were left over from an email-then-SMS flow that no longer exists, and nothing sets `email_verified_at` any more. So the SMS arrived and the correct code was then refused. Both checks are gone, and phone `resend` now resets `phone_attempts` the way email resend already resets `email_attempts`.

**Also:** `phpunit.xml` sets `SMSOFFICE_KEY` to empty. The suite had been inheriting the real key from `.env`, so every test that registered a tailor sent a real request to the SMS gateway.

**Verified:** 7 new feature tests (both channels, the mandatory email, no channel switching on verify or resend, the tailor regression), full suite 95 passed. `tsc` clean, locales in sync. In headless Chrome against `artisan serve` (with SMS and mail sent to the log), the SMS path was run end to end: choose SMS, masked number shown, code read from the SMS log, entered, signed in and on the age step, no console errors. The radio group was checked at 390px and 1280px in both languages, with keyboard arrows switching the choice. The email path was covered by the tests but not clicked through in the browser.

**Production note:** the SMSOffice.ge balance read `0` today. Until it is topped up, every SMS is rejected, which now includes customers who choose SMS. The rejection is logged but not shown to the user, who is told a code was sent.

## 2026-09-24 — Merchant identity published, for Flitt's go-live review

**What was done:** Flitt's support thread lists five things the site must carry before merchant 4057819 can be switched from test to real payments. Three of them were about who the merchant is, and the site did not say. It does now.

- **`resources/js/data/company.ts`** holds the identification code, phone and email. They are facts rather than copy — the same digits in both locales — and a number that drifted between the footer and the terms would be worse than one that was missing. The legal name and the address genuinely differ by language and stay in `en.json` / `ka.json` as `company.legalName` and `company.address`. The email had been hardcoded in three places (`Footer`, `Contact`, and inside the `terms.s10b1` translation string); all three now read the constant, and `s10b1` takes `{{email}}`/`{{phone}}` by interpolation.
- **A merchant details block on `/terms`** — registered name, identification code `406562376`, registered address, phone and email, as a labelled definition list above the numbered sections. This is what a card scheme actually asks for: a shopper has to be able to identify and reach the seller without going through their bank.
- **Delivery terms where a reviewer will look.** They existed only in Help and the FAQ. Section 5 is now "Orders, Payments and Delivery" and carries three more clauses: that Flitt processes cards and Kere never receives them, the 7–14 business day build with 21 for complex work and delivery across Georgia, and that cost and timing are confirmed before production while refunds fall to the Refund Policy. Extending section 5 rather than inserting a new one avoids renumbering 6–10 in both locales.
- **Contact and footer carry the details.** `/contact` gains a phone row beside the email, and its location row now shows the registered address rather than `contact.locationValue`, which was "Tbilisi, Georgia" — a city, not an address. That key is now unused and is deleted from both locales. The footer carries name, code, address, phone and email, so the answer to "who did I just pay" does not require opening a legal page.

**The VISA/MC marks are now real artwork**, replacing the words `VISA` and `MC` in 10px text beside a generic Lucide card icon. Both were supplied as stock downloads and neither was usable as it arrived:

- **The Mastercard file had no transparency at all.** Its name says `transparent-background`, but every one of its 640,000 pixels is opaque and the corners alternate `#ffffff` / `#ebebeb` — the checkerboard is *painted into the image*. Dropped into the footer it would have rendered as a grey chequered tile, on the page a card reviewer opens first. `sharp`'s `trim()` finding nothing to cut across the full 800×800 is what gave it away. Recovered by flood-filling from the border through connected background only: knocking out every white and near-white pixel would also have eaten the white "MasterCard" lettering, but the circles enclose it, so a border-seeded fill stops at the artwork. 70% of the canvas came away and the lettering survived.
- **Both were the wrong size for their job.** Visa arrived as a 3840×2160 canvas — 29% artwork, the rest empty — which at footer size would have rendered a tiny mark adrift in its own padding. Trimmed on alpha and resized to 64px tall (2× the rendered height, for retina), they are 198×64 at 8.7 KB and 106×64 at 9.2 KB, down from 30 KB and 212 KB.

Served from `public/assets/payment/`, not the `garments/Logos/` folder they were dropped into — that directory is garment photography, and these are neither.

**Both marks were replaced with current artwork the same day** (2026-09-25), which is what removed the one real objection a reviewer could have made. Mastercard is now the post-2016 symbol — two flat interlocking circles, no lettering — rather than the retired "MasterCard" mark with the stripes, and Visa is the 2021 wordmark rather than the 2006 blue-and-gold flag. Both arrived as genuine RGBA this time, so they needed only the same trim-and-resize as before: 198×64 at 7.2 KB and 102×64 at 2.9 KB. The footer's intrinsic `width` moved 106 → 102 with the Mastercard's new aspect ratio, so the reserved box still matches the image and nothing shifts as it loads.

**Verified:** `tsc` clean, `eslint` 0 errors, `vite build` clean, locales in sync at 1562 keys each with no orphans, and every new string confirmed present in the built bundle in both languages. No hardcoded email or phone number remains anywhere in `resources/js` outside `data/company.ts`. **Not verified:** no browser pass — the merchant block's layout at 390px in particular wants an eye.

**Noticed while editing the locale files:** `quickBuy` and `applyFilters` were each declared twice under `marketplace` in both `en.json` and `ka.json`. JSON parsing keeps the last, so the earlier pair had never rendered — in `ka.json` they held different text, so the dead one was visibly wrong copy. Both duplicates are gone and the rendered value is unchanged. A stray `},` at column 0 closing `productDetails` is also indented properly now.

## 2026-09-23 — A step with nothing to choose is not a step

**What was done:** The wizard now shows only the steps a garment actually asks. `ad316aa` derived availability from photography, which left the women's T-shirt with one fit and one length — so step 02 was a page the customer could only agree with, and the five-step flow was wearing steps it no longer had questions for. A step is dropped when nothing on it can be chosen.

- **"Nothing to choose" means no real choice, not no options.** `1f773ea` deliberately offers a settled attribute as a tile rather than stating it as a fact, and that stands: a lone attribute sitting beside a genuine question still renders as the tile the customer is on. The test is per *step* — `liveStepsFor()` keeps 02 and 03 only while some attribute there has more than one option, and keeps 04 only while the list it actually renders (colours when there are any, otherwise fabrics) holds more than one tile. 01 and 05 always ask something and always stand.
- **Nothing is lost by skipping.** `useCustomizer` already defaults every attribute to its `is_default` option, so the configuration is complete whether or not the step was shown, and the review sheet names every attribute before the customer orders. A settled attribute is confirmed at review rather than asked about twice.
- **`RailStep` carries its `index`.** The rail used a step's position in the array as its number in the flow, which stops being true the moment the array is sparse. It now carries the index explicitly; the progress line measures position within the steps being shown, so it still fills end to end.
- **Navigation follows the skips.** Continue and Back move to the next and previous live step rather than `step ± 1`, and Continue names the step it will actually reach. An effect walks the customer off a step that has gone — which is a real case, not a defensive one: `DesignerApp` lands on 02 when a garment is named in the URL, and swapping garments can settle the step already underfoot.
- **Derived, not duplicated.** `liveStepsFor()` is a module-level pure function over `(layerCategories, colorCount, fabricCount)`, memoised in the component, so render and the repositioning effect read the same answer and the effect's dependency list is honest — no `exhaustive-deps` suppression.

**Verified against the live catalogue**, driving `/api/customizer/products/{slug}` for every garment and running the predicate over the real payloads: T-shirt `fit(1) length(1)` → 02 dropped, `neckline(1) back-design(1) sleeves(8)` → 03 kept with the two settled attributes still shown beside the sleeve choice, giving 4 steps. Men's Short-Sleeve Tee, Sleeveless Tank and all four trousers carry one style option and no shape attributes → 02 and 03 both dropped, giving an honest 3 steps of garment, colour, review. Every garment keeps a colour step (8–24 colours), so nothing collapses past three. `tsc` clean, `eslint` 0 errors, `vite build` clean, `php artisan test` 88/88. **Not verified:** the project has no frontend test runner and no browser automation here, so this is the logic exercised against real API data, not the rendered component — the rail's progress line and the repositioning still want an eyeball.

## 2026-09-22 — Mariami's storefront redesign, imported without its removals

**What was done:** Took the design pass from `origin/mariam-changes` (79 files, ~4.4k lines of churn) onto `main` under one rule: import the design, keep every function it would have removed, accept the functions it adds. Her branch forked at `273ba0a`, three commits behind `main`, so a straight merge would also have reverted the newest customizer work.

- **Imported wholesale (design only):** `app.css` (the bulk of the redesign — a warm `--store-*` storefront palette), `ui/button.tsx` (`bg-primary` → `bg-brand`, plus `data-kere-button`/`data-variant`/`data-size` hooks), `ui/dialog.tsx`, both locale files (+48 keys, en/ka verified key-for-key at 1551 each), the tailor dashboard components, and ~40 pages. New components `BrandStorySection`, `ProductImage`. `eslint.config.js` gains `scripts/**/*.mjs` to the node globals, which `main`'s `import-studio-drop.mjs` needed.
- **Functions kept from main (her branch removed them):** the `NewsletterPopup` — she had stubbed the whole component to `return null` and dropped it plus `JoinSection` from `Landing`; both are restored and rendered. The designer's footer **Back** button. The stage caption system (`caption` state, `stageEyebrow`/`stageTitle`, and `StagePanel`'s `eyebrow`/`title` props), re-sited into her new sticky preview panel — desktop only, because her phone stage is a 34vh strip with no room for it. The adaptive light/dark navbar (`isDarkElement` luminance probe, `updateTone`, `data-nav-theme`), grafted onto her new `.store-header` with a matching `[data-nav-tone="dark"]` rule, since her header was single-tone.
- **Reverted revert:** her `attributeGroups` predates `1f773ea` and would have dropped `.filter(attribute => attribute.options.length > 0)`, putting empty attribute headings back. Main's version is preserved.
- **Functions accepted (additive):** the **wishlist** — `wishlist_items` table (composite unique, cascade delete), `WishlistController` scoped to `$request->user()`, three routes behind `auth.bearer`, `/wishlist` page. The consent banner's **preferences** panel. The designer's `changingCategory` progressive disclosure and scroll-into-view. `ProductController`'s `customizable` filter and category search, with `StorefrontSearchTest` covering both.
- **Bugs fixed in her work:** `User::wishlistProducts()` was never written, so all three wishlist endpoints would have thrown `BadMethodCallException` — every one of them a 500. Added the `belongsToMany`. The consent banner's new close button called `setVisible(false)` and recorded nothing, which is not a decision and would have re-prompted on every load; it now declines. The cart drawer's checkout button lost `w-full` and would have shrunk to its text. Her duplicate `skeletons/ProductCardSkeleton` (generic slate, `rounded-xl`, 3:4) replaced the purpose-built warm `--kd-*` 4:5 one on the marketplace grid — the duplicate is deleted and the original restored. A raw `<button>` for "change category" is now `<Button variant="link">`, and the product-grid stagger is back to the spec's `0.5`.

**Verified:** `tsc --noEmit` clean; `eslint` 0 errors (7 warnings, all pre-existing in untouched files); `vite build` clean at 2198 modules; `php artisan test` 84/84. Wishlist exercised over HTTP end to end — 401 unauthenticated, 201 on add, idempotent on repeat, 200 with payload on read, 200 on delete, empty after. Relation and the `withAvg`/pivot-ordered index query confirmed in tinker. **Not verified:** no browser pass — there is no browser automation in this project, so the visual result of the redesign is unconfirmed.

**Known follow-up:** `Navigation.tsx` now emits `.store-header`, so the `.kere-site-header` blocks in `app.css` (~100 lines around 602–698 and 1328–1329) are dead. Left in place rather than deleted without a browser to confirm nothing still matches them. Her `AnimatedNavText` removal was not reverted — her `.store-desktop-nav` carries its own hover treatment and the old font-size growth would fight it. Several raw styled `<button>`s remain in her CSS-class-driven markup (`market-filter-chip`, `cookie-close`, `store-icon`), which is a §25 exception her approach introduces wholesale.

**QA round — two fixes.**

- **The selected tile collapsed, because brand colour was being read as "this is a CTA".** A rule in `app.css` sized actions to their labels — `width: fit-content !important; flex: 0 1 auto !important` — off a selector list that included `:is(button, a)[class~="bg-brand"]`. `OptionTile` wears `bg-brand` when selected, as a fill and nothing more, so the selected tile shrank to its text while its siblings stayed at full column width: Cap 52px against 395px. That is precisely what `1f773ea` had set out to stop. The clause is removed; `[data-kere-button]` was already in the same list, so every real `<Button>` keeps its sizing and the fill goes back to meaning fill. The blast radius was wider than the designer: every selected tab, filter chip and toggle in the app wears `bg-brand` too — `DesignCanvas`, `AddProductModal`, `OrdersList`, `AdminDashboard`, `CustomizerAdminPage`, `ProductCustomization`'s size row — and each was collapsing on selection. Nothing depended on the clause: every `<a>`/`<Link>` using it is already `inline-block` or `inline-flex`, and no raw element pairs it with `w-full`. The `bg-[#631e26]`/`bg-[#6F1D24]` clauses are hex-specific, sit on genuine CTAs, and are left alone.
- **The public catalogue was publishing tailors' personal data.** `/api/products` needs no authentication and eager-loaded the whole `tailor` relation, so an unauthenticated request returned `email`, `phone`, `workspace_address`, `legal_status`, `business_type`, `date_of_birth`, `approval_status`, `is_suspended` — and, for a tailor who is a minor, `guardian_name`, `guardian_email`, `guardian_phone` and `guardian_relationship`, which are a third party's contact details. The relation hole predates this work, but `f2f1d7e` moved address, phone, legal status and DOB into `$fillable` and so into the payload, and `WishlistController` inherited the pattern. Fixed with `User::PUBLIC_TAILOR_COLUMNS`, an allowlist applied to all four catalogue load sites (`ProductController::index`, `::show`, its related query, and `WishlistController::index`). Selecting rather than hiding is deliberate: `$hidden` cannot be used, since these are fields the owner's own screens legitimately read, and a column added to `users` later is now private by default instead of public by accident. The admin and customer-order paths are untouched — `AdminDashboard` is the only screen reading `tailor.email`/`phone`, and it goes through `AdminController`.
- Marketplace's two `duration: 0.15` popover transitions moved to `0.2`, matching the modal/disclosure micro-interactions already in the codebase.

**Verified:** `CatalogueTailorPrivacyTest` added — four cases covering the list, the single product and its related products, an authenticated wishlist read, and that the storefront still receives `bio`/`specialty`/`years_experience`/`tailor_name`. Confirmed as a real guard by reverting the allowlist and watching the two catalogue cases fail, then restoring. Suite now 88 passing. Leak closed and re-checked over HTTP on all four endpoints: the tailor object is down to the ten allowlisted columns with no sensitive field present. `tsc`, `eslint` (0 errors), `vite build` all clean.

**Still open from QA, not addressed here:** object-storage's `private/` prefix is enforced by bucket and domain configuration rather than by code — on R2 a per-object `'visibility' => 'private'` is a no-op, both disks point at one `R2_BUCKET`, and the seven `UploadStorageTest` cases run against `Storage::fake` on the local disks, so they cover the fallback rather than the object-storage behaviour. Nothing in `app/` or the frontend ever reads `id_document_path`, so today verification means opening the bucket by hand. Separate buckets, or a signed-URL-only custom domain, would make the property hold in code; that is an infrastructure decision, not a patch. Product image URLs are still persisted absolute, so changing `APP_URL`/`R2_PUBLIC_URL` breaks stored rows. A selected tile also picks up the CTA hover colour on hover (`--store-button-hover`) from a second, colour-keyed rule — cosmetic, same root pattern, left for a browser pass.

## 2026-09-22 — A settled attribute is offered, not stated

**Every attribute is a row of tiles again, including the ones with a single option.** Filtering the catalogue to the photography collapses Fit, Length, Neckline and Back Design to one value each on the T-shirt, and those four were being stated as facts under "this garment" instead of offered. On the page that read as a step whose choices had failed to load, and it left the customer no way to confirm the cut by clicking it. They are tiles again — already selected, still clickable — so a step reads the same way the whole way down.

- **Nothing unavailable came back.** The catalogue is still filtered to what the photographs cover; this changes how a settled attribute is drawn, not what is in it.
- **A lone tile sits at one track width** rather than stretching the column: `auto-fill` in place of `auto-fit`, so it is the size of every other tile instead of a bar of its own kind. At phone width the track is the full column, as it is for every tile.
- `SpecList` and `designer.groupThisGarment` are gone from the component and from both locales. A component kept for a case that no longer exists is the next person's puzzle.
- An attribute filtered down to no options at all is dropped rather than drawn as a heading over an empty row.

**Verified in a real browser** (headless Edge over CDP, Georgian, 1440px and 390px): Shape offers Fit → Body-Fitting and Length → Cropped as selected tiles that take a click, Details offers Neckline, Back Design and all eight sleeves, and no `<dl>` remains anywhere in the flow. The colour step is unchanged at 23 swatches in four columns. No horizontal scroll at 390px, no console errors, typecheck clean, locales in sync at 1512 keys.

## 2026-09-22 — The designer offers only what it can show

**Bell and Balloon join the T-shirt.** Two more sleeve constructions arrived in the Fitted drop — Balloon in 23 colourways, Bell in 14 — taking the tee from six sleeves to eight and the derived set from 540 photographs to 688, every colourway of every sleeve carrying all four angles.

- **The designer picked them up without a code change.** Availability is read off the photography, so the two new sleeves appeared in the customiser the moment they were seeded — which is the whole point of deriving it rather than listing it by hand.
- **The importer's strictness earned itself twice.** It refuses any folder name it has not been told about, and refused twice here: once for the two new sleeve shapes, once for the back design they file under. Both are one line, and the alternative is a garment quietly filed as something it was never shot in.
- **Colour folders are matched case-insensitively now.** The Bell shoot files Camel as `camel` where every other shoot capitalises it; under the old exact match that colour would have thrown, and under a looser rule it would have gone missing from the garment without a word.
- Two frames carry typos in their view suffix — `Rigth`, `Lefy` — and land correctly regardless, because the view is read from the numbered prefix. A stray `Brown` folder nested inside `Black` holds one frame byte-identical to the one already filed correctly, so nothing is lost by the importer skipping it.

**Verified:** 688 seeded photo references, none broken, 4.0 views per colourway across all eight sleeves. In a real browser the Details step offers Sleeveless, Cap, Wide, Dropped Shoulder, Oversized, Puff, Bell and Balloon, with Short, Elbow, Three-quarter, Long and Bishop still absent, and no console errors. 82 tests green.

**What was done:** The customiser listed everything the catalogue could describe, not everything it could make. A customer browsing women's tops chose between 25 garments, 23 of which had never been photographed, and a T-shirt offered 38 options of which 6 existed — so finding the few real ones meant discovering the rest by elimination. Both are now filtered to what the photography actually covers.

**Availability is read off the photographs, not maintained by hand.** A photographed option is available by definition. Every other attribute takes its values from what those photographs *depict* — each shot records the rest of the cut it captured, so a tee shot body-fitting and cropped says so, and the fits and lengths it was never shot in are not offered. Nothing needs updating as the shoots grow: a garment reappears the day it has a photograph.

- **Garments with no photography are not listed.** Picking one used to mean specifying it in full before the canvas admitted it had never been shot — a dead end the customer had to walk into to find. The women's designer is honest about being small rather than broad and empty.
- **An attribute with one real value is stated, not asked.** The T-shirt's photographs are all one cut, so Fit, Length, Neckline and Back Design each collapse to a single choice; they now read as facts under "this garment" instead of rows holding one tile, which asks a question with one answer and looks half-loaded besides.
- **Silence is not absence.** An attribute no photograph mentions is left whole — the rule withholds what it knows to be unavailable rather than everything it cannot confirm.

**Verified in a real browser** (headless Edge over CDP, Georgian): the Shape step reads `ეს ნაწარმი — Fit: Body-Fitting, Length: Cropped` with nothing to pick, Details offers the six photographed sleeves and states Neckline and Back Design beneath them, and none of the eighteen unavailable option names appears as a control anywhere in the flow. The API offers 2 women's garments and 7 men's, against 25 and 7 before. No console errors; 82 tests green; locales in sync at 1513.

## 2026-09-18 — Uploads survive a deploy

**Uploads move to object storage, because the container does not keep them.** Railway replaces the container on every release, so a file written to its own disk is gone by the next deploy. That was survivable while it only cost product photos; it is not survivable for the identity document a tailor is verified against, which could be uploaded on Monday and gone on Tuesday without anyone noticing it had been.

- **Two disks over one bucket**, because the two kinds of file want opposite things. `uploads` is public and answers with the bucket's own hostname, so product photos come off a CDN instead of through PHP. `documents` is private, lives under a `private/` prefix, and hands out no URL at all.
- **Nothing in the code names a disk.** `filesystems.uploads_disk` and `filesystems.documents_disk` resolve to object storage when `R2_BUCKET` is set and to the local disks when it is not, so a laptop and a test run behave exactly as they did before and production behaves as it should. URLs are asked of the disk rather than assembled from `APP_URL`, which is what lets the same call return `/storage/...` locally and a CDN URL deployed.
- **Cloudflare R2** by default — S3-compatible, so the driver is `s3` and any other provider works by pointing `R2_ENDPOINT` elsewhere. R2 charges nothing for egress, which matters for a site that mostly serves images. `league/flysystem-aws-s3-v3` added, pinned to `^3.0`.
- **Old files are not migrated.** Anything already uploaded keeps the URL it has; on a deployed container most of those files are gone already, which is the problem being fixed rather than one being introduced.

**Verified:** with no bucket configured the disks resolve to `public`/`local` and a product URL still reads `http://127.0.0.1:8000/storage/products/x.png` — byte-identical to the previous behaviour. With a bucket configured they resolve to `uploads`/`documents` and the same URL reads `https://cdn.example.com/products/x.png`, with documents private under `private/`. Seven tests cover both sides of that switch, the private document answering with no URL, a re-upload replacing rather than duplicating identity papers, and the S3 adapter actually being installed — which otherwise fails at runtime rather than at deploy. Suite 82 green.

**Still to do:** set the five `R2_*` variables in Railway. Until they are set the app runs exactly as it does now, losing uploads on each deploy — the fallback is deliberate, so a missing bucket degrades rather than breaks, but it is not a state to leave production in.

## 2026-09-17 — Customer registration asks how old you are, and means it

**What was done:** Customer sign-up follows the four screens the spec lays out — account, verify, age, terms — and the two new ones do something rather than collect a claim. Someone under sixteen is refused. Someone sixteen or seventeen registers, but cannot order until a parent or legal guardian confirms by following a link sent to their own email.

- **Age is asked as a date, not a checkbox**, per the spec: three day/month/year fields, validated as a real date — the 31st of a thirty-day month is refused rather than rolled forward — and the guardian block appears only once the date says it should.
- **The guardian section is required exactly when the age calls for it, and dropped otherwise.** An adult who posts guardian details anyway has them dropped: there is no reason to hold a third party's contact details against a grown customer's account.
- **Consent is a link, and the link is a secret.** The token is generated once, emailed to the guardian, and stored only as a SHA-256 hash — a database dump cannot be used to consent on a child's behalf. Confirming spends it: a consent link that still works after use is a consent link that replays. The route is public, because a guardian has no account here and should not need one to answer a question about their own child, and a guessed token is answered exactly like a spent one.
- **The restriction is derived, not stored.** `User::mayPlaceOrders()` reads the answers — terms accepted, and consent recorded where the age requires it — rather than a flag that could drift out of step with them. `approval_status` was deliberately left alone: it means "an admin vetted this tailor", and borrowing it would have put every customer into the tailor approval queue.
- **One gate, at the only door.** The check sits in `OrderController::store` before it branches to marketplace, custom or remodel, so a fourth kind of order cannot quietly miss it.
- **Passwords now need a digit** as well as eight characters — on the client and in `Password::min(8)->numbers()`, since the form is not the only thing that can post. This applies to tailors too: one policy on a shared endpoint beats two.

**A regression this nearly shipped with.** The order gate reads `terms_accepted_at`, and every customer who registered before this existed had none — all four of them would have been locked out of ordering the moment it deployed. Caught by the existing payment tests failing, which is what they are for. A migration backfills their acceptance: they did agree to the terms of the day, the old form simply never recorded when. Their date of birth stays null rather than invented — an unknown age reads as "no guardian needed", which is the same answer the old flow gave them, and a made-up birthday is a worse record than an absent one.

**Verified against the running server, not only in tests:** a real account was registered through `initiate` → `verify-email` → `profile`, and refused an order at each stage it should be — `registration_incomplete` before the profile step, `guardian_consent_pending` after it as a seventeen-year-old. **In a real browser** (headless Edge over CDP, Georgian) the guardian page reads `ეთანხმებით, რომ Nino Minor გამოიყენებს Kere-ს?`, confirming turns it to `გმადლობთ — დადასტურებულია`, the restriction lifts, the token is cleared, and the link then answers 404. No console errors. Twenty-five tests cover the rules themselves — the age floor, the guardian requirement, the hash-only token, the spent link, and the gate at both stages. Suite 75 green, typecheck clean, locales in sync at 1512 identical key paths.

**Also fixed here:** customer registration had the same English-leak as the tailor form — Laravel's validation prose rendered straight into a Georgian page. It goes through the same code mapping now.

**A guardian who never got the email no longer strands the account.** The consent link was sent once and, if it failed or the address was mistyped, there was no way back — the account simply stayed restricted with nobody able to do anything about it.

- **`POST /api/register/guardian-consent/resend`** sends it again, and takes a corrected `guardian_email` while it is at it, because a typo is the likeliest reason the first one went nowhere. Own throttle bucket at three per ten minutes, since every call sends mail.
- **Asking again retires the previous link.** Minting is one method now, and it overwrites the stored hash, so there are never two live links to one child's account. A test holds that: the first link 404s as soon as the second exists.
- **The customer is told why ordering does not work.** A banner on their dashboard names the address the link went to and offers the resend. It reads `may_place_orders` and friends from `/api/me` rather than the stored auth user, because consent is given on the adult's device and the copy in sessionStorage would never hear about it.
- **The admin user list marks who is waiting.** Nothing else in that row would show it — the account is not suspended, and `approval_status` belongs to tailors. The guardian's own details stay out of the list: it is a queue to act on, not a place to read a child's family's contact details.

**Verified:** 21 tests on this flow, 71 across the suite, typecheck clean, locales in sync at 1511 identical key paths.

**QA round — a throttle keyed on the wrong thing, and a consent gate a minor could walk around.**

- **Every authenticated rate limit was per-IP, not per-user.** `BearerTokenAuth` set the user resolver but did not implement `AuthenticatesRequests`, so Laravel's middleware priority never sorted it ahead of `ThrottleRequests` — the throttle ran first, found nobody signed in, and keyed its bucket on the client address. Confirmed from the live cache: the key was `sha1('|127.0.0.1')`, not the user id. On any shared address — an office, a café, carrier NAT, which is ordinary in Georgia — customers spent each other's allowance, and the worst bucket was consent-resend at three per ten minutes: three sixteen-year-olds registering from one school network would block each other out of the only step that unlocks their account. The fix is the interface, which declares no methods and exists for exactly this ordering. The key is now `sha1(user id)`.
- **A sixteen-year-old could name their own email as the guardian's.** Nothing compared the two, so the consent link arrived in the child's own inbox and the control became a minor ticking their own box. Email consent is never airtight, but a link sent to the account asking for it is not consent at all. Both the address and the phone are now refused if they match the account's own, on the first submission and on the resend — which had to be closed too, or correcting the address becomes the way around the check.
- **Age is counted in Georgia, not UTC.** `APP_TIMEZONE` is UTC and Tbilisi is four hours ahead, so between midnight and 04:00 the server's date is still yesterday: on the morning of an eighteenth birthday the form would hide the guardian fields and the server would demand them. `User::AGE_TIMEZONE` fixes where the counting happens, and the client now sends a rejected field back to the screen that asked it instead of showing "registration failed" about a question the customer never saw — which closes that dead end for every validation failure, not only this one.
- **The tailor form now checks for a digit** as the shared endpoint does. Without it a digitless password passed the form, walked the tailor through all three pages, and bounced back with "check this field" and no clue what was wrong. Both placeholders say "8 characters, 1 number" now.
- **`CustomerProfileSteps` uses `<Button>`.** Four raw buttons in a new file had no "matches its surroundings" defence. They keep the white-on-dark palette through `className`, because the theme's own primary and outline both vanish on that overlay — the component is there for the focus ring, the disabled handling, and having one place to change a button, and it still gives all three.

**Verified:** the throttle key before and after, from the cache table; self-consent refused live at 422 `guardian_contact_is_own`; age boundaries exact at 15/16/17/18 counted in Tbilisi. Twenty-five tests on this flow, 75 across the suite, typecheck clean, locales in sync at 1512 identical key paths.

**Still to do:** an admin can see who is waiting but cannot resend on the customer's behalf, and consent links do not expire.

## 2026-09-17 — Tailor registration asks what a tailor actually has to answer

**What was done:** The tailor sign-up form carried six fields — name, email, phone, password — and the partnership spec asks for twelve. The missing questions are in, and the form is a three-page wizard rather than a wall: *your details*, *your work*, *verification*, then the OTP step it already had.

- **New questions:** how they work (independent / atelier / small workshop / designer-tailor), workspace address, years sewing, legal status (natural person / individual entrepreneur / LLC / other), identification number, and the three mandatory consents — partnership terms, data processing, and that the information is true.
- **Experience gets no column.** The form asks it as a band because nobody answers "7" to *how many years*, but `years_experience` has been an integer on the profile since long before this form, shown publicly and editable by the tailor. Each band stores the lower bound of its range — 0, 1, 3, 5, 10 — which reads correctly, maps back to the band it came from, and leaves one field a tailor can make exact later instead of two that drift.
- **Both verification paths now build the user in one place.** Email and phone each had their own `User::create` with the same nine keys; a tenth applied to one and forgotten on the other is exactly the bug that shape invites, so `attributesFor()` is what both call.
- **A customer is asked none of it,** and that took a specific rule. `accepted` rejects a null rather than skipping it, so guarding the consents with `required_if` + `nullable` broke customer registration outright — reproduced against the running server before it was fixed. `exclude_unless:role,tailor` takes them out of validation entirely instead of validating an absence.

**Two of these are not for showing.** `national_id` and `id_document_path` are in the model's `$hidden`, and the tailor endpoints build explicit allowlists, so neither leaks by having been added — two tests hold that in place, one on the serialized model and one on the public profile response.

**The identity document is uploaded after the account exists,** not with the form, and deliberately: the form is submitted before the OTP is checked, so accepting a file there would mean taking identity documents from anyone who can reach the endpoint, with no verified phone behind them and an orphan on disk every time a registration is abandoned. `POST /api/tailor/id-document` is authenticated, writes to the `local` disk — not served over HTTP — returns no URL because there is nothing anyone should be able to fetch, and deletes the previous document when one is replaced.

**The bank account the spec asks for is deliberately absent.** The document says itself that it belongs at the verification stage rather than the first screen, and there is nothing to pay out to before a tailor is approved.

**Verified in a real browser** (headless Edge over CDP, Georgian): all three pages advance in order — `ნაბიჯი 1 / 3 — თქვენი მონაცემები` through `3 / 3 — ვერიფიკაცია` — an empty page refuses to advance, page 2 carries its three fields and page 3 its two plus three consent boxes, and submitting with a box unticked stays on page 3 and shows `გასაგრძელებლად დაეთანხმეთ სამივე პირობას`. At 390px nothing overflows (scrollWidth 390 = clientWidth). No console errors. Against the running server: a tailor missing the trade questions is rejected field by field, each consent is required on its own, invalid enum values are refused rather than trusted, and a customer registers untouched. Eight tests, suite 47 green, typecheck clean, locales in sync at 1459 identical key paths.

**QA round — the English leak into a Georgian interface.** Laravel answers in English and the interface is Georgian by default, so a server message rendered as prose put one English sentence in the middle of an otherwise translated page. Reachable without tampering, because the failing checks are ones only the server can make: registering with a phone somebody already used showed "The phone has already been taken." under the field, and paying an order settled in another tab showed "This order is already paid." as the only English on the page.

- **The server sends a code now, not a sentence.** Every refusal in `PaymentController` carries one alongside its message, and the two registration failures a careful person still hits — a taken phone, a taken email — answer `phone_taken` / `email_taken` through Laravel's custom-message hook.
- **The client never renders a server string.** `lib/serverMessage.ts` maps codes to keys, and anything unrecognised falls back to the caller's own translated message rather than printing what the API said. That is the part that matters: an unmapped code degrades to a generic Georgian sentence, not to English.
- **A 409 now refreshes the list.** If payment is refused because the order moved — settled or cancelled elsewhere — the dashboard was still showing a Pay button inviting a second attempt. It reloads instead.

**Verified in a real browser** (headless Edge over CDP, Georgian): completing all three registration pages with an already-registered phone shows `ეს ნომერი უკვე რეგისტრირებულია.` under the phone field, rewound to page 1 where that field lives, with no English anywhere on the page. Four tests pin the codes — two on registration, one covering all four payment refusals. Suite 50 green, typecheck clean, locales in sync at 1466 identical key paths.

**Left alone, with reasons.** The new "back" button on the registration wizard is a hand-styled `<button>` where §25 asks for `<Button>`. Converting it alone would look worse, not better: `--primary` is the brand wine and `--input`/`--background` are the neutral theme tokens, while this page is hand-rolled in `#181818` on `#F3F2EF` — a `variant="outline"` button would render white-on-grey directly above the near-black submit button it sits with. The whole file wants one sweep (three raw buttons at HEAD, and a `duration: 0.45` that predates this work), which is a change to make deliberately rather than as a side effect. Also still open from the previous round: colour labels breaking mid-word in the designer, and the `useScroll` warning on the landing page.

**Still to do:** nobody can view a submitted document yet — an admin review screen, and a decision on how long identity documents are kept, are the follow-ups.

## 2026-09-14 — Flitt payment rails restored to the backend, wired but not yet switched on

**What was done:** The Flitt (flitt.com, ex-Fondy) card gateway is back in the backend — service, controller, routes, config and migration — behind an explicit go-live switch. Nothing in the customer-facing order flow changed: the merchant is still pending live approval, so this is the plumbing arriving ahead of the approval, not payments turning on.

**It was not written from scratch.** A complete implementation already existed on the `flitt-payments` branch (`738fe71`, 2026-08-11) and had never been merged — it branched off before the Mariam design merge and was left behind, not reverted. The backend is that work, restored and adapted, because it was good: ownership-checked token minting, an idempotent finalise, and an amount-and-currency check before an order is ever credited.

**A missing migration was the reason to look.** `orders` carries `payment_status`, `payment_id` and `paid_at` on this machine, but no migration created them: `2026_08_07_000003_add_payment_fields_to_orders_table` is recorded in the `migrations` table with **no file in the tree**. A fresh deploy or `migrate:fresh` would have produced an `orders` table without them, and the first payment would have failed on a missing column. The file is restored under its original name, so this database correctly skips it as already-run while a fresh one gets the columns.

**What is wired:**

- **`App\Services\FlittService`** — mints a checkout token (`POST /api/checkout/token`), reads order status (`POST /api/status/order_id`), and builds/verifies the signature: `sha1(secret | non-empty params sorted by key, joined with '|')`, excluding `signature` and `response_signature_string`. Amounts go out in tetri, currency GEL.
- **`App\Http\Controllers\Api\PaymentController`** — `pay` (token for an unpaid marketplace order the caller owns), `verify` (client-driven re-check, authoritative on its own so checkout settles where a webhook cannot reach), and the public `callback` webhook. `markPaid` is idempotent, refuses to credit an order that is no longer `unpaid` (a late payment on an expired order is logged for a human, not silently resurrected), and checks the paid amount and currency against our own record before the order moves.
- **Routes** — `POST /api/orders/{id}/pay` and `/verify-payment` behind `auth.bearer` in their own `api-payments` bucket (40/min, because `verify` is polled every few seconds while the card form is open and would otherwise starve against the 10/min write limit); `POST /api/payments/flitt/callback` public on `api-flitt` (120/min).
- **Config** — `services.flitt.*`, env-driven. **Credentials have no defaults**, which is the one deliberate departure from the restored version: it fell back to Flitt's shared public sandbox merchant, and that is convenient right up to the deploy where `FLITT_SECRET_KEY` is absent and live checkout quietly signs with a sandbox key instead of failing. `isConfigured()` now refuses instead.
- **Tests** — `tests/Feature/FlittSignatureTest.php`, 10 cases pinning the signature: key ordering, empty values dropped, `signature` never signing itself, `response_signature_string` excluded, a forged amount rejected, a foreign secret rejected, nothing verifying while unconfigured, and tetri conversion free of float drift.

**What is deliberately not wired, and why.** The original commit *moved* the tailor notification out of order creation and into `markPaid`, so no tailor hears about an unpaid order. That move is correct and is not ported yet: while the merchant is pending, nobody can pay, so making payment the gate would simply stop tailors being notified at all. The same reasoning keeps `orders:expire-unpaid` out — scheduling a job that cancels unpaid orders when every existing marketplace order is `unpaid` and unpayable would cancel the lot. The frontend (`FlittCheckout`, `PaymentModal`, `PaymentComplete`) is still on the branch.

**The gateway id is not the order number, and that was a bug worth catching early.** Flitt refuses a second checkout token for an `order_id` it already holds — `1013 Duplicate order` — so sending `order_number` meant an order could be tokenised once and never again. A customer who opened checkout, closed the tab and came back would get a 502 from `pay` and could never pay that order: exactly the "resume payment" path the original branch advertised. Each attempt now takes its own `<order_number>_<random>` reference (`beginAttempt`), the latest is stored on `orders.payment_reference` because a status query has to name one, and the callback resolves by the reference the gateway quotes rather than the one we last stored — so a payment finished in a stale tab after a retry still lands on the right order instead of being dropped. Order numbers are `<PREFIX>-<8 uppercase alphanumerics>` and contain no underscore, which is what makes the separator safe. Verified against the live sandbox: the order that had returned 1013 tokenised three times in a row, with a distinct reference each time.

**Test mode now works from the website, not just from a console.** The customer side of payment is wired: unpaid marketplace orders carry an "awaiting payment" chip and a Pay button on the customer dashboard, which asks `/api/orders/{id}/pay` for a checkout URL and follows it; `/checkout/complete` is where the gateway returns them.

- **Hosted redirect, not the embedded form.** The original branch mounted Flitt's card fields inside the page, which forces an HTTPS origin and therefore a tunnel for any local testing. Sending the customer to Flitt's own hosted page instead drops that requirement entirely — the gateway is on its own HTTPS domain — so test mode runs on plain `127.0.0.1` with no cloudflared. The embedded form remains the nicer end state; it is not the thing to be blocked on now.
- **The checkout URL is built server-side** (`FlittService::checkoutUrl`) and returned by `pay`, so the gateway's address has one home and the client only follows where it is sent.
- **The completion page does not believe itself.** The order is paid because the gateway says so, not because a redirect landed, so the page calls `verify-payment`, which asks Flitt directly. That answer can lag the redirect, so a `pending` reply is retried five times at two-second intervals before the page settles on it — telling a customer their payment did not go through when it did is the one outcome worth spending ten seconds to avoid. Unauthenticated it says the status is unavailable and to sign in, rather than implying failure.
- **`payment_status` is now exposed** on `/api/customer/orders`; it is optional in the client type, because orders placed before card payment existed do not carry one.
- **`APP_URL` was pointing at a dead tunnel**, so the gateway was redirecting customers to `DNS_PROBE_FINISHED_NXDOMAIN` after a successful payment. Now `http://127.0.0.1:8000` for local work; production must set its own.

**Verified in a real browser** (headless Edge over CDP, Georgian locale): the dashboard renders five awaiting-payment chips and five Pay buttons across the five unpaid marketplace orders and none on the paid ones; clicking Pay lands on `https://pay.flitt.com/api/checkout?token=…`; the completion page for the paid order reads "გადახდა მიღებულია" with its order number. At 390px the page does not overflow (scrollWidth 390 = clientWidth). No console errors from our code — the only warning is the pre-existing `useScroll` one on the landing page. A full test payment was taken end to end on the sandbox merchant: ₾60, `payment_id` 1014680713, card 444455XXXXXX1111, and the order moved to `paid`; verifying twice left `paid_at` unchanged, paying an already-paid order answers 409, and an anonymous call answers 401.

**Review round — two blockers and four highs, all closed.** Both blockers were on the HTTP surface rather than in the signing, which is exactly where there were no tests.

- **A cancelled order could still be charged.** `pay` guarded `order_type` and `payment_status` but never `status`, and cancelling writes `status` alone — so a cancelled order kept `payment_status: unpaid` and minted a live checkout token. Reproduced: 200 with a working checkout URL. Now guarded at both ends (`PAYABLE_STATUSES`, mirrored in the dashboard so the button only appears where the server will accept it), and cancelling an unpaid order writes `payment_status: expired`.
- **The public callback 500ed on a non-scalar field.** An `order_id` of `["a"]` reached the string cast in `signature()` and came back as an `ErrorException` with a stack trace — unauthenticated, at 120 req/min, on the one route whose stated contract is to always answer 200. `verifyCallbackSignature` now rejects anything non-scalar before it signs.
- **`expired` existed in the data and in no type.** Five rows were already `marketplace | cancelled | expired` while the migration comment and the TypeScript union both said `unpaid | paid | not_required`. Both corrected.
- **`not_required` was documented but never written.** Custom and remodel orders took the `unpaid` column default — seven rows — which the planned `orders:expire-unpaid` job would have read as "owes money" and cancelled wholesale. Written at creation now, with a backfill migration for the rows that already exist.
- **The callback did not check `order_type`.** `pay` refuses custom orders, so the gateway should never hold a reference to one, but the guard sat on one path and not the other. It sits on both now.
- **`markPaid` was read-then-write.** Harmless while the callback and the poll converge on the same state, but go-live step 4 moves the tailor notification into it and the race would then send two. It is a conditional update keyed on `payment_status = unpaid`, so exactly one caller wins.

Also closed: the reference is no longer stored before the gateway accepts it — a rejected token used to leave the order pointing at an attempt Flitt never saw, and every later status query then asked about an unknown order; a missing `currency` no longer passes the check that exists to catch it; the pay error renders in `text-destructive` rather than brand wine, which reads as informational; the result sits in an `aria-live` region; "Check again" cannot start overlapping retry loops; and a signed-out arrival — which a mobile 3-D Secure return into a new tab produces, since the token lives in `sessionStorage` — is offered sign-in instead of a dashboard link that bounces off the route guard.

**Fifteen controller tests added** (`PaymentControllerTest`), covering the surface that had none: ownership, each 409, both blockers, the amount and currency guards, order type on the callback, refusing to revive an expired order, and crediting twice leaving the first payment untouched. The suite is 34 green.

**Still open, by agreement rather than oversight:** a gateway outage and a decline are indistinguishable to the completion page, since `verify` answers `unpaid` for both; refunds and reversals have no path back and no state to hold one; and `payment_status` is spelled out in three places — migration comment, PHP guards, TS union — where one shared definition would be better.

**Payment moved into checkout, where it belongs.** Placing a marketplace order used to show "Order placed!" and redirect to the dashboard after three seconds, never mentioning money — the customer was told the order succeeded and had to discover for themselves that it was unpaid. Placing an order now goes straight to the gateway: `/api/orders` returns the new order's `id`, the client asks `pay` for a checkout URL and follows it.

- **The order survives a payment that will not start.** `openPayment` never throws and returns false instead; the order is already placed by then, and losing it to a gateway hiccup would be worse than an unpaid order. The customer lands on the same success screen, is told the payment page could not be opened and that the order is saved, and finds it on the dashboard with its Pay button — which is now the resume path rather than the only path.
- **`payment_status` is stated at creation** for marketplace orders rather than left to the column default, so the creation response carries it instead of `null`.

**Verified:** `POST /api/orders` returns `id` and `payment_status: unpaid`; `POST /api/orders/{id}/pay` on that fresh order returns a live `checkout_url`. The test order was removed afterwards and its reserved stock returned — 19 orders and 12 items, exactly as before. Typecheck clean, 34 tests green, locales in sync at 1427 identical key paths.

**The tailor now hears about an order when it is paid for, not when it is placed.** This was already wrong — the notification fired at creation, before any money — but moving payment into checkout made it acute: every customer who now reaches the card form and changes their mind leaves behind an order a tailor has already been told to start.

- **All three announcements moved**, not just the tailor's in-app one: the customer's `OrderConfirmation` email and the tailor's SMS-and-email `Notifier->dual` went too. Confirming an order the customer has not paid for tells them the wrong thing exactly as surely as it tells the tailor.
- **It hangs off the conditional update**, so the callback and the client poll racing each other cannot produce two "new order" alerts — the loser updates no rows and announces nothing.
- **Nothing in the announcement may throw.** The money is taken and the order credited by the time it runs; a mail server being down is not a reason to leave a payment unrecorded, so each channel logs its own failure and the others continue.
- **Custom and remodel are untouched.** They are `not_required`, settle offline, and have no payment to wait for — their notifications still fire at creation, as do the status-change and tailor-request ones.

**Five tests** (`PaymentNotificationTest`) pin the timing against a real order placed through the API: placing one produces no tailor alert; the signed callback that credits it produces exactly one; a callback arriving twice still produces one and leaves the first `payment_id` standing; and a payment that fails the amount check announces nothing. Suite is 39 green.

**Flitt go-live — the order these have to happen in:**

1. Live approval clears in portal.flitt.com; regenerate the Payment key and Credit private key, since the test pair has been on screen.
2. Put `FLITT_MERCHANT_ID` and `FLITT_SECRET_KEY` in the production environment. There is no fallback — a missing key fails the payment rather than mis-signing it.
3. Port the frontend from `flitt-payments` and re-point it at the current designer, which has been rewritten as a five-step wizard since that branch.
4. Move the tailor notification from `OrderController::storeMarketplaceOrder` into `PaymentController::markPaid`, so a tailor is alerted once, on payment.
5. Port `orders:expire-unpaid` and schedule it — only after step 4, and after deciding what happens to the marketplace orders that are already `unpaid`.

**The card form needs HTTPS.** Flitt's card-field iframe rejects `http://` origins, so the embedded form cannot be exercised against `127.0.0.1` — local testing needs a tunnel (`cloudflared`/`ngrok`) with `APP_URL` pointed at it. The stale `APP_URL=https://…trycloudflare.com` sitting in `.env` is a leftover of exactly that.

**Verified:** all three routes register; `pay` and `verify-payment` answer 401 unauthenticated; the callback answers `{"status":"ignored"}` with **200** to both an unsigned and a forged-signature payload — 200 because a non-2xx puts Flitt into a retry loop over something retrying will never fix. `FlittService` returns null rather than signing while unconfigured. 10/10 signature tests pass, `php -l` clean on every touched file. **Not verified:** a real token round-trip against the gateway, which needs the Payment key pasted into `.env`, and the embedded card form, which needs the HTTPS tunnel.

**The ledger had a second hole, now closed too.** `2026_08_24_000001_retire_style_and_sleeve_fit_layers` was recorded as run with no file for the same reason. Restored from `4f6355c`. Its cleanup is now redundant — the seeder retires unseeded attributes on every run — but a migration is a ledger entry before it is a script: with the file absent, `migrate:status` listed a phantom and any `migrate:rollback --step` reaching batch 28 would have thrown on a missing class. Both directions are now consistent, nothing pending.

**Proved rather than argued:** migrating a throwaway database from empty produces `orders` with `payment_status`, `payment_id` and `paid_at`, and the restored layer migration runs clean (it no-ops on an empty schema, by design). Before this, that same run produced an `orders` table with none of the three.

## 2026-09-13 — The Fitted drop: Sleeveless and Puff completed to 23 colourways and four angles

**What was done:** The 343-file "01. Fitted" studio drop was imported into the women's T-shirt customiser. Sleeveless goes from 11 colourways to 23 and gains a left view it never had; Puff goes from 13 to 23. Every photographed sleeve now carries all four angles for every one of its colourways — 540 photo references, none broken — which had not been true before.

**The drop was the full version of a sample already in the tree.** The 2026-09-10 `drive-download` import turned out to be a subset of this same shoot: its sleeveless frames are pixel-identical to the new ones (mean absolute difference 0.00 over a 64×64 signature, against 1.94 for two genuinely different sleeves). Nothing about that import was wrong — it was 22 of the 115 frames the shoot actually contains.

- **New `scripts/import-studio-drop.mjs`.** The drop arrives as a nested tree spelling each axis out in prose (`01. Fitted/01. Above the waist/01. Crew Neck/01. Sleeveless/01. Plain Closed Back/12. Blush Pink/…`), which `prepare-tshirt-photos.mjs` cannot read — it wants the flat `<fit>_<length>_<neckline>_<back-design>_<sleeve>_<colour>_<view>.png` masters. This script is the step between. It takes the sleeves to import as arguments, so Cap could be left alone, and throws on any folder name not in its maps rather than guessing — a silently mislabelled frame is a garment photographed as one option and sold as another.
- **View comes from the numbered file prefix, not the suffix.** The suffix is not dependable in this drop: Front appears as `Front`/`Fron`/`Fr`/`F`, Back as `Back`/`Ba`/`Bk`/`B`/`ba`, one three-quarter is `3,4`, one file puts the colour last (`…_Front_Off-White.png`), and four Turquoise frames carry no view at all. The prefix agreed with the suffix on every one of the 343 files wherever the suffix could be read at all, so it is the key. Three `…(1).png` frames were checked before being dropped — all byte-identical to their pair (diff 0.00), unlike the 2026-08 puff/black duplicate, which was a second *left* view.
- **Cap was deliberately not imported.** This drop ships 22 cap colourways against the 23 already in the tree, and its cut is the closest match to what is already there of any pair measured (normalised difference 1.25, where cap-vs-puff within one shoot is 3.63). Importing it would have cost Blush Pink and bought nothing.
- **Hexes are sampled, not picked.** `prepare-tshirt-photos.mjs --hexes` reads the derived set back and prints them, which is what the seeder docblock already claimed happened. The sample is the modal colour of the garment's core — middle 40% across, 45–80% down — because the neckline, hem and sleeve edges carry shading and the white sweep. On the two sleeves it generated it is exact by construction — every one of the 46 seeded hexes re-samples at Δ=0. Held against the 23 untouched Cap hexes, which were sampled before it existed, it agrees to a median of 2 per channel and 18 of 23 within 3, `brown` exactly, with five between 4 and 6 (`olive` worst at 6). Dropped Shoulder's older set diverges further still — `blue` by 17 — so the retro-agreement measures how close the earlier sampling was, not the accuracy of this one.
- **Seeder:** `TSHIRT_SLEEVES` sleeveless 11 → 23 and puff 13 → 23. `TSHIRT_PALETTE` was not touched — display_order is a property of the palette, so the new colourways slot in without renumbering. The stale docblock claims were rewritten against re-measured numbers rather than edited to fit.
- **Raw masters off the public web root.** The extracted drop (494 MB) and its zip (493 MB) and the earlier `drive-download` folder (54 MB) moved to a new gitignored `/garment-masters/`. All three were sitting in `public/` unignored and would have gone into the next commit.

**One invariant this weakened, deliberately and with the trade accepted.** The seeder documented that the shoots "differ in the sleeve alone" — one body, the sleeve the only variable. That still holds for Cap, Wide, Dropped Shoulder and Oversized, whose fronts measure 516–563px scaled to a common garment height, one garment within 4%. The Fitted drop is a trimmer garment: puff now measures 415–454px and sleeveless 297–403px. **Switching between those two groups now changes the body, not only the sleeve.** Puff previously sat with the studio four at ~547px, so this import is what moved it. The 65 superseded puff masters are kept at `garment-masters/superseded/puff-previous-shoot/`, so reverting Puff is a copy and a re-derive; the price of reverting is 23 colourways back to 13 and the loss of its left view. A Wide/Dropped/Oversized re-shoot in the Fitted vocabulary is what settles it properly.

**And one the drop brought with it.** Sleeveless frames spread 297–403px — 35.7% — against 0.5–1.6% inside each studio sleeve, because its neutrals were shot on a longer tank than its brights. The split is clean: off-white, beige, camel, charcoal and light-gray are exactly the five narrowest at 297–330, the other eighteen 345–403, no overlap. Stated plainly rather than as a measurement, because the customer meets it as one: Off-White and White are neighbouring swatches, so clicking between them shows the garment 36% wider at the same height — a slimmer long tank against a wide crop top, which reads as two garments rather than one in two colours. Accepted rather than corrected, on the same reasoning the 11-colourway import used — rescaling one group would misrepresent what was photographed — but re-shooting the five neutrals is what fixes it, and it is a sharper argument for doing so than the 10.6% spread the sample showed.

**Verified in a real browser** (headless Edge over CDP, `/design?gender=women&cat=tops&garment=womens-t-shirt`): Details → Sleeveless renders `sleeveless-burgundy-{front,back,left,right}` — four angles where the 11-colourway import gave burgundy two. On the Colour step, Olive, Green and Sky — each front-only before this import — now return all four angles, as do the new Off-White and White. Emerald, the one palette colour Sleeveless does not carry, still withholds the photo and restores it on the way back to Navy. No console errors at any step, no broken images. Backend: all 540 seeded paths resolve on disk, the live API reports 23/23 colourways with four angles for Sleeveless, Cap, Wide, Oversized and Puff and 20/20 for Dropped, and four newly derived files were fetched over HTTP at 200. `tsc --noEmit` and `php -l` clean.

## 2026-09-10 — The sleeveless T-shirt shoot: a sixth sleeve, 11 colourways

The studio delivered a sleeveless cut of the same cropped crew tee. It enters the
catalogue exactly as the other five did — as an option of the Sleeves attribute
that carries photographs — so no schema, no frontend and no seeder structure
changed to accept it.

**The import.** 30 masters arrived as `drive-download-20260910T174001Z-1-001/`
named in the shoot's vocabulary
(`01. T-shirt_Fit_Above_Crew_Sleeveless_PlainClosed_Blue_Front.png`). Renamed into
the customizer's own slugs and moved to the git-ignored
`public/assets/garments/New Tshirts/` beside the other masters —
`body-fitting_cropped_crew_normal_sleeveless_<colour>_<view>.png` — so
`prepare-tshirt-photos.mjs` needed no new translation and stayed a pure resize.
`Fit`→body-fitting, `Above`→cropped, `PlainClosed`→normal, `3.4`→three-quarter.
One file, `Blue_Right(1).png`, was a byte-identical Drive duplicate (same md5 as
`Blue_Right.png`) and was dropped rather than kept as a second angle.

That the shoot really is the same garment was checked, not assumed: the file name
says `Fit` where the earlier masters say `BodyFit`, and the frames are shot at a
different zoom (garment height 1136-1170px against the sleeved set's 904±6), which
made the raw bounding box look like a longer garment. Held to a common height the
crop, the crew neck and the body are the tee that was already in the catalogue.

**What it covers.** 11 colours front, 8 back, 3 right, no left; the seven
three-quarter frames are dropped at derive time as before. 22 files land in
`WomanTshirtStudio/`, and the existing 407 re-derived byte-identically. Nothing
new was needed to handle the gaps — `photoPath()` already returns null for an
angle the shoot did not deliver and the switcher already offers only the views
every rendered layer has, so Sleeveless shows two tiles in most colours and three
in Blush, Blue and Lavender. Every colour word was already in the palette, so the
picker still holds 24.

**The palette had to stop numbering itself from the shoots.** `garmentColors`
orders the picker by the lowest `display_order` a colour holds in any shoot, which
reads a colour's place off its index within a shoot — sound only while every shoot
covers the palette densely enough for those indices to agree. Puff already broke it
mildly: skipping Navy and Red pulled Burgundy one place ahead of Red. Sleeveless
carries 11 of 24 and, being the first sleeve, would have renumbered most of the
palette from its own compressed indices — Navy to 0, ahead of Black. Order is a
property of the palette, not of whichever shoot happened to include a colour, so
`TSHIRT_PALETTE` now states it once and every shoot writes the same number for the
same colour. `paletteOrder()` throws on a colour the palette has not placed rather
than sorting it silently to the end. The picker is unchanged at 24 colours except
that Red is back ahead of Burgundy.

**A defect in the photography, accepted and recorded.** The sleeveless frames are
not one consistent shoot. Scaled to the sleeved set's garment height its hem
measures 649-727px against their 584-628, and its own frames split into two groups
10.6% apart in width: Blush, Red and Burgundy on a narrower body, the other eight
on a wider one — each group internally consistent to under 1%, where the sleeved
fronts hold 0.3-0.8% across every colour. So changing colour within Sleeveless can
read as a slightly different cut, and because Burgundy is the cover colour the tile
and the opening view are the narrow one. Left as photographed: rescaling one group
to match the other would show the customer a garment that was never shot. A
re-shoot of the eight settles it. This is the front-view equivalent of the side-view
inconsistency documented on 2026-08-30 ("Side views withheld"), and it is the one thing in this import worth
sending back to the studio.

Hexes are sampled as before — the modal garment colour of the master. The method
reproduces the existing values to within two levels per channel (Sky matches
exactly), which is below what the eye resolves on a 20px chip.

Verified in the browser (headless Edge, 1440px and 375px, both locales): the
designer opens unchanged on cap/burgundy; Sleeveless is free and leaves the total
at ₾45; the stage paints `sleeveless-<colour>-front` for all 11; the switcher
drops to Front/Back, and to Front/Back/Right for Blush, Blue and Lavender;
Black and Emerald withhold the photograph and keep the colour on the sheet;
the review sheet reads Sleeveless + the chosen colour with fit, length, neckline
and back pinned by `depicts`; the other five sleeves are untouched; no horizontal
scroll at 375px and no console errors. Typecheck clean.

## 2026-09-08 — QA round: seven fixes, three rule reverts, and the i18n gap closed

**What was done:** Two review passes came back on the uncommitted redesign work. No functional defect was found in what the redesigns claimed to do — every stated measurement reproduced — but seven real problems surfaced around the edges. All seven are fixed, the three §8 departures the landing import brought in are reverted to spec, and the i18n gap both reports flagged from different angles is closed in one pass.

**Fixed:**

- **Two measurement thresholds contradicted each other on one screen.** The sanity banner ran a flat `n > 150 || n < 30` while each field ran the per-garment ranges in `measurementSanity.ts` (chest 55–175, length 25–155…), and they disagreed in both directions: a 160cm chest raised the banner with nothing flagged, a 50cm chest reddened the field and the banner stayed silent. The flat rule was pre-existing, but this redesign hoisted it out of the JSX into a named constant sitting directly beside the util it contradicts. Both now read `measurementWarning()`. Verified across chest 50 / 160 / 180 / 90: field and banner agree at every value, where the old pair disagreed at two of them.
- **The banner outlived its own fields.** It was not gated on `customize`, but the inputs are. Enter 200cm on `/customize`, get bounced to sign-in, come back to plain `/product/:id`, and the pending-order thaw restored the measurement and raised a banner on a page with no measurement inputs. Now gated. Verified: after the thaw the plain page has one number input (quantity) and no banner.
- **A failed `/api/products/:id` was presented as "product not found".** Every failure — 500, offline, timeout — fell into the same branch as a genuine 404, with no retry. The `catch` was pre-existing, but the marketplace got a proper error state and retry in the same redesign, so the two surfaces answered the same failure differently. There is now a distinct error branch with `ErrorFallback` and a working retry. Verified by blocking the endpoint: shows the error, not "not found", and retry recovers the real product.
- **A failed `/api/categories` was silent.** `.catch(() => {})` used to be survivable when categories lived in a popover; with the rail it leaves the CATEGORY block as a heading over nothing, which reads as broken rather than as something a customer can retry. The facet now takes an optional `onRetry` and renders it in place of the empty grid. Verified by blocking the endpoint: the retry appears, the other facets and all six products still render, and the retry repopulates the six categories.
- **The rating strip asserted "no reviews yet" on a failed request.** `avgRating` defaulted to `null`, which the strip read as "this product has no reviews" — a claim, not an absence. Rating is now one nullable object: `null` means unknown and renders nothing; a loaded value with `average: null` still says no reviews.
- **Cormorant Garamond has no ₾ glyph.** Measured: a digit advances 11.26px in Cormorant while ₾ advances 21.25px — identical to the generic serif fallback it drops through to, so display prices were setting two faces mid-string and the lari sign came out nearly twice a digit's width. A `Lari` component sets the sign in the UI face at 0.66em. Confirmed in the page: sign is Instrument Sans 18.48px, number Cormorant 28px. **Still outstanding:** the designer's footer total goes through `money()` and has the same problem — out of scope here.
- **Three accessibility fixes.** The quantity stepper announced itself as "−" and "+"; it now uses `cart.decrease` / `cart.increase`. The colour swatch announced a bare `#1E293B`; it now announces the colour label with it. And the 3-second post-order redirect timer is cleared on unmount.
- **`ProductCardSkeleton` moved** from `components/skeletons/` to `components/marketplace/`. It paints in `--kd-*` tokens that only exist under the three warm surfaces, so a generically-named, generically-filed component would have rendered invisible on invisible anywhere else. Its only caller is the marketplace.

**Three §8 departures reverted.** All three came in with the `mariam-changes` landing import and were verified against HEAD as introduced by it, not inherited. Ruled back to spec:

1. `GuaranteeSection.tsx` `duration: 0.75` → `0.6` (§8 allows 0.5 and 0.6 only).
2. `CTASection.tsx`'s `<h2>` `font-sans` → `font-serif`. `FAQSection` directly beneath it never stopped being serif, so the two headings were disagreeing on one screen; both now resolve to Newsreader.
3. `FeaturesSection.tsx` stagger `delay: index * 0.04` → `index * 0.1` (§8 specifies 0.1 or 0.2 increments).

The three fade-ups keep `ease: [0.22, 1, 0.36, 1]`, which §8 names neither way — the only piece of the import's animation language still outside the rules as written.

**The i18n gap is closed.** All three sources that were rendering English inside the Georgian UI now go through `t()`, with 27 new key pairs added to both locales (they stay key-for-key in sync at 1408 each):

- `measurementWarning()` returned hardcoded English sentences. It now returns an i18n *key* — `measurementSanity.tooSmall` / `.tooLarge` — so the util stays pure and translation happens at the render layer. Both call sites updated (`ProductCustomization`, `DesignCanvas`).
- `COLOUR_OPTIONS` and `FABRIC_OPTIONS` carried English labels. Each entry is now `{ key, value }`: the **value** is untouched, so the API contract is identical (`colour[]=#1B1B1B`, `fabric[]=Cotton`), and only the label resolves through `marketplace.colours.*` / `.fabrics.*`.
- Category names arrive from `/api/categories` in English. They now resolve by slug through `marketplace.categories.*` with `defaultValue` falling back to whatever the API said, so a category the locales have not caught up with degrades to its English name instead of a raw key. Applied on the marketplace rail and the product page's category eyebrow.

Measured before and after: the Georgian rail's 40 controls included 34 English labels; it is now zero, with the eight size codes correctly left as they are. English still reads English on all 32 non-size controls.

**Deleted:** `size-campaign-background.mp4` (676 kB), `size-campaign-wide.png` (1.6 MB) and `measurements-3d-reference.png` (1.85 MB) — 4.1 MB with no references left anywhere in `resources/`, `public/`, `app/` or `database/`. Recoverable from history. `hero/kere-look-2.jpeg` was checked and kept: `HeroSection` and `MarketplaceCarousel` still use it.

**Still flagged, not fixed:** the designer's footer total goes through `money()` and hits the same missing-₾-glyph problem the product page just fixed.

**Verified:** `npx tsc --noEmit`, `eslint` and `vite build` clean; both locales parse and stay key-for-key in sync; all nine routes re-checked for header tone with only the three warm surfaces changed; the Georgian marketplace rail carries no untranslated label and no raw i18n key leaks in either locale; CTA and FAQ headings both resolve to Newsreader; zero page errors and zero failed requests across every case above.

## 2026-09-07 — The product page on the warm palette, and a button hierarchy that picks a side

**What was done:** `/product/:id` and `/product/:id/customize` move onto the art-directed palette the designer and marketplace already run, with three structural changes rather than a re-skin. Every fetch, param and price rule is untouched: same `/api/products/:id`, same `related` and `shipping_cost` override, same pending-order thaw, same `POST /api/orders` body, same success-then-redirect.

- **The image stops being a wall.** The full-bleed `lg:h-[calc(100vh-3rem)]` panel becomes a framed 4:5 card on the image bed, with the maker and rating on a strip directly beneath it. The rating used to sit in its own bar below the image, reading as a separate component rather than as this product's provenance. The 👗 emoji fallback becomes `ImageOff`, as on the marketplace card.
- **The order summary picks a primary.** `placeOrder` was a black button *under* an outlined `addToCart`, so the outlined one read as the main action by position and the black one by weight — they cancelled out. Now `placeOrder` is the burgundy primary at `flex: 1 1 220px` and `addToCart` the outlined secondary beside it, both 52px.
- **The name gets display type.** Small uppercase sans becomes Cormorant at `clamp(34px,5vw,52px)` in burgundy, with the price in Cormorant beneath, and the whole detail column reorganised into ruled 22px blocks.
- **Reviews came off the page** at the client's request; the rating summary stays on the gallery strip, so `/api/products/:id/reviews` is still fetched — but only its count and average are kept in state now, not the review objects. **Correcting the handoff on this:** it says the write-review CTA was "the only entry point to reviewing". It was not an entry point at all — it linked to `/customer-dashboard` (or `/signin`), and reviewing actually happens there, on a *delivered* order, through `ReviewModal` → `POST /api/reviews`, which requires an `order_id`. Nothing about writing a review is lost. What is lost is reading review text, which now appears nowhere on the site.
- **Also cleaned up in passing:** the colour swatches carried a hand-rolled `onKeyDown` for Space/Enter, which a native `<button>` already does; the `slate-*` ring and `boxShadow` double-ring went with the redesign. The quantity field used to *ignore* any typed value outside 1–1000, so typing 2000 silently did nothing; it now clamps to the ceiling. The separate `User`-avatar tailor block is gone — the maker moved to the gallery strip, which is where the design puts it.
- **Kept, though the prototype does not draw them:** the `Footer`, and the login-required modal that carries the whole unauthenticated order path (`savePendingOrder` → `saveReturnTo` → sign-in). Both restyled to square edges and the warm palette rather than reproduced as the rounded white card.
- **Label keys** ship with trailing colons (`"ფერი:"`). The rail sets them as uppercase eyebrows where a colon reads as a typo, so a `stripColon` helper trims it in-component — no new keys, per the handoff.

**Header scope.** `/product/*` joins `/marketplace` on the burgundy bar, so `Navigation`'s `isMarketplace` became `isWarmSurface`. Still deliberately not site-wide: the landing page pins its own header in `.kere-landing` CSS and the dashboards were built light. The `--kd-*` palette block now covers `.kere-designer, .kere-market, .kere-product` — one definition, three surfaces.

**One deviation considered and rejected.** The gallery is `lg:sticky top-74px`, and on this product it barely pins — the detail column is only ~66px taller than the gallery, which is the whole travel a sticky element gets. Capping the card's height to guarantee it fits the viewport was tried and reverted: `aspect-ratio` with a binding `max-height` shrinks the *width* too, so the card pulled 195px off the column edge on a 760px-tall viewport in exchange for a few more pixels of pinning. The card now fills the column at exactly 4:5 as drawn. Sticky earns its keep where the column is actually taller — on `/customize`, with a 476px range, it pins at 74px through most of the scroll.

**Verified in a browser** (headless Edge over CDP, 1440×950, 1440×760, 390×844, Georgian): palette resolves to spec and the gallery measures 4:5 exactly at every width; `placeOrder` renders burgundy/cream at 52px *before* the outlined `addToCart`, in that DOM order; swatches 44×44 with one pressed, sizes 56×48, stepper 48/54/48 with minus disabled at 1; add-to-cart put `Cashmere Scarf / M / #1E293B` in the bag; ordering while logged out opens the restyled modal and freezes `{color:#7F1D1D, size:L, quantity:3}` with `returnTo: /product/23`; ₾180 + ₾15 = ₾195 checks out; the `/customize` variant shows the note counter, four measurement fields with guide triggers, hides the customize CTA, and a 200cm entry turns the field border burgundy and raises the sanity banner; no `$`, no horizontal overflow, no page errors, no failed requests. All nine routes re-checked for header tone — only the two product routes changed. `npm run typecheck`, `eslint` and `vite build` clean.

**Noted, not changed:** `measurementWarning()` in `utils/measurementSanity.ts` returns hardcoded English ("That seems a bit large! …") and renders inside the Georgian UI on this page. Pre-existing, and the util is shared with `DesignCanvas`, so fixing it means two locale keys plus both call sites — out of scope here, but it is a real i18n gap. Four keys are now orphaned by the reviews removal (`customerReviews`, `verifiedPurchase`, `noReviewsWriteOne`, `writeReview`); left in both locales rather than deleted, since the decision to drop reviews may be revisited.

## 2026-09-07 — Home page pass from `mariam-changes`, taken on its own

**What was done:** Mariam's landing work was pulled across from `origin/mariam-changes` and nothing else from that branch was. `origin/mariami` now points at this branch's own HEAD (`7abc030`) and carries nothing new; the branch with her recent work is `origin/mariam-changes`, two commits ahead.

**Five components and three assets:**

- **`SizeFitSection`** drops the autoplaying `<video>` (`size-campaign-background.mp4` + its poster) for a still, `garment-rack-motion.jpg`, at 54 kB and `loading="lazy"`. The scrim is darkened to compensate (`from-black/60 via-black/30` against the old `from-black/45 via-black/10`), since a still has none of a video's incidental dark frames to sit the white copy against.
- **`FeaturesSection`** swaps its sticky editorial image for `kere-look-5.webp`, gives the header and each guarantee article a fade-up on scroll, adds a hairline rule between articles (`border-b … last:border-b-0`), and drops the `min-h-[42vh]` floor below `lg` so a short article no longer holds half a phone screen open.
- **`HowItWorksSection`** swaps step 2's art for `measurement-mannequin.jpg`.
- **`GuaranteeSection`** deepens its entrance (y 24 → 48) and triggers it earlier (`amount: 0.18`).
- **`CTASection`** takes its heading from serif uppercase to sans sentence case at a smaller size, and trims the two buttons from 50px to 46px.

**What was deliberately left on the branch.** The two commits also carry a whole wishlist feature (`WishlistController`, a migration, `WishlistPage`, routes, `Product`/`User` relations, 9 i18n keys per locale), a marketplace revision, a `BecomePartner` change, an `AnalyticsConsent` rewrite, and designer/customizer work. None of it is the home page. Two of those would have done real damage if they had come along:

- **`app.css`** on that branch rewrites the `--kd-*` block from the warm burgundy palette to ink-and-ivory (`--kd-burgundy: #111111`, `--kd-cream: #e4e0d7`). That block is now shared by the designer *and* the marketplace, so taking it would have silently repainted the marketplace redesign logged the same day.
- **`AnalyticsConsent`** replaces `<Button variant size>` with hand-styled raw `<button>` elements and drops the privacy-policy link out of the banner. It renders on every page, so it is not a home-page change either way.

**Two rules the pulled design breaks** — imported as authored rather than quietly corrected, because they are design decisions, not defects:

1. `GuaranteeSection` runs its entrance at `duration: 0.75`. §8 allows 0.5 and 0.6 only.
2. `CTASection`'s `<h2>` is now `font-sans`. §8 says every landing `h2` is `font-serif` — and the FAQ heading immediately below it is still serif, so the two now disagree on the same screen.

All three new fade-ups also carry `ease: [0.22, 1, 0.36, 1]`, a custom curve the rules do not name either way.

**Verified in a browser** (headless Edge over CDP, 1440 and 390, Georgian): all three new assets load and no local image 404s; zero `<video>` elements remain; every section reaches full opacity after a scroll pass; no horizontal overflow at either width; no page errors and no failed requests. `npx tsc --noEmit`, `eslint` and `vite build` clean. The marketplace `--kd-*` block was confirmed untouched afterwards.

**Now unreferenced** by anything in `resources/` or `public/`: `size-fit/size-campaign-background.mp4`, `size-fit/size-campaign-wide.png`, `size-fit/measurements-3d-reference.png`. Left on disk rather than deleted. `hero/kere-look-2.jpeg` is *not* orphaned — `HeroSection` and `MarketplaceCarousel` still use it.

## 2026-09-07 — The marketplace as a filter rail, on the designer's warm palette

**What was done:** The catalogue's five dropdown menus become a persistent left rail with every facet visible, and the page moves onto the art-directed palette the guided designer already runs. Nothing about the data, the query params or the `/api/products` contract changed — the same `gender / category / colour[] / size[] / fabric[] / search / max_price / sort / page` go out, with the same reset-to-page-1 and the same `AbortController`.

- **The palette stopped being the designer's alone.** `app.css` carried a `--kd-*` block scoped to `.kere-designer`, with a comment saying the marketplace kept the palette it was built in. It no longer does, so the block is now shared by `.kere-designer, .kere-market` rather than copied, and gained two rules the marketplace needed named (`--kd-rule` 0.16, `--kd-rule-soft` 0.12) instead of leaving them as raw rgba scattered through the JSX. The dashboards and landing page are untouched.
- **Burgundy header, marketplace only.** `Navigation.tsx` already branches per route for tone, so `/marketplace` joins `isLanding` / `isCustomizer` with a `#6F1D24` bar and `#F6ECE6` text. Rolling it out site-wide was considered and declined — the landing page's header is pinned by its own `.kere-landing` CSS and the dashboards were built light. Three things had to follow the tone or they would have gone invisible on burgundy: the cart count badge (`bg-brand` is burgundy on burgundy), the notification badge (`NotificationBell` gained an optional `onDark`, default off, so its three other call sites are unchanged), and the sign-in CTA, which drops the `kere-sign-in-link` class on this route — that class exists only to force `!important` white onto the black button, and the marketplace uses the design's outlined treatment instead. `LanguageToggle` now takes a tone class rather than an `isOverDark` boolean; the EN toggle stays, contrary to the prototype, because it is a real control.
- **`MarketplaceFilterRail.tsx`** replaces `renderFilterContent`, `checkboxRow`, both `AnimatePresence` popovers, the mobile filter sheet, the sort dropdown, the `LayoutGrid` glyph and the click-outside overlay. Category is still single-select — the API takes one `category` and the page mirrors it to `?category=` — so re-picking the open one clears it, which is what "nothing selected means all" comes to here. The chips above the grid are derived from the same facet array the rail draws from, so a selection cannot be shown in one place and missing from the other.
- **Cards are real links now.** The old card was a `div` with an `onClick`, with `stopPropagation` on everything inside it. It is now a stretched link on the product name (`before:absolute before:inset-0`), which makes the whole card clickable, gives it an accessible name, and keeps the tailor link and the size strip as siblings at `z-2` rather than anchors nested inside an anchor. Verified: zero nested anchors, card centre resolves to `/product/{id}`, tailor name to `/tailor/{id}`.
- **Add-to-cart survived the redesign.** The design dropped the hover size-strip and the mobile "quick buy". The strip is the only genuine add-to-cart on the card, so it stays, restyled, and now reveals on `focus-within` as well as hover so it is reachable by keyboard. Quick-buy and "check product" only called `navigate('/product/{id}')`, which the card itself now does, so they went.
- **Fixed while in here:** `clearFilters()` called `setSearchParams({})`, which dropped `?gender=` and made the section effect immediately put it back. It now deletes only `category` and `sort`.

**Three deviations from the handoff, all for legibility:**
1. **Colour facet is one column at the rail width**, not two. Measured in the browser: the label box is 59px and "Burgundy" needs 64px, and it is a 22px outlier over every other colour, so tightening the row buys one pixel. Two columns again below the breakpoint, where the rail runs the page width.
2. **Size rows are centred chips with no checkbox.** Four columns of a 252px rail is a 48px cell; a 16px box plus its gap leaves nothing to write "XXS" in. Colour rows lead with their swatch for the same reason. The burgundy fill is what states selection in every case, so nothing is lost.
3. **The rail collapses below 1024px** behind its own heading, and caps at `calc(100vh-98px)` with internal scroll above it. Unrolled, the full facet set is 1221px — most of a phone screen before the first product, and taller than a short desktop viewport, which would strand the price slider out of reach of a sticky block. The single 1024px breakpoint the handoff asked for is preserved: the rail unsticks and goes full-width at the same width it stops being a column.

**Verified in a browser** (headless Edge over CDP, 1440 / 900 / 390, both locales): palette resolves to spec (`#6F1D24` header, `#FAF5EF` page, `#2A1418` ink, Cormorant on the H1 at 60px); no facet label wraps or clips at any of the three widths; filters reach the API as `colour[]=#FFFFFF&size[]=XL&gender=women&page=1`; sort syncs to `?sort=popular` and clear-all keeps `?gender=women`; the men's tab drops `dresses`/`skirts` and clears a selected women-only category; adding from the hover strip put `Cashmere Scarf / S / ₾60` in the cart without navigating; sticky pins at exactly 74px, clearing the 50px fixed header; blocking `/api/products` renders the error state with a retry and suppresses the count rather than showing "0"; no page errors, no failed requests, no horizontal overflow, no raw i18n keys in either locale. `npm run typecheck` and `eslint` clean.

**Noted, not changed:** `COLOUR_OPTIONS` and `FABRIC_OPTIONS` labels are hardcoded English and render untranslated inside the Georgian UI ("Black", "Cotton" among Georgian copy). Pre-existing — the old popovers had it too — and out of scope for a redesign the handoff scoped to existing keys, but it is a real i18n gap. The mobile grid is now one column rather than two, which follows the handoff's `minmax(min(100%,240px),1fr)` track; worth a look if scanning density matters more than card size.

## 2026-09-06 — Typecheck actually runs now — and a correction to what earlier entries claimed

**What was done:** `npx tsc --noEmit` has been failing repo-wide on the config before checking a single file, which three separate entries below flagged as pre-existing and none fixed. It is fixed, and it is now wired as a gate anyone can run.

- **The cause was one unnecessary line.** `tsconfig.json` carried `"ignoreDeprecations": "6.0"`, a value only TypeScript 6 accepts; 5.7.3 rejects it outright with `TS5103`. `ignoreDeprecations` exists to silence deprecated *compiler options* — `target: ES3`, `importsNotUsedAsValues`, `preserveValueImports`, `suppressImplicitAnyIndexErrors` and the like — and this config uses none of them. Deleting the line makes the bare command pass with zero errors; nothing needed to be suppressed in the first place.
- **`npm run typecheck` added**, so it is a gate rather than something each person has to remember the invocation for. Confirmed it fails on a real error, not just when convenient: injecting `const _gate: number = "not a number"` produced `error TS2322` and removing it went clean again.

**Correction to earlier entries.** Several entries below state "`tsc --noEmit` and `vite build` clean". The typechecking behind those claims was genuinely run and genuinely clean — but through a temporary `tsconfig.typecheck.json` that extended the base config and overrode `ignoreDeprecations` to `"5.0"`, because the bare command could not start. The entries did not say so, which reads as though `npx tsc --noEmit` passed as written. It did not, and would not have, for anyone else in the repo. The workaround is gone; from this entry forward the claim means the plain command.

**Verified:** `npx tsc --noEmit` and `npm run typecheck` both exit 0 with no output; `vite build` clean.

## 2026-09-05 — Line-art category marks, and a stage that reads as a draft before a garment is chosen

**What was done:** Brought the designer's first step closer to the design mockup — technical-sketch marks on the category tiles instead of photographic cut-outs, and a stage panel that shows the drafting sheet rather than a "preview coming soon" apology while the customer has not chosen a garment yet.

- **`GarmentIcons.tsx`** — twelve garment marks (8 women's, 4 men's) authored as inline SVG on one 48×64 grid, single 1.3 stroke, no fill. Each garment is **one continuous silhouette** — neck, shoulder, out along the sleeve, under the arm, down the side, across the hem — with interior lines only for what identifies it. A first pass drew the sleeves as separate open shapes and they read as wings at 40px; carrying the outline through them reads as a garment. Every stroke is `currentColor`, so a mark inverts to cream the moment its tile is selected, with no second asset and no recolouring.
- **`PatternPaper.tsx`** — a bodice front, a set-in sleeve and a flared skirt panel, each with its seam-allowance offset, balance notches and grainline arrow. Decorative, so `aria-hidden`.
- **`StagePanel`** takes `awaitingGarment` and, when no garment is chosen, renders the pattern sheet with the heading named against it — `TOPS / Your starting point` — in place of the dashed `ImageOff` placeholder. The wizard already produced exactly that eyebrow and title for this state, so no new copy was needed.

**Two faults found and fixed while building it.** `preserveAspectRatio="slice"` magnified two pattern pieces to fill the panel instead of showing the sheet — now `meet`. And the heading was sized off the viewport with a `ch` cap, so a long Georgian word (`წერტილი`) ran straight off the panel edge — the same class of bug reported the day before. It is now bound to the panel with `[overflow-wrap:anywhere]`.

**Left as photography, deliberately:** the upload-your-own-design branch (`DesignerApp`'s category picker) keeps its large photographic cards. It is a different screen with a different visual language, and it is the only remaining consumer of `GarmentCategory.image`, so that field stays live rather than becoming dead weight.

**Honest limits.** The marks are drawn by me: they match the mockup's *style* — even stroke, no fill, technical-sketch feel — but not the exact drawing. Swapping in a designer's SVGs later is one file. And on the user's instruction the stage carries **no hero garment**: the mockup's burgundy satin blouse is an asset we do not hold, and inventing a substitute would have shown a garment that does not correspond to the heading.

**Verified:** every category tile and both sections rendered and inspected at 4× zoom in `ka` and `en`; the selected tile inverts correctly; the designer scans clean — no overflow, no text outside its box — at 320 / 390 / 768 / 1440 / 1920 on every step, and the new stage panel is clean at those widths in both locales. `tsc --noEmit` and `vite build` clean.

## 2026-09-05 — Designer responsive fixes — the step rail and the angle tiles on a phone

**What was done:** Measured the designer at 320 / 360 / 390 / 430 / 640 / 768 / 899 / 900 / 1024 / 1440 in both locales, on every step, looking for content wider than its own box, elements past the viewport, and elements spilling their parent. Three real faults, all on phones.

- **Step 05 was always partly scrolled out of view.** The rail's five numbers are fixed-width and need 229px; a phone strip gets 140–210px, so the row scrolled and the last step sat outside it at every phone width — 320, 360 and 390 alike. The numbers now share the row (`min-w-0 flex-1`, centred) instead of being `shrink-0`, so all five are visible at any width and nothing scrolls; the desktop column resets to intrinsic sizing with `min-[900px]:flex-none`. Measured after: content equals the strip box at 320/360/390/430, buttons 25 → 47px.
- **The whole strip scrolled, taking the exit control with it.** `overflow-x-auto` sat on the outer rail, so the wordmark and the exit button were part of the scroll region — at 320 the exit sat at 334..378 against a 305px viewport, reachable only by scrolling sideways. The scroll now belongs to the step list alone; the wordmark and exit are pinned either side of it.
- **The angle labels painted over their tiles.** Four view tiles across a phone leaves ~48px each, and the Georgian names overran by 6–12px — `მარცხენა მხარე` needed 58px in a 46px box. This is the "text over the boxes" reported. The tiles are two-up below 640px and four-up above, which takes them to 108–163px on a phone, and the label gained `[overflow-wrap:anywhere]` plus `leading-[1.3]` so a longer name in any locale breaks rather than spilling.
- **Also reverted a regression of my own** from the review round: the 44×44 exit target was given `-mr-2`, which pushed it past the container's padding and 3px off the right edge at 390.

**Second pass — labels painting over their tiles on desktop.** The first sweep missed these because it only tested leaf elements for `scrollWidth > clientWidth`; the overflow here was on the *button*, whose child refused to shrink. Fixed after re-testing at 1920 and 2560:

- **Root cause: `flex-1` without `min-w-0`.** A flex item keeps `min-width: auto`, so it will not shrink below its content's intrinsic minimum — and a Georgian category name is frequently one unbreakable word. `ქვედაბოლოები` wanted 124px in a 100px label box and simply painted across the tile border; `კომბინიზონები` 122px, `კომპლექტები` 111px. The label is now `min-w-0` so it can shrink, with `[overflow-wrap:anywhere]` as a guard that can never let text escape the box.
- **But shrinking alone broke words mid-character**, which is worse typography than the original overflow. The real problem was the track: `minmax(min(100%,168px),1fr)` yields 180px tiles and only 100px of label. Measuring the longest unbreakable word per tile (rather than guessing at padding) showed 124px was the number to beat, so the track went to 208px — two roomier columns instead of three cramped ones, 201px of label, and no word breaks at all. Tile padding tightened from `px-4 gap-3` to `px-3.5 gap-2.5` to help.
- **The same fault in the rail**, where a 146px column left `დიზაინერიდან` (102px) with 94px: `min-w-0` on the label row, `gap-3` → `gap-2` between number and label, step padding `22/14` → `18/12`, exit `gap-1.5 px-[11px]`. Every rail label now has room for its longest word.
- **The rail numerals at 320px**, where five buttons share 305px and get 25px each, step down to `text-[15px]` under 400px so a 19px numeral is not clipped.

**Verified:** the designer scans clean — no page overflow, no text past its box, no container narrower than its content, nothing outside the viewport — at 320 / 360 / 390 / 430 / 768 / 1024 / 1440 / 1920 / 2560, on every step, in `ka` and `en`. Every tile and rail label was measured word-by-word against its available width and all now fit on one line. The fixed footer still clears the content at every width (145px tall on a phone against 184px of padding; 81px against 120px on desktop). The desktop rail keeps its column, labels, active marker and pinned exit.

**Checked and found already clean:** `/marketplace`, `/cart`, `/section` and the designer's garment grid at 320/390/768. The landing page reports decorative hits only — the `kere-ellipse-*` background shapes, the draggable `kere-gallery-track` and its cards, and `sr-only` labels are all deliberately wider than their box, and the page itself never scrolls horizontally at any width.

**Not addressed:** 320px still shows a horizontally scrollable *category* list on some pages by design, and the review sheet's longest attribute names wrap to two lines at 320 (`Normal / No change`) — legible, just tighter. Both are acceptable degradation at a width below the current phone floor.

## 2026-09-05 — Review round on the wizard rewrite — two blockers, dead machinery, wrong docs

**What was done:** Acted on two independent reviews of the five-step designer rewrite. Both blockers were real and both are fixed; the majors were verified before acting, and one of them turned out to be a claim about a tree state that does not exist.

**Blocker — a stale garment survived a heading switch and shipped the wrong `garment_type`.** `useProductData` bailed on `if (!slug) return;` without clearing `product` / `layerCategories` / `fabrics`. That was safe while it only ran on `/customize/:slug`, but `DesignerApp` now calls it with a slug that goes set → unset, because `openCategory` and `switchSection` both `params.delete('garment')`. Switching Tops → Dresses after choosing a T-shirt left the stage, the ₾45.00 total and steps 02–05 all live on a garment no longer selected, and the order draft went out as `garment_type: "dress"` with `product_name: "T-shirt"` — bad data on the field tailors are matched on. The `!slug` branch now clears all three plus `error`/`loading`. **Verified:** after the switch the stage, price, CTA and rail all reset, and no draft is written.

**Blocker — a deep link whose garment failed to load was a silent dead end.** `styleError` was rendered only inside the garment step, and only when `category` was truthy, while a URL carrying `?garment=` opens on step 02 — exactly the case the error existed for. `stepContent()` now handles it before the switch: a spinner while the garment is still in flight, and on failure the message plus a **Back to garments** button. `canAdvance` is `product !== null` on every step, not just the first, so Continue can no longer walk to an empty review and an inert CTA. The garment step's error moved out of the style group so a link naming no heading still reports it. **Verified** with `/api/customizer/products/*` blocked at the network layer, in both locales.

**Raw fetch text no longer reaches the customer.** `useCategoryProducts` set `(err as Error).message`, so a network failure rendered a literal untranslated "Failed to fetch", and its `?? 'Failed to load garments.'` fallback was unreachable. Both hooks now expose `error` as a boolean; `DesignerApp` words it once as `designer.loadFailed`, translated.

**Removed the sequential-unlock machinery the rewrite orphaned.** `AttributeNavigator` was deleted with the drill-down, but `confirmed` stayed in `useCustomizer` — declared, initialised, filtered, mutated in `selectOption`, cleared in `reset`, persisted, restored, re-derived from saved designs and exported, with no consumer anywhere. Gone from both hooks, along with eleven locale keys nothing rendered (`lockedUntil`, `attributesTitle`, `chooseAttribute`, `attributesHint`, `allAttributes`, `noOptionsYet`, `backToDetails`, and the `attributeCount`/`optionCount` plurals) — `lockedUntil` had been added the day before for a label that never shipped. Both locales stay key-for-key in sync at 1381.

**Two step labels named the wrong thing.** Step 04 is a colour picker — its heading says "Pick your colour", its group says "Colour", and `ka` already read ფერი — but `en` said "Fabric", so the rail read "04 Fabric" and the review sheet told the customer their fabric was "Burgundy". Step 05 is a review sheet, but both locales labelled it "Fit"/მორგება, so the footer read "Continue to Fit" and then showed a review. Now **Colour** / ფერი and **Review** / გადახედვა, and the review row is labelled by the kind of value it holds rather than by the step's name.

**Smaller fixes:** the running total is no longer `hidden` below 900px — it is the thing the footer exists for; a shared `money()` puts every price in one shape (`+₾5.00` beside `₾45.00`, not `+₾5`); the rail's exit control keeps a 44×44 touch target on a phone where it drops its label, with the label as its accessible name; the saved-design toast timer is cleared on unmount; the section switcher and Reset use `<Button variant size>`; and the colour union orders by each colour's own place in the catalogue, so Green sits between Emerald and Turquoise instead of trailing Purple because the first sleeve was shot in Emerald.

**One reported finding was wrong, and the note it targeted has been corrected.** The closing "Known data gap" claimed the working-tree seeder prices the five photographed sleeves at 4/4/4/6/16 and that "the seeder edits are uncommitted and have not been run". Both false: `seedAttribute`'s `$free` zeroes every photographed sleeve on a photographed garment by design, so the T-shirt's are 0 and the DB agrees; 4/4/4/6/16 are the line-wide list prices that apply where the sleeve is *not* photographed, which `womens-blouse` carries — and those blouse rows only exist because the seeder **has** been run. The note now says so.

**Also noted:** one review referenced a "2026-09-04 entry" recording the retired components. No such entry exists — **the wizard rewrite itself is unlogged**, which the living-doc protocol requires. Whoever landed it should write it; this entry deliberately covers only the review round.

**Verified end to end** (headless Edge over CDP, `ka` + `en`, 390 / 1440): both blocker repros fixed; the happy-path deep link, the style-list failure and the no-heading case all behave; rail reads `01 Garment · 02 Shape · 03 Details · 04 Colour · 05 Review`; review sheet reads `COLOUR Burgundy`; total visible at 390; exit target 44×44 on phone and 146×65 on desktop; every price two-decimal; palette order corrected. No broken images, no failed requests, no console errors, no horizontal overflow. `tsc --noEmit` and `vite build` clean.

**Left alone, deliberately:** the English-only catalogue (attribute and option names come from the database, so steps 02–04 render `FIT / Body-Fitting / Slim` under Georgian chrome). Both reviews raise it and both agree the fix is a translated catalogue rather than a second naming path — it is the next piece of work, not a footnote, but it is not this change. Also untouched, as pre-existing and outside this diff: `UploadPanel.handleFile` silently succeeding with no auth token, `PreviewCanvas`'s 0.35s crossfade being off the approved 0.5/0.6, and its hardcoded English "Shirt preview" `aria-label`.

## 2026-09-04 — The guided designer: /design becomes a five-step wizard

Implements the `Customizer UX restructure` design pass. The studio's two screens —
the category/product picker at `/design` and the single-screen configurator at
`/customize/:slug` — collapse into one five-step designer at `/design`:
**01 Garment · 02 Shape · 03 Details · 04 Fabric · 05 Fit**, down a pinned burgundy
rail, one question per step, the garment held on a stage panel throughout, and a
fixed footer carrying the running total and the CTA.

**Decisions taken with the customer**, against the handoff's open questions:

- The wizard *replaces* `/design`; step 01 is the heading grid plus the garments
  filed under it, so choosing what to make is the first step rather than a page.
- The photo preview and the view switcher **stay** — the stage mounts the real
  `PreviewCanvas`, not the prototype's dashed placeholder.
- Colour is **one garment-wide choice** (step 04), not per-attribute.
- The reference palette is **adopted**, scoped to `.kere-designer` so nothing else
  in the app moves: warm cream `#FAF5EF`, stage `#F4EBE3`, tile `#FFFCF8`, and
  Cormorant Garamond on the display type (falling through to Noto Serif Georgian).

The handoff was drawn against a catalogue two commits old — 9 global colours, 10
sleeves, Cap free — so all option data, prices and defaults were taken from the
live catalogue instead, and the eight headings come from `garmentTaxonomy` rather
than the prototype's hardcoded list.

**Colour, flattened without lying about it.** Colour rows hang off the option that
carries the photography, and the five sleeve shoots do not cover the same colours —
cap has 23, dropped 20, puff 13, and none of puff's are green. The chosen colour is
now held by name (`colorName`, persisted and saved with the design) and applied to
every option shot in it. Where the current cut was never photographed in that
colour the **photograph is withheld** and the placeholder stands in, exactly as
`depictsSelection` already does for an unphotographed cut. The alternative —
falling back to the option's own default, or to the nearest shade — silently
repainted the garment a colour the customer had not chosen; both were tried and
rejected. The garment is made to order, so the colour still reaches the review
sheet and the tailor; only the picture is missing.

**Kept, not dropped**: the upload-your-own-design branch (a tile on step 01, and it
keeps the studio's own chrome), the section switcher, Save design and Reset (step
05), saved-design reopening, and every existing draft/auth/tailor-selection path.
`/customize/:slug` is now a redirect to `/design?garment=<slug>`, so My Designs'
"edit", shared links and bookmarks all still resolve; arriving that way opens on
step 02, since the garment is already answered.

Retired with it: `Customizer`, `OptionPanel`, `AttributeNavigator`,
`CategoryOptions`, `OptionSwatch`, `FabricPicker`, `ColorDotPicker` and
`PriceSummary` — the single-screen UI and its drill-down, all unreachable once the
wizard owns both entry points. New: `DesignerWizard`, `StepRail`, `StagePanel`,
`ReviewSheet`, `WizardTiles`, `garmentColors`, `submitDesign`,
`useCategoryProducts`.

**Mobile** (the handoff left it undesigned): below 900px the rail becomes a
horizontal numbered strip, the columns stack, and the footer wraps — no horizontal
scroll at 375px, all tap targets ≥52px.

Two fixes fell out of the work. `PreviewCanvas` gained a `bare` prop so it stops
painting its own white frame inside the stage; the photographs themselves are
opaque palette PNGs with the backdrop baked in, so the garment is mounted as a
photo plate rather than floating on the pattern paper — knocking the white out is
a pipeline job, not a CSS one. And placing an order while logged out now writes
the draft *before* redirecting to login, matching the upload branch; previously the
configuration was lost on the way back.

Verified in the browser (headless Edge, ka locale) across all five steps at 1440px
and 375px: rail navigation and gating, tile selection and surcharges, the running
total, colour propagating across sleeve changes, the photo withheld for
puff + Emerald with the colour still on the review sheet, all four view tiles, the
review rows, the upload branch, and the `/customize` redirect. Typecheck clean.

**Not a data gap** — an earlier draft of this note claimed one, and it was wrong on
both counts. The T-shirt serves `Cap`, `Wide`, `Dropped Shoulder`, `Oversized` and
`Puff` at `price_modifier` 0 *by design*: `seedAttribute`'s `$free` zeroes every
photographed sleeve on a photographed garment, because the base price buys the tee
as it was shot. 4/4/4/6/16 are the line-wide list prices in `ATTRIBUTES`, and they
apply wherever the sleeve is **not** photographed — `womens-blouse` carries Wide 4,
Dropped 4, Oversized 6, Puff 16. Those blouse rows also disprove "the seeder edits
have not been run": the three new sleeves exist only because of that change.

## 2026-09-01 — Reverted: photography is a preview, not a gate on what can be ordered

**What was done:** The availability rule added earlier today — disabling any option no photographed garment could be made in — is removed. Every option is choosable again; a combination we have not shot shows the "not photographed yet, still made to your measurements" placeholder and remains fully orderable.

**Why it was reverted, one day after shipping.** The rule worked exactly as specified, and that was the problem. The T-shirt has 16,380 possible specifications (5 fits × 4 lengths × 7 necklines × 9 backs × 13 sleeves) and 5 photographs, so gating on photography reduced a made-to-order tailoring service to a 5-item shop — and pinned the tee at ₾45, because every priced option (longline +₾12, turtle +₾8, lace-up +₾20) had become unreachable. Closing that gap by photography would have meant 16,375 more garments: 65,500 images in one colour, 1,506,500 across the colour range. The photograph is a preview, not a stock record; the tailor can sew any of the 16,380.

- **Removed:** `unavailableSlugs()`, `photographedSpecs()` and `permits()` from `components/customizer/depicts.ts`, the `unavailable` prop threaded through `AttributeNavigator` → `CategoryOptions` → `HierarchicalPicker`, and the `disabled` support on `OptionTile` and `OptionSwatch`. `depictsSelection()` stays — it is what withholds a photograph that would show a different garment, and that safeguard is the reason unphotographed combinations can be offered honestly rather than illustrated with the wrong picture.
- **Kept:** the sequential unlock (answer Fit before Length, and so on) — that is about the order the specification is filled in, not about photography, and is unaffected. **Superseded:** the wizard rewrite replaced the attribute drill-down with five steps and removed the unlock with it — see the 2026-09-05 entry.

**The photo-coverage plan this makes room for.** `storage/app/garment-variants/` holds the combinations the shoot has not covered, in the file-name form the pipeline reads: `tier1-unlock-every-option.txt` (**29** — one colour and four views each, 116 images, the smallest set giving every option in the customizer at least one photographed context), `tier2-one-step-from-a-photo.txt` (**113**), and `all-missing.txt` (**16,375**, for completeness). Tier 1 is the commissioned target; the long tail is not worth photographing flat.

**Known limitation for when Tier 1 arrives.** The current schema holds photography on the preview-layer *option* — one image set plus colourways per sleeve — so `cap` can carry exactly one cut, the crew-neck one. The Tier 1 files vary fit, length, neckline and back as well, and there is nowhere on a sleeve option to put a second cut. Wiring them in needs the photographs keyed by the specification they depict rather than by one option (the `depicts` column already carries that spec; it would become the lookup key, with the canvas choosing the closest match). Dropping the files in and re-running `prepare-tshirt-photos.mjs` is enough only for new colours or new sleeves of the cut already shot.

**Verified in a real browser** (headless Edge over CDP): all five attributes report every option selectable (5/5, 4/4, 7/7, 9/9, 13/13); walking off the photographed set to Longline → Turtle → Lace-up → Bishop shows the placeholder at each step while the Continue button stays enabled and the price builds correctly (₾45 → ₾57 → ₾65 → ₾85 → ₾102), and returning to a photographed cut restores the photograph. Sequential locks still hold on open (`FIT[open] LENGTH[LOCKED] …`); men's garments and unphotographed Tops unchanged; no broken images, no failed requests, no console errors; no overflow at 390px. `tsc --noEmit` and `vite build` clean.

## 2026-09-01 — The garment stays on screen the whole way down the specification

**What was done:** The preview no longer blanks out to "Preview coming soon" while the customer is inside Fit, Length, Neckline or Back Design, reappearing only once Sleeves — the last attribute — is answered. The photograph is shown at every step, starting from the plain cap-sleeve tee and getting more specific as the customer answers.

- **The cause was a gate, not missing data.** `showPhoto` required `categoryHasArtwork(openAttribute)` — a rule from when the five shoots were a separate "Style" row and a picture of the photographed cut genuinely did not answer "what does Slim look like?". Now that Fit, Length, Neckline and Back Design each offer only the option the photography supports, that reasoning is gone: the garment on screen *is* the answer. `showPhoto` is now simply `photographed`.
- **Why the picture never gets ahead of the customer.** An attribute they have not reached sits on its default, and `seedAttribute` pins a photographed garment's defaults to the cut its shoot depicts (`$default` resolves `photos.depicts[attribute]` first). So an unanswered attribute always reads as the value in the photograph, every spec card above the preview agrees with it, and the picture refines rather than contradicts as the chain is answered. No representative-swapping logic is needed, and `depicts` still withholds the photo outright if the specification ever does leave the shoot — which a session stored before these garments were pinned down still can.
- **Removed the note that now contradicted the preview.** `AttributeNavigator` printed "we haven't photographed these options yet" under any attribute without artwork — visible under Fit in the report that prompted this, directly beneath a garment that was about to be shown. The canvas placeholder already carries that message for genuinely unphotographed garments, so the duplicate is gone (`categoryHasArtwork` is still used by `CategoryOptions` for tile shape).

**Verified in a real browser** (headless Edge over CDP): walking the whole chain from Reset, the photograph is present at all twelve observation points — the grid with nothing answered, and inside each of the five attributes both before and after answering — with no placeholder and no stale note anywhere; the sleeve step still visibly swaps the garment (`cap` → `wide` → `oversized` → `puff` → `cap`). Regression: `womens-blouse` still shows the correct "we haven't photographed this garment yet" placeholder with its locks intact; men's garments unchanged; a session stored off the photographed set (₾94: relaxed, longline, turtle, lace-up, long) still correctly withholds the photo while offering the way back. Availability unchanged at `FIT 1/5 · LENGTH 1/4 · NECKLINE 1/7 · BACK DESIGN 1/9 · SLEEVES 5/13`, all four angles resolve per sleeve including puff/black's three, no broken images, no failed requests, no console errors, no overflow at 390px. `tsc --noEmit` and `vite build` clean.

## 2026-09-01 — An option that leads to no garment is not offered

**What was done:** Options that cannot produce a garment we can actually make are now disabled rather than merely showing "Preview coming soon" after the fact. Combined with the sequential unlock shipped the day before, the customer walks the specification top-down and is only ever offered choices that lead somewhere. (Both were later removed — the rule the same day, the unlock by the wizard rewrite.)

- **`unavailableSlugs()`** (`components/customizer/depicts.ts`) answers "can any garment still be made in this option, given what has been answered above it?". It builds the set of specifications the garment has actually been photographed in — `photographedSpecs()`, one per photographed option, each carrying its own attribute plus the rest of the cut it declares in `depicts` — and disables every option no surviving spec permits. `OptionTile` and `OptionSwatch` both take a `disabled` prop and render greyed at 45% with `cursor-not-allowed`; the button is genuinely `disabled`, so a click does nothing.
- **A garment with no photography constrains nothing.** There is no evidence to call any of its options unavailable, so `photographedSpecs()` comes back empty and every option stays choosable. Without this carve-out the 16 unphotographed Tops would have had *every* option disabled and become unusable.
- **Correction shipped with it: `back-design` was missing from `depicts`.** The 2026-08-31 entry noted that Back Design deliberately did not withhold the photo. That was wrong, and the master audit is what proved it — the shoot delivered a back view of every colourway and every one is plain and closed, so the back *is* photographed. `depicts` now pins `back-design: normal`, and asking for a lace-up back correctly withholds a picture that would be wrong from behind.

**A dead end found and fixed in testing.** The first version narrowed strictly against every answered attribute. Restoring a session pinned off the photographed set — fit `relaxed`, length `longline`, neckline `turtle`, back `lace-up`, sleeve `long`, all reachable before this change — left *one* selectable option in every attribute: the unreachable one already selected. Nothing led back to a makeable garment. `unavailableSlugs()` now falls back to judging each option on its own merit ("can any garment at all be made in it?") when the current answers make nothing reachable, so the customer always sees both where they are and the way back. Verified: that same stale session now offers 2 options per attribute — the current one and the photographed one.

**Consequence, deliberate and worth knowing:** the T-shirt now offers exactly the five cuts that were photographed. Fit is Body-Fitting only, Length Cropped only, Neckline Crew only, Back Design Normal only, and Sleeves the five shot constructions — so the tee is always ₾45 and the longline (+₾12), turtle (+₾8), lace-up (+₾20) and other modifiers are unreachable on it. That is what "disable options with no available garment" means for a garment photographed in one cut; it can be relaxed to "offer it, but mark it made-to-order" by scoping the rule to the preview-layer attribute alone.

**Verified in a real browser** (headless Edge over CDP): fresh walk reports `FIT 1/5 · LENGTH 1/4 · NECKLINE 1/7 · BACK DESIGN 1/9 · SLEEVES 5/13` selectable, and clicking a disabled tile leaves the selection unchanged. Regression: `womens-blouse` still reports 5/5, 4/4, 11/11, 9/9, 13/13 — nothing disabled; men's single-attribute garments unaffected; the stale-session dead end resolves as described. The earlier suites still pass on top — sequential locks, colour continuity across sleeves with correct fallback, all four angles per sleeve including puff/black's three. No broken images, no failed requests, no console errors; no overflow at 390px. `tsc --noEmit` and `vite build` clean.

## 2026-08-31 — Name the masters after the options they depict, and answer the specification top-down

**What was done:** Two things, both following on from the Style-row retirement earlier the same day. The 510 T-shirt masters were renamed so each file states exactly which combination of customizer options it shows, and the attribute panel now unlocks in order — a customer answers Fit before Length, Length before Neckline, and so on down to Sleeves.

### The masters now name their options

- **Audited before renaming, not after.** Every one of the 510 masters was measured (`profile()` over the garment's row extents and top contour) rather than trusted. The old names declared the *same* fit, length, neckline and sleeve on every file — `Classic_Fit|BodyFit_Above_Crew_Cap` — with only the 6th token varying, so the names could not be taken at face value. Measured, normalised by garment height: hem 0.645–0.705 and waist 0.645–0.705 across all five sleeves, i.e. **one body**; neck dip 0.043–0.052 on 90 of 102 fronts. **There is no relaxed or otherwise different cut anywhere in the set** — every frame is body-fitting / cropped / crew / plain closed back, and only the sleeve changes.
- **The 12 apparent neckline outliers were a measurement artefact**, not a second neckline: all 12 are white, off-white or cream, where the ink threshold loses the pale fabric against the white sweep. Rendered against grey, every one is a plain crew.
- **New name = the option path**: `<fit>_<length>_<neckline>_<back-design>_<sleeve>_<colour>_<view>.png`, using the seeder's own slugs — `body-fitting_cropped_crew_normal_cap_burgundy_front.png`. Views are `front`/`back`/`left`/`right`/`three-quarter`.
- **Four corrections are now baked into the names** instead of being carried as special cases in code: the meaningless `Fit`/`BodyFit` split (measured identical — the two `BodyFit` files sit inside their groups at hem 0.644 vs 0.646 and 0.678 vs 0.679); the typo'd view words (`Fron`, `Fro`, `Bac`, `Rig`, `RIght`, `Lef`) and the one outright wrong one (05 cap/lavender said `Left`; 05 is the right side); the stray `Front` token in the turquoise oversized set; and puff's interchanged cream/off-white outside the fronts.
- **One file was renamed to admit it is not what it claimed.** Puff/black's second side frame is another view of the *left*, not the right. Re-verified independently across all 102 left/right pairs by mask IoU: it overlaps its own left view better unmirrored (0.866) than mirrored (0.709), and it is the only pair in the set that way round — median mirrored IoU is 0.877. It is now `..._puff_black_left-alt.png`, so puff/black offers three angles and nothing has to special-case it.
- **The derived set speaks the same vocabulary**: `WomanTshirtStudio/fitted-*` → `cap-*` (92 files, via `git mv`), so `<sleeve>-<colour>-<view>.png` uses the option slug throughout. The seeder's per-sleeve `'prefix'` field is gone — `TSHIRT_SLEEVES` is now a plain sleeve-slug → colours map and `photoPath()` addresses the file by the slug itself.
- **`prepare-tshirt-photos.mjs` lost its whole translation layer** — the `VIEW`, `SILHOUETTE` and `COLOUR` lookup tables, the `NOT_SHOT` set and the puff colour fix-up are all deleted. `parse()` is now one destructuring line. Re-deriving is a pure resize.

**Proof the rename changed nothing downstream:** the 407 derived files were checksummed before, the masters renamed, the script rewritten, and the set re-derived — **all 407 are byte-for-byte identical** (`md5sum` diff clean, after normalising `fitted-`→`cap-`). The rename itself ran through a two-phase temp-name pass and wrote a reversible manifest, since the masters are gitignored and untracked.

### The specification is answered top-down

- **Sequential unlock** (`AttributeNavigator`): an attribute opens only once every attribute above it has been answered. Fit is always open; Length, Neckline, Back Design and Sleeves start locked — greyed, `disabled`, a `Lock` icon, `—` in place of a value they have not been given, and "Choose Fit first" (`customizer.lockedUntil`, added to both locales). A locked card is genuinely inert: clicking it does not open the panel.
- **Answered ≠ defaulted.** `useCustomizer` tracks `confirmed: number[]` — the attributes the customer actually answered, as opposed to the ones sitting on their seeded default. `selectOption` marks one confirmed even when the answer *is* the default, since the customer still chose it. Persisted with the rest of the session state, and cleared by Reset.
- **Nothing re-locks.** Going back to change the fit after specifying the whole garment does not throw away the neckline and sleeve already chosen — the locks only ever loosen.
- **A saved design reopens unlocked**, since it was specified in full when it was saved.
- **The default garment still shows from the first frame**: the tee opens photographed at ₾45 with everything below Fit locked, so the locks guide the order without hiding what is being bought.

**Judgement calls, flagged rather than assumed:** the locks apply to *every* Women's Tops garment, not only the T-shirt, because all 17 share one attribute chain and the reasoning ("the neckline means nothing until the fit is settled") is generic — say the word and it can be scoped to photographed garments only. Colour is deliberately left outside the chain: it is a property of the whole garment, shown below the spec, and stays changeable from the start.

**Verified in a real browser** (headless Edge over CDP): fresh load shows `FIT[open] LENGTH[LOCKED] NECKLINE[LOCKED] BACK DESIGN[LOCKED] SLEEVES[LOCKED]`; clicking a locked card opens nothing; each answer unlocks exactly the next; changing Fit afterwards re-locks nothing. The earlier photo suite still passes on the renamed files — Relaxed/Turtle/Hip-length each withhold the photo and restore it on the way back, carrying the sleeve; colour carries across sleeves with correct fallback (`cap-emerald` → wide has no emerald → its own colour; `cap-turquoise` → `oversized-turquoise`). Regression: unphotographed Tops lock identically and still show the right placeholder; men's single-attribute garments are unaffected and unlocked; no broken images, no failed requests, no console errors (listener self-tested); no overflow at 390px, where the locked hint stays legible at full weight. `tsc --noEmit` and `vite build` clean.

**Known, not fixed here:** the locked hint interpolates the attribute's database name, so under the Georgian locale it reads "ჯერ აირჩიე: Fit". Attribute and option names are stored in English and rendered directly across the whole spec panel — pre-existing for every garment, made more visible by this string. Fixing it properly means translating the catalogue (a `name_ka` column or an i18n map), not patching this one label into a second naming path.

## 2026-08-31 — Retire the T-shirt "Style" row — the shoots are sleeve options, and the photo answers the spec

**What was done:** The T-shirt no longer has a `Style` selector sitting above its specification. The five studio shoots are now options of the **Sleeves** attribute, read off the file names in `public/assets/garments/New Tshirts`, and the canvas shows a photograph only while the customer's whole specification matches one that was actually shot. Anything else gets the existing "Preview coming soon" placeholder.

- **What the file names say.** Every one of the 510 masters is named `NN._Classic_Fit|BodyFit_Above_Crew_Cap_<shape>_<Colour>_<View>` — i.e. all of them declare the *same* fit, length, neckline and sleeve, and only `<shape>` (Fitted / Wide / Drop(ped) / Oversized / Puff) varies. Measuring the prepared images settled what `<shape>` actually is: the body is one garment across all five (hem 266–284px, waist 266–289px), while the sleeve runs from a set-in cap ending 48% down the body to a dropped shoulder ending at 71%. So `<shape>` is a **sleeve construction**, not a fit — confirmed with the user before building.
- **Sleeves gains three options** (`WomensTopsSeeder::ATTRIBUTES`): `wide` (Wide, ₾4), `dropped` (Dropped Shoulder, ₾4), `oversized` (Oversized, ₾6), placed at the head of the shape family after `long`. The shoot's "Fitted" files are the `cap` option (hence the `fitted-` prefix on disk) and "Puff" is `puff`. These are shared attribute rows, so every Tops garment whose narrowing allows them now offers them too — a shirt or blouse can genuinely be cut with a dropped shoulder.
- **`layer_options.depicts`** (new nullable JSON column, migration `2026_08_31_000001`): the rest of the specification a photograph was shot in, as `layer_category.slug => layer_option.slug`. The five photographed sleeves each carry `{fit: body-fitting, length: cropped, neckline: crew}`. This is data, not a hardcoded frontend rule — any future shoot declares its own cut the same way. Exposed through `LayerOptionResource` as `depicts`.
- **Preview gating** (`components/customizer/depicts.ts`, new): `depictsSelection(option, categories, selections)` is used in two places — `PreviewCanvas` skips a layer whose photo no longer describes the garment, and `Customizer` folds it into `showPhoto` so the placeholder appears instead of a blank canvas. `showPhoto` now also requires the *resolved* option to actually carry artwork, so picking an unphotographed sleeve (Long, Bell, …) shows the placeholder rather than an empty white frame.
- **The photographed attribute is the preview layer.** `seedAttribute` now writes the images, the colourways and `depicts` onto the attribute the shoot varies and sets `is_preview_layer` on it; `seedPhotoLayer` and the `style` category are gone. `seedGarment` deletes any category the seeder no longer defines, so a reseed converges instead of leaving the retired row behind.
- **One cover colour for all five sleeves — Burgundy.** Previously each style opened on its own cover (navy / olive / camel / orange / pink), which made sense when they were separate "styles". As sleeve options they sit in one tile grid, so a single colour lets the tiles compare the sleeve rather than the colour, and changing sleeve no longer changes the garment's colour underneath the customer.
- **Colour now follows the garment, not the option** (`useCustomizer.selectColor`): choosing a colour propagates by *name* to every sibling option in the same category that was shot in it. Picking Camel on Cap and switching to Puff keeps Camel; a sleeve that shoot never covered in that colour (Emerald is in Fitted's 23 but not Wide's) keeps its own. Without this the restructure would have reset the colour on every sleeve tap.
- **The old Classic shoot is retired.** `WomanTshirtClassic/` (9 colours) measured as the same cut as the studio Fitted set (hem 280 vs 284, sleeve 46% vs 48%), so it would have collided on the `cap` combination. The studio set covers 8 of its 9 colours and adds 15 more. Nothing references the folder any more; the files are left on disk rather than deleted.
- **Pricing is unchanged for the photographed tee.** All five photographed sleeves stay at ₾0 on the T-shirt (`$free` in `seedAttribute`), as the style options did, so the garment still opens at its ₾45 card price. Deviating from the shoot still costs: Longline ₾57, Turtle ₾53, Lace-up back ₾65.

**Verified in a real browser** (headless Edge over CDP, `/customize/womens-t-shirt`): opens at ₾45 on the burgundy cap-sleeve tee with no Style row and 5 spec cards; all five photographed sleeves swap the photo and keep the colour; Long/Sleeveless show the placeholder; Relaxed fit, Longline, V and Turtle each withhold the photo and each restores it on the way back, carrying the sleeve selection across; Back Design (not in `depicts`) correctly leaves the photo alone; all four angles resolve per sleeve and colour, and puff/black still offers the three that were shot; Camel and Turquoise carry across sleeves with correct fallback. Regression pass: unphotographed Tops (blouse, crop top) still show "we haven't photographed this garment yet"; men's garments, which keep their own `style` preview layer with `depicts: null`, render unchanged; a stale sessionStorage store pointing at the deleted `style` category recovers to defaults; no console errors; no horizontal overflow at 390px. `tsc --noEmit` clean.

**Known, not fixed here** *(fixed 2026-09-06 — see that entry)*: `tsconfig.json` sets `"ignoreDeprecations": "6.0"`, which TypeScript 5.7.3 rejects — `npx tsc --noEmit` fails on the config before it type-checks anything (pre-existing; there is no `typecheck` npm script, so nothing caught it). Attribute and option names are stored in English in the database and rendered directly, so the spec panel stays English under the Georgian locale — pre-existing across all garments, not introduced here.

## 2026-08-31 — Side views restored

Reverses the 2026-08-30 withholding ("Side views withheld"), at the customer's request. All four
angles are offered again: `PHOTO_VIEWS = ['front', 'back', 'left', 'right']`.

The measurement behind the withholding still stands — within one style the side
profile varies 9-13% between colours where the fronts vary 0.3-0.8%, so flipping
colour on a side view can read as a slightly different cut. What was wrong was the
conclusion drawn from it. The inconsistency is between colours, and a customer
configures one garment in one colour at a time; it surfaces only when changing
colour while already looking at a side view. Hiding 203 photographs to avoid that
narrow case cost more than it saved.

Worth restating, because the withholding implied otherwise: the side views were
never unidentified. Every one was checked to be the right colour (sampled dye
against its own front, all 408), the right style, and a true mirror of its pair —
101 of 102. The single exception, `puff/black`'s right view being a second frame of
its left, remains excluded, so that one garment offers three angles rather than a
wrong fourth. `photoPath` returning null for an absent file is what makes that
degrade cleanly instead of 404ing.

Verified: every colour of every style now carries front, back, left and right —
589 image paths, none missing. Driven in the browser: four view tiles, each colour
loading its own side files, `puff/black` showing three, no console errors and no
failed requests.

## 2026-08-31 — QA round: custom orders were losing their configuration

Four fixes from an independent QA pass, one of them data loss that had been silently
running since commit 8c949f4.

- **Custom orders stored only the spec.** `validate()` returns just the sub-paths it
  has rules for, so once `customization.spec.*` was given rules, the `selections`,
  `color_selections`, `sub_selections` and `fabric_id` beside it were dropped from the
  array that gets saved. Nothing looked broken — the tailor-facing spec survived — but
  every order since had lost its machine-readable configuration, so the design could
  not be reopened, re-ordered or reported on, and an order with no spec lost the
  `customization` key entirely. Fixed by giving each key its own bounded rule rather
  than storing the raw input, which is what the nested rules were added to prevent.
  Verified by POSTing two real orders and reading the rows back: all seven keys now
  persist, including the spec-less case.
- **An order now names its garment.** `garment_type` is a taxonomy bucket — all 19 Tops
  file under `shirt` — so a corset top and a hoodie reached the tailor as the same
  line. `product_name` and `product_slug` travel with the configuration, and
  `readProductName` heads the spec list with it on both tailor screens and the review
  page, falling back to the taxonomy label for upload-path and historical orders.
- **The Continue button was unreachable on phones**, and not for the reason it looked.
  The consent-banner reserve works correctly — `AnalyticsConsent` publishes its
  measured height and `body` pads by it, measured at 145px in English and up to 204px
  in Georgian, with zero overlap at every size. The real cause was this branch's own
  sticky rail: a square preview plus its angle tiles is ~436px, and pinned on a 740px
  phone it owns y=48-484 while the page tail lands at 418-466, so the CTA sat under it
  at every scroll position. Capping the height only moves the failure to a smaller
  screen — the rail is now pinned only once there are two columns. Verified clickable
  at 360x740, 375x667 and 390x844 in both locales.
- **"1 options".** The count strings were flat, so English was wrong at n=1 — live on
  mens-chino-trousers. They now carry i18next `_one`/`_other` forms and the callers
  pass `count`. This also separates two keys that had been identical in English:
  attributes read "6 details", options read "10 options" / "1 option".
- **Housekeeping**: the design-handoff zip is out of the web root (it was returning
  HTTP 200 at `/assets/garments/`) and now sits in `storage/app/design-handoffs/`,
  which is not served and is gitignored.

## 2026-08-30 — Side views withheld: the shoot poses them inconsistently

Reported as "changing colours of side view shirts gives us absolutely different
shirts". It is not a mapping fault — the mapping is right — it is the photography.

- **What was verified correct.** Traced seven colourways through the live browser:
  every colour loads its own file for every angle. Sampled the dye of all 408
  images: each side and back view matches its own front, so no colourway is
  contaminated by another. 101 of 102 left/right pairs are true mirrors, all facing
  the way the original Classic shoot faces.
- **One real defect, fixed.** `puff/black`'s 05 master is a second frame of the LEFT
  side, not the right: it overlaps its own left view at 0.94 unmirrored against 0.76
  mirrored, where all 101 other pairs are the reverse. It is excluded in
  `scripts/prepare-tshirt-photos.mjs`, and `photoPath` now returns null for an angle
  that is not on disk rather than pointing the database at a missing file.
- **The actual cause.** The side masters are posed inconsistently. Measuring the
  garment's depth at the hem, within a single style: fronts vary ±0.3-0.8%, sides
  vary ±9-13%. A leave-one-out classifier that places 0 of 102 front views in the
  wrong style misplaces 47 of 102 left views and 49 of 102 right views, with margins
  of 0.002-0.005 — so side-on, the five cuts differ by less than one cut varies
  between its own colours. Changing colour genuinely does read as a different
  garment. Not a batch effect: the neutral colourways separate from the saturated
  ones by under 1.3 sigma. No scaling fixes it; it is rotation and drape in the
  source.
- **So the customizer offers Front and Back only**, via `PHOTO_VIEWS` in
  `WomensTopsSeeder`. Fronts and backs measured consistent (±0.3-3%). The original
  Classic shoot has the same fault more mildly (±6-8%) and is withheld with the rest,
  rather than leaving one style of the T-shirt rotating and five not. Other garments
  are unaffected — sleeveless-tank is a different shoot and still offers four angles,
  so rotation is not uniform across Tops. Nothing is deleted — all 407
  files stay in `WomanTshirtStudio/`; putting `'left'` and `'right'` back in that one
  constant restores them when a consistently posed re-shoot lands.
- **The switcher sizes its tiles as if there were always four angles** and centres
  them, so withholding a view changes how many tiles there are but never how big.

## 2026-08-30 — Customizer restructured to the studio handoff

Implemented the `Customizer UX restructure` design bundle in the real components.
Structure and affordances only — the palette, type and data model are the ones the
repo already had, and the tokens the handoff quotes were checked against
`app.css:1481-1486` rather than taken on trust.

- **Two columns.** A pinned left rail holds the photograph and, under it, the angles
  it can be seen from; the right column carries the garment name and running total,
  the specification, the colourway, the price breakdown and the CTA. Single column
  below 900px, where the rail is capped so a square preview plus its tiles cannot
  fill the screen and pin there.
- **The specification is now readable without opening anything.** Six spec cards, each
  showing its attribute, the current choice, its surcharge and how many alternatives
  exist. Opening one swaps the grid for that attribute's options and leaves everything
  else standing.
- **Preview surface is a square white card** with a hairline, instead of a full-height
  bleed. The photographs are square, so nothing is cropped and the placeholder keeps
  the same footprint.
- **View switcher shows the angles** as four tiles carrying the real photographs rather
  than a prev/next stepper. The handoff drew striped placeholders because it had no
  artwork; we have four views per colourway, so the tiles use them.
- **Colour swatches are square chips**, and the CTA is `--kere-burgundy`, the brand
  accent the rest of the site uses — the old black button was the outlier.
- **Deviations from the handoff, all deliberate.** Its own 72px "Kere" header bar was
  dropped: the page already renders the site `Navigation`, left exactly as-is per
  standing instruction. Its uniform mark-box option tiles are used only for labelled
  attributes — Style now carries six photographed options, so those stay picture tiles.
  The back button is 44px rather than 36px, and Reset carries a 44px hit area, because
  the handoff also asks for a 44px touch minimum. And its drill-down hides the colour
  row, price card and CTA along with the spec grid; here they stay, separated from the
  open attribute by a rule. The moment a choice is changing the total is the moment the
  total is worth seeing — picking Hip-length shows ₾50.00 and the itemised
  `Length: Hip-length +₾5.00` without leaving the attribute.
- **i18n**: six new keys in both `en.json` and `ka.json`, verified in sync. The price
  card's `Base price`/`Total`/`Fabric` labels were hardcoded English and are now
  translated — the handoff reproduced that bug because it was in the shipped code.
- **Verified in the browser**: all six styles and their colours swap correctly; the
  placeholder still replaces the garment on an unphotographed attribute; Longline +
  Turtle prices at ₾65 across the header, the price card and the CTA; both locales
  render with no raw keys and no dollar signs; no console errors, no failed requests,
  no horizontal overflow at 390px; every customizer button meets the 44px touch
  minimum (the three that do not are pre-existing site-nav buttons). Men's garments,
  the other Tops, the designer, marketplace, cart and the admin guard all still work.
- **Applies to every garment**, not just the T-shirt: `Customizer.tsx` renders all 31
  active customizer products. The two-level collar picker is preserved though no active
  product uses it — only the inactive `witeli-maika` does.

## 2026-08-30 — The T-shirt studio shoot: five sleeve constructions, 102 colourways

510 new photographs at `public/assets/garments/New Tshirts/` folded into the existing
Women's T-shirt, alongside the original Classic shoot rather than replacing it. The
Style layer now holds six options instead of one.

- **What the photographs actually vary.** Every one of the 510 is the same garment —
  Classic, cropped, crew neck, cap sleeve — in five sleeve constructions and up to 23
  colours. Fit does not vary: measured across all 102 configurations the hem spans
  584-625px, which is one body, not five. So `fit`, `length`, `neckline` and
  `back-design` stay the labelled selectors they already were, and `depicts` still
  pins body-fitting / cropped / crew / cap.
- **Modelled as Style options**, which is already the preview layer: `classic`
  (9 colours, unchanged and still the default) plus `fitted` (23), `wide` (23),
  `dropped` (20), `oversized` (23) and `puff` (13). 111 colour rows in total. No
  attribute vocabulary was widened — the line-wide ATTRIBUTES list the other 16 Tops
  share is untouched.
- **Each style opens on its own colour** — Classic burgundy, Fitted navy, Wide olive,
  Dropped camel, Oversized orange, Puff pink — because five styles thumbnailed in the
  same black read as one garment repeated, and the tile is meant to preview what
  selecting it gives you. The cover colour is independent of colour order, so the dots
  stay in one canonical sequence across every style.
- **Three filename faults corrected by measuring, not by trusting the name.** Two files
  labelled `BodyFit` measure identically to their `Fit` group and fill that group's one
  missing colour; one colour set carries a stray `Front` token mid-name; and Puff's
  off-white and cream views are interchanged, the `(1)` copies being the off-white ones,
  separable by red-minus-blue warmth (13 against 25). The numeric `01.`-`05.` prefix is
  the reliable view axis — nine trailing view words are typos, and one contradicts its
  own prefix.
- **`scripts/prepare-tshirt-photos.mjs`** derives the web-ready set from the masters:
  407 files at 700x700 in `WomanTshirtStudio/`, quantised to 200 colours (~59KB each,
  indistinguishable from lossless at 4x zoom). It reframes every shot to the frame
  `WomanTshirtClassic/` already uses — garment 411px tall, shoulder line 38px down,
  centred — because the masters are shot larger and lower, and the side views at a
  different zoom again (1000±44px against the front's 904±6). Normalising on height is
  safe: height is constant across all five silhouettes while width, 1149 fitted to 1231
  oversized, is what distinguishes them. Every written file is re-measured to prove the
  garment was not cropped.
- **The masters are gitignored**, like both earlier batches — 664MB that must never
  reach a deploy.
- **Not integrated**: the 102 three-quarter views. `layer_option_colors` stores
  front/back/left/right only, and adding a fifth angle is a schema, API, types,
  ViewSwitcher, PreviewCanvas and admin change — a feature, not part of this import.
- **Verified in the browser**: all six styles swap the garment; colours swap within a
  style; the placeholder still appears on
  unphotographed attributes instead of a wrong garment; Longline + V prices correctly at
  ₾57; no console errors, no failed requests, no horizontal overflow at 390px; both
  locales render. Seeding three times running leaves 546 options and 174 colours with
  zero duplicates, and all 590 image paths in the database resolve on disk. Men's
  garments, the other 16 Tops, the designer, marketplace and cart all unchanged.
- **Known, carried over unchanged**: with a length or neckline the studio has not shot,
  the list screen still shows the photographed cropped crew tee. That is the existing
  deliberate behaviour from "Hold the Classic photo until a choice we have no photo of",
  not new — but it is more visible now there are six styles to reach it from.

## 2026-08-30 — Import Mariami's design pass — design only, Wishlist feature left behind

**What was done:** Pulled the two commits Mariami pushed to `origin/mariam-changes` since 2026-08-24 (`5eb5f4b`, `7f9d0a2`) onto a branch off `main`, taking **only** the design changes. Her branch forks at `2c7fe0e`, so nothing on `main` after that point (the T-shirt-shoot revert chain) was disturbed; the two histories touch no file in common, so every design file was taken whole rather than merged.

- **Cherry-picked whole:** `5eb5f4b` — evening-dress / jumpsuit / suit cutouts wired into `garmentTaxonomy.ts` (those three women's categories previously fell back to an emoji).
- **Taken from `7f9d0a2` (design):** `app.css` + 63 frontend files. The landing drops wine text for near-black (`#111111` / `#6c625b`) and a flat `#E4E0D7` header with no blur or shadow; `FeaturesSection` becomes a sticky-image split; `SizeFitSection` becomes a full-bleed video campaign; `GuaranteeSection` moves to an embossed-ivory review card with gold-foil stars; `MarketplaceCarousel` gains a category filter row, per-card image arrows and a size strip; `Marketplace` gains a dedicated mobile layout; the whole customizer is restyled off `slate-*` onto the brand greys; `CustomizePage` adopts the site `Navigation`; new `NewsletterPopup` + `JoinSection`; a site-wide copy trim (~40 subtitle/description paragraphs removed) reflected in both locales.
- **Deliberately excluded (not design):** the entire **Wishlist feature** she bundled into the same commit — `WishlistController`, the `wishlist_items` migration, the `User`/`Product` `belongsToMany` relations, three `routes/api.php` routes, `WishlistPage.tsx` and its route, the heart button and "added to wishlist" modal in `Marketplace.tsx`, and the `wishlist.*` i18n block. Marketplace was hand-edited so the mobile redesign survives without it; both locales are back to key-for-key parity at 1353 keys.
- **Also excluded:** `WomensTopsSeeder.php` — her change re-points the T-shirt at a `WomanTshirtKere` front-only shoot with 4 colours and re-adds the `colors()->…->delete()` sweep, which is exactly what `1f2ab6d` and `b173bc2` removed from `main` on purpose. Taking it would have silently undone the customer's revert. The `WomanTshirtKere`/`WomanSweaterKere` photo folders were left out with it, as were three unreferenced 2–3 MB textures (`review-card-red-texture`, `ivory-embossed-popup`, `silver-foil-popup`).
- **Kept:** `ClothingSeeder.php` — swaps five dead Unsplash URLs for local Kere catalog photography. Data, but purely an image swap; **needs a reseed to show up**, which is why the marketplace still renders rotated Unsplash stock (concert/landscape photos) against dress names.

**Verified in the browser** (headless Edge over CDP, Laravel + Vite): landing, marketplace (390 / 1440), `/customize/womens-blouse`, `/about`, `/partners`, `/our-tailors`, `/help`. All mount clean, zero console errors, no horizontal overflow at 1440, ₾ renders throughout, and the adaptive dark navbar still flips correctly on the dark-hero pages. `tsc --noEmit` and `vite build` both clean.

**Defects fixed in the imported code:**

- **`NewsletterPopup` interrupted every visit.** Nothing was persisted, so the timer re-fired on every landing mount. Now gated behind `kere_newsletter_seen` (localStorage, `kere_`-prefixed like `kere_analytics_consent`/`kere_lang`), written on any dismissal *or* submit, and read through a `try/catch` so private mode degrades to the old behaviour rather than throwing. The Join banner's `kere:open-newsletter` event deliberately ignores the flag — an explicit click should always open it, with a fresh form.
- **The popup lost the stacking contest with its own page.** Overlay and `.kere-site-header` were both `z-[100]`, and the header renders after `<NewsletterPopup />` in `Landing.tsx`, so it painted *over* the backdrop and stayed clickable — Sign In included — behind an `aria-modal="true"` dialog. Overlay moved to `z-[130]`: above the navbar (100) and the cart drawer (110/120), still below the cookie banner (200) so consent stays actionable, and below the mobile nav overlay (1000).
- **Submitting was indistinguishable from dismissing.** The handler just closed the dialog. There is no newsletter endpoint anywhere in this project — the footer form is the same UI-only stub — so the fix matches the footer: the form is replaced in place by `footer.newsletterSuccess` under `role="status"`, reusing the existing key in both locales rather than adding a new one.
- **Colour, size, fabric and price were unreachable on a phone.** The per-menu triggers are `sm:block`, and the mobile panel was hardcoded to `activeFilter === 'category'`, so the Filters button opened one of five menus and the rest had no entry point. The panel now renders whichever menu is active behind its own scrollable tab row, with the same Reset control the desktop dropdown has.
- **Two animations off-spec.** `GuaranteeSection` entered at `0.75s` on a custom cubic-bezier; now the standard fade-up (`y: 24`, `duration: 0.6`, `viewport once`) matching `CTASection`. The new mobile filter panel had no `transition` at all, so Motion applied its default spring; pinned to `duration: 0.15` like the sort and desktop-filter dropdowns it sits beside.
- **Pre-existing, fixed because this change amplified it:** `checkboxRow` returned an unkeyed `<button>` into four `.map()` calls, logging a React key warning whenever a filter opened. Now keys on its label (unique within each menu). Rendering `renderFilterContent` in a second place would have doubled the noise. Confirmed gone while cycling all five tabs.

**Corrected from the first pass:** the scroll lock was reported as broken. It is not. `body { overflow: hidden }` propagates to the viewport when `html` is `overflow: visible`, and the original probe used `window.scrollBy()`, which is programmatic and bypasses `overflow` regardless of any lock. Re-measured with real `Input.dispatchMouseEvent` wheel events over the backdrop: `scrollY` stays at 0. `CartDrawer` and `MeasurementGuideModal` use the same pattern and are equally fine.

**Verified after the fixes:** popup lifecycle driven end to end in the browser — opens on a clean profile, submit swaps the form for the Georgian success copy and writes the flag, a reload leaves it closed, and the Join banner still forces it open. Mobile filter tabs confirmed rendering size (`XXS`–`XXL`) and the price slider, not just categories. Navbar hit-testing under the open modal returns the backdrop, not the header. `tsc --noEmit` and `vite build` clean; landing, marketplace, customizer, `/about` and `/partners` all mount with an empty console.

**Left for a product call (design decisions, not defects):** Marketplace has no search input below `sm` — the field is `hidden … sm:block` and the old inline one was deleted, so restoring it means re-opening her mobile layout. `CustomizePage` dropped its `StudioBreadcrumb` and back control. The `LayoutGrid` glyph in the mobile filter bar is `aria-hidden` and inert, but it reads as a control and holds the centre of a three-column row.

## 2026-08-24 — Reverted: the second T-shirt shoot and everything built on it

Reverted at the customer's request, back to the state before the second batch of T-shirt photographs arrived. Five commits undone: the re-shoot, the sleeve-fit model, the Style restoration, and the move of sleeve fit inside Sleeves.

- **The T-shirt is as it was**: the `Classic` style layer carrying the original nine colours from `WomanTshirtClassic/`, five attributes plus Style, no sub-options, `Cap` as the photographed sleeve, ₾45.
- **The second batch is still on disk** at `public/assets/garments/WomanTshirtCassic2/` — 23 colours, five views, higher resolution — and is gitignored like the first set of masters. Nothing in the app references it. It is one shoot of the same tee with a **fitted** sleeve, where the shipped photographs show a **relaxed** one; that difference is in sleeve volume, not length, and is visible only when the two sleeves are cropped and compared at matched scale.
- **A migration undoes the data half**, because a seeder only ever adds: it deletes the Fitted/Relaxed sub-options from every women's-tops sleeve and clears the `children_label` and preview flag they set. Without it the customizer would resolve a sub-option over its parent and point the canvas at photographs no longer in the repository. Scoped to women's tops — the men's garments use sub-options for their collar variants.
- **Verified after reverting**: Style/Classic with nine colours is the preview layer again, no sub-options anywhere, every image path across all 17 Tops resolves, the T-shirt opens at ₾45 on the photographed cut, and twelve browser suites pass.

## 2026-08-24 — QA fixes: saved designs reopen intact, every advertised price is reachable

Five findings from the QA pass on the women's designer. Two were on the save/reopen seam, which had never actually worked end to end.

- **"Edit design" opened a default garment (H-1) — two faults stacked.** `CustomizePage` ignored the design being edited entirely: it rendered `/customize/:slug` and let the customizer seed itself from defaults, so every choice in a saved design was silently discarded the moment it was reopened. It now fetches `/api/customizer/designs/{id}` when `?design=` is present, holds the customizer behind a `designLoading` gate — mounting first would seed from defaults, then re-seed, flashing the wrong configuration and overwriting the session copy — and `useCustomizer` takes a `savedConfiguration` that outranks the per-tab session state, because a customer who asked for this design should not lose to a half-finished one left in the tab. `MyDesignsPage` links with the id.
- **The API could not have supplied the answer anyway (M-3).** `SavedDesignResource` returned `selections` as a **list**, not a map: `{110: 173}` came back as `[173]`, with the category ids — the half that says which attribute an option belongs to — gone. Root cause is in Laravel, not our code: `JsonResource::removeMissingValues()` runs `array_values()` when every key is numeric, and every key here is a database id. `preserveMaps()` now recurses the configuration and casts each non-list array back to an object. Confirmed on the wire for `selections`, `color_selections` and `sub_selections`.
- **The consent banner covered the Continue button on Georgian phones (M-4).** The earlier fix pointed the wrong way — the customizer reserved a fixed `pb-28` (112px) guess for a banner whose height it could not know. The banner now measures itself and publishes `--kere-consent-h`; `body` reserves exactly that. It matters because the guess was never close: the banner is 145px in English at 360px wide and **204px in Georgian**, where the copy wraps differently. The variable is cleared when the banner is dismissed or unmounts, so no other page inherits dead space.
- **Two garments advertised a price you could not reach (M-5).** Narrowing retires options per garment — an Off-shoulder Top has no plain neckline, a Tunic no short length — and those happened to be the zero-cost ones, so the cheapest configuration a customer could actually build sat above the price on the card. The seeder now subtracts the cheapest surviving modifier for each attribute, so a zero point always exists whatever narrowing removed. All 17 Tops now reach their advertised base exactly.
- **The design endpoint accepted any integer (L-6).** `configuration.*` was unvalidated free-form JSON: ids that never existed, ids belonging to a different garment, and unbounded maps all stored happily. Now bounded (`max:30`), checked for existence, and checked for **ownership** — every option must belong to the product being saved. Extended during verification, which found the first version incomplete: `sub_selections` is keyed by its parent option, so both sides of it are checked too, and a colour must belong to the very option it is keyed under, not merely to the same product.
- **Verified end to end.** Restore: in a tab with sessionStorage cleared, a saved design reopens with all six attributes and its colour intact (Oversized / Longline / Turtle / Cut-out / Bishop / Brown), demonstrably different from the defaults, and an unknown or foreign design id falls back to a usable garment rather than an error. Round trip through the UI itself: pick a non-default sleeve → Save Design → the row exists via the API → reopening restores that sleeve. Prices: all 17 Tops reach their base exactly, ₾45 T-shirt through ₾120 Evening Top. Banner: with Clarity configured against built assets — it cannot mount locally otherwise — at 360×740, 390×844 and 1440×900 in both locales, the reservation equals the measured height and, scrolled to the end of the page, the CTA hit-tests to itself with its bottom edge above the banner's top edge. Validation: foreign option, foreign sub-selection, mismatched colour pair, unknown ids and 31 selections all rejected; legitimate saves still pass. All twelve earlier browser suites re-run green.
- **Test-harness notes.** Three false results, all from the probe rather than the product: selecting the CTA by document order picked the `lg:hidden` mobile row, which is `display: none` on desktop and answers every geometric question with zeros — pick by measured size instead; `scrollIntoView({ block: 'end' })` parks the button flush against the viewport bottom, i.e. under the banner by construction, so the assertion must scroll to the end of the document the way a customer does; and `\s` inside a plain template literal is eaten before the page sees it, which silently turns a regex into a different regex. `String.raw` for anything evaluated in the browser.
- **Pre-existing, noted not fixed** (outside this change, flagged for a cleanup pass): `FinalPreview.tsx:248` passes `title` to a Lucide icon and `MeasurementGuideModal.tsx:113` references the `JSX` namespace — both fail a strict `tsc --noEmit`, though Vite builds fine since esbuild does not typecheck. The landing page also logs a Motion "container has a non-static position" warning and one testimonial avatar from `images.unsplash.com` is blocked by ORB; both reach production consoles.

## 2026-08-22 — Code review fixes: the studio order now reaches the tailor

Three blockers from the review of the women's-designer work. All three were on the exit seam — the studio captured a rich configuration and the order flow dropped it.

- **The configuration never reached the tailor.** `getConfiguration()` returned raw ids (`{categoryId: optionId}`), and nothing rendered them: `OrdersList` showed fabric/colour/measurements but not the customization, `AvailableDesigns` — the bidding view — did not even declare the field, and `OrderReview` used it only as a truthy flag to print "Custom design from studio". A tailor priced a Corset Top seeing "Custom: shirt" and four measurements. Ids are also not a durable record: retiring an option leaves historical orders pointing at an unresolvable row.
  - `DesignConfiguration` now carries a `spec` snapshot — `{ attribute, option, price_modifier }` per line, taken at order time from the labels already on the client, keeping the ids alongside for reopening the design. New `DesignSpecList` renders it in all three places. Sub-selected children win over their parent and the chosen colour folds into the style line.
  - Bounded server-side (`max:30` lines, typed and length-capped) — the parent array only limits its top-level key count, so nested content was otherwise unvalidated free-form JSON. Payloads without a spec still validate, so existing orders are unaffected.
- **Three different prices.** `estimated_price` was `product.base_price`, discarding the configured total the customer had just read. Verified on `womens-blouse`: CTA showed ₾151, review quoted ₾85 + ₾15 shipping = ₾100 — a 44% understatement. Harmless before this line of work, because every men's option has a modifier of 0; the new attributes add up to +₾66. `onOrder` now receives the live total and the draft records it.
- **`garment_type` was never set on the `/customize/:slug` path.** Only `ProductStep` set it, but the customizer is also reached from "Edit design" in My Designs and by direct link. Fresh tab: `TailorSelectStep` saw an empty value and bounced to `/design`, losing every choice. Same session, worse: a draft left over from browsing Blazers filed a camisole order as a jacket and matched it against jacket tailors. `CustomizePage` now derives it from the taxonomy it already looks up for the breadcrumb, falling back to the product's own category.
- **Verified end to end**: configured a blouse to ₾151, confirmed the draft carries `garment_type: shirt`, `estimated_price: 151`, and a five-line spec with readable labels and modifiers (`Neckline: Sweetheart (+₾12)`, `Back Design: Lace-up (+₾20)`) alongside the raw ids; OrderReview renders the spec and quotes ₾151 + ₾15 = ₾166. Validation accepts a well-formed spec, rejects 31 lines and an overlong attribute, and still passes a legacy payload. Both tailor endpoints return `custom_design_data` wholesale, so the spec reaches `OrdersList` and `AvailableDesigns`.

Remaining review findings not addressed here — the client-side catalogue filter, the duplicated garment-label maps, the unenforced taxonomy/DB agreement, the dead `/api/customizer/preview` endpoint, `getConfiguration()` dropping `subSelections`, and the `'collar'` string literals — are logged for a cleanup pass. The label-map duplication should land before the second category seeder.

## 2026-08-22 — Price row moves into the flow; CTA renamed to Continue

- **The mobile price row is no longer fixed to the viewport.** It now sits at the end of the options column, so it no longer floats over the page. It had to move *inside* that column: the customizer's root is a two-column grid, and as a grid sibling an unfixed row would have claimed a cell of its own on desktop.
- With nothing fixed at the bottom any more, the `--kere-bottom-bar` machinery added earlier the same day is gone — the Customizer no longer publishes the variable and the consent banner is back to a plain `bottom-0`. The banner's tightened mobile padding stays. Clearance now comes from the column's own bottom padding, so the banner cannot sit on the price row at the end of the page.
- **The primary button no longer says "Order".** It reads *Continue* (`გაგრძელება`), and *Continue — ₾45.00* on desktop. "Add to cart" was considered and rejected: the cart is explicitly for marketplace products — `CartItem` carries a `productId`, size, colour and quantity, with no shape for a custom design's configuration — and the button goes to tailor selection, not a cart. Labelling it "Add to cart" would have described something the button does not do. The old `customizer.order` / `orderPrice` keys were removed from both locales.
- **A 2px overflow this introduced, caught and fixed before shipping**: every child of the price row is `shrink-0`, so the Georgian labels (`სულ ₾45.00 გაგრძელება` plus two icon buttons) pushed it to 362px on a 360px screen. Tighter gap on phones fixes it; `flex-wrap` keeps it safe for longer prices or labels.
- **Verified**: nothing fixed to the bottom at 360/390/1440 in either locale, all `position: static`; 0px horizontal overflow everywhere (measured against `clientWidth`); CTA reads Continue on phone and Continue — ₾45.00 on desktop, translated, with no leftover `შეკვეთა` and no raw i18n keys; no console errors. All ten earlier suites re-run green.

## 2026-08-22 — Desktop CTA row no longer forces a horizontal scrollbar in Georgian

- Found while verifying the consent-banner fix: on desktop the whole page had a horizontal scrollbar, **~19–25px of overflow, Georgian only**. The customizer's desktop Reset / Save / Order row is a plain flex row, and `Button` sets `whitespace-nowrap`, so the longer Georgian labels (`გადატვირთვა`, `დიზაინის შენახვა`, `შეკვეთა — ₾45.00`) could not shrink and pushed past the 420px column. Worse on the men's garments, whose three-digit prices make the Order label longer still.
- The row now wraps (`lg:flex-wrap`). Measured 0px overflow at 1024, 1280 and 1440 in both locales.
- **Pre-existing, not introduced here** — the row has always been a non-wrapping flex. It went unnoticed because every responsive assertion in this session compared `scrollWidth` against `innerWidth`, and `innerWidth` *includes* the scrollbar gutter: at 1440 the real content box is 1425, so a 1444px-wide layout still read as "no overflow". Comparing against `document.documentElement.clientWidth` is what surfaced it. Worth remembering for any future responsive check.

## 2026-08-22 — Cookie banner stops covering the order bar

- **The consent banner sat on top of the customizer's order bar on phones**, hiding the running total and the Order button until a visitor dismissed it — a conversion problem, not a cosmetic one, and it appeared on every first visit.
- The banner is global and fixed to the viewport bottom, while the order bar is page-level, so the banner had no way to know it was there. The Customizer now publishes the bar's measured height as `--kere-bottom-bar` on the document element, and the banner offsets itself with `bottom-[var(--kere-bottom-bar,0px)]`. Measured, not hardcoded, so it survives changes to the bar's contents or padding.
- The bar is `lg:hidden`, so on desktop it measures 0 and the banner sits flush exactly as before. The variable is removed when the customizer unmounts, so no other page inherits an offset.
- Also tightened the banner on phones — smaller padding, smaller text, tighter gaps — so it takes less of a small screen while it is up.
- **Verified**: bar measures 65px and the CSS variable matches; the banner's bottom edge lands exactly on the bar's top edge at 360×640 and 390×844, with no overlap; desktop resolves to `0px`; the variable is cleared after navigating away. Analytics is unconfigured locally so the real banner cannot mount — the mechanism was proved with a stand-in using the banner's exact positioning, then the real banner was verified against production, where Clarity is configured.

## 2026-08-22 — View switcher moves above the colours and loses its chrome

- The front/back/side control sat below the details list in its own white card with two outlined buttons. It now sits **directly above the colour picker**, so on phones it reads as a caption under the pinned garment rather than a stray widget further down the page.
- Stripped to a chrome-free row: ghost arrow buttons and a small uppercase label, no card, no borders. It captions the photo instead of competing with it. Buttons remain `<Button variant size>` per the project convention.
- Phone page height fell again, 1118px → **1072px**.
- **Verified**: the switcher renders above COLOR on both phone and desktop; all four angles still cycle (front → back → left → right, each loading its own file); the longest Georgian label (`მარჯვენა მხარე`, 111px) does not wrap and causes no overflow at 360px; the control still hides while the preview is a placeholder. All nine suites re-run green.

## 2026-08-22 — Attribute list becomes a wrapping row of tiles

- **Six full-width rows were the last thing eating the phone screen.** The stacked details list ran ~370px, which is why the garment and the choices still could not sit together. The attributes are now a wrapping flex row of tiles, two to a row, each showing the attribute name above its current value and price delta.
- Measured: the list dropped from ~370px to **198px at 360×640 and 179px at 390×844**, taking the whole page from 1319px to **1138px / 1118px**. With the pinned preview above, the photo, the colour picker, all six attributes, the view switcher and the price bar are effectively on one screen.
- Desktop benefits too — in the 420px column the tiles land two to a row at 189px each, so the panel is denser without changing the interaction. Tapping a tile still opens that attribute's options exactly as before.
- The chevron affordance went with the rows; the bordered tile carries it now, matching `OptionSwatch`, which is already a bordered tappable tile. Removed the then-unused `ChevronRight` import.
- **Verified**: no horizontal overflow at 360, 390 or 1440; six tiles in three rows at every width; drill-down, colour swap, persistence and the placeholder states all unchanged; men's chino trousers unaffected. All eight earlier suites re-run green.

## 2026-08-22 — Pin the preview on phones so changes are always seen

- **The garment scrolled out of view while you configured it.** The page runs ~1319px on a phone, so as soon as a customer moved down the details list the photo was gone and every change happened off screen. Putting the colour picker under the photo (previous entry) fixed the colour case but nothing below it.
- The preview column is now `sticky top-16` on phones — pinned directly under the 4rem navbar — and stays there through the whole page. Verified pinned at `top: 64` while scrolled to the very bottom on 360×640, 375×667 and 390×844, with a colour tap from that position repainting the pinned photo. From `lg` the existing `top-24` sidebar behaviour is unchanged.
- Two details the sticky needs: the page colour behind it (`bg-[var(--kere-page)]`), or scrolling content shows through the transparent canvas; and `z-10`, to sit under the `z-50` navbar but above the options panel.
- **The canvas shrank on phones from `h-56` to `h-40`** (224px → 160px) to pay for the pinning, which also cut the page from 1375px to 1319px. The placeholder box follows the same footprint, with its icon, heading and body scaled down at that size so nothing clips — measured `scrollHeight` 158 inside a 160px box. Tablet and desktop sizes are untouched.
- **Verified**: preview visible at the top and still visible scrolled to the bottom on three phone sizes; colour tap from the bottom repaints the pinned photo; placeholder garment fits without clipping; attribute-open state keeps the preview on screen; desktop preview still 740px tall with no overflow; no console errors. All eight earlier suites re-run green.
- Test-harness note: two suites detected the placeholder by selecting the preview column via its Tailwind class, which this change renamed — turning every placeholder assertion into a silent false negative. They now key off the placeholder's body copy, which no other element carries. Same class of mistake as the `screenshot()` helper clearing the viewport; both are fixed at the source rather than worked around.

## 2026-08-22 — Colour picker sits under the photo on phones

- **Tapping a colour on a phone showed you nothing.** Measured on the customizer: the preview canvas ends 360px down the page while the colour dots started at 1020px — a 660px gap, so the garment and its colours could never be on screen at once on any phone (360×640, 375×667, 390×844, 414×896 all failed). The customer changed a colour and had to scroll back up to see the result.
- The options column now orders its children explicitly, putting the colour picker directly beneath the photo on phones and restoring the original order (details before colour) from `lg` up, where the two columns sit side by side anyway. Colour dots moved from 1020px to **539px** — a 179px gap — and photo plus colours now fit one screen on every device tested, including 360×640.
- Every child of that column carries an explicit `order-*`, because an unset one collapses to `order: 0` and jumps to the top. The `ViewSwitcher` gained a length guard alongside its ordered wrapper so the wrapper never becomes an empty flex item contributing a stray 20px gap.
- **Colour dots were 36px, below the 44px minimum touch target.** Now `h-11 w-11` on phones, returning to the tighter `h-9 w-9` from `sm` up where pointers are precise.
- Benefits the men's line too — chino trousers and the rest use the same column.
- **Verified**: photo and colour dots on screen together at 360×640, 375×667, 390×844 and 414×896, all with 44px dots and no horizontal overflow; tapping a colour repaints the photo that is visible; desktop keeps DETAILS above COLOR while phones put COLOR first; a garment with no colours (Bodysuit) keeps its placeholder and correct spacing; Georgian phone layout matches; men's chino trousers correct; no console errors. All six earlier suites re-run green.

## 2026-08-22 — Every garment gets a left panel, photographed or not

- **The 16 unphotographed Tops had no preview column at all.** An earlier entry collapsed it to a single column when a garment had nothing to composite, so Bodysuit, Blouse, Hoodie and the rest opened with the options card floating against empty space. The two-column layout is now unconditional and the column carries the "Preview coming soon" placeholder whenever there is no photo to show.
- The placeholder wording follows what is actually missing: a garment with no photography at all reads *"We haven't photographed this garment yet — it is still made to your measurements"*, while the photographed T-shirt inside a photo-less attribute reads *"We haven't photographed these options yet — your choice is still made to order."* An unphotographed garment keeps the garment-level wording inside its attributes too, since claiming only "these options" are missing would imply the rest had been shot.
- Garments with no layer categories at all (the leftover demo dress and skirt) now show the placeholder rather than a bare page.
- The T-shirt is unchanged: photo on the details list and on Style, placeholder inside the five photo-less attributes.
- **Verified**: all 17 Tops render a left panel with the correct content — photo for the T-shirt, placeholder for the other 16 — with no broken images; Bodysuit shows the garment-level wording on the list and inside an attribute, price intact at ₾80; men's chino trousers keep photo and two columns at ₾120; a layer-less demo garment shows the placeholder; both locales; mobile 375px with no overflow; no console errors. All six earlier suites re-run green.

## 2026-08-21 — Preview follows the attribute being viewed

Final shape of the preview rule, after the two wrong turns recorded earlier the same day.

**Bug fixed:** with a photo-less choice made anywhere (e.g. Neckline: High), the preview was suppressed globally — so opening the Style attribute, where "Classic" is selected and *does* have photography, still showed a placeholder. The customer could not see the garment they had selected.

**The rule now:** the preview answers whatever the customer is currently looking at.

| Where they are | Left panel |
| --- | --- |
| Details list | Classic photo, in the chosen colour |
| Style (photographed) | Classic photo |
| Fit / Length / Neckline / Back Design / Sleeves | "Preview coming soon" placeholder |
| Back on the details list | Classic photo, whatever is selected |

Colour swaps and the four camera angles work wherever the photo is showing; the view switcher hides while the placeholder is up, since there is nothing to rotate.

Implementation: the open attribute moved from local state inside `AttributeNavigator` up to `Customizer` (controlled through `OptionPanel` as `openAttributeId` / `onOpenAttribute`), because the preview and the panel now have to agree on it. The photo/placeholder choice is `categoryHasArtwork(openAttribute)` — the same data-driven predicate the option grid uses — so photographing an attribute makes its placeholder disappear on its own, with no code change. Flat-panel garments (every men's product) never open an attribute, so they always show the photo, exactly as before.

**Verified**: photo on the details list and on the Style screen, including with Neckline: High selected (the reported case); placeholder inside each of the five photo-less attributes independently; photo returns on going back to the list; price correct throughout (₾45 → ₾50); colour swap and view switcher behave; men's chino trousers untouched at ₾120; both locales; mobile 375px; no console errors. All five earlier suites re-run green.

## 2026-08-21 — Preview holds the Classic photo until a choice we have no photo of

Third pass on this, settling it. The rule the studio now follows:

- **Arriving, and while browsing options, the Classic photo stays on screen** in the chosen colour. It is the garment we actually photographed and the honest starting point.
- **Choosing an option inside Fit, Length, Neckline, Back Design or Sleeves swaps the preview for a placeholder**, because no photograph of that combination exists and the image would otherwise show a garment the customer did not configure. Re-selecting the photographed option brings the photo straight back.
- **Colour never triggers it** — it is a real preview layer with its own photos per variant.

The earlier attempt applied the same rule but rendered as a bare empty box, which read as a page that had failed rather than a deliberate state. The placeholder now carries a dashed frame, an `ImageOff` icon and a serif "Preview coming soon" over a line explaining that the choices are still made to order, so it is legible as intentional. The view switcher hides while there is nothing to rotate; the colour dots stay, since the colour choice remains real.

Driven by comparing each selector-only attribute against its photographed default (the seeder pins those defaults to what was shot), so it needs no new schema and resolves itself as garments are photographed.

**Verified**: photo on arrival and while browsing an attribute without choosing; placeholder after choosing in each of the five attributes independently; photo returns on re-selecting the photographed option (₾45 → ₾54 → ₾45); colour swap keeps the photo; view switcher hides and returns; men's chino trousers and the hoodie untouched; both locales; mobile 375px; no console errors.

## 2026-08-21 — Keep the base photo on screen instead of blanking the preview

- **Reverted the preview withholding shipped earlier the same day.** Hiding the photo whenever a selection moved off the photographed cut left the whole left column empty as soon as a customer changed anything — worse than the problem it solved. The preview now always shows the photographed base style ("Classic") in the chosen colour, which is the honest starting point: attribute choices are modifications made to order on top of it.
- The "Preview coming soon" note stays under each photo-less attribute's option list, so the customer is still told that a specific choice is not pictured — the information is kept, the blank panel is not.
- The view switcher works again in all states, and colour swaps keep working regardless of the attribute selections.
- Dropped `customizer.previewCombinationSoon` from both locales — nothing references it now.
- **Verified**: photo holds through Hip-length + V neckline + Sleeveless with the price at ₾50; colour swap and all four camera angles still work while deviated; note still sits after the option grid; men's chino trousers untouched at ₾120; both locales; no console errors; no mobile overflow.

## 2026-08-21 — Withhold the preview when it would show the wrong garment

- **The photo no longer lies.** The T-shirt photography depicts one cut, so choosing Regular fit / Hip-length / Sleeveless still showed the body-fitting cropped cap-sleeve shot — the customer saw a garment they had not configured. The preview column now checks whether every selector-only attribute is still on the cut that was photographed (the seeder pins those defaults to it) and, when it is not, shows "Preview coming soon" in the canvas footprint instead of the wrong picture. Move back to the photographed cut and the photo returns.
- Colour is a real preview layer and swaps correctly, so changing colour never withholds the photo. The view switcher hides while there is nothing to rotate.
- **The note moved off the detail rows.** Repeating "Preview coming soon" on all five rows crowded the list, especially in Georgian. It now appears once, under the option list, where the customer is looking after choosing. The rows show only the choice and its price.
- **Verified**: photo shown at defaults and withheld after one or two deviations, restored on returning to the photographed cut, price correct throughout (₾45 → ₾50 → ₾45); colour swap keeps the photo; note sits after the option grid (DOM order asserted); men's chino trousers untouched; both locales; no console errors; no mobile overflow.

## 2026-08-21 — "Coming soon" where the studio has nothing to show yet

- **Empty categories now say it plainly.** The seven women's headings without garments showed a quiet "No styles available yet / Check back soon" pair; they now lead with a serif *Coming soon* in the page's wine, with the explanatory line under it. Dropped `design.checkBackSoon` — in Georgian it read "მალე დაემატება", exactly duplicating the new heading.
- **Attributes with no artwork are labelled, not disabled.** Only the T-shirt's colour layer has photography; Fit, Length, Neckline, Back Design and Sleeves are labelled choices. Each now carries a quiet *Preview coming soon* next to its current value, and again above the option grid — while staying fully selectable, priced and orderable, because a tailor makes those variations today. Attributes that do have artwork (the colour layer, every men's garment) are untouched.
- Driven by `categoryHasArtwork()` in `CategoryOptions`, shared by the drill-down and the flat panel, so the note appears from the data rather than from a hardcoded list of attribute names. A garment gains photography and the note disappears on its own.
- Replaced a hardcoded English "More options coming soon." in `OptionPanel` with a translated key — it was the last untranslated user-facing string in the customizer.
- **Verified** on the production bundle (the dev servers were down, so this exercised the real build): empty category reads Coming soon in both locales; the T-shirt marks exactly its five photo-less attributes and not the colour layer; all ten sleeve options stay enabled, clickable and priced (Puff still ₾61); men's chino trousers unmarked; no console errors; no mobile overflow at 375px.

## 2026-08-21 — Women's T-shirt photography: 9 colours, 4 views, live preview

- **The women's T-shirt now has a real photo preview**, the same treatment as the men's line: a `style` layer (`is_preview_layer = true`) holding one "Classic" option whose nine colour variants each carry front/back/left/right shots. The canvas composites it, the colour dots swap it, and the view switcher rotates it — no new UI, the customizer already did all of this.
- **Assets normalised and compressed.** The source drop (`public/assets/garments/Woman T-shirts/`) used inconsistent filenames — `Brgnd`/`Burgundy`, `Ba`/`Back`, `Lf`/`Left`, `Classi`/`Classic` — but the leading number encodes the view reliably (01 front, 02 back, 03 three-quarter, 04 left, 05 right), so classification keys off that and matches the colour by token. Rewritten to the established `<colour>-<view>.png` convention under `WomanTshirtClassic/`, resized 1254→700px and palette-quantized like the earlier garment-compression pass: **44MB → 2.2MB across 36 files** (~25KB each, in line with the men's assets). Swatch hexes are sampled from the photographs themselves rather than eyeballed.
- **Seeder extended, not duplicated.** `WomensTopsSeeder` garments take an optional `photos` block (folder, style, colours, and the cut the shots `depicts`); `seedPhotoLayer` builds the layer. Photographing the Blouse or Hoodie next is one more block — no new seeder, no UI work. Attribute `display_order` shifted to 1–5 so the style layer sits at 0, above the tailoring spec.
- **Defaults pinned to what the camera shows.** All 45 images are one cut — body-fitting, cropped, crew neck, cap sleeve — in nine colours, so the T-shirt's Fit/Length/Neckline/Sleeves defaults now match it. Without this the page opened showing a cropped crew cap-sleeve photo while the spec panel claimed Regular / Waist-length / Short. Other garments keep the line-wide defaults.
  - Consequence: the T-shirt customizer opens at **₾49.00**, not ₾45.00, because Cap sleeves carry +₾4 while the card still reads "Starting from ₾45". Either set Cap's modifier to 0 on this garment or leave Short as the sleeve default if the opening price should match the card.
- **The three-quarter shots (9 files) are not used** — `layer_option_colors` stores front/back/left/right only, and adding a fifth camera angle would mean schema, type and `ViewSwitcher` changes. They are untouched in the source folder if that angle is wanted later.
- **Verified**: card preview loads (it is `loading="lazy"` and sits below the fold); canvas paints burgundy on open; colour swap repaints; all four angles resolve to distinct files; spec panel reads Body-Fitting / Cropped / Crew / Cap; hoodie keeps its own defaults and no canvas; men's chino untouched at ₾120; mobile 375px has no overflow and no broken images; no console errors.

## 2026-08-20 — QA round on the women's studio: real selection persistence, rollback fix, test row retired

- **Selections now survive leaving the garment.** QA found the previous entry overstated persistence: only the *category* persisted (via `?cat=`), while fit/length/neckline/back/sleeves reset to defaults on browser back/forward or reload — which the drill-down made worse, since a customer now makes five choices instead of one before stepping away. New `useCustomizerSelections.ts` (sessionStorage, plain functions, same shape as `useCustomOrderDraft`) stores selections **per product slug**, so comparing two garments keeps both configurations. `useCustomizer` takes an optional `persistKey`; without it the hook behaves exactly as before.
  - Restored ids are validated against the live option tree before use — reseeding the catalogue renumbers everything, so an unrecognised id falls back to that category's default instead of selecting nothing.
  - `Reset` clears the stored copy first, so it genuinely returns to a clean garment rather than immediately restoring.
- **`down()` on the nullable-`image_path` migration would have failed** — it restored `NOT NULL` while 527 selector-only rows held NULL (verified: `NOT NULL constraint failed` on a copy of the database). It now deletes the photo-less options first, which is the honest inverse: those rows could not exist under the old schema. Rollback and re-apply both verified on a database copy.
- **Retired the "red shirt" test row** (slug `witeli-maika`, description "agwera"). It was always customer-visible under the old "Shirt / Top" heading, but the Tops regrouping sat it beside the seeded catalogue where it read as a real product. Deactivated rather than deleted — it still has an uploaded preview and a layer, so one toggle in the customizer admin brings it back. Women's Tops is now 19 garments.
- Dropped a dead `parent_option_id` filter in `useCustomizer.buildDefaults` — the field is neither in the API resource nor the TS type (the relation already filters it server-side), so the filter was a no-op that also produced a standing type error.
- **Verified**: Puff sleeve survives back → forward and a hard reload; two garments hold independent configurations; `Reset` sticks across a revisit; injected stale ids fall back to defaults without breaking the page; men's chino trousers keep their canvas and now persist the chosen colour. Full suite re-run clean — 8 categories, all 17 Tops garments, both locales, 1440/768/375px, no console errors.

## 2026-08-20 — Women's designer: 8 categories, 17 Tops garments, attribute drill-down

- **The women's design studio was three demo garments deep.** Expanded it into a real taxonomy without adding a parallel architecture: the existing `Section → Category → CustomizerProduct → LayerCategory → LayerOption` chain already models `Category → Garment → Attribute → Option`, so the work was mostly data plus a navigation level.
- **`resources/js/data/garmentTaxonomy.ts` (new)** — the category level, per section. Women get the eight headings (Tops, Bottoms, Skirts, Dresses, Evening & Formal Dresses, Jumpsuits & Playsuits, Suits & Sets, Blazers & Jackets); men keep their four, unchanged. Each entry carries `productCategories` (which `customizer_products.category` values file under it — so regrouping never orphans a catalogued garment: the women's "Tops" covers both `tops` and the legacy `shirt`, "Blazers & Jackets" covers `blazers`/`jacket`/`coat`) and `orderKey` (what lands in `draft.garment_type`, kept on the established keys so tailor matching and the order-review label are untouched).
- **`WomensTopsSeeder` (new)** — 17 Tops garments × 5 attributes (Fit, Length, Neckline, Back Design, Sleeves) = 85 layer categories and 527 options. Attributes are declared once and applied to every garment; a garment narrows one with `only`/`except`, so a Tank Top offers only Sleeveless, a Crop Top only Cropped, a Hoodie only crew/V/high necklines. Adding a garment is one array row. Idempotent (`updateOrCreate`; tightened restrictions deactivate rather than delete, so saved designs stay resolvable).
- **Attribute layers are selector-only** (`is_preview_layer = false`) — they carry a label and a price, not artwork. `layer_options.image_path` is now nullable (migration + `LayerOptionResource` + TS types), `OptionSwatch` renders a text tile when an option has no photo, and `PreviewCanvas` skips layers with nothing to composite. Dropping real art in later turns the same option into a picture tile with no schema or code change.
- **Navigation gained a level.** `/design` now keeps the open category in the URL (`?cat=tops`), so browser back walks garment list → category grid and a link is shareable; an unknown or wrong-section key falls back to the grid instead of a blank screen. New `StudioBreadcrumb` (built on the existing `ui/breadcrumb` primitives, two tones for the paper and white palettes) shows Women › Tops on the garment list and Women › Tops › T-shirt in the customizer, rebuilt from the product so it survives a refresh or a direct link.
- **`OptionPanel` drills down at 3+ attributes.** A garment with five attributes and forty options now shows a list of what can be changed (with each current choice and its price) and opens one at a time, instead of one long scroll. Garments with one or two attributes — every existing men's product — render exactly as before. Option rendering was extracted to `CategoryOptions` so both modes share one implementation.
- **Customizer collapses the preview column** when a garment has no compositable layers, rather than reserving a tall empty canvas; the options take the full width.
- Both locales updated in sync (8 category labels, breadcrumb + drill-down chrome, two new order-review garment labels).
- **Only Tops is populated.** The other seven headings ship as navigable scaffolding — Skirts, Dresses and Blazers & Jackets each surface one legacy garment, and Bottoms, Evening & Formal Dresses, Jumpsuits & Playsuits and Suits & Sets are empty and show the designed empty state. Filling one is a seeder in the shape of `WomensTopsSeeder`, no UI work.
- **Verified in a real browser** (headless, 1440/768/375px, both locales): 8 categories → 20 Tops garments → T-shirt → 5 attributes → Puff sleeve (₾45 → ₾61); the choice survives closing and re-opening an attribute in the panel; Tank Top shows Sleeveless only; men's designer and the photo-composited chino trousers unchanged; no console errors, no broken images, no horizontal overflow. (An earlier revision of this entry claimed the choice also survived browser back/forward — it did not; see the QA round on the women's studio, logged the same day.)
- **Known gap (pre-existing, now larger):** garment/attribute/option names come from the DB in English and are not translated, so the Georgian UI shows "Blouse", "Neckline", "Crew". This has always been true of customizer content (men's products included), but this change multiplies the surface. Fixing it properly means deciding whether DB catalogue content gets a translations table — flagged rather than patched with a parallel slug→i18n map.

## 2026-08-13 — Cart QA round — duplicate-order race and a signed-in navbar regression

**What was done:** Fixes for the QA pass on `b5b9bfa`. The backend was cleared as-is; both blockers were frontend.

- **🔴 Duplicate orders on retry after a partial checkout.** `checkout()` bailed on the first failing tailor group but left the *already placed* groups in the bag — `clearCart()` only ran on full success. Pressing **Place order** again re-sent the groups that had already succeeded, creating a second order and decrementing stock again, every click. The cart is now reconciled **as each group succeeds** (`removeCartItem` per line immediately after its 201), so a retry sends only what is genuinely left and re-ordering is impossible. Proven by intercepting the API to force group 1 → 201 and group 2 → 422: across two clicks the successful tailor was sent **exactly once** (`#1 tailor=5`, `#2 tailor=7`, `#3 tailor=7`), and the bag held only the failed line between attempts.
- **🔴 Georgian navbar overlap returned for signed-in users.** Yesterday's `b5f4874` fixed the signed-out case; the new bag button added ~44px to the same right-hand cluster and ate the remaining margin. Georgian names made it worse, since the full name sat in that cluster. The user link is now **icon-only below `2xl`** (name shown from 1536px, capped and truncated) and the centre group uses `gap-5` until `2xl`. Measured clearance, last centre link → right cluster, in `ka`:

| state | 1280 before → after | 1366 | 1440 |
| --- | --- | --- | --- |
| signed out | 1.3 → **20.0** | 60.3 | 97.3 |
| signed in, Georgian name | −46.4 → **20.7** | 63.7 | 100.7 |
| signed in, long Latin name | −96.0 → **20.7** | 63.7 | 100.7 |

  Name length no longer affects layout below `2xl`, so the worst case is now the same as the best.

- **🟡 Stock pre-check no longer fails open.** A product deleted while sitting in the bag returned 404, was skipped, and checkout proceeded — the customer saw the raw validator string *"The selected items.0.product_id is invalid."* A 404 is now tracked separately from a network error: the line is flagged **No longer available** and checkout is disabled, while a transport failure still lets the attempt through (the server remains the authority on overselling).
- **🟡 Write throttle surfaced.** `/api/orders` is `throttle:10,1`, and checkout sends one request per tailor group, so a large multi-tailor bag could hit it mid-checkout. A 429 now reports `cart.errorThrottled` ("wait a minute and place the rest") instead of a generic failure — and because the bag is reconciled per group, the retry resumes rather than duplicating.
- **Nits:** success-screen order totals use `.toFixed(2)` so they match every other total; the colour label is wrapped in its own element so `gap-1.5` applies to both flex children (previously `Colour:Navy` with no space, while hex swatches got one).
- **i18n:** `cart.noLongerAvailable` + `cart.errorThrottled` in both locales (1317/1317, in sync).

**Verified:** `vite build` clean; partial-failure retry proven non-duplicating via request interception (no DB writes); nav clearance re-measured across 3 auth states × 4 widths, all positive; deleted-product cart disables checkout and shows the right message; full drawer/badge/persistence/checkout-redirect suite re-run green in **en** and **ka** with zero console errors; colour rendering confirmed by screenshot.

## 2026-08-13 — Shopping cart — guest bag, global drawer, `/cart`, tailor-grouped checkout

**What was done:** A standard marketplace add-to-cart. Mariam's design already shipped a cart *drawer* in `Marketplace.tsx`, but `quickCartItems` was plain `useState` local to that page — it vanished on navigation or refresh, had no nav badge, and its "checkout" button just navigated to the first item's product page. The drawer design was kept and promoted to a real cart.

- **Store (`hooks/useCart.ts`).** A `useSyncExternalStore` module rather than a Context provider, matching the existing `useSection` / `useAuth` plain-module convention and avoiding a provider above `RouterProvider` (the drawer needs router hooks). Persists to `localStorage` under `kere_cart` alongside `kere_lang` / `kere_section`, so **guests can fill a bag without an account** and only log in at checkout, reusing the existing `saveReturnTo` redirect. Also syncs across tabs via the `storage` event, tolerates malformed/unparseable storage, caps quantity at 99, and treats product + size + colour as the line identity.
- **Prices are a display snapshot only.** `storeMarketplaceOrder` recomputes every price from the product row (`$lineProduct->price`), so an edited `kere_cart` cannot change what a customer is charged. `/cart` re-fetches each product on load to refresh stock and surface anything that sold out, and blocks checkout while a line exceeds stock.
- **Global drawer (`components/CartDrawer.tsx`)** mounted inside `Navigation` (present on 19 pages), opened from a new nav bag icon with a wine count badge. Closes on Escape and locks body scroll. Keeps Mariam's markup, including the "you may also like" strip, which now fetches its own suggestions.
- **`/cart` page** groups the bag by tailor, showing per-tailor delivery and a notice that the bag will split; plus `Add to bag` on the product page next to the existing direct "Place order".
- **Backend — `POST /api/orders` now accepts multiple lines.** *Correction to the plan: this was scoped as "no backend change", which was wrong* — the endpoint created exactly one order item, so one-order-per-tailor was impossible without it. Rather than add a parallel cart endpoint (a drift risk), `storeMarketplaceOrder` normalises **both** shapes into one `$lines` array: the existing `product_id` payload still works untouched, and a new `items[]` payload creates one order with N items. Stock is now totalled per product before the guarded decrement, since one product can appear on several lines in different sizes. A server-side check rejects mixed tailors in one order (422), so the client-side grouping cannot be bypassed.
- **i18n:** new `cart.*` namespace, 35 keys, in both `en.json` and `ka.json` (1315/1315, in sync).

**Verified — real browser and real HTTP, not just the build.**

| check | result |
| --- | --- |
| Single-product order (regression, old payload) | 201, total ₾105 ✅ |
| Cart order, 2 lines, one tailor | 201, ₾315 = 90×2 + 120 + 15 ✅ |
| Order rows written | 2 items, subtotal 300 / shipping 15 / total 315 ✅ |
| Stock decrement | p19 50→47, p21 50→49 ✅ |
| Mixed tailors in one order | 422, rejected ✅ |
| Quantity beyond stock | 422, no stock moved ✅ |
| Badge / drawer / persistence (en + ka) | none→1→2, survives reload ✅ |
| `/cart` grouping + totals | 2 tailor groups, ₾125.00, ₾ only, no `$`, no untranslated keys ✅ |
| Logged-out checkout | routes to `/signin` with `returnTo=/cart` ✅ |
| Logged-in checkout | 2 orders placed, cart cleared, success screen ✅ |
| Console errors | none at any step ✅ |

All test data (6 orders, a temporary second tailor + product, the minted token) was removed afterwards and stock restored to 50/50.

**Found and fixed during testing:** the marketplace grid's size strip defaulted the line's colour to `colors[0]`, which is stored as hex — the bag rendered "Colour: #1E293B". Quick-add now leaves colour unset (the strip only picks a size), and both the drawer and `/cart` render any hex colour as a swatch instead of raw text.

**Flagged, not fixed:**
- **Checkout is slow: ~6.1s per tailor order** (measured 9.7s→15.8s, 15.9s→22.0s), because each order sends a confirmation email and an SMS/`Notifier::dual` synchronously inside the request. A two-tailor bag takes ~12s behind one "Placing order…" label. Queueing the mail/SMS would fix it; the UI should also show per-order progress.
- **Partial-failure window.** Orders are placed sequentially, so if the second fails the first is already committed. The UI reports this explicitly (`cart.errorPartial`) rather than hiding it, but there is no rollback.
- **`app/Http/Controllers/CartController.php` + `CartItem` are dead code** — Inertia-based (`Inertia::render`, `back()`) in a react-router SPA, and routed nowhere. The `cart_items` table is likewise unused. Left in place as removing them was outside this request, but they are now actively misleading next to a working localStorage cart.

## 2026-08-12 — QA round on the navbar/hero pass — 2 blockers fixed, both outside desktop English

**What was done:** QA drove `998b91f…ac9eee4` in Chrome across 5 viewports × 2 locales and found two blockers, both in the ranges the previous log had explicitly marked unverified. Both reproduced independently before fixing.

**🔴 Blocker 1 — hero gallery clipped at the top on phones (≤640px).** `3636e2e` fixed desktop centring by making the RAF loop write `translate3d(x, -50%, 0)`. That `-50%` applies at *every* breakpoint, but the `≤640px` block overrode the track to `top: 39px`, so the JS subtracted half a track-height from a 39px offset and pushed the band above its own frame — the same bug as before, mirrored.

- **Fix is architectural, not a patched number:** vertical centring moved off `transform` (which the marquee owns and rewrites every frame) onto **flexbox** — `.kere-gallery` gains `display: flex; align-items: center`, `.kere-gallery-track` becomes `position: relative; flex: 0 0 auto` and drops `top` / `left` / `translateY(-50%)`, and the JS goes back to `translate3d(x, 0, 0)`. The stale `top: 39px` mobile override is deleted. Vertical position is now entirely CSS's, so no future transform write can clobber it.

| viewport | before (clipped above / dead below) | after |
| --- | --- | --- |
| 1280 | 0 / 0 | 0 / 0 |
| 640 | **83.5 / 73.5** | **0 / 0** |
| 390 | **54.6 / 102.4** | **centred, 23.9 symmetric** |

**🔴 Blocker 2 — Georgian nav labels overlapped the sign-in cluster at 1024–1200px.** `nav.faq` in `ka` is "ხშირად დასმული კითხვები" (23 chars vs English's "FAQ"), so the centre column overran the right cluster — silently, with no page scroll to reveal it. Fixed in two parts:

- The hover ghost reserved the **grown** width, padding the whole bar out by ~10% at every width. It now holds the label's **resting** width with the visible copy absolutely positioned, so growing it overflows symmetrically instead. Neighbour shift stays 0.0px (re-verified).
- The desktop link row moves from `lg` (1024) to **`xl` (1280)** — the first width where Georgian actually fits — with the burger and drawer overlay moved to `xl:hidden` to match, so navigation stays reachable below it.

| clearance (last centre link → right cluster) | 1024 | 1100 | 1200 | 1280 |
| --- | --- | --- | --- | --- |
| ka before | −114.7 | −75.6 | −28.6 | +10.3 |
| ka after | centre hidden | centre hidden | centre hidden | **+45.3** |
| en after | centre hidden | centre hidden | centre hidden | **+109.9** |

**🟡 Minor 3 — wordmark invisible in forced colours.** `.kere-nav-logo` paints through a mask with `background-color: currentColor`, and forced-colors rewrites `background-color` to Canvas (measured white-on-white). Added a `@media (forced-colors: active)` block setting `forced-color-adjust: none` and `background-color: CanvasText` — now measures `rgb(0,0,0)`.

**Verified:** burger present and drawer populated (10 links) at 1024/1200/1279, hidden at 1280 where the row takes over — clean handoff, no width with neither. Hover unchanged (0.0px shift, 10→11px, decoration `rgb(17,17,17)`). Screenshots at 1024 `ka` and 390 confirm both fixes visually. `vite build` clean.

**🔴 Blocker 4 (owner-reported, follow-up) — right nav cluster sat mid-bar at every width below `xl`.** The language toggle and profile icon rendered in the middle of the header instead of against the right edge. Cause is a CSS Grid subtlety introduced by the `d635cb3` restructure: the bar is `grid-cols-[1fr_auto_1fr]` and its middle child (the link row) is `hidden` below `xl`. A `display: none` child is **not placed in the grid at all**, so with only two children left the right cluster was auto-placed into column *2* — the `auto` track — and column 3 stayed empty. Widening the link row's breakpoint from `lg` to `xl` in Blocker 2 extended the broken range rather than causing it.

- **Fix:** pin each child to its track with `col-start-1` / `col-start-2` / `col-start-3`, so a hidden sibling can no longer re-flow the others. Measured gap from the right cluster to the bar's right edge, before → after: 375px **163.6 → 16**, 768px **277.8 → 24**, 1024px **373.4 → 40**, 1280px 40 → 40 — i.e. it now lands exactly on `px-4` / `sm:px-6` / `lg:px-10`, with the middle track collapsing to 0 when the links are hidden. Confirmed visually at 375 and 890.

**Flagged, not fixed (pre-existing):** the header bar has **no language toggle between 640px and 1023px** — the mobile one is `sm:hidden`, the desktop one `lg:flex`. Still reachable inside the burger drawer, so not a break, and it predates this diff. Also still open from earlier: drawer link order differs from desktop, and `npx tsc --noEmit` fails on `tsconfig.json:110`, so typecheck gates nothing for anyone.

## 2026-08-11 — Hero spacing settled: heading clear of the navbar, band trimmed

**What was done:** Final tune after the centring fix. Two owner notes — the heading sat almost against the navbar, and the band was now too tall.

- **Restored the designed copy spacing.** `.kere-hero` `padding-top` back to **72px** and `.kere-hero-copy` `padding-top` back to **`clamp(58px, 7vh, 82px)`**. Halving these earlier was collateral from the wrong diagnosis — the gap was never padding, it was the `translate3d` bug, so the original values are correct again. Heading now clears the navbar by **~91px** (header bottom 51 → heading top 142.3) instead of ~17px.
- **Band trimmed.** `.kere-gallery` `min-height` and `.kere-gallery-image` `height` **`clamp(500px, 60vh, 620px)` → `clamp(420px, 50vh, 520px)`**, kept identical to each other. Visible strip **362px → 270px**.
- Net at 1280×920: card 77.9→847.1, gallery 259.8→719.8, and `.kere-gallery-track` measures **259.8→719.8**, i.e. still flush with the gallery — the centring fix holds at the new size.

**Verified in browser** (playwright-core + system Chrome): geometry re-measured, plus a screenshot confirming the heading has air under the navbar and the band reads correctly with both ellipse curves. `vite build` clean.

**Flagged, not fixed:** the first screenshot showed the gallery as empty grey boxes, which turned out to be a **capture-timing artefact, not a regression** — all six images report `complete=true` at 600×800, they are just external `picsum.photos` placeholders from the demo seed that had not arrived at 3.5s. Related, and a genuine issue: the landing page hotlinks Unsplash directly in `GuaranteeSection`, `LocalTailorsSection` and `CategoriesSection` (plus `ClothingSeeder`), and one of those now fails with `net::ERR_BLOCKED_BY_ORB`. Hotlinked third-party images on the landing page are worth replacing with local assets.

## 2026-08-11 — Hero gallery was half an image below its own band — JS transform clobbered the CSS centring

**What was done:** The reported "big unnecessary gap between the header and the slideshow" was not spacing at all. `.kere-gallery-track` is centred in the stylesheet with `top: 50%` + `transform: translateY(-50%)`, but the marquee RAF loop in `HeroSection.tsx` assigned `track.style.transform = translate3d(Xpx, 0, 0)` every frame, **replacing** that transform and destroying the vertical centring. The track therefore sat exactly half an image-height (276px) below the gallery, hung the same distance out of the bottom, and left a 276px band of empty ellipse-masked white on top.

Measured in Chrome at 1280×920, before → after:

| element | before | after |
| --- | --- | --- |
| `.kere-gallery` | top 185.7, h 552, bottom 737.7 | unchanged |
| `.kere-gallery-track` | **top 461.7, bottom 1013.7** | **top 185.7, bottom 737.7** |
| visible band (between the ellipse masks) | **181px** | **362px** |
| copy bottom → first visible pixel | **276px** | **95px** |

- **Fix:** the loop now writes `translate3d(${offset}px, -50%, 0)`, keeping the marquee offset *and* the centring in the one transform the JS owns. One line, plus a comment so the `-50%` is not "tidied away" later.
- **This bug is why the band always looked short.** `3b71385` had raised the gallery/image height to `clamp(430px, 52vh, 540px)` to compensate — with the offset bug the visible strip was only ~139px at that size. Now that the track centres properly the current `clamp(500px, 60vh, 620px)` yields a 362px band, so the height bump can be revisited later if it ever reads as too tall; it looks right as-is.
- The gap that remains above the images (~95px) is the `.kere-ellipse-top` / `.kere-depth-ellipse` curve that shapes the band, exactly as intended — no longer 276px of nothing.

**Header nudged down.** `.kere-site-header` gained `pt-1.5` (6px), so the bar's contents sit lower instead of hugging the viewport edge; the header is now 51px and `.kere-hero`'s `min-height` was updated from `calc(100vh - 44px)` to `calc(100vh - 51px)` to match. Implemented as padding rather than a real `top` offset deliberately: the header is a full-width opaque bar, so an actual gap above it would let scrolled page content show through the strip.

**Verified — browser, not just build.** `playwright-core` (installed in the scratchpad, not the project) driving system Chrome against the dev server: geometry re-measured post-fix confirming track and gallery now share `top` and `bottom` to the pixel, plus a full screenshot showing the band filled edge to edge with both ellipse curves reading correctly. `vite build` clean.

## 2026-08-11 — Hero: halve the gap above the gallery, grow the band; nav wordmark becomes the brand logo

**Hero spacing + band height (desktop only).** The gallery sat a long way below the header and the visible strip was short.

- `.kere-hero` `padding-top` **72px → 36px** and `.kere-hero-copy` `padding-top` **`clamp(58px, 7vh, 82px)` → `clamp(29px, 3.5vh, 41px)`** — both literally halved.
- `.kere-gallery` `min-height` and `.kere-gallery-image` `height` **`clamp(430px, 52vh, 540px)` → `clamp(500px, 60vh, 620px)`**, kept identical to each other so the images still exactly fill the band.
- Net effect at a ~900px viewport: ~68px of dead space removed above the band, while the **visible** strip goes ~278px → ~350px (+26%). The two roughly cancel, so the hero's overall height is within ~5px of before and nothing below it moves.
- The `≤991px` and `≤640px` blocks already carry their own gallery/hero values and were deliberately left alone, matching how `3b71385` scoped its change.
- **Still ~95px of the space above the images is the `.kere-ellipse-top` / `.kere-depth-ellipse` mask**, not padding — that white curve is what shapes the band. It was left intact, so the gap is *not* halved end-to-end; cutting it further means a shallower curve and losing the top/bottom symmetry, which is a design call rather than a spacing fix.

**Nav wordmark → real logo.** The header's text "Kere" is replaced by the brand mark from `public/assets/garments/Logos/Kere 1.png`.

- The source is **cream glyphs on a solid wine tile** (all three copies — the two in `garments/Logos/` and `brand/kere-logo.png` — are the same 323×326 tile), so dropping it in would have put a wine block in a cream bar, and it could not follow the nav's light/dark tone.
- Generated `public/assets/brand/kere-wordmark.png` (**221×49, 1.2 KB**) by mapping the source's luminance to alpha — which keeps the glyph antialiasing — then trimming to the letterforms.
- It renders through the new `.kere-nav-logo` class as a **CSS mask filled with `currentColor`**, so it inherits `navTextClass` exactly as the text did: ink on the light bar, cream on the dark one, from a single file. Sized by height (`h-[14px] sm:h-[15px] lg:h-4`) with `aspect-ratio: 221 / 49` deriving the width.
- The link keeps `aria-label="Kere"` and the mask span is `aria-hidden`, so the home link stays announced now that the visible text is gone. The **mobile drawer's** matching "Kere" text was swapped for the same mark so the two don't drift.

**Verified:** `vite build` clean; `.kere-nav-logo` and the mask URL are in the built CSS; the new `clamp(500px, 60vh, 620px)` appears twice (gallery + image) with the old value gone; `/assets/brand/kere-wordmark.png` serves 200 at 1.2 KB; the extracted mark was rendered tinted on the cream nav colour to confirm the background stripped cleanly. **Not browser-verified** — the exact gap and band height want your eye, and that is the part most likely to need a nudge.

## 2026-08-11 — Navbar reorder (KERE left, links centred) + fix the blur on hover-grow

**What was done:** Follow-up to the hover change earlier the same day.

- **Blur on hover fixed — root cause was `scale`.** Growing the label with `transform: scale(1.1)` promotes it to a composited layer, so the browser stretches an already-rasterised bitmap of the text for the length of the transition and only re-renders sharp at the end — exactly the "blurry for a short time, then normal" that was reported. The size change is now **`font-size`** (`group-hover:text-[1.1em]`), which is not a composited property, so the glyphs are re-rendered crisply on every frame. Same 110% growth, same `duration-300 ease-out`.
- **No layout shift.** `font-size` reflows where `scale` did not, so `AnimatedNavText` now renders a second `aria-hidden invisible` copy of the label at the grown size in the same `inline-grid` cell. The hidden copy fixes the box at its widest, the visible copy is `justify-self-center`, so the word grows symmetrically inside reserved space and never nudges its neighbours.
- **Bar reordered.** `KERE` moved out of the centre grid cell into the left cell (its `justify-self-center` dropped) and sits alone there — beside the burger below `lg`, since the burger has to live somewhere. The link group moved into the centre cell, reordered to **Marketplace → Start Designing → Remodel → How It Works → FAQ**, and the `h-3.5 w-px` divider that separated the site anchors from the destinations is gone. The bar keeps `grid-cols-[1fr_auto_1fr]`, so the centre group stays optically centred regardless of how wide the left and right clusters get.

**Verified:** `vite build` clean; `group-hover:scale-110` is gone from the bundle and `group-hover:text-[1.1em]` present; the divider span is gone from the source; `navDividerClass` / `showSiteAnchors` / `isOverDark` all still referenced (nothing orphaned by the restructure). **Not browser-verified** — no browser automation this session; worth checking that the centre group still clears the right-hand cluster at ~1024–1280px, where the nav is tightest.

**Flagged:** the **mobile drawer** still lists How It Works → Marketplace → Start Designing → Remodel → FAQ, which no longer matches the desktop order. Left alone as it was outside the request — worth aligning.

## 2026-08-11 — Navbar hover → underline + grow; restore the pointer cursor on every button

**What was done:** Three owner-requested nav changes, one of which turned out to be a site-wide regression.

- **New nav hover.** `AnimatedNavText` was a two-layer roll-up — the label slid up while a duplicate slid in from below (`group-hover:-translate-y-full` / `group-hover:translate-y-0`). Replaced with the requested effect: the hovered word gains an underline and scales to `110%`. Built as `underline decoration-transparent … group-hover:decoration-current`, so the underline **fades** in via `text-decoration-color` and its space is always reserved — a bare `group-hover:underline` would pop in and nudge the row. `inline-block` makes the transform apply, and because `scale` is a transform it grows without reflowing neighbours. Kept the outgoing `duration-300 ease-out` so nav timing is unchanged. This is the approved **hover-scale** pattern; the old roll-up was not one of the 5.
- **KERE wordmark hover removed entirely** — dropped both the `<AnimatedNavText>` wrapper and the `group` class on its `<Link>`. Confirmed `navTextClass` is colour-only (`text-white` / `text-[#111111]`), so with `group` gone the wordmark has no hover state left at all.
- **The EN/ქართ toggle had no pointer cursor — and neither did anything else.** It was already a real `<button>` with an `onClick`, so the fix was not markup. **Tailwind v4's Preflight dropped the `button { cursor: pointer }` that v3 supplied**, so the arrow cursor was showing on all **237 raw `<button>` elements** in the app plus the shared `ui/button.tsx` — the toggle was just where it got noticed. Fixed at the root with one `@layer base` rule (`button:not(:disabled), [role='button']:not([aria-disabled='true'])`), rather than adding a class in 237 places. Disabled buttons are excluded so they keep the default arrow.

**Verified:** `vite build` clean; the `cursor: pointer` rule is present in the built CSS; `group-hover:-translate-y-full` is gone from the bundle and `group-hover:scale-110` / `group-hover:decoration-current` are present. The one remaining `group-hover:translate-y-0` is the Marketplace card's size-picker slide-up, unrelated. **Not browser-verified** — no browser automation this session; the underline offset and the 110% growth want an eyeball at desktop widths, over both the light and dark nav tones.

**Note:** the effect is applied uniformly to every nav label that had the old one — including the filled black **Sign in** link, which now underlines and grows on top of its existing `hover:bg-[#2b2b2b]`. Say so if that one should keep only the background change.

## 2026-08-11 — Remove the customizer's single-tab "Style your own" bar

**What was done:** The customizer rendered a black pill tab above the option swatches showing the layer-category name (every seeded product names its one category *"Style your own"*), so the page read the same label twice — once as a black tab, once as the grey section heading directly under it.

**Root cause:** `OptionPanel.tsx` chose its layout with `useStackedLayout = choosableCategories.length > 1`, so the **tab** branch ran only when a product had *exactly one* category — precisely the case where a tab bar has nothing to switch between. The stacked branch (no tabs, one grey heading per category) was reserved for multi-category products. The condition had the two layouts backwards.

- **Fix:** `OptionPanel` now always stacks. Multi-category products keep the identical stacked rendering they already had (including the `border-t` separator between categories, previously gated on `useStackedLayout`), and single-category products simply lose the pointless tab. Dropped the now-unused `activeCategoryId` state, its initialising `useEffect`, the `activeCategory` lookup, and the `useState`/`useEffect` imports.
- **`CategoryTabs.tsx` deleted** — the tab bar was its only consumer, so keeping it would have left dead code. This also removes its `duration: 0.25` `layoutId` indicator, which was an off-spec animation.
- **Why not just hide the pill:** a `categories.length > 1` guard would have left the same backwards branch in place and kept a component no product could reach. Verified against the live API that **all 15 customizer products have 0 or exactly 1 layer category** (the 9 with one all name it "Style your own"), so nothing depended on tab navigation — and stacking keeps future multi-category products fully reachable, which suppressing the tab would not.

**Verified:** `vite build` clean (exit 0); `/customize/mens-cargo-trousers`, `/customize/mens-elbow-shirt` and `/customize/witeli-maika` all 200; the tab's `aria-label` (`Customization categories`) and `tab-indicator` `layoutId` both gone from the built bundle. **Not browser-verified** — no browser automation in this session; the swatch grid and its grey heading should be eyeballed on a customizer page.

**Flagged, not fixed (pre-existing, outside this change):** `OptionPanel.tsx` renders a hardcoded English `"More options coming soon."` for products with no choosable categories — an i18n violation that should come from `en.json`/`ka.json`.

## 2026-08-11 — Merge Mariam's August Design Pass (`mariam-changes`) — design in, regressions out

**What was done:** Merged `origin/mariam-changes` (2 commits by `mbadzaghua`, latest 08-10) into `main`. The branch forked at `028990e` on 08-05 and so predated the twenty 08-07 commits, meaning three of its changes would have silently reverted shipped work. Resolution rule (per owner): **her design wins on layout/CSS; anything that reverts a deliberate main commit does not.** Note `origin/mariami` is now fully stale (0 ahead / 60 behind) — `mariam-changes` supersedes it.

- **Taken from Mariam (design):** the Marketplace redesign — section tabs (All / Women / Men), a centred result count, and a proper filter-bar system (`category` / `colour` / `size` / `fabric` / `more`) replacing the old left sidebar; `xl:grid-cols-4` on the product and skeleton grids; the shopping-bag slide-in drawer; `HeroSection`, `ProductCustomization` (525 lines), `RemodelRequest` (305), `NotFound`, +175 lines of `app.css`; +20 i18n keys per locale.
- **Kept from main (would have regressed):**
  - `Navigation.tsx` — she still carried the mobile-drawer search that `9d1fb00` deliberately removed (still `readOnly`, still non-functional). Dropped; main's `mt-10 sm:mt-12` drawer spacing restored since the bar above it is gone. Her sorted import block was kept, minus the now-unused `Search`.
  - `Marketplace.tsx` — her branch wrapped the **working** text search in `className="hidden"`. Restored as a live control in the free `1fr` column of her new bar (search left · count centre · sort right), so the bar reads as designed with search intact.
  - The superseded sidebar block, which she had hidden rather than deleted, was removed outright — her filter menus already cover category **and** price, so keeping it would have been dead code. All of `clearFilters` / `priceMax` / `categories` / `WOMEN_ONLY_CATEGORY_SLUGS` remain live through those menus.
  - Main's dead-space fix (`3b71385`) needed no re-injection: her restructure removes the sidebar and the `ml-[245px]`/`pl-[245px]` magic offsets independently, and reintroduces neither.
- **Asset weight (undid a regression against `1b4d7c1`/`0dbb20b`):** the branch added ~13 MB of images days after the ~69% / ~76% compression passes. **10 of its 12 new assets were never referenced** — design iterations left in the tree — and the 2 live ones were uncompressed PNG exports of opaque photographs. Deleted the 9 orphans; converted the two live ones to mozjpeg q82 (`remodel-gold-texture` 3031 KB → 273 KB, −91%; `landing-red-hanger` 1854 KB → 204 KB, −89%) and repointed `RemodelRequest`/`HeroSection` at the `.jpg`, matching the `gold-upload-bg.png` → `.jpg` convention. **Net: 13.1 MB never enters the tree.** (Her `remodel-gold-texture.jpg` was *not* a smaller copy of the PNG — a 736×736 square crop vs the 1672×941 wide original — so it was regenerated from the PNG rather than swapped in.)

**Verified:** `vite build` clean (exit 0, 2126 modules); zero conflict markers; both locales parse and stay key-for-key in sync (1281/1281). Over real HTTP against `php artisan serve`: `/`, `/marketplace`, `/remodel` and `/api/products` → 200, and both new `.jpg` assets serve at their compressed sizes. Bundle grep confirms no reference to any deleted asset survives. Convention sweep of her diff: no blue/indigo/purple, no `$` (₾ preserved on the price filter and chips), no new spring/bounce. Pre-merge `main` is recoverable at `0dbb20b`; the in-flight Flitt payment work was parked on branch `flitt-payments` (`738fe71`) first.

**Home page reverted (owner call, same day):** after reviewing the merge in the browser the owner kept everything except the landing page, so her hero pass was rolled back to pre-merge `main` while the rest of the design stayed. Reverted: `HeroSection.tsx` (her full-bleed dark `landing-red-hanger.jpg` editorial hero → main's `kere-hero` card + draggable product gallery, byte-identical to `0dbb20b`), the four `.kere-landing`-scoped `app.css` hunks (transparent header + white-on-dark nav tone + the `.kere-editorial-hero-*` monochrome overrides), and the hero asset itself (now unreferenced). Orphaned `hero.shopNow` trimmed from both locales (1281 → 1280, still in sync).

The landing nav CSS **had** to go with the hero: her `.kere-landing … .kere-site-header-bar` rule forces nav text `#ffffff` until scrolled, which paired with her dark photograph — over main's cream hero that is white-on-cream and invisible, the same class of bug as the 08-01 `LanguageToggle` regression. Kept deliberately: `Navigation.tsx` (her `AnimatedNavText` roll-up hover is site-wide, not a landing change, so it still appears on the home page), plus the `.remodel-page` / `.kere-sign-in-link` / `.kere-info-page` / `.kere-workflow-page` CSS and every non-landing page. `vite build` clean (2126 modules); `/` and `kere-look-*.jpeg` serve 200; the deleted hero asset now falls through to the SPA shell.

**Not verified / flagged:**
- **No browser pass** — no browser automation in this session. Her Marketplace bar is a 3-column grid whose first cell now holds the restored search; the centred count is `hidden sm:block`, so the **narrow-viewport layout of that bar needs a real eyeball**, as do the two recompressed backgrounds at full-bleed.
- **Off-spec animation (hers, left as-is):** `Marketplace.tsx` bag drawer uses `transition={{ type: 'tween', duration: 0.28 }}` — not one of the 5 approved patterns at 0.5/0.6s. It is a tween (no spring/bounce) and retiming a drawer to 0.5s would make it feel sluggish, so it is flagged for a design call rather than silently changed.
- **Pre-existing, not from this merge:** `npx tsc --noEmit` fails at `tsconfig.json:110` (`Invalid value for '--ignoreDeprecations'` under TS 5.7.3) — typechecking is broken repo-wide independent of this change. Off-spec `0.15`/`0.2`/`0.4` durations in `Marketplace`/`ProductCustomization`/`NotFound` were already on `main`.
- **Recurring noise:** `en.json`/`ka.json` diffed as ~2730 changed lines each that were **pure CRLF churn** — the real change was +20 keys, no deletions. A `.gitattributes` `text eol=lf` rule would stop this recurring on every push from her machine; not added here as it is outside the merge.

## 2026-08-07 — Compress the rest of the site's image assets

- **Swept every non-garment image under `public/`** (backgrounds, design-category cutouts, auth/partner art, hero, size-fit): downscaled anything over 2000px and recompressed (JPEG mozjpeg q80 / palette PNG q90), preserving filenames + per-image alpha → **23.5MB → 5.7MB (~76% smaller)** across 32 files. Worst offender: `guarantee-texture.jpg` was a **5159×6878 (35MP) 12.4MB** background → **746KB**.
- **Upload-card background** (`DesignerApp` "ჩემი ესკიზის ატვირთვა"): the `gold-upload-bg` was a 2.7MB photographic PNG with no transparency. Converted to a downscaled JPEG (`gold-upload-bg.jpg`, **148KB**, 95% smaller) and updated its single `bg-[url(...)]` reference; removed the PNG. (Favicon, og-image and source logos were deliberately excluded from the sweep.)

## 2026-08-07 — Compress garment images (design/customizer load speed)

- **Garment preview/customizer images loaded slowly.** The `/design` category previews (and customizer layers) are the PNGs under `public/assets/garments/`. They were small in dimensions (~250×370) but hugely over-weight — 24-bit PNGs with no optimization, 90–670KB each (11.83MB total across 90 files). Recompressed every garment PNG in place with palette quantization (`sharp` `png({ palette: true, quality: 85 })`), preserving filenames, dimensions and per-image alpha — **11.83MB → 3.62MB (~69% smaller)** with no visible quality loss (verified the white-shirt worst case for banding). No code/reference changes since filenames are unchanged.
- Added `loading="lazy"` + `decoding="async"` to the `DesignerApp` preview `<img>` so off-screen category previews defer.
- **Note (infra, not code):** every garment asset was serving `cf-cache-status: EXPIRED` (Cloudflare's 4h TTL lapsing and re-hitting the `php artisan serve` origin). These files never change, so a Cloudflare Cache Rule setting a long/immutable edge TTL for `/assets/*` would keep them served from the edge — worth doing in the Cloudflare dashboard.

## 2026-08-07 — Mobile hero action buttons stack full-width

- On phones (`max-width:640px`) the two primary hero buttons were forced to `width:50%` at `font-size:10px`, so the longer Georgian label ("შექმენი შენი დიზაინი") wrapped to two lines and sat unbalanced next to its sibling. Switched `.kere-actions-row` to `flex-direction:column` with full-width buttons (matching the remodel button), single-line labels, and bumped the button to `min-height:44px` / `font-size:12px` / `16px` icons for a proper touch target and legibility.
- **Orphaned dot in FeaturesSection on mobile:** the decorative dot in the "Kere-ს გარანტია" card footer sits at the right end of the subtitle row on desktop (`sm:flex-row sm:justify-between`), but on mobile the row is `flex-col`, dropping the dot below the text as a stray bottom-left circle. Hid it on mobile (`hidden sm:block`) since it only reads as an accent in the horizontal layout.
- **Dead gap below the hero on tall phones:** the mobile hero forced `min-height: calc(100vh - 40px)` with `align-items: flex-start`, so on tall devices (e.g. iPhone 16 Pro Max, 956px) the leftover height dumped as a large empty gap between the action buttons and the marketplace section. Changed the mobile `.kere-hero` to `min-height: auto` so the hero hugs its content and the next section follows immediately (desktop/tablet full-height hero unchanged).
- **Removed the dead search bar from the mobile nav drawer:** the mobile menu opened with a `readOnly`, non-functional search input (placeholder only, went nowhere). Removed it (and its now-unused `Search` import) so the drawer opens straight to the nav links; nudged the nav's top margin to keep the spacing under the header.

## 2026-08-07 — SEO: real 404 for deleted products + working favicon.ico

- **Soft-404 on deleted product pages fixed.** `/product/{id}` is an SPA route, so the catch-all served the app shell with **HTTP 200** even for a deleted product — the page renders "product not found" but crawlers see a 200 and keep the stale URL indexed (a Google result linked to exactly such a dead product page). Added a `routes/web.php` route (before the catch-all) that serves the same app shell but with a **404 status** when `Product::whereKey($id)` doesn't exist, so search engines drop gone products. Live products still return 200. The dynamic `sitemap.xml` already lists only existing products, so this only affects previously-indexed URLs.
- **favicon.ico was 0 bytes.** `public/favicon.ico` was an empty placeholder, and Google's search-result favicon crawler prefers `/favicon.ico` — so it stayed on an old cached logo. Generated a real multi-size (16/32/48) `favicon.ico` from the circular KERE mark, and updated the head to declare `favicon.ico` (`sizes="any"`) alongside the PNG + an `apple-touch-icon`, bumped to `?v=4`. (Google refreshes search favicons on its own recrawl cadence — days to weeks — so the result thumbnail updates once it recrawls.)

## 2026-08-07 — Share card + favicon refinements

- **Bigger wordmark on the share card:** the `KERE` mark on `og-image.jpg` read small and distant in link previews (~27% of the card width). Rebuilt the 1200×630 card from the source tagline logo (`Logos/kere.png`) with the wordmark scaled to **~58% width** on a seamless `rgb(99,32,39)` canvas (briefly tried 70%, dialled back to 58% for breathing room).
- **Circular favicon:** swapped the square JPEG favicon for a 256×256 **PNG with a full circular mask** built from the plain KERE mark, shrunk to leave padding so the wide `K`/`E` don't clip at the circle edge. Icon link tags point at `/favicon.png?v=3` (browsers cache favicons hard).
- **Mobile link-preview fix:** the card rendered on desktop chats but not on some phones — the messaging platform's per-URL preview cache had stored an image-less scrape. Hardened the tags with `og:image:secure_url` and `og:image:type` (`image/jpeg`) for stricter mobile scrapers, and bumped the `og:image` URL to `?v=3` to force fresh scrapes. (A cached bare-URL preview still needs a query-string cache-bust or the platform's debugger to refresh.)

## 2026-08-07 — Normalize customizer-product slugs + admin slug guard

- **Bad slugs fixed:** two admin-created products had raw slugs (`Red Shirt`, `Tank-Top`) because `CustomizerAdminController::createProduct` only ran `Str::slug` when *no* slug was supplied — a hand-typed slug was stored verbatim, and `updateProduct` applied it unmodified too. Spaces/capitals in a slug are fragile in URLs.
- **Guard added:** the supplied slug now always flows through `uniqueProductSlug()` (which slugifies **and** de-duplicates with `-2`, `-3`, …) on both create and update; `uniqueProductSlug` gained an `$ignoreId` param so an update doesn't collide with the product's own row.
- **Existing rows normalized:** a data migration (`2026_08_07_000002_normalize_customizer_product_slugs`) re-slugs any non-normalized slug (`Red Shirt` → `red-shirt`, `Tank-Top` → `tank-top`, local `witeli maika` → `witeli-maika`), skipping already-clean ones and guarding against collisions. `saved_designs` reference the product by id and orders keep a `garment_type` string snapshot, so the change is safe.
- **Marketplace products audited too:** the `products` table needs no guard — `ProductController::store` always machine-generates the slug (`Str::slug(name) . '-' . random`) and `update` doesn't accept a `slug`, so raw input can't get in, and the column isn't used for routing (products link by id). Lowercased the random suffix (`Str::lower(Str::random(6))`) so new slugs are fully lowercase; existing rows left as-is since nothing reads the column by URL.

## 2026-08-07 — Retire the legacy photo-composite customizer products

- **Removed the three original customizer products** — Classic Shirt (`classic-shirt`), Woman Shirt (`woman-shirt`) and Woman's Top / maika (`womens-top`). These were the first-generation garments built from loose photo composites (`maxi-base.png`, `necklines_*`, `sleeves_long+*`, `Colar1.jpg`, `colar 2.jpg`, the `maika *` set), and they're superseded by the men's garment line + Sleeveless Tank. The ~23 source images under `public/assets/garments/` were deleted, which would have left the seeded products rendering broken 404 previews.
- **Full cleanup, not just a seeder edit:** `CustomizerSeeder` only ever created these three products, so it was deleted outright (and dropped from `DatabaseSeeder`) rather than left as dead code. A data migration (`2026_08_07_000001_retire_legacy_customizer_products`) deletes the three products by slug from **existing** databases (local SQLite + Railway Postgres), since removing the seeder alone would leave the already-seeded rows stranded. `layer_categories`, `layer_options`, `fabrics` and `saved_designs` all cascade on `customizer_product_id`, so the whole tree is cleared. Orders keep `garment_type` as a string snapshot, so historical orders and their i18n label maps (`AvailableDesigns`, `OrderReview`) are untouched.
- **Verified:** migration ran clean, the three slugs are gone from the DB, the remaining catalog (men's line, Sleeveless Tank, demo products) is intact, and a scan of every remaining `LayerOption` found **zero** references to the deleted images.

## 2026-08-07 — Taller hero gallery band

- **Landing hero curved carousel was too short.** The garment images in the hero arc (`.kere-gallery` / `.kere-gallery-image` in `app.css`) showed only a thin horizontal strip because the white curve masks (`kere-ellipse-top`/`bottom`) each intrude a fixed ~95px over the top and bottom, and the gallery was only `clamp(330px, 42vh, 430px)` tall — leaving a visible band of ~200px. Raised the desktop gallery height and image height to `clamp(430px, 52vh, 540px)`, growing the visible band to ~240–350px (~60% taller) while keeping the same curve. Tablet/mobile (`max-width:991px`/`640px`) values are untouched.

## 2026-08-07 — Fix Marketplace dead space above the product grid

- **Root cause:** the desktop filter sidebar (category + price, ~220px tall) shared a single grid row with the search bar (`grid lg:grid-cols-[230px_1fr_auto_auto]`), and the product grid was a *separate* block below it nudged rightward with `lg:ml-[245px]`. Because the row stretched to the sidebar's height, the products couldn't rise up beside it — they began below the full sidebar, leaving a large empty rectangle to the right of the sidebar and under the search bar.
- **Fix:** restructured into a real two-column layout (`lg:grid-cols-[230px_1fr]`) — sidebar in the left column, and a right column that stacks the search/sort row, active-filter chips, result count and product grid so they flow from the top directly under the search bar. Removed the fragile `ml-[245px]` / `pl-[245px]` magic-number offsets that the old sibling layout depended on. Mobile is unchanged (sidebar stays `hidden lg:block`; the search row keeps its stacked-below-`lg` behaviour).

## 2026-08-07 — New KERE wordmark on tab + link previews

- **Favicon and social share card refreshed:** replaced the browser-tab icon (`public/favicon.jpg`) and the Open Graph / Twitter share image (`public/assets/og-image.jpg`, referenced in `app.blade.php`) with the new KERE wordmark on the wine brand background. The favicon is the clean `KERE` mark cropped to a 256×256 square; the share card is a purpose-built **1200×630** landscape (matching the declared `og:image` dimensions) with the tagline logo (`KERE — DESIGN IT, WEAR IT, OWN IT.`) centered on a flat wine canvas whose colour was sampled from the source logo (`rgb(99,32,39)`) so there's no seam. Both filenames were kept, so no markup changed and no scraper-cache churn beyond a re-scrape. The in-app brand logo (`assets/brand/kere-logo.png`, used in `MarketplaceCarousel`) was already byte-identical to the new plain mark, so it needed no update.

## 2026-08-07 — Men's garment card previews fit + colored defaults

- **Preview pictures fit the card:** the custom-design product card (`DesignerApp`) rendered previews with `object-cover` in an `aspect-[4/3]` box, which cropped the portrait trouser shots (heads/feet cut off). Switched to `object-contain` on an `#EAE6E4` panel — sampled from the product photos' own studio background — so the whole garment shows regardless of shot aspect and the letterbox space blends seamlessly into the shot instead of framing it as a lighter rectangle. The image box is also aspect-aware: `trousers` products use a portrait `aspect-[3/4]` box (the shots are tall/narrow, so a landscape box left wide empty margins), everything else keeps `aspect-[4/3]`. Verified in-browser across the men's shirt and trouser grids.
- **No more all-white default previews:** every men's garment (`MensGarmentsSeeder`) previously used `white-front.png` for both its card preview and its opening customizer view, which looked flat on the grid. Each garment's colour list now *leads* with a hero colour — Elbow/Short-Sleeve shirts → Navy, Chino/Cargo → Olive, Corduroy → Khaki, Dress → Charcoal — which becomes the default swatch, the card preview, and the base image (all derived from `$colorSlugs[0]` instead of a hardcoded white path). White stays selectable, just no longer the face of each product. Verified end-to-end: API serves the colored `preview_image_url`, images resolve 200, and the customizer opens on the colored default.

## 2026-08-07 — Fix CustomizerSeeder broken image references

**What was done:** The classic-shirt / woman-shirt / womens-top customiser products pointed at garment images that had been deleted from the working tree (`maxi-base.png`, `necklines_*`, `sleeves_long*`, `sleeveless.jpg`, `short sleeeves.jpg`, `long sleeves.jpg`, `Colar1.jpg`, `colar 2.jpg`, all `maika *`, plus their variants) — a fresh `DatabaseSeeder` run or a prod deploy would have rendered those products with broken images.

- **Restored 20 images** that were unstaged deletions, straight from `HEAD` (`git restore --source=HEAD`) — the assets still existed in git, only the working tree had dropped them.
- **Removed a broken-since-birth layer:** the classic-shirt z=5 "Body Buttons" overlay referenced `body+button_close_standard.png`, which **never existed in git history** and is on no disk — so that required layer has been a broken/empty overlay since the product was created. With no asset to point it at, the dead `body-buttons` `LayerCategory` + option were removed (no frontend references the `body-buttons` slug).

**Verified:** re-seeded all three products; a full audit of every image path across **all** customiser products (`preview_image_path` + every option/child/colour `image/thumbnail/alt/back/left/right`) now resolves on disk for the seeded products — 0 missing of 105 checked. The only remaining misses are 4 files on `witeli maika`, an **admin-uploaded** product (`product-previews/…`, `layers/…` UUIDs) whose upload files aren't present locally — unrelated to seeders, flagged separately.

## 2026-08-07 — Men's Section Customiser Garments (2 shirts + 4 trousers)

**What was done:** Wired six new men's garments into the customiser catalogue from raw image drops in `public/assets/garments/`. Each is a `CustomizerProduct` with `gender='men'`, following the Sleeveless Tank shape (single `style` layer whose colour variants each carry their own photos), so they surface in the men's section (`whereIn('gender',['men','unisex'])`) with live colour swatches.

- **New seeder (`MensGarmentsSeeder`):** one parameterised `seedColorGarment()` + a shared `PALETTE` slug→[name,hex] map, so adding a garment is a folder + colour-slug list, no per-product boilerplate. White is the only colour shot from other angles; those view files (`{slug}-back/left/right.png`) are picked up automatically via a `file_exists`-guarded `viewPath()`, so trousers (white has back+left, Cargo also right) need no special-casing vs shirts (back+left+right). Registered in `DatabaseSeeder` alongside a now-registered `SleevelessTankSeeder`.
- **Products:** Men's Elbow-Sleeve Shirt (`shirt`, 95₾, 9 colours), Men's Short-Sleeve Tee (`shirt`, 45₾, 8 colours), and Chino / Corduroy / Dress / Cargo trousers (`trousers`, 120₾; 9 colours each, Cargo 10 incl. Sand). Unified 10-colour men's palette (white, black, charcoal, grey, slate blue, navy, olive, khaki, sand, brown) plus light-/dark-blue on the shirts.
- **Assets:** the drop shipped white views with descriptive names but every colour variant as `unnamed (N).png` (and trousers had no named front at all). Each unnamed file was visually identified and renamed to the `{colour-slug}-front.png` convention. Redundant `TankTops/` folder (byte-identical to the existing `shirts/` behind the unisex Sleeveless Tank) deleted; the tank seeder now sets `gender='unisex'` explicitly so it already appears to men.

**Verified:** all six seeded on SQLite with **zero missing image files** (every `image/back/left/right` path checked against `public_path`); gender/category/price/colour counts confirmed. Real HTTP: `GET /api/customizer/products?gender=men` → 200 with all six present (and hidden from women); `GET /api/customizer/products/mens-cargo-trousers` → 200 with the `Cargo` style option carrying 10 colours, each with `color_hex` + an `image_url` resolving to a real file. **Browser-verified** (Playwright + system Chrome against the running dev server): the Cargo and Elbow-Sleeve customisers render with the full swatch row (10 / 9 colours), price in ₾ (120 / 95) and the wine order button; clicking a swatch swaps the preview to the exact `{colour}-front.png` (White→Navy→Olive→Sand confirmed); the view switcher cycles white front→back→left→right (each a real photo); zero broken images and zero console errors on load.

## 2026-08-04 — Remodel / Alter-My-Garment Service (4th entry point, priced reverse-marketplace)

**What was done:** Added a third customer offering alongside Marketplace / Create Design / Upload Design — a **remodel** flow where a customer sends an existing garment to be altered, tailors bid with a price, and the customer picks one. Built as a new `order_type='remodel'` reusing the existing open-order → offer → choose-tailor → chat pipeline, not a parallel system.

- **Schema (`2026_08_04_000001`):** `orders.expected_price` (customer's optional budget) + `tailor_requests.offered_price` (tailor's quoted price), both nullable `decimal(10,2)`. No `order_type` enum change (free string); `pending_assignment` status reused.
- **Backend (`OrderController`, `CustomerOrderController`):** new `storeRemodelOrder` (order_type `remodel`, always `pending_assignment`, stores the **real pickup/return address** + `custom_design_data.{change_request, remodel_images[]}` + `expected_price`, and broadcasts an `open_order` notification to every approved tailor). `openOrders`/`requestOrder` broadened from `custom` to `whereIn(['custom','remodel'])`; offers now carry `offered_price`; the tailor-request notification is remodel-aware (title/body/SMS). `CustomerOrderController` surfaces `offered_price` per offer and `expected_price` on the order.
- **Frontend:** new `/remodel` route + `RemodelRequest.tsx` intake (multi-photo upload via `/api/uploads`, "what to change" textarea, pickup/return address, optional expected price in ₾). "Remodel" link added to the desktop nav destinations + mobile menu (link only — navbar styling untouched). `AvailableDesigns` (tailor) renders remodel cards (photo, change text, expected price) with a **price (₾)** input on the offer form. `CustomerDashboard` shows each offer's price + message, the remodel photos/request/budget in the order modal, and a "Remodel request" label/icon in the list. Post-confirmation communication uses the existing order chat unchanged.
- **i18n:** full `remodel.*` (29 keys) + new `nav.remodel`, `tailorComponents.*`, `customerDashboard.*` in both `en.json` and `ka.json`, kept key-for-key in sync (1259/1259).
- **Scope calls (per owner):** single priced offer per tailor (real negotiation happens in chat after confirm), and one reused address with manual/off-platform courier for v1 (no courier API/tracking yet).

**Verified:** migration applied on SQLite; full flow exercised over real HTTP — create remodel order → two tailors offer with prices → customer sees both → choose one → **other offer auto-declined**, order assigned, both tailors notified. Validation edges confirmed (missing images/change_request/bad URL/negative price → 422 with `Accept: application/json`; offer on assigned order → 409; valid minimal → 201). Notifications fire with remodel-aware copy. `vite build` clean; locales parse and stay in sync. Test data cleaned from the dev DB afterward. **Not yet done:** in-browser click-through of the new pages (no browser automation in this environment) — recommend a visual pass of `/remodel`, the tailor offer form, and the customer compare view in both locales.

**QA round (fixes):**
- **Price required on remodel offers.** `offered_price` was nullable in `requestOrder`, so a tailor could offer on a remodel with no number — the whole point of the flow. The validation rule is now conditional: `required` for `order_type='remodel'`, still `nullable` for `custom`. Frontend mirrors it — the tailor's Send button is disabled (with a hint) until a price is entered. Verified over HTTP: no-price remodel offer → 422, priced → 201; custom offers still accept no price.
- **Remodel total reflects the accepted price.** Previously the order headline showed `total` = shipping only (₾15) even after accepting a ₾200 offer — three prices on screen with the smallest as the headline. On accept, `chooseTailor` now folds the winning quote into the order for remodel orders: `subtotal = offered_price`, `total = offered_price + shipping` (custom unchanged). While the order is still `pending_assignment` (no offer chosen), the customer total line reads "quoted by tailor" instead of the misleading shipping-only figure. Verified: total = 215 (200 + 15) after accept; "quoted by tailor" before. Locales now 1261/1261.

## 2026-08-04 — Merge Mariami's Newer Design Commits (design wins, main's logic/fixes kept)

**What was done:** Merged the three genuinely-new commits from `origin/mariami` (`ce46811`, `1d7f2fc`, `df88783`) that landed after the 08-01 integration. `git cherry` confirmed the other 21 branch commits already had equivalents in `main`. Resolution rule (per owner): **Mariam's design wins on conflict; the navbar is untouched; main's logic and shipped fixes are preserved.**

- **Taken from Mariam (design):** `app.css` product-card action buttons go row/50%-width on mobile (`.kere-actions`/`.kere-button`); `DesignerApp`/`SectionSelect` design pass (auto-merged); `Marketplace` header gains a right-aligned "showing count" on `lg` and switches to a margin-offset content layout.
- **Kept from main (not design — would have regressed):** navbar left exactly as-is per instruction (`Navigation.tsx` + all `.kere-site-header` CSS stay light/adaptive, `#F4F0E9`); `SmsService` SMSOffice rejection-logging; `routes.tsx` `ScrollToTop` (pathname-only) + merged `react-router` import; the full README Evolution Log; `DesignerApp` gender filter via the shared `WOMEN_ONLY_CATEGORIES` set; locales kept at main's 3-key `howItWorks` (the shared component only references `s1/s3/s6Title` — her extra keys were orphans).
- **Marketplace surgical merge:** started from her file, re-injected main's `ImageOff` empty-image placeholder (her side regressed to a `□` tofu glyph) and the `WOMEN_ONLY_CATEGORY_SLUGS` gender filter on both category lists. Her old 40s CSS gallery marquee was again dropped (main uses the JS draggable hero).

**Verified:** `vite build` clean (exit 0, 2125 modules); no conflict markers; Marketplace `section`/`switchSection` single-declared; gender filter present on both category maps. Backup branch `backup/main-before-mariami-merge` retained. Browser pass still pending.

**Post-merge fixes (review follow-up):** two regressions the merge introduced were caught in review and reverted. (1) `app.css` — the light navbar's nav-group divider (`.kere-landing … .border-l`) had its `!important` color flipped to `rgba(255,255,255,0.2)` (invisible white-on-cream, and inconsistent with the black `.design-page`/`.remodel-page` dividers); restored to main's `rgba(0,0,0,0.15)`, so the adaptive `navDividerClass` value shows through on the light surface. (2) `Marketplace.tsx` — the new `lg` header "showing count" duplicated the inline count above the grid (identical text rendered twice on desktop); the inline count is now `lg:hidden`, so the header count is the desktop source and the inline count stays for mobile. `vite build` clean (2126 modules). Browser pass still pending.

## 2026-08-01 — Integrate Mariami's Design Pass + Light Adaptive Navbar

**What was done:** Landed the design updates from the `mariami` branch (PR #5) onto `main` and reworked the site navbar from always-dark to a light, tone-adaptive surface.

- **Design integration:** rather than merging the whole diverged `mariami` branch (stale backend duplicates + 10 conflicts), only her three genuinely-new design commits were cherry-picked on top of `main`. Net: 25 frontend files (landing components, pages, `app.css`, locales, routes); **zero** backend/migration/config changes. Conflicts resolved as *main's logic + her design* — notably the marketplace gallery kept main's drag/touch behaviour (her old 40s CSS auto-scroll marquee was dropped, since main deliberately removed it in the draggable-hero work).
- **Navbar colour:** header is now `#F4F0E9` (light warm cream, a touch lighter than the `#E4E0D7` body) with `#111111` text, replacing her `#1c1c1c`/white. Applied in `Navigation.tsx` and the `.kere-landing` / `.design-page` `!important` blocks in `app.css`.
- **Adaptive tone restored:** her redesign had hard-coded `navTextClass`/`isOverDark` to always-white; restored main's `isOverDark` probe so dark-themed pages (Login `#111111`, Register `#050505`) keep a dark navbar while cream pages stay light. Branded pages (`.kere-landing`/`.design-page`) are pinned light via CSS; the JSX `isOverDark` branch drives the ~9 unwrapped pages.
- **Burger scope:** MENU button restored to `lg:hidden` (mobile/tablet only) with desktop anchors at `lg:flex` and the mobile overlay guarded `lg:hidden` — matching pre-redesign behaviour.
- **Bug fixed:** `<LanguageToggle isOverDark />` (JSX shorthand for `={true}`) was rendering the EN/ქართ toggle white on ~8 light unwrapped pages (AboutUs, Contact, HelpCenter, OurTailors, Privacy/Refund/Terms, RoleSelection) — invisible on the new cream bar. Restored main's `isOverDark={isOverDark}`.
- **Cleanup:** removed a dead duplicate white-text CSS block her merge left behind; merged a duplicate `react-router` import in `routes.tsx`.
- **Desktop nav:** added Marketplace + Start Designing links to the desktop top bar (they were previously only in the mobile slide-out); How It Works / FAQ stay gated to landing & partners.

**QA round (fixes):**
- `ScrollToTop` (routes.tsx) keyed on `search` as well as `pathname`, so Marketplace category/sort filters (which sync to the query string) yanked the page to the top mid-browse. Now keyed on `pathname` only.
- Marketplace empty-image placeholder was a bare `□` (tofu glyph); replaced with a Lucide `<ImageOff>` icon.
- Removed orphaned i18n keys after the copy trim: `signIn.loginSubtitleCustomer/Tailor` (Login subtitle dropped) and `howItWorks.eyebrow/closing/s1Desc/s2*/s3Desc/s4*/s5*/s6Desc` (HowItWorks went 6→3 steps, titles only) — from both `en.json` and `ka.json`, kept in sync.

**Intentional design exceptions (signed off):** HowItWorks uses a scroll-linked timeline line (`scrollYProgress`) that isn't one of the 5 approved animation patterns; Marketplace product images use `object-contain` (letterboxed) rather than `object-cover`. Both are deliberate choices from the design pass.

**Verified:** `vite build` clean throughout; phone-OTP registration (25 refs), Login auth submit, and Marketplace gender filtering confirmed intact vs `main`; both locales parse and stay key-for-key in sync. Full cross-page browser pass of the light navbar (esp. Partners over its dark benefits section, and the toggle on unwrapped pages) still pending user eyeball.

## 2026-07-29 — Drag-to-Reorder Colours, Styles & Sub-styles in Customizer Admin

**What was done:** Admins can drag-and-drop to reorder a style's **colour variants**, a category's **styles**, and a style's **sub-styles**; the order persists and is what customers see (all render in `display_order`).

- **Backend:** three endpoints, each validating the payload is a permutation of the parent's own children (422 otherwise) and writing each `display_order` to its index inside a `DB::transaction`:
  - `PUT /api/admin/customizer/options/{id}/colors/reorder` (`reorderOptionColors`) — colours of a style.
  - `PUT /api/admin/customizer/categories/{id}/options/reorder` (`reorderCategoryOptions`) — top-level styles of a category.
  - `PUT /api/admin/customizer/options/{id}/children/reorder` (`reorderOptionChildren`) — sub-styles of a style.
  - The `display_order` columns and the `orderBy('display_order')` relations (`LayerOption::colors()`, `LayerCategory::options()`, `LayerOption::children()`) already existed — only the write path was missing.
- **Frontend (`CustomizerAdminPage`):** `ColorVariantRow`, `StyleCard`, and the new `SubStyleRow` are each a `Reorder.Item` (Motion) with a `GripVertical` handle; `dragListener={false}` + `useDragControls` means only the handle starts a drag, so inline edit/upload/delete controls and the three nested reorder levels stay independent. `StyleCard` holds local `colors` + `children` orders, `OptionGroupCard` a local `styles` order — each re-synced from the server via `useEffect` and persisted on drag end. Reorder transition is a 0.2s tween (no spring) — a functional admin interaction, not one of the branded entrance animations.
- **Layout change:** sub-styles moved from a 3-column thumbnail **grid** to a compact vertical **list** (thumbnail + name + grip + delete) so drag-reorder tracks cleanly on a single axis and matches the colours/styles rows.

**Verified:** all three routes registered; PHP lint + `tsc`/`vite build` clean; backend round-trips confirmed via tinker (reversing a 9-colour style, a 3-style category, and a 3-sub-style option all persisted and restored). Drag gesture itself still needs a real-browser pass.

## 2026-07-29 — SMS Live via SMSOffice.ge + Silent-Rejection Fix

**What was done:** Took the SMSOffice.ge SMS gateway from configured-but-dormant to confirmed live delivery, and fixed a silent-failure bug that had masked a rejected send.

- **SMS confirmed live:** `SMSOFFICE_KEY` is set and funded; the "Kere" sender name is now activated on the SMSOffice account. A real OTP-style SMS was delivered end-to-end to a +995 number with "Kere" as the sender. This supersedes the 2026-07-22 note that SMS was "logged, not delivered."
- **Silent-rejection fix (`SmsService`):** SMSOffice returns **HTTP 200 even when it rejects a message** (real status is in the JSON body: `{"Success":false,"Message":"...","ErrorCode":N}`). The old code only checked `$response->failed()` (HTTP ≥ 400), so rejections like `sender is not active` (ErrorCode 165) / `invalid sender` (150) passed as success with no log. `SmsService::send` now parses the body and `Log::error`s `SMS rejected for {phone}: {Message} (ErrorCode {code})` when `Success` is false. Successful sends stay silent.
- **Not changed:** tailor auth is still phone-identified **with a password** (SMS OTP is registration-verification only, not passwordless login).

**Prod note:** ensure `SMSOFFICE_KEY`/`SMSOFFICE_SENDER=Kere` are set on Railway and the SMSOffice balance stays funded — a depleted balance will now surface as a logged rejection rather than a silent no-op.

## 2026-07-24 — Marketplace carousel centers on mobile

- **Products snap to center on phones:** the landing `MarketplaceCarousel` cards used `snap-start`, so on mobile a card snapped flush-left and the next product's lopsided sliver showed on the right. Cards now `snap-center` below `sm`, and the strip goes full-bleed with an 11vw inset (78vw card + 11vw each side = 100vw) so every card — including the first and last — rests dead-center with a small symmetric peek. Tablet/desktop (2-up `sm`, 4-up `lg`) keep the original left-aligned layout.

## 2026-07-24 — Size options gated on customization ("individual order")

- **Sizes only for individual orders:** size selection now appears only when a product's "Allow Customization" (`is_customizable`) toggle is on. In the tailor `AddProductModal`, the *Available Sizes* block is gated on the toggle and sits directly beneath it (cause and effect adjacent); on the customer product page (`ProductCustomization`), the size picker is hidden unless the product is customizable *and* has sizes. When hidden, the order submits `size: null` (nullable server-side; `SpecRow` skips empty values) so a non-individual order never carries a phantom standard size into the tailor's order view. Reused the existing toggle — no new field/migration.
- **Invariant enforced on write, not just read:** saving a product with customization off now persists `sizes: []` rather than leaving stale chips selected, so stored data can't contradict the "sizes belong only to customizable products" rule.

## 2026-07-24 — Men-section filter symmetry (skirts)

- **Marketplace/design-studio parity:** the design studio hid both `dress` *and* `skirt` garment keys for men, but the marketplace's women-only category list only had `dresses`. Added `skirts` to `WOMEN_ONLY_CATEGORY_SLUGS` so the two surfaces stay in sync — no live bug today (no `skirts` category exists yet), but prevents men from seeing a skirts category in the marketplace while the studio hides it, if one is ever added. Found in QA (asymmetric hardcoded lists).

## 2026-07-23 — Men-section garment filtering + stale-user fix

- **No women's garments in the men's section:** the custom-design category picker (`DesignerApp`) now hides `dress` and `skirt` when the section is `men` (women still see all six), and the marketplace category filter hides the `dresses` category for men. Products themselves were already gender-filtered server-side; this covers the *options*.
- **Stale signed-out user:** `getAuthUser()` returned the `localStorage` user even after the `sessionStorage` token had cleared (tab close), so a leftover user (e.g. a QA account) showed as signed in across the app. `getAuthUser()` now returns `null` when there's no session token — fixes the marketplace navbar and every other consumer at the source.

## 2026-07-23 — Mobile navbar + touch/drag interactions

Mobile UX pass on the landing:
- **Navbar (mobile):** language toggle moved into the always-visible top navbar (was buried in the drawer); the drawer's redundant copy was removed (its sign-in CTA now shows for logged-out visitors only). The "for tailors" and "sign in"/account links are all gated to `lg` (matching the burger's `lg:hidden`), so they appear together on desktop and disappear together the moment the burger shows — previously they used `md`/`sm` and lingered at tablet widths.
- **Drawer menu:** switched from a single column to a 2-column grid with soft dividers (bottom line on every item + a vertical line between the columns) so each entry reads distinctly; item type scales for the narrower cells.
- **Marketplace carousel:** was `touch-action: pan-y`, which blocked horizontal finger scrolling on phones. Now `touch-action: auto` for native horizontal touch scroll, and the click-drag handler is gated to `pointerType === 'mouse'` so touch and mouse never fight — finger-swipe on phone, click-drag on desktop.
- **Hero gallery:** replaced the CSS `@keyframes` marquee (paused via `:hover`, which stuck on mobile) with a rAF-driven transform. It auto-slides, **pauses while pressed and resumes the instant you release**, and is draggable left/right by finger (touch, `touch-action: pan-y` so vertical page scroll still works) or mouse (hold + drag). Respects `prefers-reduced-motion` (no auto-advance, drag still works); a post-drag click is swallowed so dragging never navigates. Verified in-browser: auto-slide moves, press freezes it, a drag translates it, release resumes.

## 2026-07-23 — Fix hero/marketplace image flash on load

The landing hero gallery (and the marketplace strip below it) rendered the local fallback images immediately, then hard-swapped to real products once `/api/products` resolved (~300ms) — a visible bait-and-switch on every load/refresh, made more noticeable by the hero's 40s marquee. Fixed by gating on a decided state: `productImages`/`products` start as `null` and the gallery is held at `opacity: 0` (space reserved, no layout jump) until the fetch settles, then fades in once with the final image set. Fallback now shows only when it *is* the decided set (no products with images / fetch error). Verified in-browser: fallback opacity stays 0 until content is already the real set, then fades 0→1.

## 2026-07-23 — Landing Georgian Copy Pass + 6-Step How-It-Works

Applied a batch of Georgian copy corrections to the landing page (from `corections (1).docx`):
- **How it works** (`howItWorks`): heading → "როგორ მუშაობს Kere?", description trimmed to "დიზაინის არჩევიდან მზა ტანსაცმლამდე.", and the section **expanded from 4 to 6 steps** with new copy (discover → customize → measurements → order → tailor creates → receive) plus a closing line "შენ ირჩევ. მკერავი ქმნის. Kere გაკავშირებთ." `HowItWorksSection.tsx` now renders 6 steps in a 3-col / 2-row grid (icons: Search, Palette, Ruler, ClipboardCheck, Scissors, Package) with a centered closing statement. New keys `s5*/s6*/closing` added to **both** locales (EN steps re-translated to keep the 6-step flow coherent, since the component is shared).
- **CTA** (`cta`, ka only): title → "შენი იდეა — ქართველი მკერავის ხელით შექმნილი", subtitle rewritten.
- **Reviews** (`guarantee.subtitle`, ka only): → "კერეს მომხმარებელთა შეფასებები".

Note: per the request ("Georgian texts"), the EN `cta`/`guarantee` strings were left unchanged, so they now differ in wording from the updated Georgian — revisit if EN parity is wanted. Verified in headless Chrome (KA): all four sections render correctly, 6-step grid + closing line land as intended. Build + typecheck clean.

## 2026-07-23 — Men / Women Sections

Split the shopping experience by gender. On entering the marketplace, custom design, or upload flow, a first-time shopper is asked to pick a section (Men or Women); the choice is remembered and switchable, so returning shoppers skip the prompt. Each section shows only its own products plus anything tagged unisex.

**Database:**
- `2026_07_23_000001_...` — `products.gender` (`men` | `women` | `unisex`, default `unisex`, indexed).
- `2026_07_23_000002_...` — `customizer_products.gender` (same). Existing rows default to `unisex` so nothing disappears before re-tagging.

**Backend:**
- `GET /api/products` and `GET /api/customizer/products` accept `?gender=men|women` → `whereIn('gender', [gender, 'unisex'])`. Any other/absent value returns everything (admin/unfiltered).
- `ProductController::store/update` validate `gender` (`in:men,women,unisex`) and persist it; `formatProduct` returns it. `CustomizerAdminController::store/updateProduct` validate + persist; `CustomizerProductResource` exposes it.

**Frontend:**
- `hooks/useSection.ts` — the shopper's section (`men`/`women`) remembered **per flow**: `kere_section_market`, `kere_section_design`, and `kere_section_upload`. Each is independent (picking men in the marketplace does not carry into the design studio). The `upload` scope only applies when the upload flow is launched straight from the home page (`/design?upload=1`); reaching upload from inside the design flow reuses the `design` memory. Carried in the URL as `?gender=`; `scopeForPath()` maps a target path (including the `upload=1` query) to its scope.
- `pages/SectionSelect.tsx` (`/section?next=…`) — branded interstitial; sets the section and bounces to `next` with `?gender=`. The two cards are self-contained editorial tiles (wine radial for women, warm charcoal for men, serif labels + inset frame) needing no image asset; a real photo dropped at `/assets/sections/{men,women}.jpg` layers on top automatically.
- `Marketplace` and `DesignerApp` resolve the section from URL → storage, redirect to `/section` if unset, filter their API calls, and each expose a Men/Women switch (marketplace header; a "Shopping for" pill on the design page) so a remembered choice is always visible and changeable. Entry links are not individually rewritten — the pages self-guard, so every existing `/marketplace` and `/design` link funnels first-timers through the chooser.
- Product forms gained a section selector: tailor `AddProductModal` (Women/Men/Both, defaults to Both/unisex to match the column default) and admin `CustomizerAdminPage` (create form + per-product inline edit).

**Verified** (API + build): `?gender=men` returns men + unisex and excludes women (and vice-versa); no-gender returns all; customizer endpoint filters identically; migrations apply on SQLite; `tsc` clean for all touched files; `vite build` passes. Not yet driven in a browser — the section-select page and header switch should get a visual pass.

## 2026-07-22 — Tailor Phone Verification + Dual-Channel (SMS + Email) Notifications

**What was done:** Finished the phone-first tailor flow so Georgian tailors (who often have no email) verify and get notified by SMS, with email as an optional bonus channel.

- **SMS gateway → SMSOffice.ge:** `SmsService` now sends through the Georgian gateway SMSOffice.ge (best +995 delivery/cost, supports a registered "Kere" sender) instead of Twilio, via `SMSOFFICE_KEY`/`SMSOFFICE_SENDER`/`SMSOFFICE_URL` (`config/services.php`). Logs the message when unconfigured (dev). `OtpService::sendSms` and every alert route through it.
- **Phone-first verification:** `registerInitiate` now sends the OTP by SMS for `role=tailor` even when they also enter an email (email stays optional, unverified contact); customers still verify by email. OTP text is Georgian.
- **Dual-channel alerts:** new `Notifier::dual($user, $smsText, $mail)` — SMS always (if phone) + email additionally (if present). Replaces the old `if (email) … elseif (phone)` either/or blocks in all tailor-facing alerts: `NewOrderAlert` (marketplace, custom, chosen-tailor), `TailorApproved`, `TailorRejected`. Customer notifications unchanged.
- **Config:** `SMSOFFICE_KEY`/`SMSOFFICE_SENDER` documented in `.env.example` (old Twilio config removed).

**To activate in production:** create an SMSOffice.ge account, register "Kere" as the sender, and set `SMSOFFICE_KEY` (+ `SMSOFFICE_SENDER=Kere`) on Railway. Until then SMS is logged, not delivered.

## 2026-07-22 — Convention: Marketplace/ProductCustomization action buttons → `<Button>`

**What was done:** Converted the raw hand-styled `<button>` action buttons in `ProductCustomization` (size pills, quantity steppers, Customize CTA, Place Order, sign-in modal) and the two Marketplace product-card CTAs (Customize / Check Product) to the shared `<Button variant size>` component, per the project convention. Appearance preserved via `className` overrides. Color swatches and the tiny measurement help-icon stay raw — they're specialised controls, matching the app's own swatch pickers (FabricPicker/ColorDotPicker).

## 2026-07-22 — Marketplace Customization: Customize CTA, Description Field, Reused Order/Chat Flow

**What was done:** Customizable marketplace products now route customers through a dedicated customization page (description + size + measurements); everything else (tailor accept/decline, live chat) reuses the existing order flow.

- **Gate on `is_customizable`:** Marketplace cards for customizable products show a "Customizable" badge and a **Customize** button → `/product/:id/customize`; non-customizable products keep "Check the product" and order as-is.
- **Dedicated customize page:** new `/product/:id/customize` route renders `ProductCustomization` with a `customize` prop. In that mode it adds a "Describe your customization" textarea (max 1000) plus the existing size + optional measurements; the plain `/product/:id` view drops those and shows a "Customize this product" button when the flag is set. The customization note only sends in customize mode.
- **Backend:** `order_items.customization_note` (migration `2026_07_21_000001`, `OrderItem` fillable). `storeMarketplaceOrder` validates `customization_note` (max 1000) and only stores it when the product is customizable. Surfaced in `formatOrder` (tailor) and `CustomerOrderController::index` (customer) item payloads; login-redirect thaw carries it via `PendingMarketplaceOrder.customizationNote`.
- **Display:** the note renders in the tailor's `OrdersList` order detail (new `tailorComponents.customizationNote` key) and the customer's dashboard order modal, both locales.
- **No new work needed for accept/decline or chat** — verified end-to-end: order arrives `pending`, tailor Accept (→ processing) / Cancel already exist, and `OrderChat` already renders per order for both sides. API round-trip confirmed: note saves, returns to both dashboards, and the tailor accept transition works.

## 2026-07-20 — Visitor Analytics: Microsoft Clarity Behind a Consent Gate

**What was done:** Consent-gated Microsoft Clarity (heatmaps + session replay) to see where visitors go on the site.

- **Loader** (`resources/js/lib/analytics.ts`): injects the Clarity tag only after consent; reads project id from `VITE_CLARITY_PROJECT_ID` (build-time). No id → every function is a no-op, so dev/local builds never phone home. Consent stored in `localStorage` as `kere_analytics_consent` (granted/denied).
- **Consent banner** (`components/AnalyticsConsent.tsx`, mounted in `App.tsx` beside `RouterProvider`): wine-brand card fixed to the bottom, fade-up 0.5s, `<Button>` Accept/Decline, link to `/privacy`, both locales (`consent.*`). Shows once; Accept injects Clarity, Decline remembers refusal; hidden entirely when analytics isn't configured or a choice was already made.
- **Privacy page:** section 7 renamed "Cookies & Analytics" and expanded to disclose Clarity, form-text masking, and how to decline (replaces the now-inaccurate "we do not use tracking cookies" line); EN + KA.
- **Config:** `VITE_CLARITY_PROJECT_ID` documented in `.env.example` — must be set in Railway before the production build for Vite to inline it. SPA route changes and per-URL heatmaps are handled by Clarity natively (no manual pageview wiring).

## 2026-07-19 — Customizer: Colour Variants Inside Styles + Slug-less Product Creation

**What was done:** Colours are now variants *of a style* instead of separate styles or a separate option group — one style can carry any number of colours, each with its own photos.

- **Data model:** new `layer_option_colors` table (migration `2026_07_19_000004`): `layer_option_id`, `name`, `color_hex`, front + back/left/right image paths, `is_default`, `display_order`. `LayerOption::colors()`; colours ride along in `LayerOptionResource`.
- **Admin:** each style card has a **Colours** section — list of variants (dot, name, Front/Back/Left/Right upload slots, delete) and an Add Colour form (dot colour picker, name, front photo). CRUD via `POST /admin/customizer/options/{id}/colors`, `PUT/DELETE /admin/customizer/options/colors/{id}`. First colour becomes default; deleting the default promotes the next. The per-style "Dot colour" control was removed (superseded).
- **Customer:** `useCustomizer` tracks `colorSelections` (option id → colour id, included in `DesignConfiguration.color_selections`); the right column shows a colour-dot card for the selected style's variants; `PreviewCanvas` renders the chosen colour's photos and rotation views come from the colour row. The old "all-options-colour-tagged category renders as dots" path was removed.
- **Products:** the admin New Product form no longer asks for a slug — the backend generates a unique one from the name (`storeProduct`).
- **Seeder:** `SleevelessTankSeeder` restructured — one "Sleeveless" style carrying 9 colour variants (White has the 4 views); it deletes the legacy per-product Color category on re-run.

## 2026-07-19 — QA Fix Pass: Throttle Buckets, Suspended-Tailor Guard, Silent Failures

**What was done:** Fixes for the QA findings on the offer-pool and customizer batches.

- **Throttle collision (MAJOR):** all inline `throttle:X,1` groups shared one per-user counter, so OrderChat's 4s message polling starved the 10/min write bucket — "Choose This Tailor" 429'd at normal reading pace. Each group now has its own bucket via the throttle prefix parameter (`throttle:60,1,api-reads`, `throttle:10,1,api-writes`, `api-customizer`, `api-admin`) in `routes/api.php`.
- **Suspended-tailor hire (MAJOR):** `CustomerOrderController::chooseTailor` now re-checks the offering tailor's eligibility (`approval_status` approved/null and not `is_suspended`) and returns 409, matching the manual-selection path.
- **Silent failures:** `AvailableDesigns.tsx` shows a destructive error state with a Retry button on load failure (new `tailorComponents.openDesignsLoadFailed/openDesignsRetry` keys, both locales). `CustomizerAdminPage` view-image uploads and dot-colour saves check `res.ok` and surface the server message.
- **Cosmetics:** pool-card measurement chips use translated `orderReview.size_*` labels and no longer capitalize the cm unit; customer stat tile "Pending" now includes `pending_assignment` orders.

## 2026-07-19 — Customizer: Colour Dots, Rotation Views, Selector-Only Groups + Sleeveless Tank

**What was done:** Three engine extensions to the 2D customizer, plus the first product built on them.

- **Rotation views:** `layer_options` gained nullable `back/left/right_image_path` (migration `2026_07_19_000001`). `PreviewCanvas` takes a `view` prop; `ViewSwitcher` (right column card) cycles Front/Back/Left/Right and renders only when every painted layer has the angle — switching to an option without it snaps back to front. Admin: per-style "Rotation views" upload slots (proper `_method=PUT` spoofing).
- **Colour dots:** `layer_options.color_hex` (migration `2026_07_19_000002`). When every option in a category is colour-tagged (and childless), the category renders as `ColorDotPicker` swatches in the right column instead of image thumbnails; the option panel hides when empty. Admin: "Dot colour" picker + remove per style.
- **Selector-only groups:** `layer_categories.is_preview_layer` (migration `2026_07_19_000003`, default true). When false, the category shows as picker cards but paints no canvas layer — needed for photo-swap products where the "style" card would otherwise stack over the colour photo. Single-option categories now display in the panel.
- **Sleeveless Tank** (`SleevelessTankSeeder`, re-runnable): ₾90, category shirt, "Style your own" (selector-only, 1 style) + 9 colour options from `public/assets/garments/shirts/` (public-asset paths supported by the resources); White carries the 4 rotation views. Preview renders images at natural size (`object-scale-down`, `object-[center_25%]`, viewport-capped canvas) because the source photos are ~220×400.

## 2026-07-19 — Landing Polish: Nav Bar Surface, Fonts, Carousel Click Fix, How-It-Works Section

**What was done:** Post-redesign fixes on Mariam's landing.

- **How It Works:** standalone `/how-it-works` page deleted (route + page + page-only locale keys); new `HowItWorksSection` on the landing (4 steps, `howItWorks.s1–s4` keys, her design language) with `id="how-it-works"`; navbar/burger/footer links scroll to it like FAQ.
- **Hero carousel:** `HeroSection` now pulls real marketplace products (`/api/products`, ≥4 with images required) into the rotating gallery as clickable product links; her poster images remain the fallback.
- **Navbar:** burger button hidden ≥lg (drawer breakpoint aligned from md to lg — it never opened on tablets); "Start Designing" link removed; language toggle vertically centred; header is now a frosted ivory surface (`rgba(251,248,240,.9)` + blur + hairline border) with always-dark text — replaces the transparent bar + scroll tone-flipping.
- **Fonts:** per-script stacks — `Newsreader, Noto Serif Georgian` / `Instrument Sans, Noto Sans Georgian` in the theme and all landing CSS; Latin gets the editorial faces, Georgian keeps Noto. Poppins dropped (footer logo now `font-serif`); Google Fonts moved from CSS `@import` to the blade `<link>`.
- **Marketplace carousel:** cards were unclickable — `setPointerCapture` on pointerdown retargeted every click to the strip. Drag mode (and capture) now starts only after 6px of movement; clean clicks navigate to `/product/{id}`.

## 2026-07-13 — Upload-Design Measurements + Open Order Pool with Tailor Offers

**What was done:** The upload-your-design step now collects measurements and an explicit customization request; custom orders without a hand-picked tailor go to an open pool where every approved tailor is notified, can send an offer, and the customer picks the winner from her dashboard.

**Upload step (`DesignerApp.tsx` UploadPanel):** Four optional cm measurement inputs (chest, waist, hips, length — validated to ≤999 with one decimal, matching backend `measurements.*` rules), a "I want to customize this design" checkbox that reveals a 1000-char request textarea, and the additional-information box shrunk to 2 rows. All persisted via `useCustomOrderDraft` (`measurements`, `customization_request`) and submitted inside `custom_design_data`.

**Order creation (`OrderController::storeCustomOrder`):** Manual tailor selection still assigns directly. Any other path (formerly "Let Kere Choose" auto-match — `matchTailorForGarment()` removed) now sets `status = pending_assignment` with `tailor_id = null` and creates an `open_order` KereNotification for every approved, non-suspended tailor. `custom_design_data.customization_request` accepted (max 1000).

**Offer flow:**
- `GET /api/tailor/open-orders` — pool of unassigned custom orders with design data, `requests_count`, and the caller's `my_request_status`.
- `POST /api/tailor/orders/{id}/request` — creates a `TailorRequest` (optional 500-char message; unique per order+tailor, 409 on duplicate or closed order). Customer gets an in-app `tailor_request` notification plus a `TailorRequestReceived` email (SMS fallback when no email).
- `GET /api/customer/orders/{orderId}/requests` — offers with tailor profile + weighted product-review rating.
- `POST /api/customer/orders/{orderId}/choose-tailor` — transactionally assigns the tailor, sets order `pending`, marks the offer `accepted` and the rest `declined`; chosen tailor gets `request_accepted` notification + `NewOrderAlert` email (SMS fallback), declined tailors get `request_declined`.

**Dashboards:** `TailorDashboard` renders a new `AvailableDesigns` card (design preview, measurements, customization request, offer form with message). `CustomerDashboard` shows an "Awaiting Offers" status badge and offers-count chip on `pending_assignment` orders; the order modal lists offers (`TailorOffers`) with a Choose button and now also renders the upload-shape design data (`garment_type`, image, measurements, customization request, notes) — as does the tailor's `OrdersList` modal.

**Migration:** `2026_07_12_120000_create_tailor_requests_table.php` (`order_id`, `tailor_id`, `message`, `status`, unique `[order_id, tailor_id]`).

**Where the logic is:**
- `app/Http/Controllers/Api/OrderController.php` — pool creation + broadcast, `openOrders()`, `requestOrder()`
- `app/Http/Controllers/Api/CustomerOrderController.php` — `requests()`, `chooseTailor()`, `tailor_requests_count` in `index()`
- `app/Models/TailorRequest.php`, `Order::tailorRequests()`
- `app/Mail/TailorRequestReceived.php` + `resources/views/emails/tailor-request-received.blade.php`
- `resources/js/components/tailor/AvailableDesigns.tsx` — pool UI
- `resources/js/pages/CustomerDashboard.tsx` — `TailorOffers`, status badge, chip
- `resources/js/pages/DesignerApp.tsx`, `OrderReview.tsx`, `hooks/useCustomOrderDraft.ts` — new draft fields
- i18n: new keys in `design`, `orderReview`, `customerDashboard`, `tailorComponents`; `tailorSelect.letKereChoose*` copy now describes the offers flow

## 2026-07-12 — Phone-Only Tailor Registration & Phone Login

Many prospective tailors don't have email addresses. Tailors can now register with just a phone number; email is optional. All users can log in with email **or** phone.

**Database** (`2026_07_12_000001_...`): `users.email` nullable, `users.phone` unique (existing duplicates cleared, keeping the oldest account), `verifications.email` nullable, `verifications.phone_attempts` added.

**Backend:**
- `SmsService` (`app/Services/SmsService.php`) — generic SMS sender extracted from `OtpService`'s Twilio logic; logs the message when Twilio is unconfigured (dev). Single swap point if we move to a local Georgian gateway (smsoffice.ge etc.) later.
- `POST /api/register/initiate` — email now `required_if:role,customer`; phone must be unique and `+<digits>` format. Without email, the OTP is sent by SMS and the response carries `channel: "phone"` with a masked number.
- `POST /api/register/verify-phone` — no longer requires prior email verification for email-less registrations; now enforces the same 5-attempt limit as the email step (previously unlimited — closed brute-force gap).
- `POST /api/login` — `login` field accepts email or phone (tolerant of spacing and missing +995 prefix); legacy `email` field still accepted. Generic 401 message.
- Legacy unverified `POST /api/register` removed — tailors previously registered with **no verification at all**; they now verify via OTP like customers.
- SMS fallback (Georgian) when a tailor has no email: approval, rejection (with reason), and new-order alerts.

**Frontend:**
- `OtpStep` extracted from RegisterCustomer into `components/OtpStep.tsx` (shared).
- RegisterTailor: email marked optional, initiate flow, then SMS-OTP (or email-OTP if email given) step, then the pending-approval screen.
- Login: single "Email or phone number" field; localized invalid-credentials message on 401.
- Admin dashboard + EmailSupportModal fall back to phone where email is null; `AuthUser.email/phone` typed nullable.

**Verified** (headless Chrome + API): phone-only tailor registration end-to-end with OTP read from the SMS log; login by phone in local 9-digit format; customer email-OTP flow; login by email; duplicate phone rejected; wrong password 401; Georgian approval SMS logged for an email-less tailor.

**Before production:** set `TWILIO_ACCOUNT_SID` / `TWILIO_AUTH_TOKEN` / `TWILIO_FROM` on Railway (the SDK is already in composer.json) — until then SMS goes to the log only, so phone-only registration cannot complete in prod.

## 2026-07-12 — Auth Form Error Messages Now Red

Error messages on login and registration rendered in grey (`text-slate-600` / `border-slate-400` / slate banners) and were barely distinguishable from helper text. All auth-flow error states now use the theme's `--color-destructive` red token (first consumer of it): `text-destructive` for messages, `border-destructive` for invalid inputs, `bg-destructive/10 border-destructive/30` for general-error banners.

- `Login.tsx` — general banner + email/password field errors and borders.
- `RegisterCustomer.tsx` — general banner (form + OTP verify step), all field errors, OTP digit boxes' error state.
- `RegisterTailor.tsx` — general banner + all field errors and borders.
- `AdminLogin.tsx` — error banner (red on dark background).
- `PhoneInput.tsx` — error border on both the country selector and the number input.

Verified in the browser (headless Chrome): empty-submit field errors and wrong-credential banners render `rgb(239, 68, 68)` on both login and register pages; Georgian i18n strings intact.

**Follow-up (same day): full-app sweep.** Every remaining grey error message was converted to the same destructive treatment:

- `ErrorFallback.tsx` — shared fetch-error component (used by Marketplace and others).
- `DesignerApp.tsx` — upload-error banner + products fetch error.
- `CustomizePage.tsx` — load-error / product-not-found message.
- `TailorSelectStep.tsx`, `MyDesignsPage.tsx`, `OrderReview.tsx`, `ProductCustomization.tsx` — fetch/submit/order errors.
- Modals: `AddProductModal`, `EmailSupportModal`, `ReviewModal`, `SaveDesignModal`, FAQ newsletter error.
- `TailorProfileEditor.tsx` (upload + save errors), `StatsCards.tsx` (stats fetch), `OrderChat.tsx` (load error, icon at `text-destructive/40`).

Deliberately left grey: the measurement out-of-range *warnings* in `DesignCanvas.tsx` / `ProductCustomization.tsx` — they are non-blocking hints, not errors. Verified in browser: `/customize/<bogus-slug>` not-found and Marketplace fetch-failure (API route aborted) both render red.

## 2026-06-27 — Tailor Approval Flow

**What was done:** New tailors cannot access the platform until manually approved by an admin.

**Registration:** `AuthController::register()` sets `approval_status = 'pending'` for all tailor registrations. After successful registration, `RegisterTailor.tsx` shows an in-page "Application Submitted" screen (no navigation to dashboard). `useAuth.ts` `AuthUser` interface includes `approval_status`.

**Dashboard gate:** `TailorDashboard.tsx` checks `user.approval_status` before rendering. `pending` → shows a "Under Review" screen. `rejected` → shows a "Not Approved" screen. `approved` (or `null` for legacy accounts) → normal dashboard.

**Admin UI:** `AdminDashboard.tsx` has a new "pending tailors" tab with a brand-colored count badge. Each pending tailor row has Approve and Reject buttons. Reject opens an optional reason textarea — the reason is included in the rejection email.

**Backend guards:** `TailorController::updateProfile()`, `OrderController::tailorOrders()`, and `OrderController::updateStatus()` all return `403 {code: 'pending_approval'}` if the tailor is not approved.

**Emails:** `TailorApproved` and `TailorRejected` mailables with blade views. Sent synchronously via `Mail::send()`. On approval, an in-app `KereNotification` is also created (`type: 'account_approved'`).

**Migration:** `database/migrations/2026_06_27_000001_add_approval_status_to_users_table.php`

**Where the logic is:**
- `app/Http/Controllers/Api/AdminController.php` — `pendingTailors()`, `approveTailor()`, `rejectTailor()`
- `app/Http/Controllers/Api/AuthController.php` — sets `approval_status` on register
- `app/Http/Controllers/Api/TailorController.php` — approval guard in `updateProfile`
- `app/Http/Controllers/Api/OrderController.php` — approval guard in `tailorOrders`, `updateStatus`
- `app/Mail/TailorApproved.php`, `app/Mail/TailorRejected.php`
- `resources/views/emails/tailor-approved.blade.php`, `tailor-rejected.blade.php`
- `resources/js/pages/RegisterTailor.tsx` — pending screen after registration
- `resources/js/pages/TailorDashboard.tsx` — approval gate
- `resources/js/pages/AdminDashboard.tsx` — pending tailors tab

## 2026-06-27 — Brand Design System Overhaul

**What was done:** Replaced the all-slate visual identity with a wine/oxblood brand accent and Newsreader editorial serif typeface across the entire platform.

**Brand color:** `--color-brand: oklch(0.42 0.13 25)` (wine/oxblood), `--color-brand-dark: oklch(0.36 0.11 25)` (hover). Both defined in `resources/css/app.css` `@theme` block. `--primary` aliased to `--color-brand` so `<Button variant="default">` auto-applies the brand color.

**Typography:** Newsreader serif loaded via Google Fonts in `app.blade.php`. `--font-serif: 'Newsreader', Georgia, serif` in `@theme`. All landing `h2` headings use `font-serif font-semibold tracking-tight`. Hero `h1` uses a scale-in animation (`initial={{ opacity: 0, scale: 0.95 }}`) distinct from all other sections.

**Buttons:** Corner radius changed from `rounded-full` to `rounded-lg` sitewide.

**Notification bell:** Replaced dot with a count badge (`bg-brand`). Unread items get a 3px left border stripe (`bg-brand`). Fully i18n'd `formatTime`.

**Components updated:** Navigation.tsx, HeroSection.tsx, FeaturesSection.tsx, ProcessSection.tsx, CTASection.tsx, SizeFitSection.tsx, LocalTailorsSection.tsx, GuaranteeSection.tsx, FAQSection.tsx, NotificationBell.tsx, OrdersList.tsx (modal tab indicator), SetupChecklist.tsx (progress bar, icons, links).

## 2026-06-27 — Live Chat Between Customers and Tailors

**What was done:** Order-scoped real-time-style messaging between customer and tailor, accessible from within the order detail modal on both dashboards.

**How it works:** Each order has a message thread. Either party (customer or tailor on that order) can send messages. Sending a message creates a `KereNotification` for the other party (`type: 'new_message'`). `GET /api/messages/counts` returns per-order message counts from the other party, used to render unread badges on order rows.

**Where the logic is:**
- `app/Http/Controllers/Api/MessageController.php` — `index`, `store`, `counts`
- `app/Models/Message.php`
- Routes: `GET/POST /api/orders/{orderId}/messages`, `GET /api/messages/counts` (all in `auth.bearer` middleware group)
- Frontend: chat UI wired into the order detail modal in `OrdersList.tsx` (tailor) and `CustomerDashboard.tsx` (customer)

## 2026-06-27 — Layer-Based Customizer — Mobile Layout + i18n

**What was done:** Fixed `Customizer.tsx` for mobile viewports. Added full i18n to all customizer strings.

**Mobile sticky bar:** On `< lg` viewports a fixed bottom bar shows the running total, a Reset button, a Save Design button, and an Order button. Desktop CTAs remain in the sidebar. `pb-24 lg:pb-0` prevents content from hiding behind the bar.

**i18n:** `useTranslation` added to `Customizer.tsx`. All hardcoded strings (Total, Reset, Save Design, Order — ₾X, aria-labels) moved to `customizer.*` keys in `en.json` / `ka.json`. Desktop CTAs also converted for consistency.

**DesignerApp back-button fix:** When entering `/design?upload=1`, the back button on `UploadTypeStep` now calls `navigate(-1)` instead of going to `CategoryStep` (which the user never visited).

## 2026-06-27 — i18n — Legal Pages (Privacy, Terms, Refund Policy)

**What was done:** Replaced placeholder text in `privacy`, `terms`, and `refund` sections of `en.json` and `ka.json` with proper Georgian-market legal content. `lastUpdated` set to June 2026.

## 2026-06-07 — Production Email + Custom Domain Setup

**What was done:** Fixed email OTP delivery on Railway deployment. Purchased and connected `kereforyou.com` domain.

**Problem:** Railway blocks all outbound SMTP ports (465 and 587). Gmail and Resend SMTP both timed out. Silent catch block in `AuthController::registerInitiate()` was swallowing the exception and returning "code sent" even when email failed.

**Fix:** Installed `resend/resend-laravel` package which uses Resend's HTTP API (port 443, never blocked). Set `MAIL_MAILER=resend` and `RESEND_KEY` in Railway env vars.

**Domain:** `kereforyou.com` registered on Cloudflare Registrar. Connected to Railway via one-click Cloudflare DNS integration. Domain verified on Resend — `MAIL_FROM_ADDRESS=noreply@kereforyou.com`.

**Where the logic is:**
- `composer.json` / `composer.lock` — `resend/resend-laravel` package
- `config/mail.php` — `resend` mailer already defined (Laravel built-in)
- Railway env vars: `MAIL_MAILER=resend`, `RESEND_KEY`, `MAIL_FROM_ADDRESS=noreply@kereforyou.com`
- Cloudflare: DNS for `kereforyou.com` (CNAME → Railway, plus Resend DKIM/SPF/DMARC records)

**The Hook:** Resend free tier (3,000 emails/month) is sufficient for MVP. If volume grows, upgrade Resend plan. Do NOT switch back to SMTP — Railway permanently blocks those ports.

## 2026-06-03 — Custom Order Flow — End-to-End

**What was done:** Implemented the full custom order flow from three entry points (Landing, Marketplace, /design) through tailor selection and order review to submission.

**New routes:** `/design/tailor-select` (TailorSelectStep.tsx), `/design/review` (OrderReview.tsx).

**Draft persistence:** `useCustomOrderDraft.ts` — sessionStorage-backed draft object survives page refresh and the auth gate redirect. Shape: `{ garment_type, customization, design_file_url, tailor_notes, tailor_id, assignment_mode, estimated_price }`.

**Upload path:** DesignerApp.tsx now has a two-tab toggle — "Use the designer" (existing product grid) and "Upload my own design" (file input, preview, notes). File upload hits `POST /api/uploads` (UploadController::design), returns `file_url`.

**Designer path:** CustomizePage.tsx `handleOrder` now saves the customization config to the draft and navigates to `/design/tailor-select` instead of the broken `/checkout/customizer` route.

**Tailor selection:** "Let Kere Choose" card + tailor grid. Grid dims when auto-match is selected. Unavailable tailors shown at reduced opacity with "Currently Busy" badge, not selectable. If no available tailors for the garment type, only "Let Kere Choose" is shown with an explanation.

**Random assignment (server-side):** `OrderController::matchTailorForGarment()` finds the least-busy available tailor whose specialty matches the garment type (LIKE match + fallback to specialty-null tailors). If none found, order is created with `status = pending_assignment`, `tailor_id = null`. Admin receives a KereNotification.

**Tailor availability check at submit:** If a manually chosen tailor's `is_available` flipped to false between selection and submit, the endpoint returns 409 and the frontend sends the user back to `/design/tailor-select` with an error message.

**Admin unassigned queue:** AdminDashboard has a new "Unassigned" tab showing `status = pending_assignment` orders. Assigning a tailor from the dropdown sets `status → pending` and notifies the customer. Tab shows a count badge when orders are waiting.

**DB migrations:**
- `2026_06_03_000001_extend_orders_custom_flow.php` — adds `tailor_assignment_mode` to orders, adds `pending_assignment` to status enum.
- `2026_06_03_000002_add_tailor_availability_fields.php` — adds `is_available` (bool, default true) and `turnaround_days` (varchar, nullable) to users.

**API changes:**
- `POST /api/uploads` — any authenticated user, accepts jpg/png/pdf/svg ≤10MB, returns `{ file_url }`.
- `GET /api/tailors` — now also accepts `?garment_type=` param (alias for `?category=`). Returns `is_available`, `turnaround_days`, `starting_price` in every tailor object.
- `POST /api/orders` — extended to accept `tailor_assignment_mode: 'manual'|'random'` and the new `custom_design_data` fields (`garment_type`, `design_file_url`, `tailor_notes`, `customization`). Old `clothingType` field still supported for backward compatibility.

**Entry points:**
- Landing HeroSection: "Design Your Own" renamed to "Start Your Design".
- Marketplace: dark banner above the product grid linking to `/design`.
- /design: already the flow entry point.

## 2026-05-02 — Layer-Based 2D Clothing Customizer Engine

**What was done:** Built a full layer-based 2D clothing configurator — the "Sumissura-style" engine where transparent PNG/SVG images are stacked on top of each other via CSS `position: absolute`, and user selections swap individual layers in real time (no canvas, no 3D, no AI).

**How the engine works (read this before touching it):**

Each `customizer_product` has a set of `layer_categories` (e.g. Body, Fabric, Sleeves, Collar, Buttons). Each category has a `z_index` that controls stack order — lower = rendered behind. Within each category are `layer_options`, each pointing to a transparent PNG or SVG file. Selecting an option swaps only that layer; all other layers are unaffected. The `PreviewCanvas.tsx` component renders `<img>` tags absolutely positioned inside a fixed `aspect-[3/4]` container, sorted by `z_index`.

**Fabric tinting:** The Fabric layer category is marked `is_colorable: true`. The selected fabric's `color_hex` is injected as the CSS `color` property on that layer's `<img>`. SVG files in this layer use `fill="currentColor"` so the hex is picked up directly. This avoids canvas drawing or CSS filters.

**Stacking order for Classic Shirt:**

| z_index | Category | Role |
|---------|----------|------|
| 1 | Body | Base silhouette outline |
| 2 | Fabric | Color fill overlay (`is_colorable: true`) |
| 3 | Sleeves | Sleeve shape (long / short / rolled) |
| 4 | Collar | Collar style (spread / button-down / mandarin) |
| 5 | Buttons | Button placket |

**How to add a new product:**
1. `POST /api/admin/customizer/products` with `{ name, slug, base_price }`
2. `POST /api/admin/customizer/categories` for each layer, specifying `z_index` and `is_colorable`
3. Upload SVG/PNG options via `POST /api/admin/customizer/options` (multipart with `image` field)
4. Navigate to `/customize/{slug}`

**How to add a new layer category:**
1. Decide its `z_index` position in the stack (must not conflict with existing layers)
2. `POST /api/admin/customizer/categories` with `{ customizer_product_id, name, slug, z_index, is_required, is_colorable }`
3. Upload at least one option (mark it `is_default: true`)
4. `useCustomizer` hook auto-initializes the new category to its default

**How z_index stacking works:**
- Layer categories are sorted by `z_index` ascending before rendering
- Each `<img>` receives `style={{ zIndex: category.z_index }}`
- All layers are `position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain`
- Transparent PNG/SVG only paints where the artwork exists — everything else is see-through, revealing layers below
- The container background is a CSS checkered pattern so transparency is visible

**How fabric tinting works:**
- Categories with `is_colorable: true` receive the selected `Fabric.color_hex` as their CSS `color` property
- SVG layers in this category must use `fill="currentColor"` — the SVG fill then equals the hex
- A `Fabric` record stores `color_hex` (always) and optionally `texture_image_path` (tileable PNG)
- Global fabrics (`customizer_product_id = null`) are merged with product-specific fabrics in the API response

**Where the logic is:**

Backend:
- Migrations: `database/migrations/2026_05_02_000001–000005_*.php`
- Models: `CustomizerProduct`, `LayerCategory`, `LayerOption`, `Fabric`, `SavedDesign`
- Resources: `app/Http/Resources/Customizer*.php`, `LayerCategory*.php`, `LayerOption*.php`, `Fabric*.php`, `SavedDesign*.php`
- Form Requests: `PreviewDesignRequest`, `StoreDesignRequest`, `StoreLayerOptionRequest`
- Controllers:
  - `CustomizerProductController` — public product listing + single product + preview pricing
  - `SavedDesignController` — auth-protected design CRUD
  - `CustomizerAdminController` — admin CRUD for products / categories / options (with image upload) / fabrics
- Routes: `routes/api.php` under `/api/customizer/*` (public + auth) and `/api/admin/customizer/*` (admin)
- Seeder: `database/seeders/CustomizerSeeder.php` — "Classic Shirt" with 5 categories, 12 options, 6 fabrics; SVGs generated via PHP string templates and saved to `storage/app/public/layers/`

Frontend:
- Types: `resources/js/types/customizer.ts`
- Hooks: `useProductData.ts` (fetch + shape), `useCustomizer.ts` (state: selections, fabric, price)
- Components: `resources/js/components/customizer/`
  - `PreviewCanvas.tsx` — stacked `<img>` layer renderer with `AnimatePresence` fade transitions
  - `CategoryTabs.tsx` — accessible `role="tab"` navigation with Motion `layoutId` indicator
  - `OptionSwatch.tsx` — thumbnail button with checkered background + selected check badge
  - `FabricPicker.tsx` — color circle swatches (same pattern as existing ProductCustomization)
  - `OptionPanel.tsx` — tabs + option grid + fabric picker wrapper
  - `PriceSummary.tsx` — reactive price breakdown (base + per-option modifiers + fabric modifier)
  - `SaveDesignModal.tsx` — name-and-save modal, calls `POST /api/customizer/designs`
  - `Customizer.tsx` — top-level wrapper: preview left, options right; Reset/Save/Order CTAs
- Pages:
  - `CustomizePage.tsx` at `/customize/:slug`
  - `MyDesignsPage.tsx` at `/my-designs`
  - `CustomizerAdminPage.tsx` at `/admin/customizer` (admin-only)

**The Hook:** `useCustomizer` initializes selections from each category's `is_default` option. `totalPrice` is a `useMemo` that recomputes instantly on every selection change — no API call needed for pricing. The `preview` endpoint (`POST /api/customizer/preview`) exists for server-side price validation before order submission, but the UI uses client-side computation for latency-free feedback.

**To run fresh:**
```bash
php artisan migrate:fresh --seed   # creates all tables + Classic Shirt data
php artisan storage:link           # serves SVG assets from /storage/layers/
```

## 2026-04-11 — Infrastructure & Feature Sprint

**1. PostgreSQL Migration (Railway)**
- `config/database.php`: default driver changed to `pgsql`; `pgsql` block now reads `DATABASE_URL` via Laravel's `url` key.
- `nixpacks.toml`: swapped `pdo_sqlite` + `pdo_mysql` for `pdo_pgsql`.
- `start.sh`: parses `DATABASE_URL` into individual `DB_*` env vars; removed SQLite file creation.
- No migration file changes needed — no SQLite-specific syntax was found.

**2. Transactional Email Notifications**
- Mailables: `OrderConfirmation`, `OrderStatusUpdated`, `NewOrderAlert` in `app/Mail/`.
- Blade templates in `resources/views/emails/` — dark header + slate palette, minimal design.
- `OrderController`: dispatches emails inline with `try/catch` (email failure never breaks the API). Confirmation + tailor alert on new order; status email on meaningful status changes.

**3. SEO, Open Graph & Sitemap**
- `GET /sitemap.xml` — static pages + all products with `<lastmod>`.
- `GET /robots.txt` — disallows dashboards + api, points to sitemap.
- `GET /api/products/{id}/meta` — returns `{title, description, image}` for product pages.
- `app.blade.php`: full OG + Twitter Card meta tags.
- `react-helmet-async` installed; `App.tsx` wrapped in `<HelmetProvider>`.
- `<Helmet>` added to Landing (with JSON-LD LocalBusiness), Marketplace, DesignerApp, CustomerDashboard (noindex), ProductCustomization (with JSON-LD Product schema).

**4. Footer Pages**
- All existing footer links point to real pages (`/how-it-works`, `/about`, `/our-tailors`, `/help`, `/privacy`, `/terms`, `/refund-policy`).
- New: `/contact` page with info cards + contact form (shows "Message Sent!" toast, no backend needed).
- "Contact Us" + "Email Support" links added to footer Support column.

**5. Email Support Contact Modal**
- `EmailSupportModal.tsx`: shows "Please sign in" prompt if unauthenticated; pre-fills user email (read-only); POST `/api/support-email`; success state.
- `SupportRequest.php` Mailable with `resources/views/emails/support-request.blade.php`.
- `SupportEmailController` updated to use the Mailable (was `Mail::raw`).
- Wired to footer "Email Support" link and Contact page "Open Email Support" button.

**6. Real Review Data on Marketplace Cards**
- `ApiProduct` interface extended with `reviews_count` + `average_rating`.
- Marketplace cards now show filled/empty stars (rounded to nearest integer) + count, or "No reviews yet".
- Backend already returned these fields via `withCount/withAvg` — no backend change needed.

**7. Tailor Public Profiles**
- Migration `2026_04_11_000010_add_profile_fields_to_users_table.php`: adds `bio`, `specialty`, `years_experience`, `profile_image` to `users`.
- `TailorController`: `GET /api/tailors`, `GET /api/tailors/{id}`, `PATCH /api/tailor/profile`.
- `TailorProfile.tsx` page at `/tailor/:id` — avatar, stats, bio, product grid with stars.
- Marketplace product cards: tailor name is now a link to `/tailor/{id}`.
- `TailorProfileEditor` accordion component in TailorDashboard for editing bio/specialty/experience/photo.

**8. Mobile Responsiveness Audit**
- `HeroSection`: headline `text-5xl` → `text-3xl sm:text-5xl`.
- `Marketplace`: filter dropdown fixed `w-64` → `w-full sm:w-64 max-w-[90vw]`.
- `ProductCustomization`: measurement grid `grid-cols-2` → `grid-cols-1 sm:grid-cols-2`.
- `CustomerDashboard`: quick actions `grid sm:grid-cols-2` → `grid grid-cols-1 sm:grid-cols-2`.
- `StatsCards`: `grid-cols-2 lg:grid-cols-4` → `grid-cols-2 sm:grid-cols-4`.
- `OrdersList`: 7-column table — hidden columns on mobile (`hidden sm:table-cell`, `hidden md:table-cell`, `hidden lg:table-cell`).
- `Footer`: grid `md:grid-cols-5` → `sm:grid-cols-2 md:grid-cols-5`; newsletter form stacks on mobile.
- `FAQSection` CTA buttons: `flex-row` → `flex-col sm:flex-row`.
- `CategoriesSection`: `aspect-square` → `aspect-video sm:aspect-square`.

**9. Loading Skeletons & Error Boundaries**
- Skeletons in `resources/js/components/skeletons/`: `ProductCardSkeleton`, `OrderCardSkeleton`, `DashboardSkeleton`.
- `ErrorBoundary` (class component) + `ErrorFallback` (functional) in `resources/js/components/`.
- All routes in `routes.tsx` wrapped in `<ErrorBoundary>`.
- `Marketplace`: spinner replaced with 8-card `ProductCardSkeleton` grid; fetch errors show `ErrorFallback` with retry.
- `CustomerDashboard`: spinner replaced with 3 × `OrderCardSkeleton`.
- `TailorDashboard`: loading state replaced with `DashboardSkeleton`.

**10. Landing Page — Clarity & CTAs (2026-04-11)**
- `HeroSection`: pill badge, clearer headline, two CTAs (Browse Marketplace + Design Your Own), social proof stats.
- `CTASection`: two CTAs matching hero; removed generic copy; updated to rounded-full pill buttons.
- `LocalTailorsSection`: stat cards updated with real numbers (50+ tailors, 500+ orders, 4.9★, 7–14d turnaround); bullets made Kere-specific.
- `GuaranteeSection`: static testimonials updated — removed references to non-existent AI features; subtitle updated.

**11. Marketplace UX — Sorting & Filter Polish (2026-04-11)**
- Added Sort dropdown (Most recent, Most popular, Price low→high, Price high→low, Highest rated).
- Backend `ProductController`: added `popular` and `rating` sort options.
- Active filter chips shown below search bar with individual dismiss buttons.
- Sort and filter dropdowns share a single click-away overlay.

**12. Designer Tool — Step Indicator & Price Estimation (2026-04-11)**
- `DesignerApp`: dots replaced with numbered circles (✓ for completed steps) + label text (hidden on mobile).
- Live price estimate (₾) shown in header once clothing type is selected; animates on change.
- `FinalPreview`: price breakdown card added (base + fabric premium + design elements).
- Price logic: `estimatePrice()` / `getPriceBreakdown()` functions shared between header and final review.

**13. Checkout & Order Flow Polish (2026-04-11)**
- Post-order redirect changed from `/` to `/customer-dashboard` in both `ProductCustomization` and `FinalPreview`.
- Success message updated to "Taking you to your orders…".

**14. Dashboard Polish — Empty States & Status Visuals (2026-04-11)**
- `StatsCards`: removed hardcoded "+12% this month" and "3 due this week" placeholders; all stat subtitles now data-driven.

**15. Trust & Realism — Verified Badges & Guarantees (2026-04-11)**
- `TailorProfile`: "Verified Tailor" badge shown when tailor has reviews or ≥2 years experience.
- `TailorProfile`: Fit Guarantee / Kere-vetted / Tbilisi-based trust chips added below bio.
- `Marketplace`: `BadgeCheck` icon appears next to tailor name on product cards with reviews.

## 2026-04-11 — High-Fidelity Ghost-Mannequin Design Preview Engine

**What was done:** The DesignerApp (Steps 2–5) now uses a real ghost-mannequin photo as the base layer for the dress preview instead of SVG schematics or Unsplash placeholders. The color engine uses `mix-blend-mode: multiply` strictly on the white garment photo, preserving every fabric-fold shadow. A `contrast(1.15) brightness(1.02)` CSS filter on the base layer makes texture pop through the tint. An accent-color gradient overlays the collar/trim area as a second multiply pass. Missing style-detail overlays (e.g. Long Sleeves PNG not yet produced) show a "Preview coming soon" chip rather than crashing or reverting to schematic.

**Why it was done:** White-on-white ghost-mannequin assets are the industry standard for garment visualization — they are purpose-built for color-tinting via multiply blend because white areas become pure color and dark shadow pixels stay dark, preserving realistic drape and fold detail.

**Where the logic is:**
- Asset (canonical path): `public/assets/garments/maxi-base.png` — white ghost-mannequin dress PNG
- Also kept at: `public/images/garments/dress-maxi.png` for backward compatibility
- Component: `resources/js/components/GarmentPreview.tsx`
  - `BASE_LAYERS` map: `clothingType → subcategory → local PNG path`. All dress subcategories currently resolve to `maxi-base.png`. Add new paths here as assets are produced.
  - `OVERLAY_LAYERS` map: `type/detailKey/detailValue → PNG path | null`. `null` = asset not yet produced. When a slot is `null` and the user has selected that detail, `<ComingSoonChip>` renders over the preview instead of crashing.
  - Layer stack (z-order): `[0] base photo → [1] baseColor multiply div → [2] accentColor multiply gradient → [3] overlay PNG (when available)`
  - SVG silhouettes remain as fallback for shirt, pants, jacket, hat, scarf until photo assets are added.
- Steps wired: Step 3 (CustomizationPanel sticky preview), Step 4 (DesignCanvas live preview), Step 5 (FinalPreview hero card) — all use the same `<GarmentPreview>` component.

**The Hook:** `mix-blend-mode: multiply` only preserves shadows if the base image is genuinely white-on-white — any grey background would tint. The `contrast(1.15)` filter is applied to the `<img>` itself (Layer 0), before the multiply layer sits on top, so it sharpens the fold detail in the source before the color is applied rather than sharpening the composite (which would harden color edges). Adding new assets requires only one line in `BASE_LAYERS` or `OVERLAY_LAYERS` — no component logic changes needed.

## 2026-04-10 — Verified Review & Rating System

**What was done:** Implemented a full review system. Customers can leave one review per finished order from their dashboard. Reviews are linked to the order and optionally to a product. The product page shows reviews with an average star rating. The landing page carousel fetches real 5-star reviews and falls back to static testimonials when the database is empty.

**Verified Purchase logic:** A review can only be submitted when `order.status === 'finished'`. The `reviews` table enforces a unique constraint on `order_id` (one review per order). The `has_review` field is returned with every customer order to drive UI state without a separate request.

**Average rating calculation:** Computed server-side as `AVG(rating)` over all reviews for a given `product_id`, rounded to 1 decimal place. Returned alongside the review list from `GET /api/products/{id}/reviews`.

**Where the logic is:**
- Migration: `database/migrations/2026_04_10_000005_create_reviews_table.php`
- Model: `app/Models/Review.php`
- Controller: `app/Http/Controllers/Api/ReviewController.php`
  - `POST /api/reviews` — submit review (auth + finished order + not already reviewed)
  - `GET /api/products/{id}/reviews` — public product reviews + average rating
  - `GET /api/reviews/landing` — latest 5-star reviews for carousel
- Frontend modal: `resources/js/components/ReviewModal.tsx`
- Dashboard: `resources/js/pages/CustomerDashboard.tsx` — "★ Review" button on finished orders
- Product page: `resources/js/pages/ProductCustomization.tsx` — reviews section below product
- Landing carousel: `resources/js/components/landing/GuaranteeSection.tsx` — live data with static fallback

## 2026-04-10 — Interactive Measurement Guide

**What was done:** Implemented a full interactive measurement guide system. "View Measurement Guide" button on the landing page now opens a step-by-step modal. Measurement input fields in DesignerApp and ProductCustomization have a `?` help icon that opens the modal at the relevant step. All inputs validate against sanity-check ranges and show a gentle amber warning for physically impossible values.

**Measurement standard:** All values are **centimetres (cm)**. Standard size chart (XS–XL) included in the modal's "Size Chart" tab.

**Sanity check ranges (cm):**
| Field  | Min | Max |
|--------|-----|-----|
| Chest  | 55  | 175 |
| Waist  | 45  | 165 |
| Hips   | 55  | 175 |
| Length | 25  | 155 |
| Inseam | 25  | 110 |

**Where the logic is:**
- Modal: `resources/js/components/MeasurementGuideModal.tsx` — accepts `initialStep` prop (`chest | waist | hips | length | chart`) to deep-link to a specific measurement
- Sanity check: `resources/js/utils/measurementSanity.ts` — `measurementWarning(key, value)` returns a warning string or `''`
- Wired in: `SizeFitSection.tsx` (landing), `CustomizationPanel.tsx` (designer), `ProductCustomization.tsx` (marketplace product)

## 2026-04-10 — Navigation Refactor — Profile Name as Dashboard Link

**What was done:** Removed "My Orders" and "Sign Out" from the main navbar. The user's display name is now a clickable link navigating to `/customer-dashboard` (or `/tailor-dashboard` for tailors). Sign Out lives exclusively inside the Customer Dashboard navbar.

**Why it was done:** Cleaner top nav — fewer actions exposed at the top level. Customer Dashboard is now the central hub for profile management and order tracking.

**Where the logic is:**
- Nav: `resources/js/components/landing/Navigation.tsx` — user name wrapped in `<Link>` to dashboard route
- Sign Out: `resources/js/pages/CustomerDashboard.tsx` — top nav of the dashboard page

## 2026-04-10 — Dynamic Category Sampling & Cross-Page Filter via URL Params

**What was done:** The "Clothing Categories" section on the Landing page now fetches live data from the API. Each category card shows a real product image from the database (falling back to a static Unsplash image if the category is empty). Categories with zero products display a "Coming Soon" badge and a disabled "Notify Me" button instead of "Design Yours". Clicking "Design Yours" navigates to `/marketplace?category=<slug>`. The Marketplace page reads this URL param on mount and pre-activates the matching category filter. The URL stays in sync as the user changes filters, making every filtered view a shareable and bookmarkable link.

**Why it was done:** Cross-page state via URL parameters is the correct pattern for filter navigation — it supports SEO, shareable links, and browser back/forward navigation. Passing state through React component props or context would break on a hard refresh; the URL never does.

**Where the logic is:**
- Backend: `app/Http/Controllers/CategoryController.php` — `index()` now includes `sample_image` (random product image) and `products_count` per category. Fires one extra `inRandomOrder()` query per category (6 total, acceptable for MVP).
- Frontend (Landing): `resources/js/components/landing/CategoriesSection.tsx` — fetches `/api/categories` on mount, merges API data (`sample_image`, `products_count`) with the static `CATEGORIES` array. Falls back to Unsplash if `sample_image` is null. Shows "Coming Soon" badge + disabled "Notify Me" button if `products_count === 0`.
- Frontend (Marketplace): `resources/js/pages/Marketplace.tsx` — uses `useSearchParams` from `react-router`. `selectedCategory` state is initialized lazily from `searchParams.get('category')`. `handleCategoryChange(slug)` updates both state and URL (`setSearchParams(..., { replace: true })`). `clearFilters()` also resets URL params.

**The Hook:** The `replace: true` option on `setSearchParams` is critical — without it, every filter click pushes a new history entry and the back button becomes a filter-cycling nightmare instead of taking the user back to the Landing page.

## 2026-04-10 — Manual Status Save, Finished Status & Customer Notification Center

**What was done:** Three connected features — (1) the tailor order modal now requires an explicit "Save Status" click before the API call fires; (2) a new `finished` order status was added; (3) customers have a dedicated Notifications section in their dashboard where they can clear individual or all notifications (deleting records from the DB).

**Why it was done:** Immediate-on-change API calls caused accidental status updates. The manual save pattern gives tailors a confirmation step. The notification center gives customers a persistent, clearable log of status updates rather than just an ephemeral bell dropdown.

**Where the logic is:**
- Backend status: `app/Http/Controllers/Api/OrderController.php` — `updateStatus()` now validates `finished` in addition to existing statuses. `finished` triggers a customer notification ("is finished and ready for you").
- Backend clear: `app/Http/Controllers/Api/NotificationController.php` — `destroy(id)` and `destroyAll()` methods added. Both check `user_id` ownership before deleting.
- Routes: `routes/api.php` — `DELETE /api/notifications/{id}` and `DELETE /api/notifications`
- Tailor modal: `resources/js/components/tailor/OrdersList.tsx`
  - `OrderDetailModal` now holds `localStatus` state. The `select` updates only local state (`setLocalStatus`). The "Save Status" `<Button>` calls `onStatusChange` with `await`, shows a `Loader2` spinner while in-flight, then shows a "Status saved — customer notified" green pill (fade in/out with `AnimatePresence`).
  - "Save Status" button is disabled when `localStatus === order.status` (no change) or while saving.
  - `key={viewing.id}` on the modal ensures `localStatus` resets when a different order is opened.
  - `STATUS_OPTIONS` (dropdown choices) and `STATUS_CONFIG` (display badges) are now separate — `STATUS_OPTIONS` only includes the 5 tailor-settable values: Pending, In Progress, Shipped, Finished, Cancelled.
  - `onStatusChange` prop type changed to `(orderId: number, status: string) => Promise<void>` to allow proper async await in the modal.
- Customer notifications: `resources/js/components/CustomerNotifications.tsx` — fetches `/api/notifications`, renders list with per-item `X` clear button and "Clear All" `<Button>`. Notifications animate in with Pattern 1 (fade in from bottom, `duration: 0.5`). Exit uses `exit={{ opacity: 0, x: 40 }}` via `AnimatePresence`. Unread notifications get a dark icon background.
- Customer dashboard: `resources/js/pages/CustomerDashboard.tsx` — imports and renders `<CustomerNotifications />` between orders list and quick actions. Added `finished` to its `STATUS_CONFIG`.

**The Hook:** The `onStatusChange` wrapper inside `OrdersList` (which updates `viewing` state after save) now uses `async/await` so the modal's success toast only fires after the API call resolves. If the API fails, the toast never appears — correct behavior, no optimistic falsehood.

## 2026-04-10 — Notifications System

**What was done:** Implemented full in-app notification system — backend model/migration/controller, and frontend NotificationBell component.

**Why it was done:** Tailors needed to know when orders arrived. Customers needed order status updates. Polling-based approach chosen over WebSockets to keep infrastructure simple.

**Where the logic is:**
- Model: `app/Models/KereNotification.php`
- Migration: `database/migrations/2026_04_06_000004_create_notifications_table.php`
- Controller: `app/Http/Controllers/Api/NotificationController.php`
- Notification creation: inside `OrderController.php` — `store()` (notifies tailor) and `updateStatus()` (notifies customer)
- Frontend: `resources/js/components/NotificationBell.tsx`
- Routes: `GET /api/notifications`, `POST /api/notifications/read-all`, `PATCH /api/notifications/{id}/read`

**The Hook:** Notifications are created inline within order controller methods — there is no separate event/listener system. If you add new order triggers, you must manually call `KereNotification::create()` in the relevant controller method.

## 2026-04-10 — Customer Dashboard

**What was done:** Built `/customer-dashboard` page showing order history with status tracking and order detail modals.

**Why it was done:** Customers had no way to view their orders after placing them.

**Where the logic is:**
- Page: `resources/js/pages/CustomerDashboard.tsx`
- API: `app/Http/Controllers/Api/CustomerOrderController.php` → `GET /api/customer/orders`
- Route registered in: `routes/api.php`

**The Hook:** Custom orders display `custom_design_data` (clothing type, fabric, colors, notes). Marketplace orders display product images and `cm_measurements`. The dashboard modal conditionally renders based on `order.order_type`.

## 2026-04-10 — Cart & Checkout System

**What was done:** Implemented global cart state with localStorage persistence, CartDrawer slide-out sidebar, and CartPage checkout screen.

**Why it was done:** Users needed to collect multiple items before placing orders, and the cart state needed to survive page navigation.

**Where the logic is:**
- Context: `resources/js/context/CartContext.tsx` — all cart state and operations
- Drawer: `resources/js/components/CartDrawer.tsx` — UI for slide-out cart
- Checkout: `resources/js/pages/CartPage.tsx` — places one `POST /api/orders` per cart item
- Root: `resources/js/App.tsx` — wraps entire app in `<CartProvider>`

**The Hook:** The cart in localStorage (`kere_cart` key) stores both marketplace and custom items under a unified `CartItem` interface. When `CartPage` checks out, it fires one API call per item sequentially. The cart is cleared after all orders succeed.

## 2026-04-10 — Persistent Login Flow & Pending Order Preservation

**What was done:** When an unauthenticated user tries to place an order, their form state is saved to localStorage, they are redirected to login, and restored automatically post-login.

**Why it was done:** Without this, users lost their customization selections when redirected to login mid-checkout.

**Where the logic is:**
- Hook: `resources/js/hooks/useAuth.ts` — `savePendingOrder()`, `getPendingOrder()`, `clearPendingOrder()`, `saveReturnTo()`
- Used in: `resources/js/components/FinalPreview.tsx` (custom design), `resources/js/pages/ProductCustomization.tsx` (marketplace)
- Login pages restore pending order and navigate to `returnTo` after successful auth

## 2026-04-06 — Order Status Notifications (Tailor → Customer)

**What was done:** When a tailor updates an order status, the customer receives an in-app notification.

**Why it was done:** Customers had no visibility into order progress after placing.

**Where the logic is:**
- `app/Http/Controllers/Api/OrderController.php` → `updateStatus()` method
- Creates `KereNotification` with `type: 'order_status'` when status changes to `processing`, `shipped`, or `delivered`
- Notification `data` payload includes: `{order_id, status}`

## 2026-04-06 — Auto Tailor Assignment

**What was done:** Orders are auto-assigned to a random available tailor if no `tailor_id` is specified.

**Why it was done:** The MVP does not have a tailor selection UI. Orders must be routed automatically.

**Where the logic is:**
- `app/Http/Controllers/Api/OrderController.php` → `store()` method
- Queries `User::where('role', 'tailor')->inRandomOrder()->first()`
- If no tailor exists, order is created with `tailor_id: null`

## 2026-04-06 — Custom Design Orders

**What was done:** `/design` tool allows customers to build a full garment specification. The spec is submitted as `custom_design_data` JSON stored on the Order record.

**Why it was done:** The core value proposition — bespoke clothing — requires capturing design intent beyond a simple product selection.

**Where the logic is:**
- Design tool: `resources/js/pages/DesignerApp.tsx` + `resources/js/components/DesignCanvas.tsx`
- Review: `resources/js/components/FinalPreview.tsx` — Submit button fires `POST /api/orders`
- Backend: `app/Http/Controllers/Api/OrderController.php` → `storeCustomOrder()`
- Stored in: `orders.custom_design_data` (JSON column)

**The Hook:** `custom_design_data` contains the full design object (clothing type, subcategory, length, sleeves, neckline, fabric, colors array, size, measurements, tailor notes). This entire blob is returned as-is to the tailor dashboard and customer dashboard for display.

## 2026-04-06 — Tailor Dashboard & Product Management

**What was done:** Built `/tailor-dashboard` with order list, status management, and product CRUD.

**Why it was done:** Tailors needed a dedicated interface to manage incoming orders and their product listings.

**Where the logic is:**
- Page: `resources/js/pages/TailorDashboard.tsx`
- Subcomponents: `resources/js/components/tailor/` (DashboardHeader, StatsCards, OrdersList, ProductManager, AddProductModal)
- API: `GET /api/tailor/orders`, `PATCH /api/tailor/orders/{id}/status`, `GET /api/tailor/products`, `POST /api/tailor/products`
- Backend: `app/Http/Controllers/Api/OrderController.php` (tailorOrders, updateStatus)

## 2026-04-05 — Marketplace & Product Customization

**What was done:** Built `/marketplace` product grid with search/filter and `/product/:id` customization page.

**Why it was done:** Primary customer entry point for browsing and ordering ready-made garments.

**Where the logic is:**
- `resources/js/pages/Marketplace.tsx` — debounced search (380ms), category filter, price filter, fetches `GET /api/products`
- `resources/js/pages/ProductCustomization.tsx` — color/size/qty/measurements selectors, fetches `GET /api/products/{id}`
- Backend: `app/Http/Controllers/Api/` (products are seeded via `ClothingSeeder`)

## 2026-04-05 — SQLite & Railway Deployment

**What was done:** Configured SQLite as default database engine. Set up Nixpacks build for Railway. Added `TrustProxies=*` for HTTPS termination.

**Why it was done:** Simple self-contained database for MVP — no external DB service required. Railway terminates SSL at the proxy, so the app must trust forwarded headers to generate correct HTTPS URLs.

**Where the logic is:**
- `nixpacks.toml` — build phases and PHP extensions
- `Procfile` → `start.sh` — startup sequence
- `DB_CONNECTION=sqlite` in `.env` and Railway env vars
- `TRUSTED_PROXIES=*` in Railway env vars (or `AppServiceProvider`)
- SQLite file path defaults to `/tmp/database.sqlite` for Railway (ephemeral disk)

**The Hook:** Railway's filesystem is ephemeral — the SQLite file at `/tmp` is wiped on redeploy. This is acceptable for the MVP but means the database resets on every deploy. If data persistence is needed, migrate to a MySQL/PostgreSQL add-on on Railway and update `DB_CONNECTION`.

## 2026-04-05 — Role-Based Auth System

**What was done:** Implemented unified User model with `role` field (`customer`/`tailor`). Token-based API authentication using SHA256-hashed tokens.

**Why it was done:** Two distinct user types with completely different UIs and API permissions.

**Where the logic is:**
- Migration: `database/migrations/2026_04_05_193614_add_role_and_profile_to_users_table.php`
- Controller: `app/Http/Controllers/Api/AuthController.php`
- Frontend hook: `resources/js/hooks/useAuth.ts`
- Token validation pattern used in every auth-gated controller: `User::where('api_token', hash('sha256', $bearerToken))->firstOrFail()`
