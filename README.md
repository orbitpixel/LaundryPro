# LaundryPro — Phase 8

Mobile-first, single-owner laundry service application. PHP 8.2+ (latest maintained 8.x recommended), MySQL 8.0+, PDO MySQL, Bootstrap 5.3.9 (stable). No PHP framework or Composer dependency.

## Temporary testing preview

For a disposable free-quota GitHub Codespaces test environment, see [the preview setup guide](.devcontainer/README.md). It automatically starts PHP with an isolated MySQL database and sample prices. It does not replace permanent PHP/MySQL hosting.

## Customer home-screen installation reminder

After backing up the database, import **only** `database/migrations/010_pwa_install_tracking.sql` in phpMyAdmin (after 009 on a fresh installation). It safely creates one new table, `laundry_pwa_devices`, without altering existing data.

- On the customer sign-in page in Android Chrome and iOS/iPadOS Safari only, a sticky bottom section offers **Add to Home Screen** and **Not now**. Either button immediately hides it for 24 hours. No automatic modal opens. A signed-in customer or owner never sees the section.
- Android Chrome uses its native install prompt when available, with Chrome menu instructions otherwise. iOS/iPadOS Safari uses the Share menu instructions, including when iPad Safari requests a desktop site. Other mobile and desktop browsers do not get the custom banner (their own browser installation controls remain available). Detection uses browser/device identifiers, so browsers that perfectly mimic a supported browser may be indistinguishable. App installation requires HTTPS on a phone.
- The server stores the latest action, UTC dismissal deadline and browser-reported installation timestamp against a random, hashed device cookie, and associates it with the authenticated customer once they sign in on that device. Clicking Add or accepting a prompt is not treated as confirmed installation. Confirmation uses the browser's install event or opening the app in standalone mode; browser limitations mean a manually added shortcut or uninstall may not be immediately detectable.
- Installation state is per browser/device, not a global account flag. If the browser clears its cookies/storage, it may be treated as a new device. If the migration is missing or tracking is temporarily unavailable, local browser storage provides a 24-hour fallback. The reminder does not affect authentication or account access.

## Phase 8 — Manager-assisted pickups and walk-in orders

After backing up an existing database, import **only** `database/migrations/009_manager_pickups.sql` (after migrations 002–008). New installations import it after 008 as well. The additive migration can be safely repeated; existing orders, prices, invoices and payment records stay unchanged. Until 009 is installed, the old customer booking flow remains available.

- **Owner / manager → Create pickup**: search by Indian mobile number; choose a saved address or add a new one. New contacts need only a name and mobile number, plus their pickup address. Walk-in orders need no residential address. Use the existing owner login (no extra staff role in this release).
- **Customer → Book pickup**: choose a saved address, date, time and optional instructions only. The unpriced request is listed under Pickup requests and does not become a billable order until the manager counts and confirms the garments. Customers and the manager may cancel pending requests; repeated submissions are idempotent.
- **Pickup requests → Count & collect**: open the customer's request snapshot, enter actual garment/service quantities and optional per-rate care instructions; choose an expected delivery/collection date. Direct pickups and walk-ins use the same pricing engine. Final totals are checked against active catalogue prices and the current quote inside a transaction. After confirming physical collection, the actual order starts as Collected, with immutable price/address snapshots. Invoices are issued automatically when business details are configured.
- **Orders / Delivery queue**: filter active and delivered orders, filter pickup/delivery queues to today, view individual outstanding customer balances, track expected dates, and use the existing processing, ready and delivered workflow. Manager-created orders support owner-side cash/UPI method selection and reference entry; the owner must independently verify full payment before delivery. Payment and invoice/receipt records use the existing tables and rules. Share order summary opens WhatsApp with prefilled text; nothing is sent automatically.
- **Customer access**: guest contacts have unusable random passwords; registering with their phone alone cannot claim their order history. On the customer profile, an owner who has verified identity and mobile number in person may generate a one-time activation code (24 hours, stored hashed). Give it privately to the customer, who uses Activate account from the login screen to choose a password. Reissuing a code, changing the phone, or disabling access revokes the old code. SMS OTP delivery is not integrated.
- No invoice, price or payment is created for an uncollected request. Pending requests appear in the dedicated pickup queue and dashboard count, not the existing order-based reports or order notification inbox. Collected orders use the existing in-app notifications; WhatsApp sending, online payment verification and SMS remain manual. Collected quantities are final when confirmed; no retrospective invoice alteration is introduced.

