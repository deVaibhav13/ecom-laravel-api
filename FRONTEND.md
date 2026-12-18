# Marketplace frontend integration

Use this guide for screen behavior and [API.md](API.md) for the endpoint table and request fields. The Postman files cover the website, vendor portal and admin portal. The API prefix is already included in baseUrl. All paths below are relative to it.

## Service status

Open the backend origin at / for the public status page. It checks the same database connection as GET /api/v1/health and refreshes every minute. Use the JSON endpoint for programmatic checks. Both return HTTP 503 when the database is disconnected.

## First request in Postman

1. Import [the collection](postman/Marketplace.postman_collection.json) and [the environment](postman/Marketplace.postman_environment.json). Select **Marketplace local**. Set baseUrl to your development or staging API, for example `http://127.0.0.1:8000/api/v1`, without a trailing slash. A backend with the December 18 returns and variant migrations is required.
2. Send **Public → Health → Health check**. Expect HTTP 200 and database connected. A 503 means the API cannot reach its database.
3. Fill in local credentials from the table. Run the relevant login in **Authentication & profile**. Each login saves its own bearer token in the selected environment. Send **Current user** to check identity. Customer registration also saves a token. Vendor application requires approval before login.
4. Select individual requests. **Do not run the whole collection.** It includes deletes, emails, account blocking, order cancellation and manual refund recording. Use disposable accounts and sample orders. Query parameters are unchecked examples. Enable only those you need.
5. Keep passwords, reset links and tokens local. Share only the blank environment. If you switch servers or accounts, clear old tokens and IDs. Password recovery examples default to customerEmail. Substitute the appropriate email for another panel. Paste the entire signed verification link into signedVerificationUrl without editing it.

| Postman folder | Login panel | User role | Local environment keys |
| --- | --- | --- | --- |
| Website | website | customer | customerEmail, customerPassword, customerToken |
| Vendor | vendor | vendor | vendorEmail, vendorPassword, vendorToken |
| Admin | admin | super_admin | adminEmail, adminPassword, adminToken |

## Client setup

For Bandra Street on GitHub Pages, set VITE_API_URL to the HTTPS API origin only in the Vite build environment. The client appends /api/v1. Rebuild and redeploy after changing the origin. Laravel CORS must allow https://prernaingale501-bit.github.io without the repository path or hash. For a free ngrok development tunnel include the warning-skip header on fetch requests, including images. Keep Laravel and ngrok running. Never bundle credentials. The example uses an in-memory token for one panel. Keep tokens separate across panels and clear private cached data on logout, session expiry or account change. For separate origins, allow your frontend origin and Authorization header on the backend. Postman success alone does not establish browser CORS support.

```js
const origin = new URL(import.meta.env.VITE_API_URL).origin;
const base = origin + "/api/v1";
const tunnelHeaders = new URL(origin).hostname.endsWith(".ngrok-free.dev")
  ? { "ngrok-skip-browser-warning": "true" } : {};
let token;

async function api(path, { method = "GET", body, auth = true, file = false } = {}) {
  const headers = { Accept: "application/json", ...tunnelHeaders };
  if (auth && token) headers.Authorization = "Bearer " + token;
  if (body !== undefined && !(body instanceof FormData)) {
    headers["Content-Type"] = "application/json";
    body = JSON.stringify(body);
  }
  const res = await fetch(base + path, { method, headers, body });
  if (res.ok && file) return res.blob();
  const data = res.status === 204 ? null : await res.json().catch(() => null);
  if (!res.ok) {
    if (res.status === 401 && auth) token = undefined;
    throw Object.assign(new Error(data?.message || res.statusText), {
      status: res.status, fields: data?.errors || {}
    });
  }
  return data;
}

async function login(email, password, panel = "website") {
  const session = await api("/auth/login", {
    method: "POST", auth: false, body: { email, password, panel }
  });
  token = session.token;
  return session.user;
}
```

