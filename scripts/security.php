<?php
declare(strict_types=1);

function hardenStaticHtml(string $html): string {
    // 이 포트폴리오는 JavaScript와 폼을 사용하지 않는다.
    // 현재 사용 중인 서체 CDN과 HTTPS 이미지만 허용한다.
    $policy = "default-src 'none'; script-src 'none'; "
        . "style-src 'self' https://fonts.googleapis.com https://cdn.jsdelivr.net; "
        . "font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net; "
        . "img-src 'self' https:; base-uri 'none'; form-action 'none'; "
        . "object-src 'none'; upgrade-insecure-requests";
    $meta = '<meta http-equiv="Content-Security-Policy" content="'
        . htmlspecialchars($policy, ENT_QUOTES, 'UTF-8') . '">' . "\n"
        . '<meta name="referrer" content="strict-origin-when-cross-origin">';
    return preg_replace('/(<meta\s+charset="UTF-8"\s*\/?>)/i', '$1' . "\n" . $meta, $html, 1);
}
