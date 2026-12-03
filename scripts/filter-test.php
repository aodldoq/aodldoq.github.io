<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../source/project-titles.php';

function filterCheck(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

foreach ([
    ["한글 제목\nEnglish Title\nStationery Design\nNon-Commercial\n2025.12.\nKO: 설명", 'stationery'],
    ["Title KO: 제목\nCategory: Poster Design\nEN: Text", 'poster'],
    ["제목\nEditorial Design\nKO: 설명", 'editorial'],
    ["제목\nKO:\nPoster Design\nEN:\nStationery Design", ''],
    ["제목\nPhotography\nKO: 설명", ''],
] as [$memo, $expected]) {
    filterCheck(getProjectCategory($memo) === $expected, 'Category extraction failed.');
}
$titles = getProjectTitles("한글 제목\nStationery Design\nNon-Commercial\n2025.12.\nKO: 설명", 'Fallback');
filterCheck($titles['en'] === '', 'Category was incorrectly used as an English title.');

$html = file_get_contents(__DIR__ . '/../_site/index.html');
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xpath = new DOMXPath($dom);
$filters = $xpath->query('//details[@class="category-menu"]//div[@class="project-filters"]/a');
filterCheck($filters->length === 4, 'Expected four category links inside the disclosure.');
filterCheck($xpath->query('//details[@class="category-menu"]/summary')->length === 1, 'Native category disclosure missing.');
$css = file_get_contents(__DIR__ . '/../source/style.css');
foreach (['all', 'editorial', 'poster', 'stationery'] as $category) {
    filterCheck($xpath->query('//a[@data-filter="' . $category . '" and @href="#category-' . $category . '"]')->length === 1, 'Filter link missing.');
    filterCheck($xpath->query('//span[@id="category-' . $category . '"]')->length === 1, 'Filter target missing.');
    if ($category !== 'all') {
        filterCheck(str_contains($css, 'body:has(#category-' . $category . ':target) .project-card:not([data-category="' . $category . '"])'), 'Filter visibility rule missing.');
    }
}
$cards = $xpath->query('//a[@class="project-card"]');
foreach ($cards as $card) {
    filterCheck($card->hasAttribute('data-category'), 'Card category attribute missing.');
    filterCheck(in_array($card->getAttribute('data-category'), ['', 'editorial', 'poster', 'stationery'], true), 'Untrusted category value.');
}
filterCheck($xpath->query('//nav[@class="site-nav"]/a')->length === 2, 'Expected Works and About alongside Categories.');
filterCheck($xpath->query('//nav[@class="site-nav"]/a[last()][@href="about.html"]')->length === 1, 'About must be the rightmost menu item.');
foreach (glob(__DIR__ . '/../_site/*.html') as $file) {
    $pageDom = new DOMDocument();
    @$pageDom->loadHTML(file_get_contents($file));
    $pageXPath = new DOMXPath($pageDom);
    filterCheck($pageXPath->query('//details[@class="category-menu"]')->length === 1, 'Shared category menu missing.');
    $prefix = basename($file) === 'index.html' ? '' : 'index.html';
    filterCheck($pageXPath->query('//a[@data-filter="stationery" and @href="' . $prefix . '#category-stationery"]')->length === 1, 'Cross-page category navigation failed.');
    filterCheck($pageXPath->query('//nav[@class="site-nav"]/a[@href="about.html#contact"]')->length === 0, 'Contact menu must be removed.');
}
filterCheck(str_contains(file_get_contents(__DIR__ . '/../_site/about.html'), 'id="contact"'), 'About contact section must remain.');
echo "Category extraction, metadata title fallback, filters, and contact navigation: passed\n";
