# VanaThar Digital website

Plain HTML, CSS and JavaScript. No build step, no CDN, no trackers.

## Run it

```bash
python3 tools/serve.py
```

Then open http://localhost:8411. Page addresses have no `.html` (`/services`); the forwarding rules for the live server are in `site/.htaccess`.

The website health check needs PHP 8.1 or newer with curl and dom. To try it, run `php -S localhost:8412 -t site` instead (home page only; it can't open addresses without `.html`). Its tests: `php tools/test_check.php`.

## Files

| Path | What it is |
|---|---|
| `site/*.html` | The pages. All text lives here. |
| `site/css/tokens.css` | Colours, fonts, spacing |
| `site/css/base.css`, `sections.css` | Shared components, page sections |
| `site/js/story.js` | Home film (scroll, crossfade, playback) |
| `site/js/planner.js`, `site/api/ask.php` | The "3 steps" helper: built-in steps, and the Groq part (own words, voice) |
| `site/js/i18n.js`, `site/lang/*.json` | Language switch, Tamil and Hindi texts |
| `site/js/health.js`, `site/api/check.php` | Website health check: the form and results, the AI explanation (when there is a key), and the server part that opens the site. Limits are at the top of `check.php`. |
| `site/js/contact.js` | Contact form. Opens WhatsApp with the message typed in; nothing is stored |
| `site/js/grove.js` | The drawn desert that grows into a forest at the end |
| `site/js/ai.js` | Link to the AI (`api/ask.php`) and the microphone |
| `site/js/process.js` | "How we work": pick a business and tap through the steps |
| `site/login.html`, `site/report.html`, `site/api/report.php` | Login page and demo report. Visits are live public Wikipedia numbers, saved on the server for four hours; saved days in `js/report-data.js` are the backup. The demo protects nothing; real clients need a server login |
| `site/sample.html`, `js/sample.js` | Sample website with tips, for four kinds of business. Nothing typed there is sent |
| `site/js/main.js` | Reveal, footer year |
| `site/assets/video/` | Film clips (`-4k` for large screens on fast connections, `-2k` for other wide screens, `-tall` for upright phones) and their stills. `.av1.mp4` files are the smaller versions for newer devices |
| `tools/` | Source clips, logo original and the scripts that made the assets. Not needed on the server. |

## Change things

- **Text:** edit the HTML. The header and footer repeat on each page.
- **Colours:** edit `tokens.css`. Check contrast (4.5 : 1 for text) after a change.
- **Film:** put a new source in `tools/video-src/hd/`, edit `CLIPS` in `tools/make_clips.py`, then run `python3 -I tools/make_clips.py` (needs ffmpeg and Pillow). `PUSH_IN` in `story.js` sets the slow zoom.
- **Helper:** edit `STEPS` in `planner.js`. The WhatsApp number is in the HTML: `grep -rn 'wa.me' site/`.
- **Languages:** if you change an English text, change the same text in both `site/lang/` files, or it shows in English.
- **Groq key:** save it as `groq.key` next to the `site` folder (on the server: next to `public_html`, never inside). Without it, the helper uses its built-in steps.

## Before launch

- Replace every placeholder: `grep -rn 'data-ph' site/`
- Replace `example.com` in `site/sitemap.xml` and `site/robots.txt`, and make each `og:image` a full URL.
- Use a host that supports byte-range requests (nearly all do). iPhones need it to play video.

## Licences

- **Instrument Serif, Manrope:** SIL Open Font License 1.1, texts in `site/fonts/`.
- **Video:** Pexels licence. Free for commercial use, no credit required, but not open source.

| Clip | Creator | Pexels ID |
|---|---|---|
| dawn | Florian Delée | 29660257 |
| desert | Florian Delée | 17510703 |
| rain | Major &Wang | 37948770 |
| stream | Street Donkey | 10706309 |
| growth | David Roberts | 8522207 |
| forest | OvO Films | 34698830 |