Login returns user and token at the root. GET /auth/me returns the user directly. PUT /profile returns user and message. For logout call POST /auth/logout and clear local session state. Changing a password ends other sessions. Resetting it ends all sessions. Implement /reset-password with email and token from the email link, and /email-verified with status success or invalid. Keep reset links out of logs.

Most detail responses use data. Resource pages use data, links and meta. Direct paginators such as /returns and /admin/customers expose current_page and last_page at the root. Do not assume every response has a data property. Treat prices as decimal strings or numbers and format for display. Use server totals for payment.

## Which identifier to send

| Variable | Source and use |
| --- | --- |
| categoryId, categorySlug | GET /categories returns a nested tree. Use IDs for writes and slugs for public detail. |
| productId, productSlug | GET /products or the selected option in data.variants. Public detail uses the slug. Cart, reviews and wishlist use the selected ID. |
| cartItemId, addressId | data.items[].id from /cart and data[].id from /addresses. |
| orderId | data.id from POST /orders. Use for customer and admin detail and invoices. order_number is for display. |
| vendorOrderId | data.vendor_orders[].id on the parent or data[].id from /vendor/orders. Use for vendor detail/status and the admin vendor-orders segment. |
| orderItemId | data.vendor_orders[].items[].id on order detail. Use for a return. |
| vendorProfileId | data[].id from /admin/vendors. The nested user ID differs. |
| customerId, returnId, reviewId | IDs from the corresponding lists. Inspect the selected row before changing status. |

Postman saves common IDs after creation, including the first vendor part and first line after checkout. For multiple vendors or existing records, set IDs manually from the intended row. A failed request may leave earlier values in the environment.

### Images during ngrok testing

An img element cannot add request headers. Use this helper for tunnel images and call the returned cleanup function when the image changes or unmounts.

```js
async function loadProductPhoto(img, url) {
  if (!url) return () => {};
  if (new URL(url, origin).origin !== origin || !Object.keys(tunnelHeaders).length) {
    img.src = url;
    return () => {};
  }
  const response = await fetch(url, { headers: tunnelHeaders });
  if (!response.ok || !response.headers.get("content-type")?.startsWith("image/")) {
    throw new Error("Photo unavailable");
  }
  const src = URL.createObjectURL(await response.blob());
  img.src = src;
  return () => URL.revokeObjectURL(src);
}
```

## Website walkthrough

1. Browse GET /products with search, category slug, vendor_id, min_price, max_price, min_rating and sort. Sort examples include price_asc, price_desc, name and rating. GET /products/{slug} includes visible siblings when grouped. Change the displayed price, images, stock and product ID on option selection.
2. Load /wishlist/ids for heart icons. POST /wishlist/{product}/move-to-cart returns a cart. After login POST /cart/merge once with guest items and show top-level warnings for skipped or reduced quantities. Replace local cart state with the returned data.
3. Add a saved address. PATCH /addresses/{address}/default sets the default. Preview checkout again whenever address, cart or coupon changes.
4. Disable submit during placement. On a timeout check order history before retrying. After success clear the cart cache and navigate to /account/orders/{id}.

```js
async function preview(productId, addressId, couponCode) {
  const cart = await api("/cart/items", {
    method: "POST", body: { product_id: productId, quantity: 1 }
  });
  if (!cart.data.summary.can_checkout) return { issues: cart.data.items };
  return refreshQuote(addressId, couponCode);
}

async function refreshQuote(addressId, couponCode) {
  const params = new URLSearchParams({ address_id: String(addressId) });
  if (couponCode) params.set("coupon_code", couponCode);
  return (await api("/checkout?" + params)).data;
}

async function placeOrder(quote) {
  if (!quote.can_place_order) throw new Error("Check cart and address");
  return (await api("/orders", { method: "POST", body: {
    address_id: quote.address.id, payment_method: "cod", coupon_code: quote.coupon?.code
  }})).data;
}
```

The Postman order example omits coupon_code. If a coupon was previewed, add the same code to the order body. Render tracking per vendor part. Show cancellation only when can_cancel is true. GET /reviews/eligible lists delivered purchases eligible for reviews. Submit product_id and a rating from 1 to 5. Use /reviews/mine to edit or delete.