### XAMPP upgrade

1. Back up your existing database and pull the merged changes.
2. Select the same database in phpMyAdmin and import only `009_manager_pickups.sql`.
3. Sign in via owner login and use Create pickup, Walk-in order or Pickup requests. Test a new customer's order and a registered customer's request before real use.

## Phase 1 scope

- Customer registration and mobile-number/password sign-in. Customer passwords require 6–72 bytes (at least six standard ASCII characters) for registration, guest activation and administrative resets. Longer passwords are recommended. The privileged owner password keeps its original 10–72-byte requirement.
- Optional 30-day remembered device sign-in; hashed and rotated persistent tokens; owner login never uses a remembered-device token.
- Single owner account created through CLI; distinct owner portal and server-enforced role checks.
- Customer-specific address create, list, update, and delete.
- Owner dashboard with actual customer and pickup address counts.
- Prepared database statements, password hashing, CSRF protection, escaped HTML, session regeneration, basic database-backed login throttling, and security headers.
- MySQL schema and automated PHP syntax, unit and HTTP integration checks in GitHub Actions.

## Phase 2 scope

- Owner-managed categories, garments, service types and per-item INR prices (DECIMAL, not floating point).
- Add, edit and activate/deactivate entries. Availability cascades through category/item/service to prices; records are retained for future order history.
- Customers can view the current active price list. No rates are visible before the owner configures them.
- New installations import Phase 1 schema and then the Phase 2 migration. Existing installations import ONLY the Phase 2 migration. The optional starter catalogue installs category, garment and service names, never prices.

## Role-specific interface refresh

- Owner portal uses a separate forest-green/lime theme, Plus Jakarta Sans typography, a responsive sidebar, a real-data dashboard and catalogue/order tables. The design is original to LaundryPro and draws on the supplied visual reference, not its template code or sample revenue.
- Customer portal retains its teal palette and uses a single-column, 480px maximum mobile shell on every viewport, with persistent navigation for Home, Prices, Book, Orders and Addresses. Customers can still use all existing forms and workflows on desktop.
- Bootstrap Icons 1.13.1 is loaded from jsDelivr for navigation; both portals share Plus Jakarta Sans from Google Fonts, with system-font fallback. Fonts and icons require network access in the user's browser; the customer does not load the admin stylesheet.
- No database migration or config change is required for this UI-only upgrade.

## Phase 3 scope

- Customer selects available item/service rates and quantities (up to 99 per rate, 50 different rates and 500 total garments), with immediate client-side estimated totals.
- Server validates exact decimal prices, active catalogue entries, quantity range and ownership of the selected address inside a transaction.
- A 30-minute server-side quote detects price/catalogue changes; submitting the same booking token twice returns the existing order instead of creating duplicates.
- Preferred pickup date from tomorrow through 30 days and one of three initial time windows (9 AM–12 PM, 12 PM–3 PM, 3 PM–6 PM), in the configured business timezone.
- Customer order history and owner pickup request list/detail. New orders start as pickup requests, not confirmed appointments.
- Address and catalogue names/prices are stored as snapshots so later catalogue/address edits cannot change past orders.
- Phase 4 builds on these immutable order records; configurable pickup capacity, invoices and PWA remain for future phases.

## Custom invoice prefix

- Owner → **Business details → Invoice numbering**: set a prefix and save. The preview shows the new format, e.g. `RL-000001` or `RL-2026-000001`. The default remains `INV-LP`.
- Prefixes accept up to 24 letters, digits and single separating hyphens. Lowercase is normalized to uppercase, and one optional trailing hyphen is handled automatically. A valid prefix must not be empty.
- A new invoice uses the prefix saved at the time it is **issued** (including issuance for older orders). Its numeric suffix still comes from the order ID; the sequence is never reset, and existing invoices and receipts retain their saved references. Order numbers `LP-...` and receipt numbers `RCP-LP-...` are unchanged. These are service invoices, not GST tax invoices.
- Import **only** `database/migrations/008_invoice_prefix.sql` into an existing upgraded database. It creates a new settings table, does not touch existing billing records, and is safe to re-run. Until imported, default numbering continues.

## Owner profile and customer administration

