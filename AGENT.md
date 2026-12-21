# AGENT.md: the client database

For any AI assistant or person who works on the backend. Read this before touching `site/api/db.php`, `site/api/client.php`, `site/api/admin.php` or `tools/client.php`.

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
| `site/api/client.php` | Login, logout and the client's own numbers |
| `site/api/admin.php` | The admin page's jobs: clients, passwords and numbers |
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

**visits**: one row for each client and day

| Column | Meaning |
|---|---|
| `client_id` | The client |
| `day` | `YYYY-MM-DD` |
| `phone`, `computer` | Visits from each |
| `enquiries` | Calls, messages and forms that day |

## Admin page

`/admin` (`site/admin.html`) opens with one password, kept in a file called `admin.key` in the same place as `vanathar.db`.

1. The owner makes `admin.key` and types a password of 12 letters or more in it. Nobody else should see it.
2. At the first login the server scrambles it.
3. To change the password, write a new one in the file. Every open admin session ends.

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

1. **Never commit** `vanathar.db`, `admin.key`, passwords or client CSV files. The repository is public.
2. **Never invent numbers** for a real client. A missing day stays missing; the report shows only the latest unbroken run of days.
3. **Always pass values as `?`** through `run()`. Never join them into the SQL text.
4. **Take the client from the session only**, never from the web address or the request.
5. **Store only what the report needs.** No patient, student or visitor details.
6. **Copy `vanathar.db` before changing a table** or deleting rows. Ask the owner before deleting a client.
7. **Keep it light.** Add a table or column only when a page needs it. Move to MySQL only if many people must write at the same time.

## Not built yet

- Automatic numbers from each client's website. For now they are typed on the admin page or come from a CSV file.
- Monthly report by mail.
- "Most visited pages" and "Where visitors came from" for real clients. The report hides them.