**Returns** require a paid, delivered order. Submit one full line per request with order_item_id and reason. Display the amount returned by the server. Track requested, approved, rejected and refunded in GET /returns. Rejection is final. For partial refunds the order can still show paid.

**Invoices** require authorization. Fetch the HTML as a blob on a user action, then display a link to open it. Release the URL when the link is removed. Use the browser print dialog for PDF output. Cancelled orders are excluded.

```js
async function attachInvoice(link, orderId, admin = false) {
  const path = (admin ? "/admin" : "") + "/orders/" + orderId + "/invoice";
  const url = URL.createObjectURL(await api(path, { file: true }));
  link.href = url;
  link.target = "_blank";
  link.rel = "noopener";
  return () => URL.revokeObjectURL(url);
}
```

## Latest arrivals and NEW badges

**Storefront.** Fetch GET /latest-arrivals?per_page=8 without authentication for the homepage. Use data[] for the cards, links and meta for a paginated See all page, and duration_days for optional copy. Hide the section when data is empty. Filter by category slug if needed. The list includes sold-out products, so keep the existing in_stock check for cart buttons.

```js
async function latestArrivals(categorySlug, page = 1) {
  const params = new URLSearchParams({ per_page: "8", page: String(page) });
  if (categorySlug) params.set("category", categorySlug);
  return api("/latest-arrivals?" + params, { auth: false });
}

function productBadge(product) {
  return product.is_new === true ? "NEW" : null;
}
```

Use the same boolean on catalog, detail, selected variant and recommendation cards. Let the server decide expiry. A product created exactly 14 days ago has expired under the default setting. Updating or approving it does not refresh its age.

**Admin settings.** Prefill a numeric field from data.duration_days. Accept integers from 1 to 365, handle 422 fields.duration_days and display the saved value. After saving, invalidate cached product lists, detail pages and arrival queries. Refresh on page revisit so expired badges disappear.

```js
async function readArrivalDays() {
  return (await api("/admin/settings/latest-arrivals")).data.duration_days;
}

async function saveArrivalDays(days) {
  return (await api("/admin/settings/latest-arrivals", {
    method: "PUT", body: { duration_days: Number(days) }
  })).data.duration_days;
}
```

In Postman use Public → Latest arrivals and Admin → Latest arrivals. Changing the duration affects every customer. Test with a staging admin account.

## Recently viewed and recommendations

**Product page.** After a successful detail load, use the selected option's actual ID and slug. Record once per intentional page visit or option selection, never on card renders or prefetch. The public related list also works for guests. Keep suggestions independent of product loading and hide empty sections.

```js
async function onProductOpened(product, isCustomer) {
  const slug = encodeURIComponent(product.slug);
  const [related, recorded] = await Promise.allSettled([
    api("/products/" + slug + "/recommendations?limit=6", { auth: false }),
    isCustomer ? api("/recently-viewed", {
      method: "POST", body: { product_id: product.id }
    }) : Promise.resolve()
  ]);
  return {
    related: related.status === "fulfilled" ? related.value.data : [],
    refreshHistory: isCustomer && recorded.status === "fulfilled"
  };
}

async function removeRecent(productId) {
  await api("/recently-viewed/" + productId, { method: "DELETE" });
}

async function clearHistory() {
  await api("/recently-viewed", { method: "DELETE" });
}
```

**Home and account.** For signed-in customers fetch GET /recently-viewed?limit=12 and GET /recommendations?limit=8 independently. Render data[] as product cards using id, slug, name, image, price and in_stock. History can include out-of-stock products. Suggestions only include available stock. Use product IDs for removal. Confirm before clearing all history. Writes return 204, so skip JSON parsing. Refresh both lists after history changes and refresh suggestions after wishlist changes. Clearing history leaves wishlist-based suggestions active.

**Privacy.** Scope cached lists to the signed-in user and clear on logout. Guest history is optional browser-local state. No guest identifiers or automatic history merge are provided. Guests can use related products without signing in.

