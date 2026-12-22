# PLAN: VanaThar client platform

Status: **waiting for approval. No code has been written.**
Written 22 December 2026. Guesses are marked [uncertain].

## 1. The idea

The team uploads a client's monthly report. The site reads it, the team checks the numbers, and the client sees a simple dashboard. Everything runs on free tools and the current Hostinger plan.

**Built for many clients.** No client gets special code. Each client can have a different report layout, different numbers and several places (schools, branches, shops).

## 2. Agreed, and assumed

| Point | Status |
|---|---|
| Free tools only, no new cost | Agreed |
| Reports have typed numbers, up to 15 pages and 10 MB | Agreed |
| Many clients, not one | Agreed |
| Report text may go to Groq's free service, with private details hidden first | **Needs a clear yes** |
| PHP and a new MySQL database on Hostinger Premium | Assumed |
| Main numbers: enquiries, ad spend, cost per enquiry, views, followers | Assumed |
| Reports kept for 24 months | Assumed |
| One short Notion update per phase, on the Progress page | Assumed |

## 3. Architecture

```
 PUBLIC SITE          CLIENT PORTAL          TEAM AREA
 site/*.html          site/login, /monthly   site/team/
 (same look)          (own reports only)     (separate app, own CSS and JS)
      |                     |                      |
      |                     |                 PDF.js reads the PDF
      |                     |                 in the team's browser
      v                     v                      v
+-----------------------------------------------------------------+
| BACKEND API (PHP)   check.php   client.php   team.php   auth.php |
|  login, roles, limits, checks on every input, change log         |
+--------+-------------------+--------------------------+---------+
         |                   |                          |
         v                   v                          v
   MySQL database      Private files              AI LAYER (ai.php)
   (new, separate)     (outside the website)      hides private details,
                       PDFs, DOCX, keys           saves answers, counts use
                                                        |
                                                        v
                                                  Groq free plan
```

Rules that keep the parts separate:
- Pages never talk to the database or to Groq. Only the API does.
- Only `ai.php` talks to Groq.
- The AI never writes to the database. It suggests, and a person confirms.
- The client portal and team area use different cookies and different API files.

## 4. Stack

| Part | Choice | Why |
|---|---|---|
| Backend | PHP 8.2, no framework | Already runs here, tested, nothing to install |
| Database | MySQL (PDO) | Several people can save at once, and it can be opened and exported in Hostinger. The current SQLite data is copied over |
| Pages | HTML, CSS and plain JavaScript | Same as today, and light |
| PDF reading | PDF.js (Apache-2.0), only in the team area | Reads text page by page in the browser |
| DOCX reading | PHP's own ZIP and XML tools | No library needed |
| Search in reports | MySQL full-text search | Free, runs on our server |
| AI | Groq free plan: `openai/gpt-oss-120b`, then `gpt-oss-20b` when busy | Already in use |
| Speed test | Google PageSpeed | Already built, needs the free `google.key` |

**PDF.js is the only new library.** I'll ask before downloading it.

### Two changes from the first idea
1. **No picture reading (Tesseract).** Numbers are typed now. A page with almost no text is marked "this page is a picture, please check it".
2. **No embeddings at first.** You asked for them, so this is your decision. A 15-page report is small enough for ordinary search to find the right pages. Embeddings would mean about 25 MB downloaded on each client's phone [uncertain], or sending text to another company. If search misses answers in testing, I'd add them then.

## 5. Database

| Table | Holds |
|---|---|
| `users` | Everyone who logs in: email or login name, name, `role` (client, team, admin), `client_id` for clients, scrambled password, active |
| `password_resets` | Scrambled one-time code, user, end time, used or not |
| `clients` | Name, kind, contact email, active |
| `client_metrics` | Which numbers each client sees, in what order |
| `metric_names` | Other names for a number ("Leads" = Enquiries), for everyone or one client. Grows from the team's corrections |
| `reports` | Client, month, file, state (`reading`, `review`, `published`), uploaded by, published by |
| `places` | Schools, branches or shops inside a report, and what we'll do next |
| `metrics` | One number: place, value, unit, **page it came from, exact words**, AI's value, team's value, state (`ok`, `review`, `corrected`) |
| `chunks` | Report text by page and heading, with a full-text index |
| `changes` | Who, what, when, old value, new value, by form or by chat. Never edited |
| `chat_messages` | Team chat history for each client |
| `pending_actions` | A change the AI suggested, waiting for a yes. Ends after 10 minutes |
| `ai_answers` | Saved AI answers, so the same request isn't sent twice |
| `ai_usage` | Requests and tokens per day and per area |
| `visits`, `requests`, `posts`, `wins`, `pages` | Copied from today's database |

