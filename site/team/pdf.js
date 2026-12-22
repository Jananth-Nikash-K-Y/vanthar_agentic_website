/* Reads the words of a PDF in this browser with PDF.js (Mozilla, Apache-2.0, in pdfjs/). The file itself is only sent to our own server. */
export async function pdfPages(file, most) {
  const lib = await import('./pdfjs/pdf.js');
  lib.GlobalWorkerOptions.workerSrc = new URL('./pdfjs/pdf.worker.js', import.meta.url).href;
  const job = lib.getDocument({ data: new Uint8Array(await file.arrayBuffer()), isEvalSupported: false, stopAtErrors: false });
  let doc;
  try { doc = await job.promise; } catch (e) {
    throw new Error(e?.name === 'PasswordException' ? 'This PDF has a password. Save it without one.' : 'This PDF can\'t be opened. Save it again and try once more.');
  }
  try {
    if (doc.numPages > most) throw new Error(`This PDF has ${doc.numPages} pages. The limit is ${most}.`);
    const pages = [];
    for (let n = 1; n <= doc.numPages; n++) pages.push(lines((await (await doc.getPage(n)).getTextContent()).items));
    return pages;
  } finally { job.destroy(); }
}

/* Puts loose words back into lines, top to bottom. A wide gap becomes a tab, so table columns stay apart. */
export function lines(items) {
  const rows = [];
  for (const i of items) {
    if (!i.str?.trim()) continue;
    const [x, y, size] = [i.transform[4], i.transform[5], Math.hypot(i.transform[2], i.transform[3]) || i.height || 10];
    let row = rows.find((r) => Math.abs(r.y - y) < Math.min(r.size, size) * 0.5);
    if (!row) rows.push(row = { y, size, words: [] });
    row.words.push({ x, end: x + i.width, str: i.str, size });
  }
  return rows.sort((a, b) => b.y - a.y).map(({ words }) => {
    words.sort((a, b) => a.x - b.x);
    let out = '', end = null;
    for (const w of words) {
      const gap = end === null ? 0 : w.x - end;
      out += (gap > w.size * 0.9 ? '\t' : gap > w.size * 0.12 && !/\s$/.test(out) ? ' ' : '') + w.str;
      end = w.x + (w.end - w.x);
    }
    return out.replace(/ *\t */g, '\t').trim();
  }).join('\n');
}
