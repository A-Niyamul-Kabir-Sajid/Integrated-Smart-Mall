# ChatbotRag

## Responsibility

Customer retrieval, recommendations and authorized assistant integration. Source folder: [app/Modules/ChatbotRag](../../../app/Modules/ChatbotRag/).

Status: implemented for EPIC-13 (decision D-018): knowledge documents and captured mall records, retrieval with one access filter (PostgreSQL full-text search and `pg_trgm`), the visitors' assistant with a Gemini driver and a template fallback, the administrators' assistant, audit and activity, and an evaluation set. "Near me" questions are answered with measured distances (ISM-206, decision D-040). Embeddings (`CHUNK_EMBEDDING`) are not built.

## Implementation (EPIC-13, decision D-018)

### Tables

| Table | Holds | Notes |
|---|---|---|
| `knowledge_documents` | One document per source: kind (`faq`, `mall_guide`, `admin_report`, `shop_profile`, `product_listing`), scope (`public`, `mall_admin`), status, `current_revision_id` | Locator `system:...` marks a captured record; `admin_report` is always `mall_admin` |
| `document_revisions` | Immutable text of each revision with a content hash | Updating a revision throws; a changed text is a new revision |
| `knowledge_chunks` | The pieces the assistant quotes: `heading`, `chunk_text`, `search_text`, `token_count` | On PostgreSQL also a generated `search_vector` (GIN) and a trigram index on `search_text` |
| `conversations`, `chat_messages` | A visitor's conversation (server session or account) or an administrator's | `expires_at` from the retention; `meta` holds tool, outcome, filters and directions |
| `message_citations`, `message_recommendations` | The chunks an answer quoted and the offers it recommended | Re-checked each time a conversation is shown |
| `assistant_word_groups` | Words or short phrases that mean the same in one mall (`words`, JSON list, lower case), written by its administrators | Outside the ERD; added 2026-12-09 (ISM-130); at most 100 groups of 2–12 entries, each up to 4 words |
| `assistant_interactions` | How each question ended (scope, tool, outcome, language, driver, fallback or refusal reason) | Outside the ERD; no account, session or conversation; question text only for a visitor's unanswered or warned question, masked |

### Pages and commands

| Route or command | Who | Does |
|---|---|---|
| `GET/POST/DELETE /malls/{mall}/assistant` | anyone (20 questions a minute) | Visitors' assistant in English or Bangla |
| `GET /malls/{mall}/assistant/go/{type}/{id}` (type `shop`, `facility` or `listing`) | anyone | Re-checks the destination and redirects to the shop page or the facility finder |
| `/admin/malls/{mall}/assistant` (+ `/activity`, `/knowledge/...`) | `administer-mall` (60 a minute) | Administrators' assistant, activity page, knowledge screens |
| `/admin/malls/{mall}/assistant/knowledge/words` (GET, POST; `/{wordGroup}` PUT, DELETE) | `administer-mall` (60 a minute) | **Words that mean the same**: the mall's own word groups; audited as `knowledge.word_group_created/updated/deleted` |
| `php artisan assistant:sync-knowledge {mall?}` | scheduled hourly | Captures shop profiles, offers and the floor guide; idempotent |
| `php artisan assistant:purge` | scheduled daily 03:45 | Deletes expired conversations and old interaction records |
| `php artisan assistant:evaluate {mall=niagara-city-mall} {--json}` | developers | Runs the 37 evaluation cases with the template driver |

### Configuration

`config/assistant.php` sets the driver (`auto`, `gemini` or `template`), thresholds, retention and limits. `config/services.php` reads `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_BASE_URL` and `GEMINI_TIMEOUT`. Gemini can phrase replies from public knowledge passages when a key is configured. The app formats catalogue, facility and opening-hours lists directly from tool results. Generated numeric figures must appear in cited source text. If generation fails or a reply fails validation, the templates quote the available sources.

Customer product replies show a short summary and offer cards with current prices, availability and directions. When a budgeted request has no matching offer within the limit, the assistant may show the cheapest available match above it with an explicit budget label. FAQ and catalogue evidence stay under Sources. The question form shows the expiry in the mall’s local time and reminds visitors they can delete the conversation.

The visitor form disables further question submissions while the current one sends. Each page issues a fresh submission ID. Requests from the same session are serialized while the assistant handles a question, and a submitted ID is saved with the reply so a retry can return to the same conversation without adding another answer.

### Near me questions (ISM-206, decision D-040)

`NearbyIntent` finds location words in a visitor's question ("near me", "nearest", "how far", "আমার কাছে", "নিকটতম") and takes them out. The rest is answered as before. `NearbyPlaces` then collects the places: every listed shop when nothing else was asked, every open facility of the type asked for, or else the shops and facilities the answer already gives directions to. MapsNavigation's `VisitorDistanceService` measures them from the place set with Set My Location, and the five nearest are kept in the message's `meta.nearby` and shown as **Near your location** with a directions link. ChatbotRag holds no map data and calculates no distance, and a model is given only the question without its location words. Figures belong to the moment of the question: an older answer keeps the place and time it was measured with.

