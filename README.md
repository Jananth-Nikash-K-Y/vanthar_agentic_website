# VanaThar Digital website

The website of VanaThar Digital: digital marketing for schools, colleges, hospitals, workshops, jewellers and shops across India.

**Live:** [vanathar.com](https://vanathar.com) · **Release:** R2.0.2 (22 December 2026)

Plain HTML, CSS and JavaScript, plus small PHP files and a MySQL (MariaDB) database on the server. No framework, no build step, no CDN, no trackers.

## What's on the website

- **Scroll film:** a desert turns into a forest as you scroll. 4K on large screens with fast internet; smaller clips or still pictures on phones and slow lines.
- **How we work:** four glasses fill by themselves, each with a small picture of that step. Nothing to tap.
- **What happens when people can't find you:** one problem at a time, 10 seconds each, with a pause button. Five real figures, each with its source, what we do and a way to start.
- **Experience and questions:** who is behind VanaThar, and six common questions that open with a tap.
- **Growing forest:** a drawn desert grows into a forest, slowly, from right to left.
- **[Sample website](https://vanathar.com/sample):** pick a school, clinic, jeweller or shop, type a name, and tap six tips. The business is made up.
- **[Login](https://vanathar.com/login) and demo report:** a garden of visits, real public visitor numbers, a live speed test and three next steps. Made-up parts are marked "Sample". Clients can log in to see their own monthly report.
- **Contact:** opens WhatsApp with the message already typed.
- **[Blog](https://vanathar.com/blog):** three short guides on Google Maps, photos and first-page words.
- **For everyone:** works from 320 px wide and with a keyboard, and stays still for people who turn motion off.

## For clients and the team

- **Client page** (`/monthly`, after login): the month's main numbers, the change since the month before, the cost of each enquiry, a short summary and what comes next. Every number links to the page of the report it came from. The full file opens only when the client asks for it.
- **Questions about reports:** clients type a question and get an answer from their own published reports, with the page.
- **Team area** (`/team/`): a separate, plain work screen. Upload PDF or Word reports, check the numbers beside the report's own words, correct them, publish, write the blog, answer client messages, and see who changed what.
- **Three roles:** clients see only their own reports. The team works on all clients. Admins also manage people, settings and deleting.

How a report is read: the browser takes the text out of the PDF, the server finds the numbers with fixed rules, and doubtful ones are marked "needs review". A report with such a number can't be published. When an admin switches the AI on, it looks for more, but its numbers count only if the server finds them in the report, and a person checks each one.

## Smart and agentic parts

Each one does a small job for the visitor. The visitor always starts it, and nothing is sent to anyone on their behalf.

| Part | What it does by itself | Uses AI? |
|---|---|---|
| **Website check** | Opens the address the visitor types, reads its title, description, headings, words, pictures, links, speed, security and Google basics, tries some of its links, shows what it found on the page, and puts what to fix first at the top | No, fixed checks |
| **Explain my result** | Reads the check result and the words on the page, then says in plain words what is good and what to fix | Yes |
| **Ask about my result** | Answers typed or spoken questions about that result | Yes |
| **3-step helper** | Turns a business type, a need and the visitor's own words into three first steps | Yes, with built-in steps as the backup |
| **Speak button** | Turns speech into text, for the visitor to check before sending. It never talks back | Yes |
| **Ask about your numbers** | Explains the report and answers questions about it. Answers with made-up numbers are refused | Yes |
| **Reading reports** | Finds more numbers and points in an uploaded report. The server drops everything it can't find in the report | Yes, off until an admin switches it on |
| **Team chat** | Compares months, searches one client's reports and suggests changes. Nothing changes until a person presses Confirm, and each change is logged | Yes, off until an admin switches it on |
| **Client questions** | Answers from the client's own published reports | Yes when switched on, fixed rules otherwise |
| **Demo report** | Gets fresh visitor numbers every few hours, tests the site's speed, and picks next steps from the numbers | No, fixed rules |

**How a website check with AI works**

1. The visitor types an address. `check.php` opens that site and runs the checks.
2. The page shows the result, then sends it to `ask.php`.
3. `ask.php` asks the AI, then checks the answer: short, with no prices, links or guarantees.
4. If the answer fails, a second, smaller model tries. If that fails too, the page works without the AI.

**What it is not:** the AI doesn't act on its own. It can't browse, send messages, run code or database queries, or change anything by itself. The team chat has nine fixed tools, and the five that change something only make a suggestion.

**AI service:** [Groq](https://groq.com): `openai/gpt-oss-120b`, with `openai/gpt-oss-20b` as the second, and `whisper-large-v3-turbo` for speech. Our server doesn't keep recordings or questions.

**Daily limits:** 20 AI answers and 20 recordings for each internet connection; 200 and 100 for the whole website. Website checks: 5 every 10 minutes for each connection. The numbers are in `ask.php` and `check.php`. The free Groq limit is shared: 60 % for the team, 25 % for the public pages, 15 % for clients (`SHARES` in `ai.php`).

## Run it

```bash
python3 tools/serve.py
```

Then open http://localhost:8411. Page addresses have no `.html` (`/services`); the forwarding rules for the live server are in `site/.htaccess`.

The server parts need PHP 8.1 or newer with curl, dom, zip and pdo_mysql, and logins also need MySQL or MariaDB with full-text search. Make an empty database, copy `config.example.php` to `config.php` one folder above `site/`, and fill it in. The tables are made on first use. Then run `php -S localhost:8412 -t site` (it can't open addresses without `.html`).

Tests for the server files: `php tools/test_check.php`. The database part runs when `VANATHAR_PRIVATE` points to a folder with a `config.php` for a test database whose name starts with `vt_`.

## Files

| Path | What it is |
|---|---|
| `site/*.html` | The pages. All text lives here. |
| `site/css/tokens.css` | Colours, fonts, spacing |
| `site/css/base.css`, `sections.css` | Shared components, page sections |
| `site/css/report.css`, `sample.css` | Login and report pages, sample website |
| `site/team/` | The team area: one page, its script and styles, and PDF.js (`pdfjs/`), loaded only when a PDF is uploaded |
| `site/api/auth.php`, `users.php` | Logging in and out, roles, passwords, password reset |
| `site/api/team.php`, `data.php` | Everything the team area does; clients, reports, numbers and the change log |
| `site/api/reading.php`, `chat.php`, `ai.php` | Reading reports and answering questions; the team chat; the only link to the AI service, with its limits |
| `site/api/backup.php` | A copy of the database each day, 14 days kept |
| `config.example.php` | The settings the server needs, without real values |
| `site/js/story.js` | Home film (scroll, crossfade, playback) |
| `site/js/planner.js`, `site/api/ask.php` | The "3 steps" helper: built-in steps, and the Groq part (own words, voice) |
| `site/api/client.php`, `site/api/db.php`, `tools/client.php` | Client logins and numbers. Read [AGENT.md](AGENT.md) first |
| `backup/languages/` | Tamil and Hindi, taken off the site, with steps to bring them back |
| `site/js/health.js`, `site/api/check.php` | Website health check: the form and results, the AI explanation (when there is a key), and the server part that opens the site. Limits are at the top of `check.php`. |
| `site/js/contact.js` | Contact form. Opens WhatsApp with the message typed in; nothing is stored |
| `site/js/grove.js` | The drawn desert that grows into a forest at the end |
| `site/js/ai.js` | Link to the AI (`api/ask.php`) and the microphone |
| `site/api/common.php` | Shared by the server files: visitor limits, and a rule that only our own pages may use the AI and the check |
| `site/api/lighthouse.php` | Google's own test (Lighthouse) in the website check, when there is a Google key |
| `site/js/wins.js`, `site/api/wins.php` | Achievements on the home page. Hidden while there are none |
| `site/admin.html`, `site/js/admin.js`, `site/api/admin.php` | The earlier owner's page, kept as a safety copy. `/admin` now opens the team area; to get the old page back, remove its line in `site/.htaccess` |
| `site/monthly.html`, `site/js/monthly.js` | A client's monthly report, with a card for each school, shop or other place |
| `site/blog.php` | Adds the owner's posts to `blog.html` |
| `backup/how-we-work/` | The earlier, tappable "How we work" |
| `backup/longer-pages/` | The earlier, longer Services and About pages |
| `site/login.html`, `site/report.html`, `site/api/report.php` | Login page and demo report. Visits are live public Wikipedia numbers, saved on the server for four hours; saved days in `js/report-data.js` are the backup. The demo protects nothing; clients log in through `auth.php` |
| `site/sample.html`, `site/js/sample.js` | Sample website with tips, for four kinds of business. Nothing typed there is sent |
| `site/js/main.js` | Reveal, footer year |
| `site/assets/video/` | Film clips (`-4k` for large screens on fast connections, `-2k` for other wide screens, `-tall` for upright phones) and their stills. `.av1.mp4` files are the smaller versions for newer devices |
| `tools/` | Source clips, logo original and the scripts that made the assets. Not needed on the server. |

## Change things

- **Text:** edit the HTML. The header and footer repeat on each page.
- **Colours:** edit `tokens.css`. Check contrast (4.5 : 1 for text) after a change.
- **Film:** put a new source in `tools/video-src/hd/`, edit `CLIPS` in `tools/make_clips.py`, then run `python3 -I tools/make_clips.py` (needs ffmpeg and Pillow). `PUSH_IN` in `story.js` sets the slow zoom.
- **Helper:** edit `STEPS` in `planner.js`. The WhatsApp number is in the HTML: `grep -rn 'wa.me' site/`.
- **Clients:** open `/team/`, or use `php tools/client.php`. The set-up, commands and rules are in [AGENT.md](AGENT.md).
- **Google key:** save it as `google.key` in the same place as `groq.key`. It turns on Google's test in the website check. Without it, that part stays hidden.
- **Groq key:** save it as `groq.key` next to the `site` folder (on the server: next to `public_html`, never inside). Without it, the helper uses its built-in steps and the other AI parts stay hidden. Never put the key in this repository.
- **Report numbers:** they come from `site/api/report.php`. To refresh the saved backup days, edit `site/js/report-data.js`.
- **After changing a CSS or JS file:** raise the `?v=` number in the pages, so visitors get the new file.

## Releases

| Release | Date | What was added |
|---|---|---|
| R1.0 | 18 December 2026 | First public release, replacing the old WordPress site |
| R1.1 | 19 December 2026 | WhatsApp, 3-step helper, website check, Tamil and Hindi, shorter home page, 2K film |
| R1.2 | 19 December 2026 | Redesign: bottom bar, real stream in the film, filling glasses, growing forest, demo login and report, clean page addresses |
| R1.3 | 20 December 2026 | 4K film, slower right-to-left forest, tappable steps, real problems with sources, AI switched on in the website check and helper, sample website, new login page, report with real visitor numbers |
| R1.3.1 | 20 December 2026 | Faster closing forest, AI section on the home page, AI summary in the demo report, blog, every page in Tamil and Hindi, email, videos kept for 7 days |
| R1.3.2 | 21 December 2026 | English only, client login and admin page, questions about the report, "How we work" without taps, shorter Services and About pages, closing picture fixed |
| R1.4 | 21 December 2026 | One owner login with ID and password, monthly client reports with a card for each place and the PDF, daily blog written from the admin page |
| R1.5 | 22 December 2026 | Speak button stops by itself and ignores silence, new logo text, Blog in the toolbar, AI part higher, one problem at a time, full report pages on the client's page, client messages, report mails, achievements, Google's test (needs a key) |
| R1.5.1 | 22 December 2026 | New home page words, eight services with design added, experience and team, six common questions, call button, opening hours |
| R2.0 | 22 December 2026 | MySQL database, logins with roles and password reset, team area, reports read from PDF and Word files with a check by a person, new client page with sources and questions, AI chat that needs a Confirm (off until switched on), change log, daily backup, deeper website check |
| R2.0.1 | 22 December 2026 | Phone keyboard closes when the website check starts, clearer AI wording in the check |
| R2.0.2 | 22 December 2026 | The old `/admin` address opens the team area |

## Still to do

- Replace every placeholder: `grep -rn 'data-ph' site/`
- Numbers that arrive by themselves from each client's website
- Reading reports that are only pictures (scans). For now their numbers are typed
- Test on a real iPhone and Android phone

## Moving to another host

It needs PHP 8.1 or newer, MySQL or MariaDB, `.htaccess` support, and byte-range requests (iPhones need them to play video).

## Licences

- **Instrument Serif, Manrope:** SIL Open Font License 1.1, texts in `site/fonts/`.
- **PDF.js 6.5:** Apache License 2.0, text in `site/team/pdfjs/`. Used only in the team area.
- **Video:** Pexels licence. Free for commercial use, no credit required, but not open source.

| Clip | Creator | Pexels ID |
|---|---|---|
| dawn | Florian Delée | 29660257 |
| desert | Florian Delée | 17510703 |
| rain | Major &Wang | 37948770 |
| stream | Street Donkey | 10706309 |
| growth | David Roberts | 8522207 |
| forest | OvO Films | 34698830 |