- **My profile** lets the existing owner change their display name; their sign-in number and single-owner role are unchanged. The **Business details** page continues to manage the trading name and shop/billing address.
- **Customers** in the owner sidebar supports paginated name/phone search, active/disabled/archived filters, customer name/mobile editing and managing saved pickup addresses (add, edit and delete). Changing the mobile number revokes existing sessions and remembered devices. The existing owner (admin/manager) can reset an active registered customer’s password in **Customers → Manage customer → Account access → Reset password** after verifying their identity. The new password is hashed, all earlier sessions and remembered devices are revoked, and the customer must sign in using the new password. Guest customers must complete the existing activation flow first. Disabled and archived accounts must be re-enabled or restored before resetting their password. No new migration or separate admin/manager role is introduced.
- **Customers → Add customer** allows the existing owner (admin/manager) to create an active registered customer with their verified mobile number, name, and matching 6–72-byte password. Only customer accounts can be created through this form; the owner session remains signed in. Duplicate numbers, including guest or archived accounts, cannot be overwritten. Use the existing activation flow for guests and manage pickup addresses after account creation. No automatic SMS or email is sent.
- The owner can disable and re-enable customer accounts. Disabled or archived users cannot sign in, restore a remembered device, or continue an existing authenticated session after access changes. Re-enabled/restored customers must sign in again.
- A confirmed **Delete customer** action permanently removes an account with no order history, including its saved addresses and remembered tokens. For accounts with order history, the same action archives the account instead. It retains order/payment/billing history and the registered phone number. Archived customers can explicitly be restored.
- All customer mutations are owner-only, CSRF-protected, account-scoped and transactional. The owner account cannot be edited, disabled or deleted through customer management. Previously booked address and billing snapshots remain intact.
- Import **only** `database/migrations/007_customer_management.sql` into the existing database after pulling this update. It creates an additive customer access table, is safe to re-run, and existing customers stay active. The new management routes show a setup message until this migration is applied.

## Business branding

- Owner → **Business details** → Business / trading name controls the name displayed in both portals, login/registration, page titles, the customer install section, browser alert titles and the public PWA manifest. Before a name is saved, LaundryPro is the default. The header mark uses the first letter or number of the configured name. The existing app icon and colours remain unchanged.
- Both portals, including login, display **Application developed by Paper Mug Lab** with a link to `https://papermuglab.com/`. The offline fallback uses generic copy and the credit without needing a database connection.
- Renaming takes effect on the next page load; new invoice snapshots use saved settings as before, while historical invoices and receipts retain their original business details. Internal database names, cookie names, order references and CSV filename prefixes remain unchanged.
- The dynamically generated public manifest exposes only the public trading name and installation metadata, not business contact details or account data. Its PWA identity, scope and start URL stay stable. The legacy static manifest URL is rewritten to the dynamic endpoint on Apache when mod_rewrite is enabled. Browsers/operating systems may keep old installed labels until manifest metadata refreshes; if necessary, remove and reinstall the app after the rename.
- No new migration is required. Existing billing settings (migration 005) supply the name.

## Phase 7 — Notifications and installable customer app

- Customers and the owner have a private notifications inbox, header bell with unread count, read/unread filters, pagination, mark-all-read and direct access to the associated order. Read state persists per account. The owner also has a sidebar shortcut.
- Customers receive confirmation, collection, processing, ready, delivered, cancellation, verified-payment, rejected-reference and payment-reset notifications. The owner receives new pickup requests and UPI references awaiting verification. Notifications commit in the same transaction as each successful booking or audit event. Retries do not duplicate them; failed actions do not produce updates.
- The badge refreshes every 30 seconds while the page is visible, and on window focus or reconnect. Optional generic browser alerts require browser support and explicit permission. These alerts are foreground-only (they are not Web Push, SMS, email or WhatsApp, and cannot reliably notify a closed app). The inbox still records all updates while users are away and works without notification permission.
- The customer sign-in page uses the sticky, device-scoped 24-hour install reminder described above. The dashboard does not show the reminder when signed in. Installation requires explicit user action. The manifest uses relative URLs, including for subdirectory XAMPP installations.
- The service worker handles failed GET navigations with a generic offline page. It never caches account pages, QR codes, receipts, addresses, notification data or API responses; it does not queue or retry orders or payments. All business actions require an active connection. Static styles/fonts loaded from CDNs are not available offline. Only the customer-facing pages advertise the installable app.
- The new additive migration creates only the notification table. Old order/payment history remains available from order details; notifications begin with new actions after migration, not a historical backfill.

