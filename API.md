# Marketplace API v1

All paths below include the API prefix. Use the deployment origin as the base URL. Use JSON with Accept and Content-Type set to application/json except for file uploads and HTML invoices. Replace route parameters with numeric IDs unless the path specifies a slug or a signed verification link.

## Sign in and place an order

1. POST `/api/v1/auth/login` with `{"email":"buyer@example.com","password":"your-password","panel":"website"}`. Panels are website, vendor or admin. Use the returned token as `Authorization: Bearer <token>` on protected requests. Vendors need approval. Signing out invalidates the current token.
2. GET `/api/v1/products?search=shirt&sort=price_asc`. Product detail by slug includes visible variants for grouped products. Select the actual product ID of the desired option.
3. POST `/api/v1/cart/items` with `{"product_id":12,"quantity":2}`. Inspect data.summary.can_checkout. Guest merge accepts an items array of product_id and quantity objects.
4. POST `/api/v1/addresses` with full_name, phone, address_line1, city, state and postal_code. Use an existing address ID if available.
5. GET `/api/v1/checkout?coupon_code=SAVE10` for a preview. Omit coupon_code when unused. POST `/api/v1/orders` with `{"address_id":3,"payment_method":"cod","coupon_code":"SAVE10"}`. Do not retry blindly after a timeout. Check order history first.
6. Vendors confirm, ship and deliver their parts via PATCH with status confirmed, shipped or delivered. Shipping accepts carrier and tracking_number. Admin records collection with payment_status paid. Customers can cancel while pending.

## New workflows

### Returns and manual refunds

POST `/api/v1/returns` with `{"order_item_id":45,"reason":"Wrong size"}`. Use an order line ID, not the product ID. The whole order must be delivered and paid. Each delivered line can be requested once for its full quantity. The server prorates the final charge including shipping, tax and discounts by line value. A successful request returns 201 and data with id, status requested and amount. List your own requests with GET on the same path. Admins list all requests under /admin/returns.

PATCH `/api/v1/admin/returns/{id}` with `{"status":"approved"}` or `{"status":"rejected"}`. Rejection is final. After physically receiving the goods and paying the customer outside this API, PATCH the approved request with `{"status":"refunded","reference":"CASH-2026-123","restock":true}`. Use a unique, non-sensitive receipt reference. Restock defaults to false. Payment stays paid until refunded amounts cover the full order. Check the return list for partial refunds. No money moves through this endpoint.

### Variants

POST `/api/v1/vendor/products` once per option, for example
```json
{"category_id":1,"name":"Classic shirt","sku":"CS-M-B","variant_group":"classic-shirt","variant_size":"M","variant_color":"Blue","price":599,"stock":8}
```
Use the same vendor and group, a unique SKU and a distinct size or color for each option. Send the group with option edits. Set variant_group to null to detach. Deleted options retain their combination. Approval, price, stock, photos and reviews are per product ID. Public detail includes the current option in variants. Cart and order lines include a variant label.

### Vendor dashboard

GET `/api/v1/vendor/dashboard?range=7d` returns data with range, currency, order_status counts, delivered_subtotal, customer_refunds, daily_subtotals keyed by date, top_products by units, active_products and low_stock. Subtotals are gross merchandise values before discounts and exclude shipping and tax. Refunds refer to orders placed in the selected period. These figures do not calculate vendor payouts. Inventory is current. Date ranges use shop time and default to 30d. Options include today, yesterday, 7d, 30d, 90d, this_month, last_month, this_year and custom with from and to in YYYY-MM-DD format, up to 366 days.

### Admin customers

GET `/api/v1/admin/customers?search=Jane&is_active=1&per_page=20&page=1` searches email, first name, last name or phone. Use 0 for disabled accounts. Detail returns data and paginated orders. PATCH `/api/v1/admin/customers/{customer}/status` with `{"is_active":false}` to revoke tokens and block access. Set true to reactivate. Sign in again for a new token.

