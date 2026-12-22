<?php
/* The blog, the same for everyone: blog.html with the owner's posts added. Posts are written on the admin page.
   /blog → newest posts, then the guides · /blog?page=2 → older posts · /blog/<slug> → one post · blog.php?photo=<id> → its photo
   If the database can't be opened, /blog still shows blog.html as it is. */
declare(strict_types=1);
require __DIR__ . '/api/data.php';

const PER_PAGE = 12;

function safe(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function pretty(string $day): string { return '<time datetime="' . $day . '">' . date('j F Y', strtotime($day)) . '</time>'; }
function words(string $body): string { return trim(preg_replace(['/^(#|-) +/m', '/\s+/'], ['', ' '], $body)); }

function missing(): never {
    http_response_code(404);
    exit(str_replace('<head>', '<head><base href="/">', (string) file_get_contents(__DIR__ . '/404.html')));
}

/* Plain text to safe HTML: an empty line starts a paragraph, "# " a heading, "- " a list. Any HTML in it is shown as text. */
function body_html(string $body): string {
    $out = '';
    foreach (preg_split('/\R\s*\R/', trim($body)) as $block) {
        $list = $text = [];
        $flush = function () use (&$out, &$list, &$text) {
            if ($list) $out .= '<ul>' . implode('', array_map(fn($x) => "<li>$x</li>", $list)) . '</ul>';
            if ($text) $out .= '<p>' . implode('<br>', $text) . '</p>';
            $list = $text = [];
        };
        foreach (preg_split('/\R/', $block) as $line) {
            $line = safe(trim($line));
            if (str_starts_with($line, '# ')) { $flush(); $out .= '<h2>' . substr($line, 2) . '</h2>'; }
            elseif (str_starts_with($line, '- ')) { if ($text) $flush(); $list[] = substr($line, 2); }
            else { if ($list) $flush(); $text[] = $line; }
        }
        $flush();
    }
    return $out;
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
$ask = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$html = (string) file_get_contents(__DIR__ . '/blog.html');

try {
    if (isset($_GET['photo'])) {
        $id = (int) $ask('photo');
        $file = run('SELECT 1 FROM posts WHERE id = ? AND day <= ?', [$id, today()])->fetchColumn() ? stored("p$id.jpg") : '';
        if (!is_file($file)) missing();
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=604800');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    $photo = function (array $p, string $extra) {
        $file = stored("p$p[id].jpg");
        if (!is_file($file)) return '';
        [$w, $h] = getimagesize($file);
        return "<img class=\"post__photo\" src=\"blog.php?photo=$p[id]&amp;v=" . filemtime($file) . "\" width=\"$w\" height=\"$h\" alt=\"\" $extra>";
    };

    if (isset($_GET['post'])) {
        $p = run('SELECT id, slug, title, body, day FROM posts WHERE slug = ? AND day <= ?', [$ask('post'), today()])->fetch();
        if (!$p) missing();
        [$title, $about, $link] = [safe($p['title']), safe(mb_strimwidth(words($p['body']), 0, 155, '…', 'UTF-8')), "blog/$p[slug]"];
        $html = preg_replace_callback_array([
            '~<title>.*?</title>~' => fn() => "<title>$title · VanaThar Digital</title>\n  <link rel=\"canonical\" href=\"https://vanathar.com/$link\">",
            '~(<meta (?:name|property)="(?:og:)?description" content=")[^"]*~' => fn($m) => $m[1] . $about,
            '~(<meta property="og:title" content=")[^"]*~' => fn($m) => $m[1] . $title,
            '~<!-- page -->.*<!-- /page -->~s' => fn() => '<article class="section post"><div class="container prose">'
                . '<p class="eyebrow">' . pretty($p['day']) . "</p><h1>$title</h1>" . $photo($p, 'fetchpriority="high"') . body_html($p['body'])
                . '<div class="btn-row"><a class="btn btn--primary" href="contact">Talk to us</a> <a class="btn btn--secondary" href="blog">All posts</a></div></div></article>',
        ], $html);
        // the address has a folder in it, so links start from the top of the website
        exit(str_replace(['<head>', 'href="#main"', 'property="og:type" content="website"'], ['<head><base href="/">', "href=\"$link#main\"", 'property="og:type" content="article"'], $html));
    }

    $page = max(1, (int) ($ask('page') ?: 1));
    $rows = run('SELECT id, slug, title, body, day FROM posts WHERE day <= ? ORDER BY day DESC, id DESC LIMIT ? OFFSET ?', [today(), PER_PAGE + 1, ($page - 1) * PER_PAGE])->fetchAll();
    if ($page > 1 && !$rows) missing();
    $more = count($rows) > PER_PAGE;
    $list = implode('', array_map(fn($p) => '<li>' . $photo($p, 'loading="lazy" decoding="async"') . '<p class="hint">' . pretty($p['day']) . "</p><h2><a href=\"blog/$p[slug]\">" . safe($p['title']) . '</a></h2><p>'
        . safe(mb_strimwidth(words($p['body']), 0, 170, '…', 'UTF-8')) . '</p></li>', array_slice($rows, 0, PER_PAGE)));
    $links = ($page > 1 ? '<a class="btn btn--secondary" href="blog' . ($page > 2 ? '?page=' . ($page - 1) : '') . '">Newer posts</a> ' : '') . ($more ? '<a class="btn btn--secondary" href="blog?page=' . ($page + 1) . '">Older posts</a>' : '');
    if ($rows) $html = str_replace('<!-- posts -->', "<ul class=\"posts\" role=\"list\">$list</ul>" . ($links ? "<nav class=\"btn-row\" aria-label=\"More posts\">$links</nav>" : ''), $html);
    if ($page > 1) $html = preg_replace('~<article id="maps".*</article>~s', '', $html); // the guides are on the first page only
} catch (PDOException $e) {
    error_log('blog.php: ' . $e->getMessage());
    if (isset($_GET['post']) || isset($_GET['photo'])) http_response_code(503);
}
echo $html;