### Upgrade on XAMPP

1. Back up the existing database. Merge Phase 7 and pull the latest code, retaining your existing local configuration.
2. Select the existing database in phpMyAdmin and import **only** `database/migrations/006_notifications.sql`. It can be safely imported again; no existing records are removed.
3. Open the customer and owner portals, submit a pickup, confirm the order and check the two notification inboxes; verify an actual payment only when received. Test read/unread and View order.
4. Desktop localhost (including `http://localhost/LaundryPro/public/`) is a secure-context exception for PWA testing. For a phone accessing the computer over its LAN IP, ordinary HTTP is not sufficient for installation/service workers/browser alerts: deploy to HTTPS or configure a trusted HTTPS development host. A phone's own localhost points to the phone, not your XAMPP computer.
5. On a supported browser, open the customer login page and choose Add to Home Screen. Disconnect the network and navigate to Orders to test the generic offline page. Reconnect to continue.
6. Production still needs HTTPS, secure cookies, correct `base_path`, a public web root limited to `public/`, backup and deployment verification. SMS/WhatsApp/email and background Web Push are separate integrations and are not part of this release.

For a fresh database, import schema, 002, 003, 004, 005, then 006 (optional starter catalogue after 002).

## Phase 6 — Reports and analytics

- Owner → **Reports & analytics** offers Today, Last 7 days, Last 30 days (default), This month and an inclusive custom date range of up to 366 days. Dates use the configured business timezone; database queries use half-open UTC boundaries so local midnight and daylight-saving transitions are handled correctly.
- **Verified collections** are full payments independently marked paid, grouped by their actual verification time. This includes payments for earlier bookings that were verified within the selected dates. Submitted UPI references awaiting verification are never counted as received.
- **Booked order value**, outstanding balance, garments, customers, average booking value and service demand apply to requests created in the selected period, excluding cancelled orders for value/demand metrics. Pending and unpaid balances are current states of that booking cohort, not a reconstructed past balance. Pickup request counts and the current status distribution include cancelled requests.
- Charts use daily buckets up to 31 days, weekly buckets up to 92 days and monthly buckets for longer ranges. Charts have exact-value data tables; no external charting service or runtime library is needed.
- Show verified cash/UPI collections, outstanding unpaid/pending balances, number of UPI references awaiting verification, new customer registrations, unique ordering customers, repeat-in-period customers (two or more non-cancelled bookings), garments booked, average booking value, and top 10 service and garment/service combinations. Popularity is grouped by original saved names so catalogue renames do not rewrite history.
- Download UTF-8 CSVs for orders, verified payments, service summary, garment/service breakdown and trend buckets. Exports use the exact selected date range, preserve decimal currency amounts, and omit customer names, phone numbers, addresses and UPI references. User-controlled spreadsheet formula prefixes are escaped. Reports and exports are owner-only and read-only.
- These are operational metrics, not profit, expense, GST, refund or statutory accounting reports. No return, expense or tax dataset exists in the current app.

### Upgrade an existing Phase 5 installation

1. Merge the Phase 6 PR and pull the latest code, keeping the current local configuration.
2. Refresh your XAMPP application, sign in as owner, and open **Reports & analytics** from the sidebar (or **View reports** from Dashboard).
3. **No new SQL migration is required.** Reports use the existing Phase 3 orders and Phase 4 payment tables. If earlier migrations have not been imported, complete those first.
4. Select dates and download the CSVs as needed. Test in the intended browser; reports are calculated from actual stored data and display zeros for empty periods.

## Phase 5 — Invoices and receipts

- Invoice and receipt pickup addresses show only the saved postal address lines and optional landmark. Address nicknames (for example Home, Office, or a shortened copy of the street) remain in saved addresses and order snapshots but are omitted from billing documents, including the print/PDF view. Existing documents use the corrected formatting without a database migration.

