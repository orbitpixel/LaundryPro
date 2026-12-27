# LaundryPro — Phase 1

Mobile-first, single-owner laundry service application. PHP 8.2+ (latest maintained 8.x recommended), MySQL 8.0+, PDO MySQL, Bootstrap 5.3.9 (stable). No PHP framework or Composer dependency.

## Phase 1 scope

- Customer registration and mobile-number/password sign-in.
- Optional 30-day remembered device sign-in; hashed and rotated persistent tokens; owner login never uses a remembered-device token.
- Single owner account created through CLI; distinct owner portal and server-enforced role checks.
- Customer-specific address create, list, update, and delete.
- Owner dashboard with actual customer and pickup address counts.
- Prepared database statements, password hashing, CSRF protection, escaped HTML, session regeneration, basic database-backed login throttling, and security headers.
- MySQL schema and automated PHP syntax, unit and HTTP integration checks in GitHub Actions.

Booking, categories, laundry item rates, quantities, automatic totals, pickup scheduling, cash/UPI QR payments, payment verification, invoices, notifications and PWA installation are **not implemented in Phase 1**. The owner dashboard indicates the deliberately unfinished features instead of showing fictitious data.

## Local setup (Windows XAMPP or PHP CLI)

1. Install PHP 8.2+ with PDO MySQL enabled, and MySQL 8.0+. Some XAMPP releases bundle MariaDB rather than MySQL; for this project's tested-target schema use a separate MySQL 8 server if necessary.
2. Extract this project into a folder such as `C:\projects\LaundryPro`. Keep everything outside the Apache public document root except `public/`.
3. In phpMyAdmin, create a database named `laundrypro` with utf8mb4_unicode_ci collation. Select it and import `database/schema.sql` once. Do not import over an existing populated schema.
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

1. Owner-managed categories, garments, service types and price lists. Prices stored as DECIMAL, quantities as integers.
2. Customer cart/pickup requests. Compute all totals server-side; save price and pickup address snapshots in each order so historical orders survive changes.
3. Order status transitions, cash payment and UPI QR (owner-defined UPI ID, QR display, optional customer UTR reference and owner verification; never treat QR display as confirmed payment).
4. Reporting, invoices, privacy/recovery controls and PWA.
