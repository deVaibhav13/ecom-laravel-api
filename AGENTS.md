# Multi-vendor marketplace API

Reviewed at commit `084ef1e` on 2026-12-18. Start with `git status --short` and `git diff --stat 084ef1e HEAD` for changes since this snapshot. Follow the relevant row below and update this map when behavior changes. Keep this project section outside the generated Boost block and preserve it across setup.

## Where to start

Laravel 13 with Sanctum. Find the endpoint in `routes/api.php` under `/api/v1`, then open the controller under `app/Http/Controllers/Api/V1`. Check validation in `app/Http/Requests` and inline in controllers, responses in `app/Http/Resources`, business logic in `app/Services`, relationships and casts in `app/Models`, states in `app/Enums`, and schema changes in `database/migrations`.

| Area | Entry points and behavior |
| --- | --- |
| Access | `bootstrap/app.php` registers `role` and `vendor.approved` from `app/Http/Middleware`. Customer routes require customer role, vendor routes require approval too, admin routes require super_admin. Check ownership in each controller. |
| Accounts | AuthController, PasswordResetController, EmailVerificationController, ProfileController. Vendor registration creates a pending profile. Admin/VendorController approves or rejects it. Verification links exist but checkout has no verified middleware. |
| Catalog | Public CategoryController and ProductController use slugs for detail. Admin manages categories and moderates products. Vendor/ProductController handles listings and stock. Rejected edits return to pending. Vendor/ProductImageController uses ProductImageStorage for WebP encoding. ImageController serves UUID URLs. Metadata stays in product_images and bytes in product_image_blobs. Keep db:UUID paths consistent across gallery, order items and reviews. |
| Shopping | AddressController handles defaults. WishlistController moves items to cart. CartController and CartService handle quantities and guest cart merge. CheckoutController previews totals. Admin/CouponController manages codes and CouponService checks eligibility and discounts. |
| Orders | OrderController calls OrderService for placement and customer cancellation. Vendor/OrderController and Admin/OrderController share OrderFulfillmentService. Admin updates payment separately. |
| Reviews | ReviewService checks delivered purchases and aggregates published ratings. ReviewController handles customer submissions, Vendor/ReviewController handles replies, Admin/ReviewController moderates. |
| Analytics | Admin/DashboardController and Admin/ReportController use ReportService and `app/Support/ReportRange.php`. JSON and CSV reports cover sales, products, vendors, customers, coupons and inventory. |
| Mail and UI | `app/Notifications`, `app/Support/Notifier.php` and FrontendUrl handle messages and links. `config/frontend.php` points to website, vendor and admin clients. The Laravel /admin/categories Blade page uses the super-admin bearer API for sorting and visibility. Category::visibleIds resolves active ancestors once per request. Hidden branches stay out of product feeds and checkout. |

## Order rules to preserve

- OrderService calculates in cents. `config/shop.php` defaults to INR and Asia/Kolkata. Discount precedes tax and the free shipping threshold. Compare preview and placement whenever pricing changes.
- Placement locks products, records coupon use, splits one Order into VendorOrders, snapshots OrderItems, decrements stock and clears the cart in a transaction.
- Vendor parts progress pending → confirmed → shipped → delivered. Pending and confirmed parts can be cancelled. Tracking number and carrier are manual. `Order::refreshStatus()` derives parent status from active parts.
- Customers can cancel pending orders. Restore stock once per cancelled part, recalculate remaining totals on partial cancellation and release coupon use on full cancellation. Test mixed vendor states.

## Review findings and next work

1. The tracked root file `laravel` is SQLite with user and token records. Avoid sharing it. Review exposure and remove database artifacts from version control in a separately authorized cleanup. DatabaseSeeder calls SuperAdminSeeder, which sets a fixed password via updateOrCreate. Avoid seeding shared environments until corrected.
2. `render.yaml` expects a missing `./Dockerfile`. Verify PHP GD with WebP support, database capacity and backups. Only legacy images use MEDIA_DISK. After migrating, check `php artisan images:import --dry-run` on the host containing old files. Run `php artisan images:import` to copy valid gallery files and update matching order paths. Originals remain in place. Export blobs and restore paths before rolling back. The stateless homepage and /api/v1/health share HealthController database checks and return 503 if disconnected. `/up` checks application health and `/api/v1/health` checks database connectivity.
3. Extend feature tests for duplicate checkout, last-unit contention, cancellation, discounts, payment status and report reconciliation. OrderService reads the cart before product locks and clears all user rows. Check simultaneous submissions and edits. Partial cancellation updates order discounts while ReportService sums original coupon usage amounts.
4. Online payment, gateway webhooks, commissions, vendor payouts and carrier integrations remain outside this branch. The public storefront and panel clients live outside this codebase if present.

## Marketplace modules

Read `API.md` for the operation table, role requirements and workflow examples. Run the two December 18 migrations before serving the new routes.

- ReturnController handles paid delivered lines in order_returns. Admin records manual refunds against a unique reference. Order totals stay historical. Dashboard refunds are separate from gross sales. Admin/OrderController prevents payment overrides during returns.
- Variant options are individual Product rows grouped by vendor and variant_group. Vendor/ProductController validates options, public ProductController loads visible siblings, OrderService snapshots the label. Cart and order APIs use the selected product ID.
- Vendor/DashboardController uses ReportRange and vendor-scoped queries. Admin/CustomerController manages customers and token revocation. EnsureActiveAccount protects authenticated groups.
- InvoiceController renders resources/views/invoices/show.blade.php for owners and admins. Browser printing handles PDF export.

- Product discovery uses RecentlyViewedController (explicit customer POST, newest 20 distinct IDs in recent_product_views, remove or clear) and RecommendationController (public related by slug and customer suggestions from views and wishlist). Product::visible and ProductResource govern catalog access and card fields. Keep public detail reads side-effect free. See ProductDiscoveryTest for ordering, isolation, filtering and fallback.
- After route changes update API.md, FRONTEND.md, postman/Marketplace.postman_collection.json and rebuild Marketplace-Frontend.zip with both guides and both postman/ files. ApiDocumentationTest checks the guide against the route list.

- Latest arrivals use GET /api/v1/latest-arrivals and super-admin GET/PUT /api/v1/admin/settings/latest-arrivals. Apply the create_arrival_settings_table migration before serving product responses. ArrivalWindow shares the creation cutoff across the feed and ProductResource.is_new once per request. Default 14 days, valid 1–365. ProductDiscoveryTest covers expiration and permissions.

## Verification

Run `php artisan route:list --path=api --except-vendor` and `vendor/bin/phpunit --do-not-cache-result`. MarketplaceTest covers all five functional modules and ApiDocumentationTest compares the guide against registered methods and paths. PHPUnit specifies in-memory SQLite. Use an isolated MySQL test database for locking behavior. Never point migration or reset tests at user data.

## Existing Laravel setup instructions

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

## Storefront connectivity

Bandra Street uses VITE_API_URL with an HTTPS origin only. See FRONTEND.md for ngrok headers and image loading. Configure CORS_ALLOWED_ORIGINS with origins only and FRONTEND_WEBSITE_URL with the GitHub Pages repository path and hash. Local loopback proxies forward the HTTPS scheme. Keep temporary tunnel hostnames out of tracked files.