- Owner → **Business details**: save your actual business name, address and contact phone, plus optional email. No business details are seeded.
- A numbered service invoice is automatically issued when the owner confirms (or subsequently advances) an eligible order after business details are configured. The document records the original order item/service prices, quantities, customer and pickup details, issue date, exact order total and business contact details.
- A separate numbered receipt is issued only when the owner verifies full cash or UPI payment. It records amount, method, invoice and order references, verification and issue dates and the UPI reference when applicable. No receipt is created for an unverified payment or a zero-charge order.
- Documents retain their original snapshots. The default numbering convention is `INV-LP-000001` / `RCP-LP-000001` using the stable order reference, with a unique record per type and order. Repeated issuance does not create duplicates. If a confirmed unpaid order is cancelled, its issued invoice is marked **VOID** with a timestamp and reason and retained; it cannot be paid or reissued.
- Owner → **Invoices & receipts** lists orders with document links and filters for issued invoices, receipts, voided invoices and orders needing issuance. Both owner and owning customer can open documents from the order details; another customer cannot read them even by guessing a URL.
- For eligible Phase 4 orders, open the order as the owner and click **Issue available documents** after saving business details. Documents use their actual issue date; older verified payments retain their original payment verification time.
- The document page has **Print / save as PDF**, using an A4 print layout and the browser print dialog (choose Save as PDF). No PHP PDF library, Composer or third-party document service is needed; direct server-side PDF download is not included. Browser printing suppresses the sidebar, mobile navigation and action toolbar.
- These are service invoices and payment acknowledgements, **not GST tax invoices**. There is no separate tax calculation, GST registration field, fiscal numbering configuration, discount, refund, credit note or tax-reporting functionality. Review your business requirements before using these as statutory accounting documents.

### Upgrade an existing Phase 4 installation on XAMPP

1. Back up the existing database using phpMyAdmin Export. Pull the merged Phase 5 code; keep your existing local config and accounts.
2. Select the existing `laundrypro` database in phpMyAdmin. Import **only** `database/migrations/005_billing.sql`. It adds three billing tables without changing earlier records.
3. Sign in as owner, open **Business details**, enter the real business name, address, phone and optional email, then save.
4. Confirm a new pickup to issue its invoice automatically. Verify the full payment to issue the receipt. For older confirmed/paid orders, issue available documents from the order detail page.
5. Open an invoice or receipt from either portal and select Print / save as PDF. In the browser print dialog select Save as PDF (and disable browser headers/footers if desired).

For a new installation, import `database/schema.sql`, migrations 002, 003, 004, then 005 in order; the starter catalogue remains optional after 002. Existing installations do not reimport earlier schemas.

## Phase 4 — Order management and payments

- Order status: pickup requested → confirmed → collected → processing → ready for delivery → delivered. Only the owner can advance the next valid status; the customer sees the timestamped timeline when opening or refreshing the order. A pickup may be cancelled before collection only if no payment is pending or verified, with a reason and owner confirmation.
- Customers select cash or UPI after submitting an order. Payments become payable after confirmation. Cash is verified by the owner after receiving the full amount.
- Owner → Payment settings enables UPI using the business's actual receiving UPI ID and payee name. No UPI details are preconfigured. The local QR is generated from the order's immutable INR total and stored recipient details; the same-phone UPI link is also available when the device supports it.
- The customer submits the 12-digit bank transaction reference (RRN). This moves payment to **Awaiting verification**, not Paid. The owner checks the correct recipient, exact amount, reference and actual successful bank credit in their banking/UPI app, then marks it paid or rejects the reference with a reason. A rejected reference can be corrected; pending and paid references cannot be reused on another order.
- Order state and payment actions are transactional, CSRF-protected, account-scoped, and recorded in an owner activity log. Delivery requires a verified full payment (or a zero-price order).
- Owner may reset an unpaid payment selection only after confirming that no cash or bank credit was received and contacting the customer not to use an earlier QR. Existing UPI selections retain their payee snapshot when settings are changed; disabling UPI prevents additional selections, not payments to already issued recipient details.
- Owner dashboard displays verified receipts, outstanding order amounts and pending UPI references; payment filters are available in Pickup requests. All values come from stored data.
- No bank/payment gateway integration, webhook, automatic bank verification, refund or split/partial payment. Phase 5 adds invoice and receipt generation. Never assume a QR or customer reference proves payment. If money has been sent but an order needs cancellation, resolve that with the customer and bank first; do not reset or cancel an order to stand in for a refund.

### Upgrade an existing Phase 3 installation on XAMPP