**Postman.** Set productId and productSlug from the same public product. Try Public → Recommendations, then sign in as Website and open Customer → Recently viewed and Customer → Recommendations. Record A, B, A and verify A appears once ahead of B. Remove A, clear history and check the empty list.

## Vendor portal

- **Dashboard** uses /vendor/dashboard?range=7d. Plot daily_subtotals by date, show delivered_subtotal and customer_refunds separately, and show low_stock as a current count. These values do not represent payouts.
- **Products** use /vendor/products. Each option is a separate product with the same variant_group, unique SKU, and distinct variant_size or variant_color. Send the group on edits. Use a fresh sku in Postman for each option. New listings require approval.
- **Images** use POST /vendor/products/{product}/images. Append each file under images[] to FormData. Let the browser set the multipart boundary. Choose files manually in Postman. Up to five JPEG, PNG or WebP files per upload, 2 MB each. Limit each file to 12 megapixels and 10,000 pixels per side, eight images per product. HTTP 201 returns data[]. Use each url unchanged in an img element, including legacy URLs. Allow the API origin in your image policy. New images are public WebP files up to 1600 pixels on the longest side. No storage keys or Base64 handling are needed. Postman captures imageId for management and imageUuid for Public → Products → Download product WebP. Refresh product detail after changing the primary image or deleting one.
- **Orders** use /vendor/orders/counts for badges and /vendor/orders/{vendorOrderId} for details. Enable only allowed_next_statuses. Confirm, ship with tracking_number and carrier, then mark delivered. Cancellation requires reason and is available before shipment.
- **Reviews** use /vendor/reviews and PUT or DELETE /vendor/reviews/{review}/reply. PUT takes reply up to 1,000 characters.

## Category controls

Open /admin/categories on the Laravel origin to sign in as a super admin. The page uses the existing bearer API. For a separate panel, load all pages of GET /admin/categories and group by parent_id. PATCH /admin/categories/{category} with only the field being changed, for example {"sort_order":2}, {"is_active":false} or {"is_active":true}. Lower numbers appear first. Use is_active for the switch and is_visible for the storefront status. Hiding a parent preserves each child setting. Refresh the category tree and cached catalog after changes.

## Admin portal

| Screen | Integration |
| --- | --- |
| Dashboard and exports | GET /admin/dashboard and /admin/reports/{sales,products,vendors,customers,coupons,inventory}. Use range=custom with from and to in YYYY-MM-DD, up to 366 days. Inventory is current. JSON reports return data, summary and range. Fetch format=csv as a blob. |
| Vendors and products | Approve or reject pending entries. Send reason on rejection. Use the vendor profile ID for applications. |
| Categories and coupons | Manage /admin/categories and /admin/coupons. Coupon type is percent or fixed. Display server validation for codes and usage limits. |
| Customers | Search /admin/customers with search and is_active=0 or 1. Detail returns data and orders. Confirm before blocking because active tokens are revoked. Reactivation requires a fresh login. |
| Orders and invoices | Use parent ID for payment and invoice. Mark paid after COD collection. For fulfillment select a vendor part and use both IDs. |
| Returns | PATCH /admin/returns/{id} with approved or rejected. After repayment outside the API, record refunded with a unique reference and optional restock. This endpoint records the payment only. |
| Review moderation | PATCH /admin/reviews/{review}/status with published or hidden. Confirm before permanent deletion. |

## Error handling and acceptance checks

- **401** clear the session and request login. **403** show the account, approval or permission message. **404** refresh stale lists. **422** show errors by field and fall back to message, including invalid login. **429** respect Retry-After. For network failures and 5xx, avoid automatic retries of writes.
- Test with separate accounts. Verify a pending vendor cannot enter the portal, two variants retain independent stock, and a second customer cannot open another invoice.
- Complete a COD order, deliver each part, record payment and request one return. Check the refund on the invoice and dashboard. Confirm blocked customers lose access. Use only a disposable test environment.
