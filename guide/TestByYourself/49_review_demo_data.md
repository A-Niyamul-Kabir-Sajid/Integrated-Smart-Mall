# 49 Review system on seeded demonstration data

**Covers:** EPIC-07 (ReviewsModeration; reporters on the desk: ISM-82, D-034), EPIC-06 (PurchaseVerification badge), EPIC-12 rating trend (AnalyticsReports), EPIC-16 demo data; Jira ISM-200 (removed badge) / ISM-201 (rating trend check) / ISM-202 (review demo data); seeder `database/seeders/DemoReviewsSeeder.php`
**Automated tests:** `tests/Feature/Modules/ReviewsModeration/DemoReviewsSeederTest.php`, `tests/Feature/Modules/AnalyticsReports/RatingTrendTest.php`, `tests/Feature/Modules/ReviewsModeration/CustomerReviewPagesTest.php` (revoked badge), `tests/Feature/Modules/ReviewsModeration/ReviewServiceTest.php` (revoked badge), `tests/Feature/Modules/AnalyticsReports/DemoSalesHistoryTest.php`
**Needs:** nothing else; this file is self-contained (the seeder creates every review, sale, code, reply, report and decision it uses)
**Time:** about 30 minutes

## What you are proving

Every state of the review system can be seen at once without typing reviews first: verified and unverified reviews, a badge taken away by a refund and one by a moderator, shop replies (one removed again), open reports, a hidden review, a hidden-then-restored review, a dismissed report, a withdrawn review, and reviews inside and outside the 30-day edit window. The ratings also feed the dashboards' rating trend, which must show the built-in Cafe Brew decline and nothing invented.

## Setup