### Words that mean the same (2026-12-09, ISM-130)

Retrieval compares words, so a question finds a passage that uses another name for the same thing only through a word group. `QueryExpander` holds the fixed list (English and Bangla, 63 groups); `QueryExpander::vocabulary($mallId)` adds the mall's `assistant_word_groups` and returns a `Vocabulary`. Groups that share an entry merge into one meaning.

- **Phrases.** An entry of two to four words ("rest room", "lost and found", "food court") is one term of the question when its words stand together, and is held by a chunk only when its words stand together there (`TermMatcher::holds()`). A phrase is never matched nearly. On PostgreSQL a phrase proposes candidates as all of its words (`rest & room`); the coverage score then checks the order.
- **Plurals.** A word is looked up as typed, then by its stem: "restrooms" finds the toilet group.
- **Catalogue tools.** `QueryExpander::alternatives()` still gives single words from the fixed list only; product search is unchanged apart from the wider list.
- `FacilityTool` also recognises "rest room" and "wash room" as toilets.

### Contracts used and offered

- Reads `CatalogueLookup` (ProductsCatalogue), `DirectoryLookup`, `DirectoryService`, `FacilityService` and `OpeningStatusService` (MallShopDirectory), `ReviewSummaryLookup` (ReviewsModeration), `VisitorDistanceService` (MapsNavigation), and `MallDashboardService`, `SourceData`, `ReportMetric` and `MonthlyReportService::draftForMall()` (AnalyticsReports); writes audit entries with `AuditLogger` (SharedPlatform). It never uses another module's `Http` classes, ShopOwnerOperations or MallOwnerAdmin.
- Offers `ChatbotRag\Contracts\PublicOfferSource`, implemented by ShopOwnerOperations for public promotions (default: none).

### Evaluation result (2026-11-17, seeded demonstration mall, PostgreSQL)

37 of 37 cases passed (grounding 10, catalogue 5, directory 4, uncertainty 3, refusal 5, access 3, administrators 7); retrieval hit@1 1.0, hit@3 1.0, MRR 1.0 over 11 questions with a known source; no quote outside its source, no offer outside the catalogue, no source shown to the wrong reader. The set is small and fixed: it guards against regressions, it does not measure real visitors.

### Limits

Lexical retrieval only (no embeddings): a name no group links is still missed, which an administrator fixes on the words page; Bangla is matched through a fixed word list and Bangla text; the template driver quotes sources in their own language; the automatic tests fake the Gemini API (one manual call with a real key on 2026-11-19 answered in English and Bangla and passed the answer check); "near me" needs a place set by a QR scan, is read from a fixed word list and is for visitors only; distances are the map's, not checked on site; administrators' screens are English only; thresholds, retention and limits are defaults to confirm (D-018).

Manual checks: [guide 37](../../../guide/TestByYourself/37_assistant_knowledge_and_retrieval.md), [guide 38](../../../guide/TestByYourself/38_customer_assistant.md), [guide 39](../../../guide/TestByYourself/39_admin_assistant_safety_and_evaluation.md), [guide 63](../../../guide/TestByYourself/63_location_aware_assistant.md) (near me), [guide 64](../../../guide/TestByYourself/64_assistant_words_that_mean_the_same.md) (words that mean the same).

## Read before implementation

Start with [the reading order](../../00_START_HERE.md) and [task checklist](../../IMPLEMENTATION_CHECKLIST.md).

### Detailed functional requirements

- [Catalogue section 06: customer chatbot recommendations](../../references/functional/DOC/modules/06_customer_chatbot_recommendations/GUIDE.md), including its completion checks.
- [Catalogue section 11: mall owner analytics decision support](../../references/functional/DOC/modules/11_mall_owner_analytics_decision_support/GUIDE.md), including its completion checks.

Historical feature guides may assign data to a dashboard module. Translate their ownership through the current module map and ERD table ownership; their old source-layout instructions are not the current code layout.

### Data and business rules

- 08-chatbot-rag: [overview](../../references/erd/DOC/05-modules/08-chatbot-rag/README.md), [business rules](../../references/erd/DOC/05-modules/08-chatbot-rag/BUSINESS-RULES.md), [dictionary](../../references/erd/DOC/05-modules/08-chatbot-rag/DATA-DICTIONARY.md), [ERD](../../references/erd/DOC/05-modules/08-chatbot-rag/ERD.md).

Read [table ownership](../../references/erd/DOC/03-database/TABLE-OWNERSHIP.md) and [database guidance](../../06_DATABASE_GUIDE.md).

## Dependencies and checks

Related modules: ProductsCatalogue, MallShopDirectory, ReviewsModeration, MapsNavigation, AnalyticsReports. Review their contracts and authorization boundaries before changing shared behavior.

Relevant [open questions](../../CONFLICTS.md): C-09. [API guidance](../../07_API_CONTRACTS.md) applies before defining cross-module inputs, outputs and events.

Use the source guides' completion checks and [test guidance](../../09_TESTING.md); record actual results in [progress](../../PROGRESS.md). Keep business logic in Services and add patterns only when justified.
