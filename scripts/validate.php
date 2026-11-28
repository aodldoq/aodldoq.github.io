<?php
declare(strict_types=1);

function validatePages(array $pages, int $expectedProjects): void {
    $projectPages = array_filter(array_keys($pages), static fn(string $name): bool => preg_match('/^project-\d+\.html$/', $name) === 1);
    if (count($projectPages) !== $expectedProjects) {
        throw new RuntimeException('Project page count mismatch.');
    }
    foreach ($pages as $name => $html) {
        if (!str_ends_with($name, '.html')) {
            continue;
        }
        if (str_contains($html, '<?php') || !str_contains($html, '</html>')) {
            throw new RuntimeException('Invalid generated HTML: ' . $name);
        }
        preg_match_all('/(?:href|src)=["\']([^"\']+)["\']/i', $html, $matches);
        foreach ($matches[1] as $link) {
            $link = html_entity_decode($link, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('~^(?:[a-z][a-z0-9+.-]*:|//|#)~i', $link)) {
                continue;
            }
            $path = preg_split('/[?#]/', $link, 2)[0];
            if ($path !== '' && !array_key_exists($path, $pages)) {
                throw new RuntimeException("Broken local link in $name: $link");
            }
        }
    }
    preg_match_all('/class="project-card"/', $pages['index.html'], $cards);
    if (count($cards[0]) !== $expectedProjects) {
        throw new RuntimeException('Works card count mismatch.');
    }
}