1. Back up your existing database using phpMyAdmin Export.
2. Pull the merged Phase 4 code. Keep your existing database, admin account, customer data and local configuration.
3. In phpMyAdmin, select your existing `laundrypro` database. Import **only** `database/migrations/004_order_management.sql`. It adds three tables without changing or deleting any existing orders, users, prices or addresses. Existing chargeable orders are unpaid until a payment method is selected; no old order is treated as paid.
4. Log in as owner and navigate to **Payment settings**. Enter your real receiving UPI ID and name, enable UPI and save. Leave UPI disabled if you only want cash.
5. Open a customer booking, choose cash or UPI, confirm it as owner and verify the payment using the appropriate bank/cash evidence. Test a QR in your own UPI app (without approving a transfer) to confirm correct recipient and amount before using it with customers.
6. For a fresh database, import schema.sql, 002_catalog.sql, optional starter_catalog.sql, 003_bookings.sql, then 004_order_management.sql in that order.

The QR is generated locally in PHP without Composer, image extensions or an external QR service. Phone and bank-app compatibility must be tested on the target devices. The test-only independent QR encoder is installed in CI, not in the actual app.

## Upgrade an existing Phase 2 installation

1. Back up your existing database and update the application code after the Phase 3 PR is merged.
2. In phpMyAdmin, select the existing `laundrypro` database and import **only** `database/migrations/003_bookings.sql` (Phase 2 migration must already be installed).
3. Keep your existing `config.local.php`, customer data and admin account. Do not reimport prior schemas.
4. As the owner, configure at least one active item/service price. As a customer, save an address and select Book pickup. Choose quantities, pickup date/time and submit. Owner → Pickup requests displays the created order.
5. Fresh installs run `database/schema.sql`, `database/migrations/002_catalog.sql`, optional `database/starter_catalog.sql`, then `database/migrations/003_bookings.sql`.

This phase assumes per-garment pricing with no extra fees, taxes or discounts. The submitted total is the sum of selected quantity × active unit prices. A requested pickup does not establish availability or guarantee collection. Phase 3 created orders without collecting payment; Phase 4 adds manual payment verification.

## Upgrade an existing Phase 1 installation (XAMPP)

1. Back up your existing database.
2. Update your code from the merged Phase 2 branch; do not overwrite config.local.php.
3. In phpMyAdmin, select your existing `laundrypro` database and import `database/migrations/002_catalog.sql`. It creates four new tables without changing existing records. Do **not** import the Phase 1 schema again.
4. Optional: import `database/starter_catalog.sql` once to add common categories, clothes and services. Skip this if you prefer to add them yourself. This file is intended for an initial starter catalogue, not for resetting existing catalogue data.
5. Sign in as the existing owner, select Catalogue → Pricing, and configure each item/service rate. A price becomes customer-visible when the price, its item, category and service are active. No new admin account is required.
6. On the customer portal, open Price list.

For a fresh setup, first import `database/schema.sql` into the empty database, then repeat steps 3–4. For a local XAMPP installation under `htdocs/LaundryPro`, set `base_path` to `/LaundryPro/public` and `secure_cookies` to false in config.local.php; open http://localhost/LaundryPro/ (the root redirects to the public application). In production, use a virtual host with document root pointing directly to public/.

The migration is additive and uses CREATE TABLE IF NOT EXISTS, but MySQL DDL auto-commits. Keep a backup and inspect errors before retrying. The optional starter file can recreate renamed starter names if imported again; use it only on initial setup.

## Local setup (Windows XAMPP or PHP CLI)

1. Install PHP 8.2+ with PDO MySQL enabled, and MySQL 8.0+. Some XAMPP releases bundle MariaDB rather than MySQL; for this project's tested-target schema use a separate MySQL 8 server if necessary.
2. Extract this project into a folder such as `C:\projects\LaundryPro`. Keep everything outside the Apache public document root except `public/`.
3. In phpMyAdmin, create a database named `laundrypro` with utf8mb4_unicode_ci collation. Select it and import `database/schema.sql` once, then import `database/migrations/002_catalog.sql`. Optionally import `database/starter_catalog.sql`, then import migrations 003 through 010 in numerical order (see `database/migrations/`). Do not import the Phase 1 schema over an existing populated schema.
4. Create a dedicated MySQL account with privileges SELECT, INSERT, UPDATE, DELETE on laundrypro.*. Import the schema separately using a database administrator. Never use a database root account for the deployed application.
5. Copy `config.example.php` to `config.local.php`. Set the host, port, database name, username and password. Set `secure_cookies` to false **only for local HTTP testing**, and leave `base_path` empty when served at a domain root. Alternatively, use environment variables LP_DB_HOST, LP_DB_PORT, LP_DB_NAME, LP_DB_USER, LP_DB_PASSWORD, LP_BASE_PATH, LP_SECURE_COOKIES, LP_TIMEZONE. Do not commit config.local.php or .env.
6. From the project folder, create the owner using the CLI; supply the chosen password via standard input, not a command-line argument:

   ```bash
   php bin/create-owner.php "Laundry Owner" "9876543210"
   ```

   Enter the password on the next line and press Enter (this direct stdin method may echo locally; avoid shared terminals). Use a new password of at least 10 characters, not the example test password. On Windows/XAMPP you can run `C:\xampp\php\php.exe` instead of `php`. A second owner cannot be created through this tool because of the database constraint.
