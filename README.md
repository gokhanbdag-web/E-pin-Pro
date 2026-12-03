# E-pin Commerce

Native PHP + MySQL digital gaming product storefront and marketplace. The application is designed for ordinary shared hosting: no Composer, SSH, Node, or command-line installation is required.

## Implemented modules
- Browser-based first-run installer with Single Vendor / Multi Vendor choice.
- Root and subdirectory-aware routing and installation paths.
- Customer registration/login, profile and password management, order history, support tickets.
- Product and category management, dynamic menus/pages, store settings and responsive storefront.
- Cart, checkout, order creation, automatic stock reservation and reservation expiry.
- Encrypted digital code inventory, bulk stock import, automatic and manual delivery.
- PayTR and iyzico payment initialization, provider-side callback verification and amount matching.
- Safe unpaid order cancellation and late-payment manual review.
- Customer refund requests and admin review/recording workflow.
- Multi Vendor seller applications, seller products/orders, commissions, ledger and withdrawal requests.
- Admin-only streamed SQL database export; dump files are not retained on the web server.
- Canonical site URL setting for payment callback generation, independent of request Host headers.
- PHP syntax, routing, security, backup and MySQL integration test workflows.

## Requirements
- PHP 8.1+ (PHP 8.2+ recommended).
- PDO MySQL and OpenSSL.
- PHP cURL for PayTR / iyzico connections.
- MySQL 5.7+ / 8+ or compatible MariaDB.
- HTTPS is strongly recommended, and required for production payment processing.

## Install on shared hosting
1. Upload the repository contents to the target web directory (root or subdirectory).
2. Create an empty MySQL database and database user in the hosting control panel.
3. Visit the application URL. The browser installer opens automatically.
4. Choose Single Vendor or Multi Vendor, then enter database and administrator details.
5. Sign in at `/login`; manage the store at `/admin`.

The installer needs permission to create `config.php` and the `storage` directory. Keep `config.php` private and remove unnecessary write permissions after installation.

## Payment and refund status
PayTR / iyzico flows are implemented at application level, including callback verification and amount checks, but they must still be tested with merchant sandbox credentials before production use. Refund requests are currently an internal workflow: an administrator records completion only after the refund has actually been completed in the provider dashboard. Direct refund API automation is not yet implemented.

## Verification limits
GitHub Actions checks PHP syntax, root/subdirectory routing, migration contracts, MySQL 8 migration and retry behavior, backup serialization, and canonical callback URL handling. These automated tests do not replace installation tests on real shared hosting, review of a restored backup, independent security testing, or live/sandbox payment-provider tests. The admin backup downloads database tables only; uploaded media and `config.php` must be backed up separately. It is a manual export, not a scheduled off-site backup. Do not treat the repository as production-certified until real-hosting and payment-provider checks have been completed.


## Discount coupons
- Admin can create fixed-amount or percentage coupons, set minimum cart totals, maximum discounts, activation/expiry dates and global usage limits.
- Coupons are validated again inside the checkout transaction; the discount is saved on the order and allocated across line items for marketplace seller commission calculations.
- Cancelling an unpaid order releases its coupon usage. Expired reserved-stock orders also release coupon usage during bootstrap cleanup.


### Ürün görselleri
- Ürün formundan JPG, PNG, WEBP ve GIF dosyaları doğrudan yüklenebilir (en fazla 5 MB).
- Dosyalar rastgele adlarla `uploads/products/` altında saklanır; SVG ve çalıştırılabilir dosyalar kabul edilmez.


### Ürün varyantları
- Yönetim panelindeki Ürün varyantları bölümünden ana ürüne bağlı paket/bakiye/platform seçenekleri tanımlanabilir.
- Her varyantın SKU kodu, bağımsız fiyatı, yayın durumu ve sıralaması bulunur. Ürün sayfasında seçenek seçimi yapılır; varyant fiyatı sepete ve sipariş kalemine aktarılır. Otomatik e-pin kodları varyant bazında yüklenir, rezerve edilir ve ödeme doğrulamasından sonra teslim edilir.

