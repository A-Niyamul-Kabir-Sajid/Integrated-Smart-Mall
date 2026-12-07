# 12 Reporting a review and the moderation desk

**Covers:** EPIC-07 ISM-80, ISM-82 (ReviewsModeration; reporters on the desk: D-034)
**Automated tests:** `tests/Feature/Modules/ReviewsModeration/ModerationPagesTest.php`, `.../ReportAndModerationServiceTest.php`, `.../RatingSummaryTest.php`
**Needs:** nothing else; this file is self-contained (it creates its own reviews and second customer)
**Time:** about 30 minutes

## What you are proving

A customer can report someone else's review; the mall administrator decides with a written reason; every decision is recorded and changes the rating summary at once. The desk tells the moderator which shop or product is reviewed, who wrote the review (**Review by**) and, for each report separately, who reported it (**Reported by**), when and why. Reporters are named only on the desk, never on public pages, to the author or to the shop.

## Setup

1. Docker Desktop running; in the project folder `docker compose up -d`.
2. `php artisan migrate:fresh --seed` (clean demo database; **deletes local data**).
3. `npm run build`.
4. `php artisan serve` and keep it running.
5. Print the links: `php artisan tinker guide/TestByYourself/scripts/show-links.php`. From **MALL** keep the `Moderation desk` URL (`http://127.0.0.1:8000/admin/malls/<mall id>/moderation`, called `DESK`).

PHP too old? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

Accounts (password `password`), sign in at <http://127.0.0.1:8000/login>: `customer@demo.test`, `mall.admin@demo.test`, `owner@demo.test`.

### Create the second customer

1. Open <http://127.0.0.1:8000/register>, Full name `Second Customer`, Email `second@demo.test`, Password `Passw0rdTest` twice, **Create account**, then **Sign out**.

### Create the reviews to moderate

1. Issue a purchase code (a helper plays the seller):

   ```powershell
   $env:PRODUCT = 'Cold Coffee'; $env:OPTION = 'Regular'
   php artisan tinker guide/TestByYourself/scripts/issue-purchase-code.php
   ```

   Keep the printed `Review page` (`REVIEW_PAGE`) and `Purchase code`.
2. Sign in as `customer@demo.test`. Open `REVIEW_PAGE`, choose 1 star, body `Terrible, do not buy this at all.`, paste the code, **Publish review**. It is a **verified** review.
3. Open <http://127.0.0.1:8000/malls/niagara-city-mall/shops/cafe-brew/reviews>, choose 2 stars, body `Rude service and a long wait.`, **Publish review** (an unverified shop review). Sign out.

## Steps

### 1. Report a review

1. Sign in as `second@demo.test`, open `REVIEW_PAGE`.
2. Under the customer's review open **Report this review**, choose **Abusive or offensive**, details `Insults the staff.`, press **Send report**.

**Expect:** a confirmation message.

3. Report the same review again.

**Expect:** refused: one report per person per review.

4. Also report the shop review at <http://127.0.0.1:8000/malls/niagara-city-mall/shops/cafe-brew/reviews>: reason **Spam or advertising**, leave the details **empty**, **Send report**. Sign out.
5. Sign in as `customer@demo.test` and open your own review.

**Expect:** no **Report this review** option on your own review. Sign out.

6. Signed out, look at `REVIEW_PAGE`.

**Expect:** no report option for guests.

### 2. Open the desk

1. Sign in as `mall.admin@demo.test`, open <http://127.0.0.1:8000/account> and press **Review moderation** under "Malls you administer". (Or open `DESK`.)

**Expect:** the page **Review moderation** with queues **Reported reviews** and **Hidden reviews**, and **Moderation history**. The note says "Reporters’ names are shown only here, to the mall’s moderators. Every decision needs a reason and is kept in the review history."

2. Find the reported reviews.

**Expect:** yours are the ones by `customer@demo.test` (the demonstration data adds its own: see step 3). Each card reads, top to bottom:

- The Cold Coffee one: "Cafe Brew · Cold Coffee (Regular) · Product review", one filled star of five, and **Verified purchase**; the shop one: "Cafe Brew · Shop review", two stars, no **Verified purchase**.
- "Review by" the customer's name and the date, then the review text in quotes.
- "1 open report", then the report as its own item: "Reported by Second Customer · <today>", "Reason: Abusive or offensive" and "“Insults the staff.”" on the Cold Coffee card; "Reported by Second Customer · <today>" and "Reason: Spam or advertising" with **no** explanation line on the shop card.
- **Reason for your decision**, **Hide review**, **Dismiss reports**.

