# Chatbot checkup and local trial

Updated 2026-12-03. The chatbot patch is applied locally to this checkout with the ongoing UI work. The same changes are in `94d328a`, `3e1209d` and `aa6f18c` on `fix/ISM-131-assistant-response-quality` in the sibling worktree `../ISM-assistant-quality`, based on `main`. The preview uses its own seeded database and the UI from `main`. Its local ignored `.env` was copied so it can use the configured Gemini model. The patch contains only the tracked chatbot changes, tests and documentation. [Jira ISM-131](https://thevariant32.atlassian.net/browse/ISM-131)

## Try it on this PC

Open the [regular assistant](http://127.0.0.1:8000/malls/niagara-city-mall/assistant) or the [assistant preview](http://127.0.0.1:8001/malls/niagara-city-mall/assistant). Ask a fresh question to see the warmer wording. Existing replies retain their stored text and also lose the repeated `Worded by an AI model from the sources` footer. The Sources section and the Gemini privacy notice by the question form are still available.

| Ask | Expected |
| --- | --- |
| `hello` | `Hi! Welcome to Niagara City Mall.` and examples of things the assistant can help find. |
| `Can I buy charger under 1400?` | `Yes. Here’s an option.` with the BDT 1,350 charger card. For multiple available matches the lead says `Yes. Here are the options.` |
| `Can I buy charger under 100?` | The existing over-budget explanation and the labelled alternative. |
| Double-click **Ask** or press Enter twice quickly after typing `hello` | One question and reply. After the page reloads, typing `hello` and sending again adds another pair. |
| `where i can buy 700 phone charger?` or `where i can buy phone charger 700?` | No match within BDT 700. The BDT 1,350.00 charger at Phone Fix is explicitly labelled above budget and has one directions link. |
| `where can I buy a phone charger under 1000 taka?` | No match within BDT 1,000. The same charger appears as an above-budget option. No screen protector. |
| `where can I buy a phone charger under 1500 taka?` | `I found this option for you.` The BDT 1,350.00 charger has a card with one directions link and no over-budget label. |
| `where can I buy a phone?` | The assistant says it could not find a matching listing and points to the information desk. No charger, screen protector or repair shop is offered as a substitute. |
| `Where can I get a cold drink?` | `I found a few options for you.` followed by the five demo offer cards. The search can include other drinks in the category, including Espresso. |
| `Which shops are open now?` | One line per shop shown, with locations and directions. The count depends on the mall's clock and the display limit. |
| `Where is the nearest ATM?` | ATM Corner on the Ground Floor next to Fresh Mart, with directions. |
| `ওয়াইফাই কীভাবে ব্যবহার করব?` | A cited reply naming `NCM-Guest`. With Gemini available, the answer is in Bangla. |
| `পার্কিং করতে কত টাকা লাগে?` | A cited reply with BDT 30 for the first two hours for cars. With Gemini available, the answer is in Bangla. |
| `Does the mall have an ice skating rink?` | The assistant says it could not find that information and points to the information desk. No catalogue recommendations. |
| `What time does the mall close?` | The cited mall closing time is 22:00. The quoted fallback includes only the hours FAQ. |
| `Does parking cost BDT 75?` | The reply gives the published rates or leaves the proposed rate unconfirmed. |

If the preview server has stopped, run the following in PowerShell from this checkout. The isolated SQLite database and built assets are already prepared.

```powershell
Set-Location '../ISM-assistant-quality'
$env:PATH = "$env:USERPROFILE\.php\8.5;$env:PATH"
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path (Get-Location).Path 'database/assistant-preview.sqlite'
$env:DB_URL = 'sqlite:///' + $env:DB_DATABASE.Replace('\', '/')
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'ism_assistant_preview'
$env:CACHE_STORE = 'file'
$env:APP_URL = 'http://127.0.0.1:8001'
php artisan serve --host=127.0.0.1 --port=8001 --no-reload
```

## Findings and changes

| Before | Change |
| --- | --- |
| The built-in evaluation passed 37/37 cases and exercised the template driver. A live Gemini prompt produced a cold-drink heading with five offers and named only four. Another request fell back after an HTTP 503. | `FallbackAnswerGenerator` formats catalogue, facility and open-shop lists locally. Gemini still phrases answers from public knowledge passages and falls back to quotes when unavailable. |
| Two conversational Bangla questions missed the parking and Wi-Fi FAQs. | `TextAnalyzer` ignores common Bangla phrasing around the subject, and `QueryExpander` matches Bangla price wording to the English FAQ vocabulary. |
| The product search could match `rink` inside `Drinks` when it relaxed a multiword query. | `ProductTool` validates the reduced keyword against actual product, brand or category terms. The ordinary catalogue search keeps its existing matching. |
| A templated mall-hours answer could include a second quote about parking whose retrieval score was close. | `TemplateAnswerGenerator` requires a word match with the question before quoting the second passage. |
| The numerical check accepted small invented digits and figures copied from the question or an uncited passage. | `GeneratedAnswerValidator` checks figures against cited text and compares clock times as a unit. The Gemini prompt asks it to preserve the source's number format. This check covers digits and clock times. It cannot verify the meaning of every sentence or numbers spelled out as words. |
| Keeping the local Gemini key configured broke tests that expected the template or fake model. | `phpunit.xml` clears the real key for test runs. Tests that need Gemini can still install their own fake key and response. |
| Replies repeated catalogue details and directions and used a model label on every Gemini answer. Unknown answers offered little practical help. | The visitor greeting and fallback replies use warmer English and Bangla. Product answers show a short message followed by cards with live details. The per-message AI label was removed. |
| Both bare `700` charger phrases lost their budget filter. A strict BDT 1,000 search could recommend a screen protector. | The parser recognizes those charger phrases. If the same product is available only above the cap, its reply clearly labels the closest option. A direct request to buy a phone now checks the catalogue for a handset and avoids offering repair shops as substitutes. |

The existing RAG architecture, Gemini API and database schema support this fix. Old messages retain their stored replies, so ask new questions to compare results. Retrieval still depends on the sources the mall has published and its English and Bangla search vocabulary. When Gemini is unavailable, an English FAQ is quoted in English.

## Verification

- Full root suite in the isolated worktree using SQLite, 1,199 passed and 3 PostgreSQL-only checks skipped. On the UI checkout, the baseline with the live key disabled for testing had 1,192 passes, 3 skips and one existing stock-dashboard assertion failure in `StockWorkspaceTest`.
- Assistant and demo seeder suite on PostgreSQL in a separate `ism_assistant_quality_testing` database, 309 passed. The seeded PostgreSQL `assistant:evaluate` command passed 37 of 37 cases with zero source-access, citation or catalogue violations.
- Seven HTTP checks against port 8001 passed, using the real Gemini configuration. Gemini produced the Bangla Wi-Fi and parking answers. A separate run with a dummy key confirmed that the supplied FAQs still appeared when Google rejected the request.
- Map-service suite, 151 passed. Isolated Vite build and Pint passed. Blender and device AR checks were outside this local run.
- Dependency audits on the existing locks reported 14 PHP advisories across Laravel and Symfony and one high-severity npm advisory for `ws`. These are separate project checkup findings. The patch changes no dependency versions.
- [Manual assistant guide](../ISM-assistant-quality/guide/TestByYourself/38_customer_assistant.md) includes a separate database setup and further tests with the key enabled and disabled.
- The follow-up passed 1,204 root-suite tests on SQLite with three skipped, 314 assistant and demo seeder tests on PostgreSQL, and all 37 seeded evaluation cases. Six preview HTTP checks passed for the screenshot queries and a live Gemini Wi-Fi answer. The HTTP check verified that the reply kept its source and the repeated AI label was absent.
- After applying the patch to the UI checkout, four focused tests passed and the regular assistant on port 8000 returned HTTP 200 with the new welcome. The patch reverse check passed against that checkout.
- The direct purchase wording passed 66 focused customer, catalogue and evaluation tests and both exact screenshot questions over HTTP in the preview. The change was applied to the regular checkout and both reverse checks passed.
- For duplicate submissions, the rendered handler disabled all question buttons and rejected a second submit event. Two concurrent preview HTTP requests with the same submission ID produced one reply. A fresh form accepted the same text. Both new regression tests passed on PostgreSQL and in the regular checkout, which served the guarded form. The full isolated SQLite suite had 1,207 passes and three skips.

To rerun the focused automatic tests from the preview worktree, run `php artisan test --compact --filter 'ChatbotRag|DemoKnowledgeSeederTest'` with PHP 8.5. In a fresh PowerShell window the PHPUnit configuration uses in-memory SQLite and the fake drivers.

## Apply or revert

The patch is already applied to this checkout. To undo the chatbot changes, run the reverse check and then reverse it if the check succeeds. This checks the hunks so overlapping edits are detected. The same patch can be reapplied using `git apply --check ../ISM-assistant-quality.patch` followed by `git apply ../ISM-assistant-quality.patch`.

```powershell
git apply --reverse --check ../ISM-assistant-quality.patch
git apply --reverse ../ISM-assistant-quality.patch
```

The patch requires no migration or reseed. The plan and the isolated preview remain available for comparison.

To undo only the duplicate-submission fix, use `git apply --reverse --check ../ISM-assistant-single-submit.patch` followed by `git apply --reverse ../ISM-assistant-single-submit.patch`. To undo the direct purchase wording separately, reverse the duplicate-submission patch first and then use `git apply --reverse --check ../ISM-assistant-direct-replies.patch` followed by `git apply --reverse ../ISM-assistant-direct-replies.patch`.