1. Docker Desktop running; in the project folder `docker compose up -d`.
2. `php artisan migrate:fresh --seed` (clean demo database; **deletes local data**). To add only the review data to a demo database you want to keep, run `php artisan db:seed --class=DemoReviewsSeeder` instead (it needs the demo mall and accounts; run `php artisan db:seed --class=DemoSalesHistorySeeder` before it if you also want the simulated Cafe Brew shop reviews and replies).
3. `npm run build`.
4. `php artisan serve` and keep it running (<http://127.0.0.1:8000>).
5. Print the links: `php artisan tinker guide/TestByYourself/scripts/show-links.php`. Keep:
   - from **MALL**: `Moderation desk` (`DESK`) and `Sales and performance` (`MALL_ANALYTICS`);
   - from **SHOPS**, Cafe Brew: `review inbox` (`CAFE_INBOX`) and `sales and performance` (`CAFE_INSIGHTS`); Fresh Mart: `review inbox` (`FRESH_INBOX`);
   - from **LISTINGS**: Cafe Brew Cold Coffee (Regular) (`COLD_REGULAR`), Cafe Brew Cold Coffee (Large) (`COLD_LARGE`), Cafe Brew Butter Croissant (One piece) (`CROISSANT`), Gadget Hub Wireless Earbuds (White) (`EARBUDS_WHITE`).

PHP too old (">= 8.4.1" error)? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

Accounts (password `password`), sign in at <http://127.0.0.1:8000/login>:

| Account | Role in this file |
|---|---|
| `rv.amina@sim.demo.test` | Simulated customer with a verified review, an editable review, a withdrawn review and a hidden review |
| `rv.bilal@sim.demo.test` | Simulated customer whose badge a refund removed; one review past the edit window |
| `rv.chitra@sim.demo.test` | Simulated customer whose badge a moderator removed |
| `owner@demo.test`, `staff@demo.test` | Cafe Brew staff (review inbox) |
| `mall.admin@demo.test` | Moderation desk and mall analytics |
| `customer@demo.test` | A real customer used to report a review |

### What the seeder created

| Where | Review | State |
|---|---|---|
| Cafe Brew, Cold Coffee (Regular) | Amina, 5 stars, "Smooth and not too sweet…" | **Verified** (sale SIM-RV-01 and its purchase code), shop reply |
| Cafe Brew, Cold Coffee (Regular) | Esha, 4 stars, "Good coffee, but the queue was long." | Unverified |
| Cafe Brew, Espresso | Bilal, 4 stars | **Verified**, not answered |
| Cafe Brew, Cold Coffee (Large) | Bilal, 2 stars, "Mostly ice…" | Was verified; **sale refunded, badge revoked**; manager's reply |
| Cafe Brew, Butter Croissant | Chitra, 5 stars | Was verified; **badge removed by a moderator** |
| Cafe Brew shop reviews | 12 simulated reviewers (from the sales history) | 4 answered (3 by the owner, 1 by staff), 1 reply removed again |
| Fresh Mart shop | Amina, 4 stars, written 3 days ago | Published, **inside the edit window** |
| Fresh Mart shop | Dev, 1 star, "Cheap phones on my page…" | **2 open reports** (spam; other) |
| Gadget Hub shop | Amina, 1 star, "The staff are liars and cheats…" | Reported for abuse, **hidden** by the mall |
| Gadget Hub, Wireless Earbuds (White) | Esha, 2 stars | **1 open report** (conflict of interest) |
| Phone Fix shop | Bilal, 1 star, "Half-price screen repairs at my stall upstairs…" | **2 open reports** (spam with no explanation; other) |
| Food Court shop | Chitra, 2 stars, "The counter staff shouted at me…" | **1 open report** (abusive, no explanation) |
| Shoilo shop | Esha, 5 stars, "Best shop in the mall… My uncle runs it." | **1 open report** (conflict of interest) |
| Book Nook shop | Esha, 2 stars | **Hidden, then restored** (two decisions in the history) |
| Pharma Care shop | Dev, 5 stars | Report **dismissed** |
| Juice Corner shop | Amina, 3 stars | **Withdrawn** by the author |
| Style Avenue shop | Bilal, 4 stars, written 45 days ago | Published, **edit window closed** |
| Mineral Water, Mango Juice, Chicken Burger, Cotton T-Shirt, USB-C Charger (two shops) | 13 reviews by `rv.shopper01`–`06` | Product ratings |

All of it comes from accounts at `sim.demo.test`, so reports count it as simulated. Reviews used for moderation are dated more than 120 days ago, so they do not change the rating trends.

## Steps

### 1. Product reviews and the verified filter (signed out)

1. Signed out, open `COLD_REGULAR`.

**Expect:** summary **4.5**, **2 reviews**, **1 verified purchase**. Amina's review has the **Verified purchase** badge and below it "Reply from Cafe Brew: Thank you, Amina! See you again soon." Esha's review has no badge.

2. Open `COLD_REGULAR?verified=1` (press **Verified purchases**).

**Expect:** only Amina's review.

3. Open `COLD_LARGE` and `CROISSANT`.

**Expect:** each shows its review without a badge, and the summary mentions no verified purchase; the Cold Coffee (Large) review shows the manager's reply.

### 2. A customer's own reviews in every state

1. Sign in as `rv.amina@sim.demo.test`, open <http://127.0.0.1:8000/account/reviews>.

**Expect:** four reviews, newest first:
- Fresh Mart: **Published**, with **Withdraw**.
- Juice Corner: **Withdrawn**, no Withdraw button.
- Cold Coffee · Regular (Cafe Brew): **Verified purchase**, the shop's reply, **Published**, with **Withdraw**.
- Gadget Hub: **Hidden by a moderator**, no Withdraw button.

2. Open <http://127.0.0.1:8000/malls/niagara-city-mall/shops/fresh-mart/reviews>.

**Expect:** "Your review" form filled in, "You can edit this review until …" (a date 27 days from today), **Update review**. Change the stars to 5 and press **Update review**: the same review changes and the summary average rises.

3. Open <http://127.0.0.1:8000/malls/niagara-city-mall/shops/gadget-hub/reviews>.

**Expect:** "A moderator hid your review, so it cannot be changed." No form. The review is not in the public list.

4. Open `COLD_REGULAR`.

**Expect:** "You can no longer edit this review, but you can withdraw it from your reviews page." (written 135 days ago). No **Report this review** under your own review; there is one under Esha's.

5. Open <http://127.0.0.1:8000/malls/niagara-city-mall/shops/juice-corner/reviews>, write 4 stars and a body of 10+ characters, press the submit button.

**Expect:** accepted; the withdrawn review comes back as Published (same record). Because it was first written 40 days ago, the page then says you can no longer edit it (current policy, see `update.md`).

### 3. Badges taken away

1. Sign out, sign in as `rv.bilal@sim.demo.test`, open `COLD_LARGE`.

**Expect:** no badge; the text "The verified-purchase badge of this review was removed, so it cannot be verified again."; **no** "Bought it? Verify your purchase with your review verification key" box. (The sale SIM-RV-03 was refunded.)

2. Open <http://127.0.0.1:8000/malls/niagara-city-mall/shops/style-avenue/reviews>.

**Expect:** "You can no longer edit this review, but you can withdraw it from your reviews page." (written 45 days ago).

3. Sign out, sign in as `rv.chitra@sim.demo.test`, open `CROISSANT`.

**Expect:** the same "badge … was removed" text and no verify box (a moderator removed it).

### 4. The shop's review inbox

1. Sign out, sign in as `owner@demo.test`, open `CAFE_INBOX`.

**Expect:** **17** reviews on two pages (12 shop reviews, 5 product reviews), newest first, labelled "Shop review" or by product, with the **Verified purchase** badge on Amina's Cold Coffee and Bilal's Espresso reviews. Four shop reviews and two product reviews show the reply text with **Save reply** and **Remove reply**.

2. Press **Not answered yet**.

**Expect:** **11** reviews. One of them is the simulated reviewer whose reply the shop removed: it can be answered again.

3. Reply to Bilal's Espresso review: `Thanks, Bilal, we will look at the price.`, **Post reply**.

**Expect:** the reply shows in the inbox and on the Espresso review page; the Not answered list drops to 10.

### 5. The moderation desk

1. Sign out, sign in as `mall.admin@demo.test`, open `DESK`.

**Expect:** **Reported reviews** lists first Dev's review, headed "Fresh Mart · Shop review" with one star of five and "Review by Dev Sarkar (simulated)", then "2 open reports" as two separate items: "Reported by Bilal Hossain (simulated)" with "Reason: Spam or advertising" and "“Advertising another business.”", and "Reported by Chitra Das (simulated)" with "Reason: Something else" and "“This is an advert, not a review of the shop.”". Second is Bilal's "Phone Fix · Shop review" with "2 open reports": "Reported by Amina Rahman (simulated)" with "Reason: Spam or advertising" and **no** explanation line, and "Reported by Esha Khan (simulated)" with "Reason: Something else" and "“Not a review of Phone Fix: it sends people to another stall.”". Then the reviews with one report, oldest first: Esha's "Gadget Hub · Wireless Earbuds (White) · Product review" ("Reported by Dev Sarkar (simulated)", "Reason: Conflict of interest"), Chitra's "Food Court · Shop review" ("Reported by Dev Sarkar (simulated)", "Reason: Abusive or offensive", no explanation) and Esha's "Shoilo · Shop review" ("Reported by Amina Rahman (simulated)", "Reason: Conflict of interest", "“The reviewer says the owner is her uncle.”"). No email address appears, and Dev is never shown as a reporter of his own review. Reporters are named only on this desk: the public Fresh Mart reviews page <http://127.0.0.1:8000/malls/niagara-city-mall/shops/fresh-mart/reviews> shows none of their names or reasons.

2. Press **Hidden reviews**.

**Expect:** Amina's Gadget Hub review with **Restore review** and "Moderation history (1)": a hide with the reason "Personal abuse against staff breaks the review rules."

3. Back on **Reported reviews**, write a reason on Dev's Fresh Mart review and press **Hide review**.

**Expect:** it moves to Hidden reviews; <http://127.0.0.1:8000/malls/niagara-city-mall/shops/fresh-mart/reviews> drops from 14 to 13 reviews and the average rises from 3.2 to 3.4 (from 3.3 to 3.5 if you changed Amina's review to 5 stars in step 2).

4. On the earbuds review write a reason and press **Dismiss reports**.

**Expect:** the Reported list is empty; `EARBUDS_WHITE` still shows the review.

### 6. History of decisions that left the queues

The desk lists only reported and hidden reviews, so a restored review or a dismissed report is not on it. To see their history:

1. Sign out, sign in as `customer@demo.test`, open <http://127.0.0.1:8000/malls/niagara-city-mall/shops/book-nook/reviews>, open **Report this review** under Esha's review, reason **Other**, details `Checking the history.`, **Send report**.
2. Sign in as `mall.admin@demo.test`, open `DESK`.

**Expect:** Esha's Book Nook review with "Moderation history (2)": **hide** ("Simulated case: hidden during a spam sweep.") then **restore** ("Checked again: …"), each with the status before and after and the actor Mall Admin.

### 7. The rating trend uses these reviews correctly

1. Sign in as `owner@demo.test`, open `CAFE_INSIGHTS`.

**Expect:** "Rating trend over the last 120 days: -0.82 stars per 30 days (p < 0.001, 12 reviews). This is unlikely to be chance." The sales history builds Cafe Brew's shop ratings on a line falling 0.93 stars per 30 days, and the estimate is close to it. The product reviews of this file are older than 120 days, so they are not in the trend. The page says part of the data is simulated.

2. Sign in as `mall.admin@demo.test`, open `MALL_ANALYTICS`.

**Expect:** a **Cafe Brew** flag "Ratings fall by 0.82 stars per 30 days (p < 0.001, 12 reviews in the last 120 days)". No other shop has a rating-decline flag.

### 8. Seeding again

1. In the project folder run `php artisan db:seed --class=DemoReviewsSeeder`.

**Expect:** everything in this file is back as described in "What the seeder created" (your replies, reports and decisions on simulated reviews are gone, the Fresh Mart spam review is reported again). Reviews written by real accounts such as `customer@demo.test`, and their replies, are untouched.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| `rv.bilal@sim.demo.test` | POST a purchase code to `/reviews/<Cold Coffee Large review id>/verify` (the id is in `show-links.php` under REVIEWS THAT EXIST; use curl or edit a form's action in F12) | Error: "The verified-purchase badge of this review was removed, so it cannot be verified again." Nothing changes and the code is not used up |
| `rv.amina@sim.demo.test` | Report your own review | No report option; a forged POST is refused |
| `rv.amina@sim.demo.test` | `CAFE_INBOX` or `DESK` | 403 |
| `owner@demo.test` | `FRESH_INBOX` (another shop) | 403 |
| `owner@demo.test`, `customer@demo.test` | `DESK` | 403 |
| `mall.admin@demo.test` | **Hide review** or **Dismiss reports** with an empty reason | Refused, nothing changes |

## If something looks wrong

- No `rv.` accounts or no reviews: the seeder needs the demo mall and accounts. Run `php artisan migrate:fresh --seed`, or `php artisan db:seed --class=DemoReviewsSeeder` on a database that already has them.
- `php artisan db:seed --class=DemoSalesHistorySeeder` alone removes this file's review data (it replaces all simulated reviews); run `DemoReviewsSeeder` again afterwards.
- Numbers off by one after you tried the steps: seed again (step 8) to start from the described state.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