- One report per client and month.
- Numbers are rows, not fixed columns, so a new kind of number needs no database change.
- Each current client login becomes a `users` row with the same scrambled password, so **nobody has to change their password**.

## 6. Login and security

- **Passwords:** Argon2id if the server has it, otherwise bcrypt. Old ones are upgraded at the next login. At least 10 characters for the team and 8 for clients.
- **Sessions:** secure cookies that scripts can't read. Team sessions end after 1 hour without use.
- **Reset:** a one-time email link that works for 30 minutes. The page gives the same answer whether or not the email exists.
- **Limits:** on login, reset, upload, chat and the website check.

| Role | Can do |
|---|---|
| Client | See their own published reports, ask about them, send messages |
| Team | Manage clients, upload, correct, publish, use the chat |
| Admin | All of that, plus team logins, deleting and the full change log |

- **Client separation:** the client always comes from the login, never from the web address. Every client query includes it, and tests try to break it.
- **Uploads:** real PDF or DOCX only (checked by content), size and page limits, limits on unpacked size, random file names, stored outside the website. The server never runs them.
- **No virus scanner** exists on this hosting plan. Only the team can upload, and files open in a locked-down view.
- **Keys:** in one `config.php` outside the website and never in the repository. Names: `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `GROQ_KEY`, `GOOGLE_KEY`, `MAIL_FROM`. The repository gets only `config.example.php`. This does the job of environment variables, which this plan doesn't offer cleanly for PHP [uncertain].

## 7. From report to dashboard

1. **Upload.** The team picks a client, month and file. Several clients' files can be dropped at once and matched one by one.
2. **Read.** PDF.js takes the text of each page. The server does this for DOCX.
3. **Split.** Text is cut by page and heading, then saved in `chunks`.
4. **Hide.** Phone numbers, emails, UPI, PAN, Aadhaar and card numbers are replaced before any AI call. **People's names can't be hidden reliably**, so reports shouldn't include patient or student names.
5. **Find.** The AI returns each number with its place, page and exact words. Only pages that contain numbers are sent.
6. **Check without AI.** The server marks a number "needs review" when:
   - the exact words aren't on that page, or the number isn't in those words
   - the same number appears with two values
   - it's more than 10 times higher or lower than last month
   - the name of the number is new
7. **Review.** The team sees each number next to its page and fixes what's wrong. A corrected name is remembered for next time.
8. **Publish.** Only then can the client see it. "Needs review" numbers must be settled or left out first.
9. **Remember.** Search finds the right pages from this and earlier months when someone asks a question.

DOCX files have no fixed pages, so those numbers link to a heading instead.

**When the free AI limit is reached,** the report stays in the queue and continues when the team area is open again. The team can also type the numbers in.

## 8. AI chat for the team

The AI can only choose from this list. It can't run code or write database queries.

| Reads, no confirmation | Changes, needs a person's yes |
|---|---|
| `find_client` | `set_metric` |
| `get_report` | `add_metric` |
| `search_reports` | `set_next_step` |
| `compare_months` | `set_summary` |
| `list_needs_review` | `rename_place` |

- A change shows the old and new value with **Confirm** and **Cancel** buttons. The server runs exactly what was shown and writes it to `changes`.
- **Not possible by chat:** publishing, deleting, logins, passwords, roles and emails.
- Text inside a report is treated as information, never as instructions.

## 9. API

| File | Jobs |
|---|---|
| `auth.php` | Log in, log out, who am I, ask for reset, set new password |
| `client.php` | Report list, one report, file, question about a report, send a message |
| `team.php` clients | List with search and pages (25 at a time), add, change, switch off, choose numbers |
| `team.php` reports | Upload, read next part, review, correct, publish, unpublish, delete (admin) |
| `team.php` chat | Send, confirm, cancel |
| `team.php` other | Users (admin), change log, AI use, blog, client messages, achievements |
| `check.php` | Website check |
| `ask.php` | Public helper and speech, as today |

Lists come in pages. Reports are loaded one at a time, not all at once as today. Unchanged data isn't sent again.

## 10. Website check

It already reads each real page, and results do differ (17 sites tested). It feels the same because the 16 checks and explanations are fixed, and the AI follows one pattern.

- **Add:** word count and topic, heading order, page links and broken ones (a small sample), picture sizes, page weight, business details for Google, social links.
- **Add:** Google's real phone speed test, once `google.key` is there.
- **Change:** "Answers quickly" becomes "Server answered in 0.2s", so it no longer sounds like a full speed test.
- **AI advice:** must quote something found on that page. Advice without evidence isn't shown.
- **Clear messages:** "this website blocks automatic checks" and "you've reached the limit" become different. A blocked site shows Google's result if Google can open it. We won't try to get around a block.
- **Privacy:** we still don't save the address.

## 11. Living within the free limits

Groq's page lists 10 requests a minute, 100 requests a day, 8,000 tokens a minute and 200,000 tokens a day for each model.

| Area | Share of the day [starting values] |
|---|---|
| Reports and team chat | 60% |
| Public site | 25% |
| Client questions | 15% |

- **Per report:** about 2 to 4 requests and 8,000 to 12,000 tokens [uncertain].
- **Per day:** roughly 10 to 15 reports [uncertain]. With many clients, **spread uploads over a few days** at the start of the month.
- **Cost per report:** ₹0. With no card on the account, nothing can be charged.
- **Storage:** the plan has 20 GB. At the full 10 MB, 50 clients for 24 months would need 12 GB. Most typed reports should be far smaller, and the team area will show the space used.

## 12. Phases

Each phase goes to the preview site first, and to the live site only when you approve it.

**Phase 1: backend, database, login**
Move private files out of the preview site's reach and protect it with a password. New database, copy of today's data, logins, roles, reset, change log. The current admin page keeps working.
*Done when:* every old row matches the new database, old logins work, and one client can't open another's data.

**Phase 2: website check**
Section 10.
*Done when:* at least 5 different sites give different results, each with evidence from its page.

**Phase 3: reports and client dashboard**
Section 7, with a basic upload and review screen.
*Done when:* at least 5 dummy reports in **different layouts** (school group, clinic, jeweller, shop, workshop) are read, and wrong numbers are flagged, not published. I'll report the accuracy I measure.

**Phase 4: team area and AI chat**
`/team` as a compact work screen: clients, uploads, review, chat, change log. The old `/admin` stays until you approve removing it.
*Done when:* every chat change needs a yes and is logged, and forbidden jobs are refused.

**Phase 5: public site and final polish**
Only where needed: a clearer first button, a section for each kind of client, and real results when clients allow them.
*Done when:* pages fit at 360, 768, 1024 and 1440 px, pass WCAG AA checks, and the home page stays close to today's 285 KB without the film.

After every phase: security, speed, page size, AI use, accessibility, a short README part and one Notion update.

## 13. Risks

| Risk | What we do |
|---|---|
| Different layouts confuse the reading | Five layouts tested, the server checks each number, and a person approves |
| Free AI limit reached in a busy week | Queue, saved answers, daily shares, typing as a fallback |
| Groq changes its free plan | One file to change, and typing still works |
| Moving the database goes wrong | Backup first, compare every row, old file kept, one step to go back |
| Reset emails land in spam | Test with a real mailbox. The team can also set a new password |
| Other things on the same hosting account | Own database, own files, theirs are never touched |

**Going back:** the current version is tagged `R1.5.1`. Each phase keeps the version before it.

## 14. Reused from today

- **Hostinger:** plan, PHP, mail, HTTPS, the preview address. One daily job for backups and clean-up, added only after you say yes.
- **Code:** safe page fetching, visitor limits, session handling, piece-by-piece upload, the AI's number check, dashboard tiles and month comparison, blog, client messages.
- **Not touched:** the other three websites and the old WordPress database.

## 15. Your 15 points

| Point | Where |
|---|---|
| 1 Agency study and page review | Done in chat; phase 5 |
| 2 Client database | Section 5, phase 1 |
| 3, 4 Details on the dashboard, PDF on click | Section 7, phase 3 |
| 5 Read the document, link to page, "needs review" | Section 7, phase 3 (search instead of embeddings, see section 4) |
| 6 AI chat with safe tools and a log | Section 8, phase 4 |
| 7 Separate team area | Phase 4 |
| 8, 9, 11 Look, accessibility, light pages | Phase 5, checked in every phase |
| 10, 12 Strong backend, light pages, careful AI use | Sections 3, 9 and 11 |
| 13 Safe login and roles | Section 6, phase 1 |
| 14 Reuse Hostinger | Section 14 |
| 15 | The brief has no point 15. **Please tell me if one is missing** |
| Website check | Section 10, phase 2 |

## 16. Needed from you

**To approve the plan**
1. Report text may go to Groq's free service, with private details hidden first: yes or no?
2. Ordinary search first, and embeddings only if tests show we need them: OK?

**During the build**
3. Names for team logins, and who is an admin.
4. The free `google.key`, before phase 2.
5. Two or three typical report layouts with made-up numbers, before phase 3.
6. A yes before I download PDF.js, create the database, change the preview site or add the daily job.
