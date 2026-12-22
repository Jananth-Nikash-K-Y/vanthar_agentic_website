# AGENT.md: the database, logins and reports

For any AI assistant or person who works on the backend. Read this before touching `site/api/` (except `ask.php`, `check.php`, `lighthouse.php` and `report.php`), `site/team/` or `tools/client.php`.

## What it is

One MySQL (MariaDB) database for all clients. Each row belongs to one client, and every question to the database names that client. There is no framework or package to install.

The private folder is one level **above** the website folder (`public_html`), never inside it:

| In the private folder | What it is |
|---|---|
| `config.php` | Database name, user and password. Made from `config.example.php` |
| `groq.key`, `google.key` | Keys for the AI and for Google's test |
| `admin.key` | The first admin's ID and password, in two lines |
| `vanathar-files/` | `r<report id>.pdf` or `.docx`, `g<page id>.jpg` (pages of older reports), `p<post id>.jpg` (blog photos) |
| `backups/` | One copy of the database for each day, the newest 14 |
| `vanathar.db` | The old SQLite file from before R2.0. Copied into MySQL once, only read, kept as a backup |

For tests, `VANATHAR_PRIVATE` can name another private folder. A site in a folder called `preview` uses `vanathar-staging`, next to `public_html`, so the preview never touches live data.

## Files

| File | Job |
|---|---|
| `db.php` | Connection, tables (`TABLES`), the one-time copy from `vanathar.db` |
| `users.php`, `auth.php` | Passwords (Argon2id), sessions, roles, password reset, change log |
| `data.php` | Clients, reports, numbers, visits, messages, blog, achievements |
| `client.php` | What a logged-in client may read |
| `team.php` | What the team area may read and do |
| `reading.php` | From a file to numbers with a page, search, answers |
| `chat.php` | The team chat and its fixed tools |
| `ai.php` | The only file that talks to Groq: limits, saved answers, hiding private details |
| `backup.php` | Daily copy and putting a copy back |

## Tables

| Table | One row for each |
|---|---|
| `clients` | client: `name`, `kind`, `active` |
| `users` | login: `role` is `client`, `team` or `admin`. Only a client login has a `client_id`; the database refuses anything else |
| `password_resets` | reset link: only a scrambled code, valid for a short time, used once |
| `reports` | client and month: `state` is `reading`, `review` or `published` |
| `places` | school, shop or other place in a report, with the next step |
| `metrics` | number: `value`, `unit`, the `page` and `words` it came from, `read_value` (what the file said) and `state` (`ok`, `review`, `corrected`) |
| `chunks` | piece of a report's text, with its page, for search |
| `metric_names` | word a client's reports use for a number, learned from corrections |
| `client_metrics` | number a client chose to see. None means all |
| `changes` | change: who, when, how (page, chat, command), old and new value. Never edited |
| `chat_messages`, `pending_actions` | chat message; suggestion waiting for Confirm (10 minutes) |
| `ai_answers`, `ai_usage` | saved AI answer; day's use of the AI |
| `visits`, `pages`, `requests`, `posts`, `wins`, `settings` | day of website visits; picture page of an older report; client message; blog post; achievement; setting |

A number that isn't in the report has no row. It is never shown as 0.

## Reading a report

1. The browser opens the PDF with PDF.js and sends the file and its text, page by page. Word files are read on the server. Limits: 15 pages, 10 MB.
2. `hide_private()` takes out phone numbers, emails, card and ID numbers. Then the text is stored.
3. `find_numbers()` finds numbers with fixed rules. Doubtful ones get the state `review`.
4. If an admin switched the AI on, `read_step()` sends parts of the text to Groq. A number counts only if the server finds it on that page, and it always gets the state `review`.
5. A person checks and publishes. A report with a number in `review` can't be published.

## Logins

- Clients log in at `/login`, the team at `/team/`. They have separate cookies.
- The owner's `admin.key` becomes the first admin at the first team login, and the password in the file is scrambled. To get back in after a lost password, write both lines again.
- A new password is shown once. Switching a login off, or changing its password or role, ends its sessions.
- Ten tries for each connection in 15 minutes.

## Commands

```bash
php tools/client.php add greenschool "Green School"
php tools/client.php import greenschool numbers.csv
php tools/client.php password greenschool
php tools/client.php off greenschool
php tools/client.php list
php tools/client.php backup
php tools/client.php restore vanathar-2026-12-22.gz
```

`numbers.csv` has one line for each day: `2026-12-01,40,22,3`. If one line is wrong, nothing is saved. `restore` replaces everything in the database.

Tests: see "Run it" in the [README](README.md).

## Rules

1. **Never commit** `config.php`, keys, `vanathar.db`, `vanathar-files/`, `backups/`, passwords, client files or client names. The repository is public.
2. **Never invent numbers** for a real client.
3. **Always pass values as `?`** through `run()`. Never join them into the SQL text.
4. **Take the client from the session only** in `client.php`, never from the request.
5. **The AI never writes.** A new chat tool that changes something goes through `suggest()` and `decide()`, and uses the same functions as the page.
6. **Only `ai.php` talks to the AI**, and nothing about a client is sent while the switch is off.
7. **Store only what a report needs.** No patient, student or payment details.
8. **Make a backup before changing a table** or deleting rows. Ask the owner before deleting a client.

## Not built yet

- Numbers that arrive by themselves from each client's website.
- Reading scanned reports (pictures). Their numbers are typed.
- Report mails that go out by themselves. The team sends each one with a button.