### Print an invoice

GET `/api/v1/orders/{order}/invoice` as the owner or `/api/v1/admin/orders/{order}/invoice` as admin with your bearer token. The response is private HTML. Open the authenticated response as an HTML blob in a browser and select Print / Save as PDF. Cancelled parts are excluded. Refunds are shown separately. This is an order invoice, without a seller-specific GST breakdown.

## Responses and errors

Most resources use a data wrapper. Check page and pagination links on lists. Login returns user and token directly. Use 2xx for success, 401 for missing or invalid authentication, 403 for disabled or unauthorized accounts, 404 for unavailable resources, 422 for invalid fields or transitions and 429 for throttling. Validation errors commonly look like `{"message":"…","errors":{"quantity":["…"]}}`. Health returns 503 on database failure. Product image uploads use multipart/form-data with images[] (up to five JPG, PNG or WebP files, 2 MB each).

## Product image delivery

Upload 1–5 images per request, up to eight per product. Each file must be at most 2 MB, 12 megapixels and 10,000 pixels per side. New images are resized proportionally to fit 1600 × 1600 and encoded as WebP. A successful upload returns HTTP 201 with data[] containing id, url, is_primary and sort_order. Use the numeric id to promote or delete. Use the returned public URL directly to display the file. It includes a separate UUID. GET returns image/webp with an ETag and one day of browser caching. Matching If-None-Match receives 304. Gallery removal preserves bytes referenced by order history.

## Browsing history and recommendations

GET /recently-viewed returns the signed-in customer's newest distinct visible products first. The account retains at most 20 product IDs until removed, cleared or displaced. POST /recently-viewed with `{"product_id":12}` records one visible product or moves it to the front. A missing or hidden ID returns 404. DELETE /recently-viewed/{product} removes one product ID. DELETE /recently-viewed clears this account's history. Successful writes return 204 with an empty body. Public detail requests do not record views.

GET /products/{slug}/recommendations is public. It matches the same category, excludes the source and its same-vendor variant group, and sorts by closest price. An unavailable source returns 404. GET /recommendations requires a customer bearer token. It excludes recently viewed and wishlisted IDs and prioritizes categories from visible products in those two lists. Other categories fill remaining slots. An empty profile gets catalog-wide results. Both endpoints require visible, in-stock candidates and use rating average, rating count and descending ID as tie-breakers.

All three lists accept optional integer limit from 1 to 20 (invalid values return 422). Defaults are 20 for history and 8 for suggestions. Responses use the catalog product card shape in `{"data":[]}` without pagination. Customer-only routes return 401 without authentication and 403 for the wrong role.

## Latest arrivals

GET /latest-arrivals is public. Optional query fields are category (slug including descendants), per_page (1–50, default 12) and page (positive integer). The response contains data[], links, meta and a top-level duration_days. Products are visible catalog entries sorted by created_at descending, then ID descending. Out-of-stock items remain visible. ProductResource includes a boolean is_new across listings, details and variants. The window runs from creation until the exact expiry instant, excluding future dates. Approval and edits do not reset it.

Super admins can read GET /admin/settings/latest-arrivals or send PUT to the same path with `{"duration_days":7}`. Both return `{"data":{"duration_days":7}}` for a seven-day window. The default is 14 days. Only whole numbers from 1 to 365 are valid. Invalid input returns 422. Changes apply to subsequent requests.

## Category administration

Super admins can PATCH /admin/categories/{category} with {"sort_order":1} or {"is_active":false}. Send true to show again. Lower numbers come first within each parent and ties use name. The stored is_active flag is independent of the computed is_visible value, which also requires every ancestor to be active. GET /admin/categories includes hidden entries and accepts search, parent_id, is_active, page and per_page (up to 100).

## Route reference

The last column lists controller actions and request fields from form requests where available. Fields may be optional or conditional. For confirmed passwords also send password_confirmation.

