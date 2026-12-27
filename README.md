# LaundryPro — Phase 3

Mobile-first, single-owner laundry service application. PHP 8.2+ (latest maintained 8.x recommended), MySQL 8.0+, PDO MySQL, Bootstrap 5.3.9 (stable). No PHP framework or Composer dependency.

## Phase 1 scope

- Customer registration and mobile-number/password sign-in.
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

## Role-specific interface refresh (before Phase 4)

- Owner portal uses a separate forest-green/lime theme, Plus Jakarta Sans typography, a responsive sidebar, a real-data dashboard and catalogue/order tables. The design is original to LaundryPro and draws on the supplied visual reference, not its template code or sample revenue.
- Customer portal retains its teal palette and uses a single-column, 480px maximum mobile shell on every viewport, with persistent navigation for Home, Prices, Book, Orders and Addresses. Customers can still use all existing forms and workflows on desktop.
- Bootstrap Icons 1.13.1 is loaded from jsDelivr for navigation; the owner's Plus Jakarta Sans font comes from Google Fonts, with system-font fallback. Both require network access in the user's browser; the customer does not load the admin font or stylesheet.
- No database migration or config change is required for this UI-only upgrade.

## Phase 3 scope

- Customer selects available item/service rates and quantities (up to 99 per rate, 50 different rates and 500 total garments), with immediate client-side estimated totals.
- Server validates exact decimal prices, active catalogue entries, quantity range and ownership of the selected address inside a transaction.
- A 30-minute server-side quote detects price/catalogue changes; submitting the same booking token twice returns the existing order instead of creating duplicates.
- Preferred pickup date from tomorrow through 30 days and one of three initial time windows (9 AM–12 PM, 12 PM–3 PM, 3 PM–6 PM), in the configured business timezone.
- Customer order history and owner read-only pickup request list/detail. New orders start as pickup requests, not confirmed appointments.
- Address and catalogue names/prices are stored as snapshots so later catalogue/address edits cannot change past orders.
- Payments, order status updates, confirmation, owner-configurable pickup slots/capacity, invoices and PWA remain for future phases.

## Upgrade an existing Phase 2 installation

1. Back up your existing database and update the application code after the Phase 3 PR is merged.
2. In phpMyAdmin, select the existing `laundrypro` database and import **only** `database/migrations/003_bookings.sql` (Phase 2 migration must already be installed).
3. Keep your existing `config.local.php`, customer data and admin account. Do not reimport prior schemas.
4. As the owner, configure at least one active item/service price. As a customer, save an address and select Book pickup. Choose quantities, pickup date/time and submit. Owner → Pickup requests displays the created order.
5. Fresh installs run `database/schema.sql`, `database/migrations/002_catalog.sql`, optional `database/starter_catalog.sql`, then `database/migrations/003_bookings.sql`.

This phase assumes per-garment pricing with no extra fees, taxes or discounts. The submitted total is the sum of selected quantity × active unit prices. A requested pickup does not establish availability or guarantee collection. No payment is collected in Phase 3.

## Upgrade an existing Phase 1 installation (XAMPP)

1. Back up your existing database.
2. Update your code from the merged Phase 2 branch; do not overwrite config.local.php.
3. In phpMyAdmin, select your existing `laundrypro` database and import `database/migrations/002_catalog.sql`. It creates four new tables without changing existing records. Do **not** import the Phase 1 schema again.
4. Optional: import `database/starter_catalog.sql` once to add common categories, clothes and services. Skip this if you prefer to add them yourself. This file is intended for an initial starter catalogue, not for resetting existing catalogue data.
5. Sign in as the existing owner, select Catalogue → Pricing, and configure each item/service rate. A price becomes customer-visible when the price, its item, category and service are active. No new admin account is required.
6. On the customer portal, open Price list.

For a fresh setup, first import `database/schema.sql` into the empty database, then repeat steps 3–4. For a local XAMPP installation under `htdocs/LaundryPro`, set `base_path` to `/LaundryPro/public` and `secure_cookies` to false in config.local.php; open http://localhost/LaundryPro/public/. In production, use a virtual host with document root pointing directly to public/.

The migration is additive and uses CREATE TABLE IF NOT EXISTS, but MySQL DDL auto-commits. Keep a backup and inspect errors before retrying. The optional starter file can recreate renamed starter names if imported again; use it only on initial setup.

## Local setup (Windows XAMPP or PHP CLI)

1. Install PHP 8.2+ with PDO MySQL enabled, and MySQL 8.0+. Some XAMPP releases bundle MariaDB rather than MySQL; for this project's tested-target schema use a separate MySQL 8 server if necessary.
2. Extract this project into a folder such as `C:\projects\LaundryPro`. Keep everything outside the Apache public document root except `public/`.
3. In phpMyAdmin, create a database named `laundrypro` with utf8mb4_unicode_ci collation. Select it and import `database/schema.sql` once, then import `database/migrations/002_catalog.sql`. Optionally import `database/starter_catalog.sql`, then import `database/migrations/003_bookings.sql`. Do not import the Phase 1 schema over an existing populated schema.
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

## Hosting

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

Run `php tests/unit.php` and lint all PHP files. GitHub Actions provisions an empty MySQL test database, imports the schema, creates a test owner, starts PHP, and runs the HTTP integration tests with two customers. Do not run integration tests against production: they create test users/addresses. Run locally only against a freshly imported test database.

## Next phases

1. Order status transitions, cash payment and UPI QR (owner-defined UPI ID, QR display, optional customer UTR reference and owner verification; never treat QR display as confirmed payment).
2. Reporting, invoices, privacy/recovery controls and PWA.
