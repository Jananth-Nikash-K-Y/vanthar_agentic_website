# Tamil and Hindi (not on the website)

Taken off the site on 21 December 2026. The last version that had them is release R1.3.1.

To bring them back:
1. Move `ta.json` and `hi.json` to `site/lang/`, and `i18n.js` to `site/js/`.
2. Put the rules in `languages.css` back into the CSS files named there.
3. Add `<script src="js/i18n.js"></script>` before the other scripts on every page.
4. Translate any English text that has changed since: a missing text stays in English.