| Method and path | Access | Action and input fields |
| --- | --- | --- |
| `GET /api/v1/addresses` | customer | AddressController@index |
| `POST /api/v1/addresses` | customer | AddressController@store · label, full_name, phone, address_line1, address_line2, landmark, city, state, postal_code, country, is_default |
| `GET /api/v1/addresses/{address}` | customer | AddressController@show |
| `PUT /api/v1/addresses/{address}` | customer | AddressController@update · label, full_name, phone, address_line1, address_line2, landmark, city, state, postal_code, country, is_default |
| `PATCH /api/v1/addresses/{address}` | customer | AddressController@update · label, full_name, phone, address_line1, address_line2, landmark, city, state, postal_code, country, is_default |
| `DELETE /api/v1/addresses/{address}` | customer | AddressController@destroy |
| `PATCH /api/v1/addresses/{address}/default` | customer | AddressController@setDefault |
| `GET /api/v1/admin/categories` | super_admin | CategoryController@index |
| `POST /api/v1/admin/categories` | super_admin | CategoryController@store · parent_id, name, description, image, is_active, sort_order |
| `GET /api/v1/admin/categories/{category}` | super_admin | CategoryController@show |
| `PUT /api/v1/admin/categories/{category}` | super_admin | CategoryController@update · parent_id, name, description, image, is_active, sort_order |
| `PATCH /api/v1/admin/categories/{category}` | super_admin | CategoryController@update · parent_id, name, description, image, is_active, sort_order |
| `DELETE /api/v1/admin/categories/{category}` | super_admin | CategoryController@destroy |
| `GET /api/v1/admin/coupons` | super_admin | CouponController@index · status |
| `POST /api/v1/admin/coupons` | super_admin | CouponController@store · code, description, type, value, min_order_amount, max_discount, usage_limit, usage_limit_per_user, starts_at, expires_at, is_active |
| `GET /api/v1/admin/coupons/{coupon}` | super_admin | CouponController@show |
| `PUT /api/v1/admin/coupons/{coupon}` | super_admin | CouponController@update · code, description, type, value, min_order_amount, max_discount, usage_limit, usage_limit_per_user, starts_at, expires_at, is_active |
| `PATCH /api/v1/admin/coupons/{coupon}` | super_admin | CouponController@update · code, description, type, value, min_order_amount, max_discount, usage_limit, usage_limit_per_user, starts_at, expires_at, is_active |
| `DELETE /api/v1/admin/coupons/{coupon}` | super_admin | CouponController@destroy |
| `GET /api/v1/admin/customers` | super_admin | CustomerController@index · search, is_active, per_page |
| `GET /api/v1/admin/customers/{customer}` | super_admin | CustomerController@show |
| `PATCH /api/v1/admin/customers/{customer}/status` | super_admin | CustomerController@update · is_active |
| `GET /api/v1/admin/dashboard` | super_admin | DashboardController@index |
| `GET /api/v1/admin/orders` | super_admin | OrderController@index · status, payment_status, from, to |
| `GET /api/v1/admin/orders/{order}` | super_admin | OrderController@show |
| `GET /api/v1/admin/orders/{order}/invoice` | super_admin | InvoiceController@show |
| `PATCH /api/v1/admin/orders/{order}/payment` | super_admin | OrderController@updatePayment · payment_status |
| `PATCH /api/v1/admin/orders/{order}/vendor-orders/{vendorOrder}/status` | super_admin | OrderController@updateVendorOrderStatus · status, tracking_number, carrier, reason |
| `GET /api/v1/admin/products` | super_admin | ProductController@index |
| `GET /api/v1/admin/products/{product}` | super_admin | ProductController@show |
| `PATCH /api/v1/admin/products/{product}/approve` | super_admin | ProductController@approve |
| `PATCH /api/v1/admin/products/{product}/reject` | super_admin | ProductController@reject · reason |
| `GET /api/v1/admin/reports/coupons` | super_admin | ReportController@coupons |
| `GET /api/v1/admin/reports/customers` | super_admin | ReportController@customers |
| `GET /api/v1/admin/reports/inventory` | super_admin | ReportController@inventory · format, threshold, limit |
| `GET /api/v1/admin/reports/products` | super_admin | ReportController@products · sort |
| `GET /api/v1/admin/reports/sales` | super_admin | ReportController@sales · group_by |
| `GET /api/v1/admin/reports/vendors` | super_admin | ReportController@vendors |
| `GET /api/v1/admin/returns` | super_admin | ReturnController@index |
| `PATCH /api/v1/admin/returns/{id}` | super_admin | ReturnController@update · status, reference, restock |
| `GET /api/v1/admin/reviews` | super_admin | ReviewController@index · status, rating |
| `DELETE /api/v1/admin/reviews/{review}` | super_admin | ReviewController@destroy |
| `PATCH /api/v1/admin/reviews/{review}/status` | super_admin | ReviewController@updateStatus · status |
| `GET /api/v1/admin/vendors` | super_admin | VendorController@index |
| `GET /api/v1/admin/vendors/{vendor}` | super_admin | VendorController@show |
| `PATCH /api/v1/admin/vendors/{vendor}/approve` | super_admin | VendorController@approve |
| `PATCH /api/v1/admin/vendors/{vendor}/reject` | super_admin | VendorController@reject · reason |
| `POST /api/v1/auth/email/resend` | account | EmailVerificationController@resend |
| `GET /api/v1/auth/email/verify/{id}/{hash}` | public | EmailVerificationController@verify |
| `POST /api/v1/auth/forgot-password` | public | PasswordResetController@forgot · email |
| `POST /api/v1/auth/login` | public | AuthController@login · email, password, panel |
| `POST /api/v1/auth/logout` | account | AuthController@logout |
| `GET /api/v1/auth/me` | account | AuthController@me |
| `POST /api/v1/auth/register` | public | AuthController@register · first_name, last_name, email, phone, password |
| `POST /api/v1/auth/reset-password` | public | PasswordResetController@reset · token, email, password |
| `POST /api/v1/auth/vendor/register` | public | AuthController@vendorRegister · first_name, last_name, email, phone, password, business_name, business_phone, tax_number, address_line, city, state, postal_code |
| `GET /api/v1/cart` | customer | CartController@show |
| `DELETE /api/v1/cart` | customer | CartController@clear |
| `POST /api/v1/cart/items` | customer | CartController@addItem · product_id, quantity |
| `PUT /api/v1/cart/items/{item}` | customer | CartController@updateItem · quantity |
| `DELETE /api/v1/cart/items/{item}` | customer | CartController@removeItem |
| `POST /api/v1/cart/merge` | customer | CartController@merge · items, items.*.product_id, items.*.quantity |
| `GET /api/v1/categories` | public | CategoryController@index |
| `GET /api/v1/categories/{slug}` | public | CategoryController@show |
| `GET /api/v1/checkout` | customer | CheckoutController@show · address_id, coupon_code |
| `GET /api/v1/health` | public | HealthController@show |
| `GET /api/v1/orders` | customer | OrderController@index |
| `POST /api/v1/orders` | customer | OrderController@store · address_id, payment_method, coupon_code, notes |
| `GET /api/v1/orders/{order}` | customer | OrderController@show |
| `POST /api/v1/orders/{order}/cancel` | customer | OrderController@cancel · reason |
| `GET /api/v1/orders/{order}/invoice` | customer | InvoiceController@show |
| `GET /api/v1/products` | public | ProductController@index |
| `GET /api/v1/products/{slug}` | public | ProductController@show |
| `GET /api/v1/products/{slug}/reviews` | public | ReviewController@forProduct · rating, sort |
| `PUT /api/v1/profile` | account | ProfileController@update · first_name, last_name, date_of_birth, gender |
| `PUT /api/v1/profile/password` | account | ProfileController@changePassword · current_password, password |
| `GET /api/v1/returns` | customer | ReturnController@index |
| `POST /api/v1/returns` | customer | ReturnController@store · order_item_id, reason |
| `POST /api/v1/reviews` | customer | ReviewController@store · product_id, rating, title, comment |
| `GET /api/v1/reviews/eligible` | customer | ReviewController@eligible |
| `GET /api/v1/reviews/mine` | customer | ReviewController@mine |
| `PUT /api/v1/reviews/{review}` | customer | ReviewController@update · rating, title, comment |
| `DELETE /api/v1/reviews/{review}` | customer | ReviewController@destroy |
| `GET /api/v1/vendor/dashboard` | vendor | DashboardController@index |
| `GET /api/v1/vendor/orders` | vendor | OrderController@index · status |
| `GET /api/v1/vendor/orders/counts` | vendor | OrderController@counts |
| `GET /api/v1/vendor/orders/{order}` | vendor | OrderController@show |
| `PATCH /api/v1/vendor/orders/{order}/status` | vendor | OrderController@updateStatus · status, tracking_number, carrier, reason |
| `GET /api/v1/vendor/products` | vendor | ProductController@index |
| `POST /api/v1/vendor/products` | vendor | ProductController@store · variant_group, variant_size, variant_color, category_id, name, sku, description, price, compare_at_price, stock, is_active |
| `GET /api/v1/vendor/products/{product}` | vendor | ProductController@show |
| `PUT /api/v1/vendor/products/{product}` | vendor | ProductController@update · variant_group, variant_size, variant_color, category_id, name, sku, description, price, compare_at_price, stock, is_active |
| `PATCH /api/v1/vendor/products/{product}` | vendor | ProductController@update · variant_group, variant_size, variant_color, category_id, name, sku, description, price, compare_at_price, stock, is_active |
| `DELETE /api/v1/vendor/products/{product}` | vendor | ProductController@destroy |
| `POST /api/v1/vendor/products/{product}/images` | vendor | ProductImageController@store · images, images.* |
| `DELETE /api/v1/vendor/products/{product}/images/{image}` | vendor | ProductImageController@destroy |
| `PATCH /api/v1/vendor/products/{product}/images/{image}/primary` | vendor | ProductImageController@setPrimary |
| `GET /api/v1/vendor/reviews` | vendor | ReviewController@index · rating |
| `PUT /api/v1/vendor/reviews/{review}/reply` | vendor | ReviewController@reply · reply |
| `DELETE /api/v1/vendor/reviews/{review}/reply` | vendor | ReviewController@removeReply |
| `GET /api/v1/wishlist` | customer | WishlistController@index |
| `POST /api/v1/wishlist` | customer | WishlistController@store · product_id |
| `GET /api/v1/wishlist/ids` | customer | WishlistController@ids |
| `DELETE /api/v1/wishlist/{product}` | customer | WishlistController@destroy |
| `POST /api/v1/wishlist/{product}/move-to-cart` | customer | WishlistController@moveToCart |
| `GET /api/v1/images/{image}` | public | ImageController · UUID from the image URL |
| `GET /api/v1/recently-viewed` | customer | RecentlyViewedController@index · limit |
| `POST /api/v1/recently-viewed` | customer | RecentlyViewedController@store · product_id |
| `DELETE /api/v1/recently-viewed/{product}` | customer | RecentlyViewedController@destroy |
| `DELETE /api/v1/recently-viewed` | customer | RecentlyViewedController@clear |
| `GET /api/v1/products/{slug}/recommendations` | public | RecommendationController@related · limit |
| `GET /api/v1/recommendations` | customer | RecommendationController@personalized · limit |
| `GET /api/v1/latest-arrivals` | public | ProductController@latestArrivals · category, per_page, page |
| `GET /api/v1/admin/settings/latest-arrivals` | super_admin | ArrivalSettingsController@show |
| `PUT /api/v1/admin/settings/latest-arrivals` | super_admin | ArrivalSettingsController@update · duration_days |
