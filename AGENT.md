# AGENT.md: the client database

For any AI assistant or person who works on the backend. Read this before touching `site/api/db.php`, `site/api/client.php`, `site/api/admin.php`, `site/blog.php` or `tools/client.php`.

## What it is

One SQLite file, `vanathar.db`. There is no database server, framework or package to install.

| Where | Path |
|---|---|
| Local | `vanthar/vanathar.db` (ignored by git) |
| Live server | next to `public_html`, never inside it (the same place as `groq.key`) |

`db()` in `site/api/db.php` opens the file and creates the tables on first use.

| File | Job |
|---|---|
| `site/api/db.php` | Tables and queries |
| `site/api/client.php` | Login, logout, and the client's own numbers, monthly reports and PDFs |
| `site/api/admin.php` | The admin page's jobs: clients, passwords, numbers, monthly reports, blog posts, client messages, achievements and report mails |
| `site/api/wins.php` | The achievements everyone may see on the home page |
| `site/blog.php` | The public blog: `blog.html` with the posts added |
| `tools/client.php` | The same jobs in a terminal. Never uploaded into `public_html` |

## Tables

**clients**: one row for each client

| Column | Meaning |
|---|---|
| `id` | Number, made by SQLite |
| `login` | What the client types. Unique; capitals don't matter |
| `name` | Name shown on the report |
| `pass_hash` | From `password_hash()`. Never the password itself |
| `active` | 1 = can log in, 0 = switched off |
| `email` | Where the "your report is ready" mail goes. Empty = no mail. Added to older databases by itself |

**visits**: one row for each client and day

| Column | Meaning |
|---|---|
| `client_id` | The client |
| `day` | `YYYY-MM-DD` |
| `phone`, `computer` | Visits from each |
| `enquiries` | Calls, messages and forms that day |

**reports**: one row for each client and month (`id`, `client_id`, `month` as `YYYY-MM`)

**places**: one row for each school, shop or other place in a report

| Column | Meaning |
|---|---|
| `report_id`, `spot` | The report, and the place's position in it |
| `name`, `kind` | `kind` is one of `KINDS` in `db.php`; it picks the wording and colour |
| `views`, `engagement`, `visits`, `followers`, `enquiries`, `spend` | Whole numbers. Empty (`NULL`) means "not typed" and is never shown as 0 |
| `next` | What we'll do next, in one line |

**pages**: the full report as pictures (`id`, `report_id`, `place`, `width`, `height`). `place` is the place's name; pages of a renamed place are shown at the end of the report.

**requests**: what clients send from their report page (`id`, `client_id`, `kind`, `body`, `day`, `done`). `kind` is one of `ASKS` in `db.php`. Up to 10 a day for each client.

**wins**: clients shown on the home page (`id`, `name`, `about`, `body`). Public. Only added when the client said yes.

**posts**: the blog, the same for everyone (`id`, `slug`, `title`, `body`, `day`). A post with a later `day` stays hidden until then.

Files are kept in `vanathar-files/`, next to `vanathar.db`: `r<report id>.pdf` for report PDFs, `g<page id>.jpg` for report pages and `p<post id>.jpg` for blog photos. Only PHP hands them out: PDFs and report pages only to their own client.

## Admin page

`/admin` (`site/admin.html`) has one owner login for VanaThar, kept in a file called `admin.key` in the same place as `vanathar.db`. It logs out after an hour without use.

1. The owner makes `admin.key` with two lines: the ID, then a password of 6 characters or more. Nobody else should see it.
2. At the first login the server scrambles the password.
3. To change the ID or password, write both lines again. Every open admin session ends.

## Commands

```bash
php tools/client.php add greenschool "Green School"
php tools/client.php import greenschool numbers.csv
php tools/client.php password greenschool
php tools/client.php off greenschool
php tools/client.php list
```

`numbers.csv` has one line for each day: `2026-12-01,40,22,3`. A first line starting with `day` is skipped. If one line is wrong, nothing is saved. Importing a day again replaces it.

Tests, which use a temporary database: `php tools/test_check.php`

## Rules

1. **Never commit** `vanathar.db`, `vanathar-files/`, `admin.key`, passwords, client CSV files or client PDFs. The repository is public.
2. **Never invent numbers** for a real client. A missing day stays missing; the report shows only the latest unbroken run of days.
3. **Always pass values as `?`** through `run()`. Never join them into the SQL text.
4. **Take the client from the session only**, never from the web address or the request.
5. **Store only what the report needs.** No patient, student or visitor details. Leave payment receipts and people's phone numbers out of report PDFs.
6. **Copy `vanathar.db` before changing a table** or deleting rows. Ask the owner before deleting a client.
7. **Keep it light.** Add a table or column only when a page needs it. Move to MySQL only if many people must write at the same time.

## Not built yet

- Automatic numbers from each client's website. For now they are typed on the admin page or come from a CSV file.
- Report mails that go out by themselves. The owner sends each one with a button on the admin page.
- "Most visited pages" and "Where visitors came from" for real clients. The report hides them.
