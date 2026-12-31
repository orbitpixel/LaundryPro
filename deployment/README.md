# Deploy LaundryPro on PHP/MySQL hosting behind Cloudflare

LaundryPro is server-rendered PHP 8.2+ with PDO MySQL. Cloudflare Workers Builds cannot run the PHP backend; don't upload this repository as static assets or run `npm run build`. This workflow supports a separate PHP host. Do not deploy inside an existing Paper Mug Lab website or overwrite its files.

## Prepare the dedicated origin

1. In the hosting panel, create a dedicated website/domain and an isolated FTP account with explicit FTPS (port 21), valid TLS certificate and access only to its application directory. Configure the website's document root to the dedicated app directory's **public/** child. Enable HTTPS and PHP 8.2+ with PDO MySQL. The parent is not public. Do not expose app/, bin/, database/ or configuration files. Verify the origin's TLS certificate.
2. Create a dedicated MySQL 8-compatible database and restricted application DB user. Import database/schema.sql into a new empty database, then migrations 002 through 008 in order. The optional starter_catalog.sql can be applied after 002. Do not reimport the schema into a populated DB. If moving a live database, back it up and restore through the host's database tool instead, applying only missing migrations.
3. Create config.local.php in the app directory (NOT public/) based on config.example.php. Set actual database settings, `base_path` to an empty string for a dedicated domain whose document root is public/, and `secure_cookies` to true. Keep credentials private. For a subdirectory installation, the base path must match its real public URL; use a dedicated public/ document root instead for production.
4. Create the owner via the hosting account's private command line: `php bin/create-owner.php "Laundry Owner" "9876543210"` (substitute real name/mobile and provide your own password through stdin). Do not copy the demo/test password, add a public owner-creation endpoint or publish real customer records in GitHub.

## Deploy via file manager (manual)

After merge, run **LaundryPro PHP hosting package and deploy → package-only** on main. Download its artifact and extract the inner LaundryPro-hosting.zip in the dedicated application directory. Preserve your config.local.php; it is not part of the ZIP. Import database files separately from the repository, not into the web root. The public directory—not the project root—is the website document root.

## Deploy via GitHub Actions (manual FTPS)

The workflow is opt-in, main-only and does not change DNS or auto-deploy on push. It never removes server files or overwrites the local config. Back up an existing app before deployment; in-place file transfer is not atomic.

In the dedicated application's parent directory (the directory containing public/ and config.local.php), create a file named .laundrypro-deploy-target containing a newly generated random token of at least 24 characters. This file must be outside the public document root. Do not use the existing Paper Mug Lab production folder or FTP credentials without a dedicated target. Add these **GitHub Actions environment secrets** for environment laundrypro-production, or use repository Actions secrets:

- LAUNDRY_FTPS_HOST — dedicated FTPS server hostname (not a URL)
- LAUNDRY_FTPS_USER — dedicated FTPS login
- LAUNDRY_FTPS_PASSWORD — FTPS password
- LAUNDRY_FTPS_DIRECTORY — absolute path visible to that isolated FTP login
- LAUNDRY_DEPLOY_TARGET_TOKEN — exact token saved in the marker

The uploader uses verified TLS and protected file transfers, checks the marker and presence of config.local.php before uploading, and leaves existing DB/data and local configuration intact. It does not upload migration dumps or test files. Do not paste credentials into chats or GitHub files. Do not use unencrypted FTP.

Run **LaundryPro PHP hosting package and deploy → deploy-ftps** on main only. Validate the origin after upload, including actual customer and owner login against the intended database.

## Cloudflare layer

First get a working HTTPS origin. If the domain is in Cloudflare, configure a proxied DNS record and Full (strict) SSL/TLS for the dedicated hostname; do not proxy unrelated Paper Mug Lab records. If using an existing workers.dev Worker as a reverse proxy, configure it only after the real origin is confirmed (never point it at itself); preserve methods, request bodies, query strings, redirects and cookie scope and do not cache authenticated pages. No Cloudflare Worker or D1 database replaces the existing PHP/MySQL backend.

Verify the root, login and owner-login, customer booking, correct prices and a test payment/receipt workflow in a test account. Verify the live domain cannot return config.local.php, app/ or SQL files. Confirm HTTPS, secure cookies, and private pages are not cached. Keep backups and run bin/cleanup.php daily privately. Do not invite real customers before data privacy, registration/recovery and security readiness are reviewed.
