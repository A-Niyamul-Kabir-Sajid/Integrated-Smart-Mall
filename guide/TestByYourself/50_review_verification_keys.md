# 50 Review verification keys: issued with every sale, copy and QR code

**Covers:** decision D-028 (EPIC-06 PurchaseVerification, EPIC-07 ReviewsModeration, EPIC-10 ShopOwnerOperations): keys issued automatically when an order is handed over and when a counter sale is recorded, stock taken out with the sale, the buyer's copy of the key, **Copy**, the QR code, a new key for a lost one, walk-in keys
**Automated tests:** `tests/Feature/Modules/ShopOwnerOperations/SaleAndReceiptTest.php`, `.../OrderWorkflowTest.php`, `.../OrderServiceTest.php`, `tests/Feature/Modules/PurchaseVerification/ReviewKeyLifecycleTest.php`, `tests/Unit/Core/QrCodeGeneratorTest.php`
**Needs:** nothing else; this file is self-contained
**Time:** about 35 minutes

## What you are proving

Whenever a product is sold, the shop's stock goes down and each sold product gets a **review verification key** without anyone asking for one. This is true when a customer collects an order and when staff record a sale at the counter. The key can be copied or scanned as a QR code. The QR code opens the product's review page with the key already filled in. A key verifies one review once. A customer's key belongs to their account, while a walk-in key goes to whoever uses it first. Staff can replace a lost key, and a sale that exceeds the stock is refused as a whole.

## Setup