- Stok yönetimi ekranında ana ürün veya seçilen varyant için şifreli dijital kod içe aktarımı ve stok sayımı yapılabilir.


## Canonical site URL and payment callbacks
- After installation, open Admin → Store Settings and enter the full canonical URL, including the subdirectory if the app is installed below the domain root (for example `https://example.com/shop`).
- Payment callback URLs are generated only from this saved value; untrusted request `Host` headers are not used. HTTPS is recommended for all production payment traffic.


## One-time administrator recovery
- For an already-installed store, open `/recover-admin.php` over HTTPS.
- Enter the exact database host, database name, database username and password configured during installation, plus the email of an existing active administrator.
- The tool updates only that existing admin account's display name and password; it cannot create an account or elevate a non-admin user.
- A permanent deny marker is created exclusively before the password change is committed; the recovery entry point then attempts to remove itself. The marker blocks all subsequent access even if the host prevents self-deletion.
- Use this only when you control the hosting account and database credentials. Delete the file manually if recovery is abandoned.


## Database restore safety
- The admin backup screen accepts only SQL files beginning with the E-pin backup signature and generated by the application's export format.
- Restore is intentionally restricted to a completely empty MySQL database. A database containing any table or view is rejected before import; existing store data is never overwritten.
- The upload limit is 32 MB. Only the export's SET, DROP TABLE, CREATE TABLE, and INSERT INTO statements are accepted, and inserts are limited to tables created by that same backup.
- If an import fails, the restore routine attempts to remove tables created during that attempt. MySQL DDL is not transactional, so this cleanup is best-effort; verify the target database before using it for production.
- To migrate a live store, remain signed in to the current admin panel, create a new empty database in the hosting control panel, and enter its connection details in the restore form. After the import completes, update the application's config.php database settings to the new database using the hosting file manager, then sign in again. Uploaded media and config.php remain separate and must be copied/backed up independently.

### Installation content

The installer defaults to Clean (no bundled categories, products or stock). Demo catalog explicitly opts into bundled example categories and priced products, without real inventory codes. The choice is stored in config.php and retained during migrations. Existing installations without this setting keep their legacy migration behavior; no existing catalog is deleted. Demo prices are illustrative, not supplier quotes.

### Supplier integration foundation

Admin > Tedarikçiler manages disabled supplier records and encrypted credentials. The adapter registry is intentionally empty until a documented real provider is integrated. No external requests, product purchases or fulfillment are enabled by default. Keep the application key with database backups; it is required to decrypt credentials.

Supplier catalog import requires a registered SupplierCatalogAdapter and a successful connection test. Admin selects a target category and up to 200 products per import. Imports are transactional, draft-only, zero-priced and deduplicated by supplier/external ID. The adapter registry still requires real provider implementations; no live API is claimed.

Supplier quote synchronization stores provider cost, currency, stock and UTC freshness separately from retail prices and local inventory. Admin can trigger sync; missing or failed quotes are unavailable, and quotes expire after 15 minutes. A registered SupplierQuoteAdapter is required. Automated scheduling and checkout integration are not enabled yet.

Supplier pricing rules use product > category > supplier > global precedence, cost markup plus fixed profit, minimum profit and upward rounding. Non-TRY quotes require a manually entered FX rate less than 24 hours old. Admin previews and explicitly applies prices to draft products only. No scheduled repricing or live provider fulfillment is enabled.

Supplier fulfillment foundation queues paid simple items with exactly one mapping, using a unique order-item and request key. Admin can inspect and enqueue missing jobs. The purchase adapter contract requires provider idempotency, maximum cost enforcement and lookup. No purchase worker, checkout integration or supplier code delivery is enabled yet.

Multi-supplier routing preview ranks explicitly enabled mappings by priority and then converted cost, rejecting stale quotes and insufficient stock. No automated fallback purchase is enabled. See [commercial readiness backlog](COMMERCIAL_READINESS.md).
