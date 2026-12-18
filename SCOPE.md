# VanaThar Digital — Site Scope

> **What changed after this scope was written (this note wins where it disagrees with the text below)**
> - **Hero and motion (section 5):** the drawn scene, birds and ripples were replaced by a scroll film of five real video clips (dawn, desert, rain, growth, forest).
> - **Look (section 4):** the whole site is now dark and cinematic, with hairline borders. The full logo sits on a cream plate.
> - **Fonts (D3):** Instrument Serif and Manrope, both SIL OFL 1.1, self-hosted.
> - **Added:** a growth planner on the home page. It is rule-based, runs in the browser and makes no AI claim.
> - **Form setup point (section 7):** `FORM_ENDPOINT` is in `site/js/contact.js`. There is no mailto or WhatsApp fallback until contact details are confirmed.
> - **Budget (section 8):** the 400 KB target no longer covers the home page, because real video was requested. See `README.md` for sizes.

Sources: brief v2 (`Claude vanathar-digital-website-ai-prompt.md`), the build prompt (stack, logo and responsive rules) and the attached logo.
When the two disagree, the conflict is listed under **Decisions needed** instead of being picked silently.

---

## 1. What and who

- **Business:** VanaThar Digital, a digital marketing company. The name is *Vana* (forest, Tamil) + *Thar* (the Thar Desert).
- **Tagline (from the logo):** "Digital Growth From Desert to Green"
- **Visitors:** founders, small and medium-sized businesses, local brands. Many aren't marketing experts, and many are on phones.
- **Goal:** one action, **start a conversation**. Secondary goals: credibility through clarity, and helping visitors self-qualify.

## 2. Pages (static, multi-page)

| Page | File | Contents |
|---|---|---|
| Home | `index.html` | Header, hero scene, principles (in place of proof), services system, process (Discover → Plan → Grow → Refine), transformation section, "What we can help you build", about preview, FAQ, closing CTA, footer |
| Services | `services.html` | Overview plus one section per service (drafts, flagged) |
| About | `about.html` | Name story, four pillars, placeholders for founder and team |
| Contact | `contact.html` | Inquiry form plus fallback contact |
| Privacy | `privacy.html` | Clearly marked draft |
| Not found | `404.html` | Links back to Home and Contact |

**Not built now:** Work/case studies (none supplied), blog, Tamil version, analytics, booking link.

## 3. Stack

- Plain **HTML + CSS + vanilla JS**: no framework, no build step, no CDN, no trackers, no API keys.
- Run it by opening `site/index.html`, or `cd site && python3 -m http.server`.
- Libraries: **none planned**. The canvas scenes are hand-written, small and commented.
- Content lives in the HTML. Every unconfirmed item is marked `data-ph` and shown as a visible "draft" style, and `grep -rn data-ph site/` lists every placeholder left.
  *Skipped:* the brief's JSON content files. Loading JSON breaks opening the file directly and puts content behind JavaScript. A no-dependency Node build step can be added later if editing several HTML files gets painful.

## 4. Visual system

Colours sampled from the logo, then mapped onto the brief's palette:

| Logo sample | Brief token | Use |
|---|---|---|
| `#6CB418` leaf green | `--leaf` (≈ `#78B82A`) | Accents and growth states, never small text on light backgrounds |
| `#F08400` orange, `#CC6C00` deep orange | `--terracotta` (≈ `#C97832`) | Warm accents and highlights |
| `#FCA800` amber | `--sun` | Sun and glow in the scene only |
| `#00A8F0` cyan | `--cyan` | Sparing digital details |
| — | `--forest` `#2F6B35` | Primary colour for buttons and links. Darker than the logo green, because the logo green fails text contrast. |
| — | `--cream` `#FAF7EF`, `--sand` `#E7C58B`, `--soil` `#29271F` | Base backgrounds and text |

- **Type:** a display serif plus a sans-serif, at most 2 families and 4 weights in total (see D3).
- **Spacing:** 8-pt scale. Radii 8 / 16 / 28 px / pill, and warm-tinted soft shadows.
- **Contrast:** every text/background pair is checked against WCAG AA in phase 2.

## 5. Motion: the living scene

