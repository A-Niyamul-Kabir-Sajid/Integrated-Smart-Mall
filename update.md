# Revision report: reviews, regression and the review demo data

**Date:** 6 December 2026 · **Branch:** `feature/ISM-192-ui-refresh` (working tree, uncommitted) · **PHP:** 8.5.13 · **Test database:** in-memory SQLite (PostgreSQL was not reachable: Docker Desktop is not running)

This report rechecks the earlier summary of the Review system and the regression features, tests whether the regression produces correct results, and describes the review data now seeded for manual checking. Every number below comes from a run made today unless it says otherwise.

## 1. Summary

- **The regression is computed correctly.** On every case tried, the project's code agrees with an independent calculation to within 0.0000000002. It reproduces the published Anscombe fit. Its significance test and its 80% forecast interval behave as their nominal levels promise in simulation. On the seeded demo data, every rating trend and every forecast figure was rebuilt independently and matched.
- **The parameters are sound, with one caution.** The 8-review and 28-day minimums, the 0.10 significance level and the 80% interval work as documented. The mall's "rating decline" flag tests every shop separately, so across a whole mall a false flag is fairly likely (section 4.5).
- **The earlier summary's claims hold.** All test counts it gave were reproduced, and the map service still passes 151 tests. The Jira status was not rechecked (section 9).
- **Two defects were found and fixed** (section 6): the sales-history seeder crashed when run again after anyone had replied to or reported a simulated review, and a customer whose verified badge had been removed was offered a "verify your purchase" form that could only fail with a wrong message.
- **The review system is populated for manual checking.** A new seeder, `DemoReviewsSeeder`, creates every review state through the real services, and a new manual guide, [guide 49](guide/TestByYourself/49_review_demo_data.md), walks through it.

## 2. What was checked and how

| Area | Method |
|---|---|
| Earlier claims | Re-ran each test group the summary cites; read the services, models, routes and views behind each claim |
| Regression arithmetic | The project's `RidgeRegression`, `StudentT` and `FeedbackInsights` were run on 21 cases; the same cases were solved independently in Python with numpy least squares (QR/SVD instead of normal equations and Cholesky) and a t distribution integrated numerically (Simpson's rule instead of the incomplete-beta continued fraction) |
| Regression behaviour | Simulation with the project's own classes: 16,000 simulated shops without a trend, 10,000 with a known trend, 5,000 simulated sales histories |
| Seeded data, end to end | Built a full demo database (`migrate:fresh --seed`) in a temporary SQLite file, exported what the application computes (12 shop trends, mall flags, Cafe Brew and whole-mall forecasts) and rebuilt every figure in Python: hold-out split, both baselines, ridge with its penalty chosen by cross-validation, Holt–Winters, error measures, model choice, 14-day forecast and interval, and the least-squares summary |
| Pages | Signed in through a real browser (Playwright, Chromium) as a simulated customer, a shop owner and the mall administrator, against a throwaway server on port 8010; read the review pages, account page, inbox, moderation desk, shop insights, forecast and mall analytics |

The scripts and their outputs are in a temporary folder that a reboot may clear. They are not part of the repository: `C:\Users\User\AppData\Local\Temp\claude\96771d193d91e75c\f58171ba-35b9-449a-8aa9-3378b08ed1a8\scratchpad\regcheck`. The lasting evidence is the new automated tests (section 8).

## 3. The earlier summary, claim by claim

