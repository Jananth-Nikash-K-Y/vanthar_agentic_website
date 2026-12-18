# VanaThar Digital website

Plain HTML, CSS and JavaScript. No build step, no CDN, no trackers.

## Run it

```bash
python3 -m http.server 8411 --directory site
```

Then open http://localhost:8411. Opening `site/index.html` directly also works.

## Files

| Path | What it is |
|---|---|
| `site/*.html` | The pages. All text lives here. |
| `site/css/tokens.css` | Colours, fonts, spacing |
| `site/css/base.css`, `sections.css` | Shared components, page sections |
| `site/js/story.js` | Home film (scroll, crossfade, playback) |
| `site/js/planner.js` | Growth planner rules |
| `site/js/contact.js` | Contact form. **Set `FORM_ENDPOINT` here to switch on sending.** |
| `site/js/main.js` | Mobile menu, reveal, footer year |
| `site/assets/video/` | Film clips and their stills |
| `tools/` | Source clips, logo original and the scripts that made the assets. Not needed on the server. |

## Change things

- **Text:** edit the HTML. The header and footer repeat on each page.
- **Colours:** edit `tokens.css`. Check contrast (4.5 : 1 for text) after a change.
- **Film:** put a new source in `tools/video-src/`, edit `CLIPS` in `tools/make_clips.py`, then run `python3 -I tools/make_clips.py` (needs ffmpeg and Pillow). `PUSH_IN` in `story.js` sets the slow zoom.
- **Planner:** edit `FIRST`, `GOAL` and `SAY` in `planner.js`.

## Before launch

- Replace every placeholder: `grep -rn 'data-ph' site/`
- Set `FORM_ENDPOINT`, then update the privacy page to match the form service.
- Replace `example.com` in `site/sitemap.xml` and `site/robots.txt`, and make each `og:image` a full URL.
- Use a host that supports byte-range requests (nearly all do). iPhones need it to play video.

## Licences

- **Instrument Serif, Manrope:** SIL Open Font License 1.1, texts in `site/fonts/`.
- **Video:** Pexels licence. Free for commercial use, no credit required, but not open source.

| Clip | Creator | Pexels ID |
|---|---|---|
| dawn | Florian Delée | 29660257 |
| desert | Adrien JACTA | 5358448 |
| rain | Major &Wang | 37948770 |
| growth | David Roberts | 8522207 |
| forest | OvO Films | 34698830 |
