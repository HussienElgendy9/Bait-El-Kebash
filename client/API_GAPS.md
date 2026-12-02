# API gaps (store)

Current frontend handoff and API gaps for the store. See the status sections below before using the older gap notes.

## Handoff: changes since the latest GitHub baseline

Compared with `origin/api-2.0` (`6f25ef6`, 2026-12-02). The backend work in this handoff also adds versioned legal documents and records customer consent.

### Backend changes available now

- **Order contact and totals:** orders store `phone_number`, `address`, and `total_price`; `OrderResource` returns `phone_number`, `address`, and `total`. The customer phone is copied from the profile, and checkout may provide an address override. Item prices and line totals come from the server.
- **Order notes:** `POST /api/orders` accepts optional `notes` (up to 1000 characters), the database has a nullable `orders.notes` column, and `OrderResource` returns the notes on order responses.
- **Manual payment:** `POST /api/orders` now requires `payment_method`, either `instapay` or `vodafone_cash`. New orders start as `unpaid`. Customers submit a text transfer reference to `POST /api/orders/{id}/payment-reference`; admins review it with `PATCH /api/admin/orders/{id}/payment` and `payment_status: paid|rejected`. Processing requires paid status. COD is not a supported method.
- **Payment instructions/config:** public `GET /api/site-content` returns payment destination and recipient fields: `instapay_destination`, `instapay_recipient_name`, `vodafone_cash_number`, `vodafone_cash_recipient_name`, and `payment_instructions`.
- **Dynamic brand and hero content:** the same public endpoint returns `settings.brand_name`, `settings.logo_url`, and `hero` fields (`badge_text`, `title`, `subtitle`, `cta_label`, `cta_href`, `image_url`, `show_starting_price`, `is_active`). Super admins edit settings at `POST /api/admin/site-settings` and hero content at `POST /api/admin/hero`.
- **Order payment safeguards:** customers cannot cancel after submitting payment or after it is paid; admins cannot cancel submitted/paid orders without resolving/refunding, and cannot move an unpaid order to processing.
- **Versioned legal documents:** public `GET /api/legal-documents/{slug}` returns the latest published policy as `{ data: { slug, title, version, content, published_at } }`. Available slugs are `terms`, `cancellation-refunds`, and `privacy`. Unpublished policies return 404.
- **Registration consent:** `POST /api/register` requires `accept_terms` and `accept_cancellation_policy` (both accepted) plus `terms_version` and `cancellation_policy_version` (the version numbers shown to the customer). The API compares both against the latest published versions, returns 409 if either changed, and stores the accepted version IDs and timestamps on the user; those values are returned in `user` responses.
- **Checkout consent:** `POST /api/orders` requires `accept_cancellation_policy` and `cancellation_policy_version`. The API checks the submitted version against the latest published cancellation policy, returns 409 if stale, and stores the accepted version ID and timestamp on the order.
- **Legal document administration:** super admins can list/show documents with `GET /api/admin/legal-documents` and `GET /api/admin/legal-documents/{id}`, create a draft with `POST /api/admin/legal-documents/{id}/versions` (`content` required, max 50,000 characters), edit an unpublished draft with `PATCH /api/admin/legal-document-versions/{version}`, and publish it with `POST /api/admin/legal-document-versions/{version}/publish`. Published versions are immutable.

### Frontend work requested

- [ ] Adjust the price-filter formatting on the Products page.
- [ ] Remove the “تحب نقطّعها إزاي؟” cut-preference question from the checkout/order flow.
- [ ] Show the order price in the checkout summary using `order.total`.
- [ ] Replace COD with a payment-method radio choice for InstaPay or Vodafone Cash. Show the destination, recipient name, and instructions for the selected method using `/api/site-content`; submit the chosen method as `payment_method`.
- [ ] Collect order notes and send them as `notes` in `POST /api/orders`.
- [ ] In order views, display the phone number and label the saved `address` as “العنوان” rather than “التوصيل”. Display the chosen payment method and payment status where relevant.
- [ ] Load the logo and hero content dynamically from `/api/site-content` instead of using static assets/text.
- [ ] Add Terms and Cancellation Policy links to customer registration. Load each document from `/api/legal-documents/{slug}`, show its returned content/version, require both checkboxes, and send the matching acceptance booleans and version numbers to `POST /api/register`.
- [ ] Add the Cancellation & Refund Policy link and required checkbox to checkout. Send `accept_cancellation_policy: true` and the version number actually shown to the customer with `POST /api/orders`. If the API returns 409, reload and display the latest policy so the customer can review it again.
- [ ] Add public links/pages for Terms, Cancellation & Refund Policy, and Privacy Policy using the public legal-document endpoint.
- [ ] Fix responsive layouts across the store, especially Products, checkout, and order pages.

Legal acceptance and document API feature tests are included. Run `php artisan test tests/Feature/Api` from `server/` after pulling this handoff; the latest shared run had 88 passing and one failing assertion because the test compared a version number with a stored version-row ID. The assertion has since been corrected, but rerun to confirm. Frontend checklist items remain to be implemented and verified.

| Endpoint | Field / feature | Screen | Store workaround |
|---|---|---|---|
| `GET /products` | `search` filter (admin endpoint has it, public doesn't) | Header search → Listing | Param is sent; results filtered client-side over loaded pages |
| `GET /products` | `sort` (`price_asc`, `price_desc`, `newest`) | Listing (sort select) | Param sent; sorted client-side (server always returns latest first) |
| `GET /products` | `weight_min` / `weight_max` filter | Listing (weight chips) | Weight filter hidden |
| `ProductResource` | `breed`, `weight_min`, `weight_max`, `age` | AnimalCard, Product, Order summary | Optional in `Product` type; UI hides the row when missing |
| `ProductResource` | `images[]` | Product gallery | Carousel falls back to the single `image` |
| `POST /orders` | `cut` | Checkout | Remove the cut-preference UI; it is not part of the requested order flow |
| `POST /orders` | `notes` | Checkout | Backend accepts and stores it; frontend should include it in the request |
| `OrderResource` | `notes` | Orders, Order detail | Returned to the customer who owns the order and to admins |
| `POST /auth/otp/send`, `POST /auth/otp/verify` | Phone + OTP login | Auth | Email/password `POST /login` + `POST /register` in a Card with Tabs |

## Notes
- Laravel paginates products/orders with `{ data, links, meta }`; single resources come wrapped in `{ data }`, while `POST /login`, `/register`, `/orders` return `{ message, user|order }` unwrapped. Auth is Sanctum session cookies (no token). `shared/api/client.ts` unwraps only the single-key `{ data }` case.
- `unit_price` / `price_snapshot` are decimals serialized as strings (`"17800.00"`).
- Products use `image` (a full URL); hero content uses `image_url`.