| Claim | Result | Evidence |
|---|---|---|
| 78 review-module tests pass | Confirmed | `tests/Feature/Modules/ReviewsModeration` (7 files, 78 tests before this revision) |
| 46 purchase-verification tests pass | Confirmed | `tests/Feature/Modules/PurchaseVerification` |
| 6 shop-inbox tests pass (review total 84) | Confirmed; 84 means review plus inbox tests, without the 46 purchase tests | `ReviewWorkspaceTest.php` |
| 8 regression unit tests, including published reference values | Confirmed (Anscombe's quartet) | `tests/Unit/AnalyticsReports/RegressionTest.php` |
| 10 forecast feature tests and 5 forecasting-algorithm tests | Confirmed | `ForecastTest.php`, `ForecastingAlgorithmsTest.php` |
| Edit within 30 days, withdraw, staff cannot review their own shop | Confirmed in code (`ReviewPolicy`, `ReviewService`) and in the browser on seeded data | Guide 49, steps 2–3 |
| Badge only through a redeemed code; void or refund revokes it; shop reviews cannot be verified | Confirmed; the seeder records a sale, issues a code, verifies a review and refunds the sale, and the badge is revoked with reason "Purchase refunded" | `DemoReviewsSeederTest` |
| Reporter identities stay private | Confirmed in the browser: the desk shows the reasons and details of three reports, and none of the reporters' names | Guide 49, step 5 |
| Rating trend needs 8 reviews over 28 days in a 120-day window | Confirmed in code; there was no direct test of this before (now `RatingTrendTest`) | Section 4 |
| Forecast compares ridge, Holt–Winters and two baselines, holds out 14 days, needs 56 days and 21 with sales | Confirmed in code and rebuilt independently (section 4.4) | `ForecastService.php` |
| Main suite: 1,237 tests, 0 failures, 3 PostgreSQL-only skips | Confirmed. The 1,237 were passes: 1,237 passed plus 3 skipped is 1,240 tests. Today: 1,251 tests (those 1,240 plus 11 added in this revision), 1,248 passed, 3 skipped, 0 failed | `php artisan test` |
| Map service: 151 tests | Confirmed, 151 passed | `map-service`, `php artisan test` |
| Jira marks both epics Done | **Not rechecked**: the Atlassian connector needs authorisation in this session | — |
| PostgreSQL not reachable; manual guides unsigned | Still true. The local PostgreSQL is down, and guides 10, 11, 12 and 35 still have blank result fields. This revision adds a scripted browser check of the seeded review pages (section 5), which is not a tester's sign-off | — |

## 4. Are the regression parameters producing correct results?

### 4.1 Arithmetic against an independent calculation

Largest absolute difference between the project's code and the independent reference, over all cases (Anscombe I, three forecast designs of 63, 100 and 180 days, ridge at penalties 1, 10 and 50, eight rating-trend cases):

| Quantity | Largest difference |
|---|---|
| Least-squares coefficients | 8.0 × 10⁻¹² |
| Standard errors | 2.7 × 10⁻¹³ |
| p-values | 2.5 × 10⁻¹⁴ |
| R², adjusted R² | 2.2 × 10⁻¹⁶ |
| Durbin–Watson | 2.2 × 10⁻¹⁵ |
| Prediction-interval bounds | 1.6 × 10⁻¹⁰ |
| Ridge coefficients and predictions | 3.9 × 10⁻¹² |
| Rating trend: slope and p-value | 8.9 × 10⁻¹⁶ and 4.9 × 10⁻¹⁵; the displayed (rounded) values are identical |

Against the published Anscombe I fit, the code gives intercept 3.0001, slope 0.5001, slope standard error 0.1179, R² 0.6665 and p = 0.00217, matching the published values.

### 4.2 Recovering known parameters

Synthetic sales built from intercept 1,000, a trend of +35 BDT per week and Saturday +1,200 against Monday, with noise, gave these least-squares estimates:

| History | Trend per week (true 35) | Saturday effect (true 1,200) |
|---|---|---|
| 180 days | 34.98 | 1,187 |
| 100 days | 34.79 | 1,218 |
| 63 days, heavier noise | 44.09 | 1,048 |

The estimates sit near the true values, and the shortest, noisiest history misses by the most, as expected.

### 4.3 Calibration (simulation with the project's own code)

**Rating-trend test with no real trend.** At the 0.10 level, about 10% of shops should come out "significant".

| Reviews per shop | Called significant | Mall "rating decline" flag (significant and ≤ −0.25 per 30 days) |
|---|---|---|
| 8 | 10.4% | 5.3% |
| 12 | 8.8% | 4.2% |
| 20 | 10.2% | 4.3% |
| 40 | 9.8% | 2.2% |

**Rating trend with a real trend.**

| Reviews | True slope per 30 days | Mean estimate | Spread (sd) | Detected (p < 0.10) |
|---|---|---|---|---|
| 12 | −0.93 (like Cafe Brew) | −0.915 | 0.12 | 100% |
| 12 | −0.50 | −0.480 | 0.21 | 66% |
| 30 | −0.50 | −0.474 | 0.13 | 96% |
| 30 | −0.25 | −0.240 | 0.13 | 55% |
| 60 | +0.30 | +0.293 | 0.10 | 91% |

Estimates are nearly unbiased. Rounding ratings to whole stars shrinks them by 2–5%.

**80% forecast interval.** Each run checks the next 14 days, 1,000 runs per row.

| History | Penalty | Coverage (target 80%) |
|---|---|---|
| 56 days | 0 (least squares) | 80.2% |
| 100 days | 0 | 80.3% |
| 180 days | 0 | 80.0% |
| 100 days | 10 | 79.8% |
| 100 days | 50 | 78.7% |

### 4.4 The seeded demo data, end to end

Every figure the application produced was rebuilt independently and **all matched**.

Rating trend, 120 days to today:

| Shop | Reviews | Slope per 30 days | p | Significant |
|---|---|---|---|---|
| Cafe Brew | 12 | **−0.82** | < 0.001 | yes (the built-in decline; the seeder draws it on a line of −0.93) |
| Pharma Care | 13 | +0.37 | 0.081 | yes, but **spurious**: the seeder gave it no trend |
| Style Avenue | 12 | −0.15 | 0.501 | no |
| Gadget Hub | 9 | −0.08 | 0.719 | no |
| Phone Fix | 9 | +0.08 | 0.773 | no |
| Food Court, Fresh Mart, Glow Beauty, Book Nook | 9–13 | between −0.01 and +0.04 | > 0.76 | no |
| Juice Corner, Little Steps, Easy Bank | 0–7 | no trend: "Needs at least 8 published reviews" | — | — |

The mall's flags are Cafe Brew (rating decline), Phone Fix (sales drop) and Book Nook (complaints), which are exactly the seeded stories.

Forecasts (history 9 July to 5 December 2026, 150 days, all simulated sales):

| | Cafe Brew | Whole mall |
|---|---|---|
| Ridge penalty chosen by cross-validation | 50 | 0 |
| Method chosen (lowest cross-validation error) | Baseline: weekday mean (992.62) | Ridge regression (15,045.28) |
| Hold-out MAE: chosen method vs best baseline | 1,071.43 vs 957.86 | 19,814.56 vs 19,683.50 |
| Verdict | Did not beat the baseline | Did not beat the baseline (by 0.7%) |
| Least-squares trend | +31.72 BDT/week (p = 0.037), R² 0.19 | +1,269 BDT/week (p < 0.001), R² 0.66 |
| Durbin–Watson | 2.06 | 2.01 |

On the demo data neither forecast beats the simple baseline on the held-out fortnight. The page says so honestly. It is not an error, and it supports the earlier note that accuracy on real sales is unverified.

### 4.5 Assessment of the parameter choices

| Parameter | Value | Verdict |
|---|---|---|
| Minimum reviews for a trend | 8 | Works, but with 8–12 reviews a true −0.5 stars/30 days is missed one time in three. Acceptable for a prototype; the page already shows the review count |
| Minimum span | 28 days | Works as documented; boundary tested |
| Window | 120 days | Works; reviews used for moderation demos are older on purpose |
| Significance | p < 0.10 | Calibrated: false alarms are close to 10% per shop |
| Mall decline flag | significant and ≤ −0.25 per 30 days | **Caution:** a shop with no real change is flagged 2–5% of the time, so in a mall of about 12 shops roughly a third to two fifths of looks will show at least one false flag. The demo itself shows a spurious "significant" rise at Pharma Care (p = 0.081). The shop page also says "This is unlikely to be chance" for any p below 0.10. Suggested, for the team to decide: use p < 0.05 for the flag, or adjust across shops (Benjamini–Hochberg), and soften the wording between 0.05 and 0.10 |
| Ridge penalties | 0, 1, 10, 50, chosen by cross-validation on training days only | Correct; the hold-out never influences the choice. A large penalty shrinks the trend (35 → 23 BDT/week at 50), which cross-validation weighs |
| Forecast interval | 80% | Correct: exact for least squares, about 79% for ridge, ±1.2816 × hold-out RMSE (the 90th normal percentile) for the other methods |
| Hold-out / minimum history | 14 days / 56 days with 21 sale days | Correct and enforced |

## 5. The review system, populated for checking

`database/seeders/DemoReviewsSeeder.php` now runs as part of `php artisan migrate:fresh --seed`. It can also be added to an existing demo database with `php artisan db:seed --class=DemoReviewsSeeder`. It goes through the real services (sale recording, purchase codes, reviews, replies, reports and moderation), so seeding also exercises their rules.

**Sign-in accounts** (password `password`): `rv.amina@sim.demo.test`, `rv.bilal@sim.demo.test`, `rv.chitra@sim.demo.test`, `rv.dev@sim.demo.test`, `rv.esha@sim.demo.test`, plus the existing `owner@demo.test`, `staff@demo.test`, `manager@demo.test` and `mall.admin@demo.test`.

**What exists after seeding:**
- 27 reviews by simulated accounts and 6 replies on Cafe Brew reviews.
- 4 verified purchases, all at Cafe Brew:
  - 2 keep the badge.
  - A refund removed one badge.
  - A moderator removed one badge.
- Replies: 6 published, 1 removed again.
- Open reports: 3, on 2 reviews (the Fresh Mart spam review has 2 of them).
- Moderation history:
  - a hidden review (Gadget Hub);
  - a hidden-then-restored review (Book Nook);
  - a dismissed report (Pharma Care).
- A withdrawn review, a review inside the 30-day edit window and one outside it.
- 13 product ratings on six offers.

All of it comes from `@sim.demo.test` accounts and `SIM-RV-` receipts, so the reports count it as simulated. Moderation demos are dated more than 120 days back, so they do not change any rating trend; a test checks that Cafe Brew remains the only declining shop.

Browser check of the seeded data: the customer side (all four review states on the account page, edit window open and closed, hidden notice, verified filter), the Cafe Brew inbox (17 reviews, "Not answered yet" 11), the moderation desk (reported and hidden queues, no reporter names) and the analytics pages (Cafe Brew −0.82 stars/30 days, p < 0.001) all showed what guide 49 describes.

## 6. Defects found and fixed

| # | Defect | Fix | Proof |
|---|---|---|---|
| 1 | `DemoSalesHistorySeeder` could not run again once anyone had replied to, reported or moderated a simulated review. Guides 11 and 12 invite exactly that, and the deletion failed with `FOREIGN KEY constraint failed` | The seeder first removes replies, reports, moderation history and purchase-code records attached to simulated reviews and sales (`DemoReviewsSeeder::removeDependentsOfSimulatedRecords()`) | The test failed before the fix and passes after it (`DemoReviewsSeederTest`) |
| 2 | A product review whose verified badge was revoked (refund, void or moderator) was offered **"Bought it? Verify your purchase"**. Any code was then refused with **"This review is already verified."**, which was false. A review can hold one verification ever, so the form could never succeed | The page shows "The verified-purchase badge of this review was removed, so it cannot be verified again." instead of the form. The service returns that message with its own code, `review.verification_revoked`, and the refused code is not used up. Bangla string added | `ReviewServiceTest`, `CustomerReviewPagesTest`; seen in the browser as Bilal |
| 3 | The `ForecastService` description said a ridge forecast uses ±1.28 × hold-out RMSE; the code (correctly) uses the regression interval | Comment corrected; no behaviour change | — |
| 4 | Guide 11 expected "the two Cafe Brew reviews" in the inbox, but the seeded data already had 12. Guide 12 described a **Publish** button that does not exist | Guides corrected | — |

## 7. Observations left for the team to decide (not changed)

1. **Shop rating has two meanings.** The public shop page averages shop reviews only ("Shop and product scores are never mixed"). The dashboards' average rating and rating trend read every published review with that shop id, so they also include product reviews. Both are documented, but the figures can differ for the same shop. Choose one meaning, or label the dashboard figure "shop and its products".
2. **False flags across a mall** (section 4.5).
3. **Edits rewrite the trend's history.** The trend uses each review's original date with its current rating. A rating edited within 30 days changes the past, and a withdrawn review written again later returns at its old date. If that review is older than 30 days, it also cannot be edited again straight after being rewritten (guide 49, step 2.5).
4. **Moderation desk gaps.** It lists only reported and hidden reviews. There is no pending queue (the `publish` route has no button; harmless while every review publishes at once). The history of a restored review or a dismissed report cannot be reached on the desk until the review is reported again.
5. **Audit log grows on re-seeding.** Each run of `DemoReviewsSeeder` adds audit-log entries. The log is append-only by design, so the seeder does not delete them.

## 8. Changes in this revision and test results

| File | Change |
|---|---|
| `database/seeders/DemoReviewsSeeder.php` | New: review demonstration data |
| `database/seeders/DatabaseSeeder.php` | Runs `DemoReviewsSeeder` after the sales history |
| `database/seeders/DemoSalesHistorySeeder.php` | Removes dependants before deleting simulated records (defect 1) |
| `app/Modules/ReviewsModeration/Services/ReviewService.php` | Distinct refusal for a revoked verification (defect 2) |
| `resources/views/customer/reviews/index.blade.php` | No verify form after a revoked badge; explanation instead (defect 2) |
| `lang/bn.json` | Bangla for the new message |
| `app/Modules/AnalyticsReports/Services/Reporting/ForecastService.php` | Comment only (defect 3) |
| `tests/Feature/Modules/AnalyticsReports/RatingTrendTest.php` | New, 5 tests: trend values pinned to the independent calculation, 8-review and 28-day thresholds, flat ratings |
| `tests/Feature/Modules/ReviewsModeration/DemoReviewsSeederTest.php` | New, 4 tests: every state, simulated provenance, trend stories kept (Cafe Brew within 0.3 of −0.93), re-seeding repeatable, real reviews kept, defect 1 |
| `ReviewServiceTest.php`, `CustomerReviewPagesTest.php` | One test each for defect 2 |
| `guide/TestByYourself/49_review_demo_data.md` | New manual guide; listed in the guide index and in `14_automated_tests.md` |
| Guides 11 and 12 | Expectations corrected for the seeded data |

Test runs today (PHP 8.5.13, SQLite):

| Suite | Result |
|---|---|
| Reviews, purchase verification, inbox, analytics (before changes) | 282 passed |
| Review module, inbox and rating trend (after changes) | 95 passed |
| Full main suite | 1,251 tests: 1,248 passed, 3 skipped (PostgreSQL-only), 0 failed (9,009 assertions) |
| Map service | 151 passed |
| `vendor/bin/pint --dirty` | Clean (one quote style fixed in a new test) |

## 9. Not verified

- **PostgreSQL:** not run. Docker Desktop is not running, so this is SQLite evidence only. The seeders use only portable queries, but `composer test:pgsql` should be run once PostgreSQL is up.
- **Jira:** not checked on 6 December, because the Atlassian connector needed authorisation. On 7 December the work was filed as ISM-200 (removed badge, EPIC-07), ISM-201 (regression check, EPIC-12) and ISM-202 (review demo data, EPIC-16).
- **Manual guides:** no human sign-off. Guides 10, 11, 12, 35 and the new 49 still need a tester's sign-off. The browser checks in this revision were scripted reads of the pages, not a visual review.
- **Real sales:** forecast accuracy on real mall sales remains unknown. All history is simulated.
