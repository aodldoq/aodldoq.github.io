<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/validate.php';
require_once __DIR__ . '/../source/arena-client.php';

function securityCheck(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$payload = '"><script>alert(1)</script><img src=x onerror=alert(1)>';
$url = 'https://api.are.na/v3/channels/123';
$GLOBALS['arenaBuildSnapshot'] = [
    $url => ['title' => $payload],
    $url . '/contents?per=100' => ['data' => [
        ['type' => 'Text', 'content' => ['plain' => "Title KO: $payload\nTitle EN: $payload\nCategory: $payload\nType: $payload\nDate: 2026.11.\nKO: $payload\nEN: $payload"]],
        ['type' => 'Image', 'title' => $payload, 'image' => ['large' => ['src' => 'https://images.are.na/test.jpg' . $payload]]],
    ]],
];
$_GET = ['id' => '123'];
ob_start();
require __DIR__ . '/../source/project.php';
$html = hardenStaticHtml(ob_get_clean());
$dom = new DOMDocument();
@$dom->loadHTML($html);
securityCheck($dom->getElementsByTagName('script')->length === 0, 'CMS script injection was not escaped.');
securityCheck($dom->getElementsByTagName('img')->length === 1, 'CMS markup injection was not escaped.');
foreach ($dom->getElementsByTagName('*') as $element) {
    foreach ($element->attributes as $attribute) {
        securityCheck(!str_starts_with(strtolower($attribute->name), 'on'), 'Event handler injection found.');
    }
}
securityCheck(str_contains($html, '&lt;script&gt;'), 'Expected escaped CMS text.');
$policies = (new DOMXPath($dom))->query('//meta[@http-equiv="Content-Security-Policy"]');
securityCheck($policies->length === 1, 'Expected one CSP.');
$policy = $policies->item(0)->getAttribute('content');
securityCheck(str_contains($policy, "script-src 'none'"), 'Scripts must be blocked.');
securityCheck(str_contains($policy, 'https://fonts.googleapis.com') && str_contains($policy, 'https://cdn.jsdelivr.net'), 'Font stylesheets must remain available.');
echo "CMS text and image attribute injection: rejected\n";
echo "CSP script blocking and font allowlist: passed\n";

$mainUrl = 'https://api.are.na/v3/channels/portfolio-cpwgarmmce8/contents?per=100';
$GLOBALS['arenaBuildSnapshot'][$mainUrl] = ['data' => [['type' => 'Channel', 'id' => 123, 'title' => $payload]]];
$_GET = [];
ob_start();
require __DIR__ . '/../source/index.php';
$worksHtml = ob_get_clean();
$worksDom = new DOMDocument();
@$worksDom->loadHTML($worksHtml);
securityCheck($worksDom->getElementsByTagName('script')->length === 0, 'Works title injection was not escaped.');
securityCheck($worksDom->getElementsByTagName('img')->length === 1, 'Works markup injection was not escaped.');
foreach ($worksDom->getElementsByTagName('*') as $element) {
    foreach ($element->attributes as $attribute) {
        securityCheck(!str_starts_with(strtolower($attribute->name), 'on'), 'Works event handler injection found.');
    }
}
echo "Works title and image attribute injection: rejected\n";

$pages = ['index.html' => '<html><head><meta charset="UTF-8"></head><body></body></html>', 'about.html' => '<html></html>', 'style.css' => '', '.nojekyll' => ''];
foreach (['index.html', 'about.html'] as $name) {
    $pages[$name] = hardenStaticHtml($pages[$name]);
}
$pages['about.html'] = $pages['index.html'];
validatePages($pages, 0);
$pages['source.php'] = '<?php echo "private";';
try {
    validatePages($pages, 0);
    throw new LogicException('Unexpected public source file was accepted.');
} catch (RuntimeException $expected) {
    echo "Unexpected public source file: rejected\n";
}