- **Hero:** a layered SVG landscape with a sky gradient, low sun, distant dunes and near dunes, and a sprout that grows once on load. On top of it, a canvas with slow drifting clouds and flocks of birds at three depths with flapping wings, plus gentle pointer parallax.
- **Ripple ("living surface"):** canvas rings and a soft highlight on the hero ground. They follow the pointer on desktop and taps on touch screens, with at most 4 at a time, and the canvas runs only while a ripple is active. They never sit over text, navigation or forms.
- **Scroll story:** uses `IntersectionObserver`. The palette shifts from sand to green, the transformation section steps through Desert → First rain → Growth → Forest, and a forest scene frames the closing CTA.
- **Fallbacks:**
  - `prefers-reduced-motion` gets a static scene with no birds or ripples.
  - Animation pauses when the tab is hidden or the scene is off-screen.
  - Screens under 600 px get fewer birds.
  - All content stays visible without JavaScript.

## 6. Logo

- **Original:** never modified. The working copy is the attached image, a 2000×2000 JPEG on white. It has JPEG noise around the edges (about 66k near-white pixels), so halos are a real risk.
- **Cut-out:** done locally with Pillow 12.1.1 (already installed) to make a transparent PNG and a WebP. It gets checked on both light and dark backgrounds, and **I show you before using it**.
- **Dark backgrounds:** the tagline is black, so the full logo is used only on light surfaces.
- **SVG trace:** skipped. It would need `potrace`, which isn't installed, and I'll ask before installing anything.
- **Favicon:** a crop of the icon only (sprout, magnifier and #), without the lettering. It needs your approval because the brief says favicons come only from an owner-approved mark.

## 7. Contact

- **Form fields:** name, email, business (optional), service interest, message. It has a honeypot for spam, inline validation and an `aria-live` status message.
- **Destination:** none confirmed yet, so there's one setup point, `FORM_ENDPOINT` in `site/js/config.js`. While it's empty, the form doesn't pretend to send. It offers a working **mailto / WhatsApp fallback** instead, and that fallback needs a confirmed email or number.

## 8. Budget and testing

- **Targets:** total first load ≤ 400 KB, custom JS ≤ 15 KB gzipped, LCP ≤ 2.5 s, CLS ≤ 0.1.
- **60 fps on a mid-range phone** is [uncertain]. I can measure frame rate only in a desktop browser at phone widths, not on a real phone.
- **Widths tested:** 320, 360, 390, 768, 1024, 1280, 1440, 1536.
- **Checks:** horizontal overflow, 44 px tap targets, keyboard walkthrough, contrast, reduced motion, JavaScript off, console errors, broken links.

## 9. Owner facts still needed (placeholders until supplied)

- [ ] Confirmed services list
- [ ] Contact email / phone / WhatsApp
- [ ] City / service area, business hours
- [ ] Founder name and short bio, team (optional), founding year
- [ ] Social profile links
- [ ] Form destination (Formspree, email service, own backend)
- [ ] Domain and hosting (needed for `sitemap.xml`, canonical URLs and the share image)
- [ ] Privacy policy text (reviewed)
- [ ] Case studies / testimonials (approved only; none so far)

## 10. Decisions needed before build

| # | Conflict / question | Recommended default |
|---|---|---|
| D1 | The build prompt wants birds flying continuously. Brief v2 says "nothing animates continuously when idle". | Keep the birds and clouds but make them **slow, sparse and only in the hero**. Everything else stays still unless you interact or scroll. |
| D2 | The build prompt says to cut out the logo with Pillow. Brief v2 says not to erase the background in code and to ask for a transparent file. | Do an **offline Pillow cut-out** (asset prep, not runtime code) and show it to you for approval. If you have a transparent or vector original, send it and I'll use that instead. |
| D3 | Self-hosted fonts require downloading the font files once (network). | Download **Fraunces** (display) + **Inter** (body), both SIL OFL 1.1, latin subset woff2, about 100 KB. Or use system fonts: 0 KB, but less character. |
| D4 | Contact fallback | Need at least one confirmed email or WhatsApp number. |
| D5 | Headline and CTA | Headline "Turn your digital desert into a growing business." CTA **"Start a conversation"** (there's no booking link to justify "Book a call"). |
| D6 | Services | Show the brief's 7 candidates as **visible drafts** grouped Foundation → Visibility → Reach → Insight until you confirm. |

## 11. Phases (each one confirmed before the next)

1. **Scope:** this file.
2. **Foundation:** folders, design tokens, base layout, responsive grid, header and footer. I show you the result.
3. **Home page:** hero scene, logo, sections, motion. You get a first look early.
4. **Inner pages:** Services, About, Contact, Privacy, 404.
5. **Motion polish:** ripple tuning, scroll story, fallbacks.
6. **QA:** widths, performance, accessibility, console, links.
7. **Handoff:** README (how to run, files, licences, how to edit text, colours and birds), report, handoff note.
