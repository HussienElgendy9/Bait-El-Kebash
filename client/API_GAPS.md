# API gaps (store)

Current frontend handoff and API gaps for the store. See the status sections below before using the older gap notes.

## Handoff: changes since the latest GitHub baseline

Compared with `origin/api-2.0` (`10cbbd5`, 2026-11-09). The local backend branch is based on that commit and now includes the following additions for the frontend.

### Backend changes available now

- **Order contact and totals:** orders store `phone_number`, `address`, and `total_price`; `OrderResource` returns `phone_number`, `address`, and `total`. The customer phone is copied from the profile, and checkout may provide an address override. Item prices and line totals come from the server.
- **Order notes:** `POST /api/orders` accepts optional `notes` (up to 1000 characters), and the database has a nullable `orders.notes` column. `OrderResource` does not currently return `notes`, so it can be submitted and stored but is not yet available on order detail/admin responses.
- **Manual payment:** `POST /api/orders` now requires `payment_method`, either `instapay` or `vodafone_cash`. New orders start as `unpaid`. Customers submit a text transfer reference to `POST /api/orders/{id}/payment-reference`; admins review it with `PATCH /api/admin/orders/{id}/payment` and `payment_status: paid|rejected`. Processing requires paid status. COD is not a supported method.
- **Payment instructions/config:** public `GET /api/site-content` returns payment destination and recipient fields: `instapay_destination`, `instapay_recipient_name`, `vodafone_cash_number`, `vodafone_cash_recipient_name`, and `payment_instructions`.
- **Dynamic brand and hero content:** the same public endpoint returns `settings.brand_name`, `settings.logo_url`, and `hero` fields (`badge_text`, `title`, `subtitle`, `cta_label`, `cta_href`, `image_url`, `show_starting_price`, `is_active`). Super admins edit settings at `POST /api/admin/site-settings` and hero content at `POST /api/admin/hero`.
- **Order payment safeguards:** customers cannot cancel after submitting payment or after it is paid; admins cannot cancel submitted/paid orders without resolving/refunding, and cannot move an unpaid order to processing.

### Frontend work requested

- [ ] Adjust the price-filter formatting on the Products page.
- [ ] Remove the “تحب نقطّعها إزاي؟” cut-preference question from the checkout/order flow.
- [ ] Show the order price in the checkout summary using `order.total`.
- [ ] Replace COD with a payment-method radio choice for InstaPay or Vodafone Cash. Show the destination, recipient name, and instructions for the selected method using `/api/site-content`; submit the chosen method as `payment_method`.
- [ ] Collect order notes and send them as `notes` in `POST /api/orders`.
- [ ] In order views, display the phone number and label the saved `address` as “العنوان” rather than “التوصيل”. Display the chosen payment method and payment status where relevant.
- [ ] Load the logo and hero content dynamically from `/api/site-content` instead of using static assets/text.
- [ ] Fix responsive layouts across the store, especially Products, checkout, and order pages.

### Backend contract still needed for the requested UI

- **Notes on order views:** notes are persisted but omitted from `OrderResource`; expose them there before expecting them to appear in customer or admin order details.

The current API test run reported **80 passed (316 assertions)**. This verifies the backend behaviors listed above, not the frontend checklist.

| Endpoint | Field / feature | Screen | Store workaround |
|---|---|---|---|
| `GET /products` | `search` filter (admin endpoint has it, public doesn't) | Header search → Listing | Param is sent; results filtered client-side over loaded pages |
| `GET /products` | `sort` (`price_asc`, `price_desc`, `newest`) | Listing (sort select) | Param sent; sorted client-side (server always returns latest first) |
| `GET /products` | `weight_min` / `weight_max` filter | Listing (weight chips) | Weight filter hidden |
| `ProductResource` | `breed`, `weight_min`, `weight_max`, `age` | AnimalCard, Product, Order summary | Optional in `Product` type; UI hides the row when missing |
| `ProductResource` | `images[]` | Product gallery | Carousel falls back to the single `image` |
| `POST /orders` | `cut` | Checkout | Remove the cut-preference UI; it is not part of the requested order flow |
| `POST /orders` | `notes` | Checkout | Backend accepts and stores it; frontend should include it in the request |
| `OrderResource` | `notes` | Orders, Order detail | Notes are stored but not returned |
| `POST /auth/otp/send`, `POST /auth/otp/verify` | Phone + OTP login | Auth | Email/password `POST /login` + `POST /register` in a Card with Tabs |

## Notes
- Laravel paginates products/orders with `{ data, links, meta }`; single resources come wrapped in `{ data }`, while `POST /login`, `/register`, `/orders` return `{ message, user|order }` unwrapped. Auth is Sanctum session cookies (no token). `shared/api/client.ts` unwraps only the single-key `{ data }` case.
- `unit_price` / `price_snapshot` are decimals serialized as strings (`"17800.00"`).
- Products use `image` (a full URL); hero content uses `image_url`.
