<?php
// 실행 시점의 Are.na 내용을 기존 PHP 템플릿으로 렌더링한다.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../source/arena-client.php';
require_once __DIR__ . '/validate.php';
require_once __DIR__ . '/security.php';

function fetchBuildData(string $url): array {
    // 로컬 검사에서는 미리 수집한 동일 API 응답으로 전체 빌드를 재현할 수 있다.
    if (isset($GLOBALS['arenaBuildSnapshot'])) {
        if (!array_key_exists($url, $GLOBALS['arenaBuildSnapshot'])) {
            throw new RuntimeException('Missing build snapshot: ' . $url);
        }
        return $GLOBALS['arenaBuildSnapshot'][$url];
    }
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $handle = arenaRequestHandle($url);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status === 200 && is_array($data) && json_last_error() === JSON_ERROR_NONE) {
            return $data;
        }
        if ($attempt < 3) {
            usleep($attempt * 500000);
        }
    }
    throw new RuntimeException("Are.na request failed (HTTP $status): $url $error");
}

function fetchAllContents(string $url): array {
    $response = fetchBuildData($url);
    if (!isset($response['data']) || !is_array($response['data'])) {
        throw new RuntimeException('Invalid channel contents: ' . $url);
    }
    $items = $response['data'];
    $nextPage = $response['meta']['next_page'] ?? null;
    $seen = [1 => true];
    while ($nextPage !== null) {
        if (!ctype_digit((string)$nextPage) || isset($seen[$nextPage])) {
            throw new RuntimeException('Invalid pagination: ' . $url);
        }
        $seen[$nextPage] = true;
        $page = fetchBuildData($url . '&page=' . $nextPage);
        if (!isset($page['data']) || !is_array($page['data'])) {
            throw new RuntimeException('Invalid contents page: ' . $url);
        }
        $items = array_merge($items, $page['data']);
        $nextPage = $page['meta']['next_page'] ?? null;
    }
    if (isset($response['meta']['total_count']) && count($items) !== (int)$response['meta']['total_count']) {
        throw new RuntimeException('Incomplete channel contents: ' . $url);
    }
    $response['data'] = $items;
    return $response;
}

function renderPage(string $template, array $query = []): array {
    $_GET = $query;
    ob_start();
    try {
        require __DIR__ . '/../source/' . $template;
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $html = preg_replace('/project\.php\?id=(\d+)/', 'project-$1.html', $html);
    $html = str_replace(['index.php', 'about.php'], ['index.html', 'about.html'], $html);
    if (!str_contains($html, '</body>')) {
        $html .= "\n</body>\n</html>\n";
    }
    return ['html' => hardenStaticHtml($html), 'projects' => $projects ?? []];
}

try {
    if (!extension_loaded('curl')) {
        throw new RuntimeException('PHP curl extension is required.');
    }
    // 경고가 섞인 HTML은 배포하지 않는다.
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    $mainUrl = 'https://api.are.na/v3/channels/portfolio-cpwgarmmce8/contents?per=100';
    $portfolio = fetchAllContents($mainUrl);
    $snapshot = [$mainUrl => $portfolio];
    $channels = array_values(array_filter($portfolio['data'], static fn(array $block): bool => ($block['type'] ?? '') === 'Channel'));
    if (!$channels) {
        throw new RuntimeException('The portfolio contains no project channels.');
    }
    foreach ($channels as $channel) {
        $id = (string)($channel['id'] ?? '');
        if (!ctype_digit($id) || !isset($channel['title'])) {
            throw new RuntimeException('Invalid project channel.');
        }
        $url = 'https://api.are.na/v3/channels/' . $id;
        $snapshot[$url] = $channel;
        $snapshot[$url . '/contents?per=100'] = fetchAllContents($url . '/contents?per=100');
        fwrite(STDOUT, "Fetched project $id\n");
    }
    $GLOBALS['arenaBuildSnapshot'] = $snapshot;
    $works = renderPage('index.php');
    $pages = ['index.html' => $works['html'], 'about.html' => renderPage('about.php')['html']];
    foreach ($works['projects'] as $project) {
        $id = (string)$project['id'];
        $pages['project-' . $id . '.html'] = renderPage('project.php', ['id' => $id])['html'];
    }
    $pages['style.css'] = file_get_contents(__DIR__ . '/../source/style.css');
    $pages['.nojekyll'] = '';
    validatePages($pages, count($channels));

    $output = __DIR__ . '/../_site';
    if (!is_dir($output) && !mkdir($output, 0755, true)) {
        throw new RuntimeException('Cannot create output directory.');
    }
    foreach ($pages as $name => $content) {
        if (file_put_contents($output . '/' . $name, $content) === false) {
            throw new RuntimeException('Cannot write ' . $name);
        }
    }
    // 삭제된 Are.na 프로젝트의 이전 HTML만 제거한다.
    foreach (glob($output . '/project-*.html') as $oldPage) {
        if (!isset($pages[basename($oldPage)])) {
            unlink($oldPage);
        }
    }
    foreach (new DirectoryIterator($output) as $entry) {
        if ($entry->isDot()) {
            continue;
        }
        if ($entry->isLink() || !$entry->isFile() || !array_key_exists($entry->getFilename(), $pages)) {
            throw new RuntimeException('Unexpected file in public output: ' . $entry->getFilename());
        }
    }
    fwrite(STDOUT, 'Validated and built ' . count($channels) . " projects in _site/\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Build stopped: ' . $error->getMessage() . "\n");
    exit(1);
}