**Must not appear:** any email address or account id; the author named as a reporter.

3. The demonstration data's Fresh Mart review (seeded, so your own reports do not change it).

**Expect:** "Fresh Mart · Shop review" with one star of five, "Review by Dev Sarkar (simulated) · <date>" (140 days before you seeded), "“Cheap phones on my page, message me for deals!!!”", "2 open reports", then two separate items: "Reported by Bilal Hossain (simulated)" with "Reason: Spam or advertising" and "“Advertising another business.”", and "Reported by Chitra Das (simulated)" with "Reason: Something else" and "“This is an advert, not a review of the shop.”". Each name sits with its own reason and explanation. Next comes the seeded "Phone Fix · Shop review" with 2 open reports, one of them ("Reported by Amina Rahman (simulated)", "Reason: Spam or advertising") with no explanation line. The Gadget Hub "Wireless Earbuds (White) · Product review" card has 1 open report by Dev Sarkar (simulated) for "Conflict of interest"; Food Court and Shoilo have one report each. Amina Rahman's Gadget Hub review is under **Hidden reviews**; file 49 uses these.

4. Switch the browser to a 390 px phone width (DevTools device toolbar) and look at the same cards.

**Expect:** nothing is cut off or overlaps: the heading line wraps, each report is still its own block with name, date, reason and explanation together, and the buttons wrap below the reason box.

5. Click **বাং** in the top bar.

**Expect:** "রিপোর্ট করেছেন", "কারণ:", "খোলা রিপোর্ট", "দোকানের রিভিউ", "আপনার সিদ্ধান্তের কারণ", **রিভিউ লুকান** and **রিপোর্টগুলো খারিজ করুন**; names and the texts people wrote stay as written. Click **EN**.

6. A reporter whose account was anonymised (optional; `second@demo.test` cannot sign in afterwards, and no later step needs it). In the project folder:

   ```powershell
   php artisan tinker --execute 'App\Modules\AccountsAccess\Models\User::query()->where("email", "second@demo.test")->update(["status" => "anonymized", "display_name" => "Anonymised user"]);'
   ```

   Reload `DESK`.

**Expect:** both of your reports now say "Reporter unavailable · <today>" with their reasons unchanged; "Anonymised user" appears nowhere.

### 3. Decide

Each decision needs a **Reason for your decision**.

1. Press **Hide review** on the shop review without a reason.

**Expect:** refused.

2. Write a reason and press **Hide review**.

**Expect:**
- The review moves to **Hidden reviews** and is gone from <http://127.0.0.1:8000/malls/niagara-city-mall/shops/cafe-brew/reviews>.
- The shop's rating summary no longer counts it.
- Sign in as `customer@demo.test`: the review is on that page with "A moderator hid your review, so it cannot be changed", the form is not offered, and <http://127.0.0.1:8000/account/reviews> shows "Hidden by a moderator".
- Sign in as `owner@demo.test` and open the shop's review inbox (**Reviews** on the account page): the hidden review is not listed.
- Back on `DESK`, Moderation history has a new line with action, reason, status before and after, and the actor.

3. As `mall.admin@demo.test` press **Restore review**, give a reason.

**Expect:** the review is public again and counted again.

4. On the verified Cold Coffee review use **Dismiss reports** (reason required).

**Expect:** the reports are closed and the review stays public.

5. On the same verified review use **Remove verified badge** with a reason.

**Expect:** the review stays published but `REVIEW_PAGE` shows no badge, and the verified count in the summary drops.

### 4. Pending reviews (optional)

New reviews publish at once, so no review is ever pending. The desk has no pending queue and no **Publish** button yet; the route `POST /admin/malls/<mall id>/moderation/reviews/<review id>/publish` exists for a mall that later enables approval. Nothing to check by hand.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Signed out | `DESK` | Redirect to <http://127.0.0.1:8000/login> |
| `customer@demo.test`, `owner@demo.test` | `DESK` | 403 |
| `mall.admin@demo.test` | `DESK` with a different mall id | 403/404; another mall's reviews unreachable |
| A non-admin | POST a decision (`hide`, `restore`, ...) | 403 |
| Signed out, `customer@demo.test` (the author) and `owner@demo.test` | <http://127.0.0.1:8000/malls/niagara-city-mall/shops/cafe-brew/reviews>, `REVIEW_PAGE`, <http://127.0.0.1:8000/account/reviews> and the shop's review inbox | No reporter name, no report reason or details, no email: reporters are named only on `DESK` |
| `platform@demo.test` | `DESK` | Allowed |
| Any decision without a written reason | | Refused, nothing changes |

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