7. Start the dev server:

   ```bash
   php -S localhost:8000 -t public
   ```

   Open http://localhost:8000 for customer registration, or http://localhost:8000/index.php?r=owner-login for owner sign-in.

The Bootstrap stylesheet is pinned to 5.3.9 with an official CDN integrity hash; internet access is required to load it. No external JS is needed in Phase 1.

## XAMPP root URL

For an existing local installation at `C:\xampp\htdocs\LaundryPro`, pull the latest code including the root `index.php` and `.htaccess`. Open http://localhost/LaundryPro/ to automatically enter the application. Guests go to customer sign-in; authenticated customers and owners go to their respective dashboards. Existing `/LaundryPro/public/index.php?r=login` and `?r=owner-login` URLs remain valid.

Keep your existing `config.local.php` and database. The local `base_path` must remain `/LaundryPro/public` and `secure_cookies` false for local HTTP. No migration is needed.

The root Apache rules disable directory listings and allow only the redirect and public directory. Ensure Apache's rewrite module is enabled and the project directory permits `AllowOverride All` (the usual XAMPP configuration). If Apache is configured to ignore .htaccess, these access restrictions will not apply; do not expose the project to a network in that state. In production, set the document root directly to `public/` and do not serve the root redirect or private project files.

## Hosting

For dedicated Paper Mug Lab PHP/MySQL hosting, see [the manual hosting deployment guide](deployment/README.md). It includes a clean application ZIP, optional manual FTPS deployment and origin/Cloudflare checks. Do not deploy the PHP repository as a static Cloudflare Worker.

Point the Apache virtual host document root at the project's `public/` directory. Never expose `app/`, `bin/`, `database/` or configuration files over HTTP. Use HTTPS, keep secure_cookies true, disable PHP display_errors, and protect credentials and backups. Run `php bin/cleanup.php` daily using a scheduled job. Rate limiting counts failed and successful attempts for 15 minutes; configure a trusted proxy/rate limiter in production. Never rely on a client-supplied forwarded IP header.

Phone registration currently validates Indian mobile-number format but does NOT verify that the registrant owns the number. There is no SMS verification or forgot-password workflow in this phase. Avoid opening public registrations until account recovery, abuse protection and phone verification policy are decided. Device sign-in lasts up to 30 days; users can sign out, and cookie clearing removes local automatic sign-in. Separate user sessions remain valid until their expiry. Production hardening and a deployment test are required before customer launch.

## Project structure

```text
app/                 Authentication, helpers, address repository, views
bin/                 CLI-only owner creation and cleanup
database/schema.sql  Initial database migration
public/              Only public web root; front controller and CSS
tests/               Unit and HTTP integration tests
.github/workflows/   CI tests
config.example.php   Non-secret example configuration
```

## Test plan

Run `php tests/unit.php` and lint all PHP files. GitHub Actions provisions an empty MySQL test database, imports the schema, creates a test owner, starts PHP, and runs the HTTP integration tests with two customers, independent QR matrix verification and browser smoke tests, including printable invoice/receipt PDFs. CI applies the billing migration after existing Phase 4 test orders and payments to verify preservation, then tests reports using historical UTC boundary fixtures in the disposable test database. Reports also have browser chart, filter and CSV download checks. Do not run integration tests against production: they create test users/addresses. Run locally only against a freshly imported test database.

## Next phases

1. Notifications and PWA.
2. Privacy/recovery controls and production deployment.