1. Docker Desktop running; in the project folder `docker compose up -d`.
2. `php artisan migrate:fresh --seed` (clean demo database; **deletes local data**).
3. `npm run build`.
4. `php artisan serve` and keep it running (<http://127.0.0.1:8000>).
5. `php artisan tinker guide/TestByYourself/scripts/show-links.php`. Keep two things:
   - from the **SHOPS** block, Cafe Brew's `workspace` URL without the trailing `/catalogue`, as `CAFE_WS` (`http://127.0.0.1:8000/workspace/shops/<id>`);
   - from the **LISTINGS** block, the review-page URLs of `Cafe Brew | Cold Coffee (Regular)` as `COFFEE_PAGE`, `Cafe Brew | Butter Croissant (One piece)` as `CROISSANT_PAGE` and `Cafe Brew | Espresso (Single shot)` as `ESPRESSO_PAGE` (each `http://127.0.0.1:8000/malls/niagara-city-mall/listings/<id>/reviews`).

PHP too old (">= 8.4.1" error)? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

Accounts (password `password`), sign in at <http://127.0.0.1:8000/login>; use a separate private window per account:

| Short | Account | Role |
|---|---|---|
| C | `customer@demo.test` | Customer with an account |
| X | `test@example.com` | A second customer, also the walk-in buyer |
| S | `staff@demo.test` | Cafe Brew cashier (records sales, hands over orders) |
| O | `owner@demo.test` | Cafe Brew owner (counts stock) |

### Create the data this file needs

As O, set known stock levels. Open `CAFE_WS`/stock, then **Manage** on each product below. Under **Count the shelf**, enter the number with reason `Guide 50` and press **Save the count**. If the page already shows that number, skip it.

| Product | Counted |
|---|---|
| Cold Coffee (Regular) | `5` |
| Butter Croissant (One piece) | `10` |
| Espresso (Single shot) | `10` |

## Steps

### 1. The sale form shows the stock (S)

1. As S open `CAFE_WS`/sales/create (**Record a sale**).

**Expect:** the intro says stock goes down, a receipt is issued and each product gets a review key. The column **In stock** shows `5` for Cold Coffee (Regular) and `10` for the croissant and the espresso. In the Cold Coffee quantity box, the arrow stops at 5. If you type `6` and submit, the browser refuses before anything is sent.

### 2. Record a sale for a customer: keys appear once (S)

1. Still on the form: **Customer email or mobile** `customer@demo.test`; quantity `2` for Cold Coffee (Regular) and `1` for Butter Croissant; leave the rest at 0; **Record the sale**.

**Expect:**
- The message `The sale was recorded and stock was updated. Give the customer the review keys below now.`
- A yellow box **Review verification keys (shown only now)** with one panel per product. Each panel has the product name, a key `ismv_` + 43 characters, a **Copy** button, a QR code, `Use it once, by <date 90 days from today>.` and `Scanning the QR code opens the review page with the key filled in.`
- The box says the customer also finds the keys in their purchases.
- The table's **Review key** column says `Ready to use` and `until <date>` for both lines, with a **New key** button.
- At `CAFE_WS`/stock, Cold Coffee (Regular) shows `3` and Butter Croissant shows `9`.

2. Click **Copy** on the Cold Coffee panel, then paste into Notepad.

**Expect:** the button reads `Copied` for about two seconds. The pasted text is exactly the key shown.

3. Scan the Cold Coffee QR code with a phone camera (or any QR reader).

**Expect:** the reader shows a link that starts with `COFFEE_PAGE` and ends with `#review-key=ismv_...`, and the key matches. The link opens only on this computer unless the app is served on your network (see "If something looks wrong").

4. Reload the sale page.

**Expect:** the yellow box and both keys are gone; staff see a key only once. The **Review key** column still says `Ready to use`.

### 3. The customer finds the keys in the account (C)

1. As C open <http://127.0.0.1:8000/account/purchases> and open the Cafe Brew sale from today.

**Expect:** the receipt is followed by **Review verification keys**: one panel each for Cold Coffee (Regular) and Butter Croissant, with the same keys S saw, **Copy**, a QR code, the expiry date and the link **Write a review with this key**.

2. Right-click **Write a review with this key** on the Butter Croissant panel, choose **Copy link address**, and keep it as `CROISSANT_LINK`.

### 4. Use a key through its link (C)

1. On the Cold Coffee panel click **Write a review with this key**.

**Expect:** the Cold Coffee review page opens and the address bar shows `COFFEE_PAGE` without the `#review-key=` part. A highlighted notice says `Your review verification key is filled in...`, and the field **Review verification key (optional)** holds the key.

2. Choose 5 stars, write `Smooth and cold, collected in two minutes.` and press **Publish review**.

**Expect:** the review shows the **Verified purchase** badge.

3. Open the purchase again (<http://127.0.0.1:8000/account/purchases>, the Cafe Brew sale).

**Expect:** the Cold Coffee line now says `Used for a review` and its key is not shown any more. The croissant key is still there.

### 5. The link survives signing in (C)

1. Sign out (C), then open `CROISSANT_LINK` in the same browser tab.

**Expect:** the page asks you to sign in, and a highlighted notice says you opened it with a review verification key. The address bar no longer shows the key.

2. Sign in as C in the same tab, then open `CROISSANT_PAGE` in that tab.

**Expect:** the **Review verification key (optional)** field already holds the croissant key. Do not publish yet.

### 6. A customer's key works only for that customer (X)

1. As X open `CROISSANT_PAGE`, choose 4 stars, write `Trying somebody else's key.`, paste the croissant key and press **Publish review**.

**Expect:** refused with `This review key is not valid.` and no review is saved for X.

### 7. Replace a lost key (S, C)

1. As S open today's customer sale from `CAFE_WS`/sales and press **New key** on Butter Croissant.

**Expect:** the message says a new review key was issued and any earlier key of this line no longer works. A yellow box shows the new key once, with **Copy** and a QR code. The Cold Coffee line says `Used for a review` and has **no** **New key** button.

2. As C reload `CROISSANT_PAGE` (it still holds the old key from step 5) and publish a review with it.

**Expect:** refused with `This review key is not valid.`

3. As C open the purchase again.

**Expect:** the croissant panel shows the new key. Publish the croissant review with it: it gets the **Verified purchase** badge.

### 8. A walk-in sale gets a key anyone can use once (S, X, C)

1. As S record a sale with the customer field empty and quantity `1` for Espresso (Single shot).

**Expect:** the key is shown once with the warning `This is a walk-in sale: whoever presents a key first can use it, so give it only to the buyer.` Click **Copy**.

2. As X open `ESPRESSO_PAGE`, write a 5-star review with the key and publish it.

**Expect:** **Verified purchase** on X's review.

3. As C open `ESPRESSO_PAGE` and publish a review with the same key.

**Expect:** refused with `This review key has already been used.` and no review is saved for C.

### 9. A customer's order: the key arrives at handover (C, S)

1. As C open <http://127.0.0.1:8000/malls/niagara-city-mall/shops/cafe-brew>, click **Order from this shop**, enter quantity `1` for Cold Coffee (Regular), choose **Order ahead and collect** and a time about 3 hours from now, then press **Send order**. Note the pickup code.
2. As S open the order from `CAFE_WS`/orders, press **Accept**, enter the pickup code and press **Hand over and record the sale**.

**Expect:** the message `The goods were handed over and the sale was recorded. The customer finds the review keys in their account.` Cold Coffee (Regular) stock goes from `3` to `2`.

3. As C open the order page.

**Expect:** a highlighted box with **Open your receipt**, which says the review verification keys are there. The receipt shows a new Cold Coffee key with **Copy** and a QR code. The notification `Order collected` says the receipt and review keys are in your account and links to that receipt.

### 10. Too little stock refuses the whole sale (S, O)

1. As S open `CAFE_WS`/sales/create and enter quantity `2` for Cold Coffee (Regular) with an empty customer. Do not submit yet.
2. In O's window count Cold Coffee (Regular) to `1` with reason `Dropped a cup`.
3. Back in S's window press **Record the sale**.

**Expect:** refused with `Cold Coffee - Regular has only 1 in stock.` No sale is listed at `CAFE_WS`/sales, no key is shown and stock stays `1`.

### 11. Voiding a sale stops its keys (S, C)

1. As S open the walk-in espresso sale from step 8. Under **Entered by mistake? Reason for voiding** enter `Rung up twice` and press **Void the sale**.

**Expect:** the status is `Voided`, Espresso stock goes back up by 1 and the line says `Used for a review` (the key was already used). On `ESPRESSO_PAGE` X's review no longer has the **Verified purchase** badge, because its sale was voided.

2. Record a new walk-in sale of 1 Butter Croissant, copy its key, then void that sale with reason `Wrong product`.

**Expect:** the line says `Sale voided or refunded` and has no **New key** button. As X, publishing a croissant review with that key is refused with `The sale behind this review key was voided or refunded.`

### 12. Bangla (C)

1. As C switch the language to **Bangla** with the language switch in the header and open the purchase page from step 3.

**Expect:** the section reads `রিভিউ যাচাই কী` and the button reads `কপি করুন`. Switch back to English afterwards.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| X | C's purchase page URL (copy it from C's window) | 404 |
| Signed out | <http://127.0.0.1:8000/account/purchases> | Redirect to sign in |
| C | `CAFE_WS`/sales | 403 |
| X | C's croissant key on `CROISSANT_PAGE` | `This review key is not valid.`, nothing saved |
| C | a walk-in key X already used | `This review key has already been used.` |
| S | **New key** on a used key or a voided sale | No button; a forged request is refused |
| S | a sale beyond the stock | Refused, no sale, no key, stock unchanged |
| S | reload the sale page after recording | The keys are not shown again |

## If something looks wrong

- **Copy** shows nothing: on `http://<computer-ip>:8000` (not `127.0.0.1`) the browser has no clipboard access; the key is selected instead, press Ctrl+C.
- The phone cannot open the scanned link: the link points at `http://127.0.0.1:8000`, which is the phone itself. To try it on a phone, set `APP_URL=http://<computer-ip>:8000` in `.env`, run `php artisan config:clear` and `php artisan serve --host=0.0.0.0`, then record a new sale.
- The QR code or the panels look unstyled: run `npm run build`.
- 429 Too Many Requests on the review page: review submissions are limited per minute; wait one minute.
- A customer sees `Ask the shop for a new key.`: the kept copy cannot be read (for example after the application key changed). Staff press **New key** on that line.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
