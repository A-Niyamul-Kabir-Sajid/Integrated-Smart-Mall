# 61 Assistant: words that mean the same

**Covers:** EPIC-13 ISM-130 (retrieval: phrases, plurals and the mall's own word groups), ChatbotRag
**Automated tests:** `tests/Feature/Modules/ChatbotRag/Http/WordGroupAdminTest.php`, `tests/Feature/Modules/ChatbotRag/Services/KnowledgeRetrieverTest.php`, `tests/Unit/ChatbotRag/RetrievalMatchingTest.php`, `tests/Feature/Modules/ChatbotRag/Services/AssistantServiceTest.php` (routing of "rest room")
**Needs:** nothing else; this file is self-contained
**Time:** about 15 minutes

## What you are proving

The assistant finds a passage by its words, so a visitor who uses a different name for something must still reach it. Common names are already linked, including two-word names such as "rest room" and "nursing room". For names only this mall uses, a mall administrator links them on the **Words that mean the same** page. From the next question on, any of the linked names finds passages that use the others, in this mall only.

## Setup

1. Docker Desktop running; in the project folder `docker compose up -d`.
2. `php artisan migrate:fresh --seed` (clean demo database; **deletes local data**).
3. `npm run build`.
4. `php artisan serve` and keep it running (<http://127.0.0.1:8000>).
5. `php artisan tinker guide/TestByYourself/scripts/show-links.php`. Keep `Assistant knowledge` as `KNOWLEDGE` and `Visitor assistant` as `VISITOR_ASSISTANT`. (They contain the mall's id or address, which can change with every reseed.) The words page is `KNOWLEDGE` followed by `/words`, for example `http://127.0.0.1:8000/admin/malls/<mall id>/assistant/knowledge/words`.

PHP too old (">= 8.4.1" error)? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

Leave `GEMINI_API_KEY` empty in `.env`, so the assistant quotes the documents word for word.

Accounts (password `password`), sign in at <http://127.0.0.1:8000/login>:

| Short | Account | Role |
|---|---|---|
| M | `mall.admin@demo.test` | Mall administrator of Niagara City Mall |
| O | `owner@demo.test` | Cafe Brew owner (must be refused) |
| C | `customer@demo.test` | Customer (must be refused) |
| G | signed out, in a private browser window | Visitor |

### Create the data this file needs

Sign in as M, open `KNOWLEDGE` and press **Add document** twice:

1. Title `Baby care room`, Kind `Frequently asked questions`, Who may be told `Everyone`, Text:

   ```
   Q: Where can I feed or change my baby?
   A: The Baby Care room is on Level 1 behind the escalators. It has a changing table and a quiet feeding corner.
   ```

2. Title `Powder Room`, Kind `Mall guide or policy`, Who may be told `Everyone`, Text:

   ```
   # Powder Room
   The Powder Room on Level 4, next to the cinema, has seats, mirrors and a quiet corner.
   ```

**Expect:** each time `"<title>" was added. The assistant can quote it now.`

## Steps

### 1. A two-word name the assistant already knows (G)

1. In the private window open `VISITOR_ASSISTANT` and ask `Is there a nursing room?`

**Expect:** the reply quotes `The Baby Care room is on Level 1 behind the escalators.` and lists `Baby care room` under Sources. The document never says "nursing": "nursing room" and "baby care" are linked in the common list.

2. Ask `Is there a rest room on this floor?`

**Expect:** a list of toilets from the facility finder (with floors and directions), not "I will not guess". The two words "rest room" are read as one name for a toilet.

### 2. A name only this mall uses, before it is linked (G)

1. Ask `Where is the ladies lounge?`

**Expect:** the assistant says it could not find that in the mall's information and will not guess. It does **not** quote the Powder Room passage, because nothing links "ladies lounge" to "Powder Room" yet.

### 3. Link the names (M)

1. On `KNOWLEDGE` press **Words that mean the same**.

**Expect:** the page `Niagara City Mall · Words that mean the same`, the explanation, an empty **New group** box and `No group yet. The assistant uses its common list only.` under `This mall's groups (0 / 100)`.

2. In **New group** type `Powder Room, Ladies Lounge, powder room` and press **Add group**.

**Expect:** `Saved: powder room, ladies lounge. The assistant treats these as the same from the next question.` The list shows one group, `powder room, ladies lounge`, in lower case and with the repeated name kept only once. The count reads `(1 / 100)`.

### 4. The linked name now finds the passage (G)

1. In the private window ask `Where is the ladies lounge?` again.

**Expect:** the reply quotes `The Powder Room on Level 4, next to the cinema, has seats, mirrors and a quiet corner.` with `Powder Room` under Sources.

### 5. Change and remove a group (M)

1. On the words page change the group's box to `powder room, ladies lounge, quiet room` and press **Save**.

**Expect:** `Saved: powder room, ladies lounge, quiet room.` and the box shows the three names.

2. Press **Remove** on that group.

**Expect:** `Removed: powder room, ladies lounge, quiet room.` and `No group yet.` again. Asking G's question `Where is the ladies lounge?` once more gives the "will not guess" answer again.

### 6. Groups that cannot be used (M)

Type each line into **New group** and press **Add group**:

| Type | Expect (red message; nothing saved) |
|---|---|
| `kiosk` | `Write at least two different words or phrases, separated by commas.` |
| `Kiosk, kiosk` | `Write at least two different words or phrases, separated by commas.` |
| `kiosk, the` | `"the" is too common a word to search for. Use a word that names the thing.` |
| `kiosk, the small stall next to the lift` | `"the small stall next to the lift" is too long. Use single words or phrases of up to 4 words and 40 characters.` |

## Things that must be refused

First sign in as M and add the group `kiosk, stall` on the words page, then sign out.

| Account | Try | Expect |
|---|---|---|
| O | open `KNOWLEDGE` + `/words` | 403 Forbidden |
| C | open `KNOWLEDGE` + `/words` | 403 Forbidden |
| G (signed out) | open `KNOWLEDGE` + `/words` | sent to <http://127.0.0.1:8000/login> |
| M | open the words page again | the group `kiosk, stall` is still listed, unchanged |

## If something looks wrong

- `429 Too Many Requests` on the visitor assistant: wait one minute (20 questions a minute).
- Step 4 still says "will not guess": check the group was saved for Niagara City Mall (the words page of that mall lists it) and that the `Powder Room` document is `Active` with `Everyone`.
- Step 1 gives a facility list for "nursing room": the question must not contain a facility word such as "toilet" or "lift".

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
