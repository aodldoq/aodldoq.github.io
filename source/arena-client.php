<?php

// Are.na의 정상 응답을 1분간 재사용한다. 연결 실패 시 마지막 정상 데이터를 유지한다.
const ARENA_CACHE_TTL = 60;
const ARENA_STALE_TTL = 86400;

function arenaCachePath($url) {
    return __DIR__ . '/.cache/arena/' . hash('sha256', $url) . '.json';
}

function arenaReadCache($url) {
    $file = @fopen(arenaCachePath($url), 'rb');
    if (!$file) {
        return null;
    }
    flock($file, LOCK_SH);
    $cached = json_decode(stream_get_contents($file), true);
    flock($file, LOCK_UN);
    fclose($file);
    return is_array($cached) && isset($cached['stored_at'], $cached['data'])
        && is_array($cached['data']) ? $cached : null;
}

function arenaWriteCache($url, $data) {
    $path = arenaCachePath($url);
    if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
        return;
    }
    $encoded = json_encode(['stored_at' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        return;
    }
    $file = @fopen($path, 'c+b');
    if (!$file) {
        return;
    }
    if (flock($file, LOCK_EX)) {
        ftruncate($file, 0);
        fwrite($file, $encoded);
        fflush($file);
        flock($file, LOCK_UN);
    }
    fclose($file);
}

function arenaRequestHandle($url) {
    $handle = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_USERAGENT => 'JunyoungPortfolio/1.0 (+https://www.are.na/junyoung-seo-rdrz3sy81hi/portfolio-cpwgarmmce8)',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ];
    // Windows MAMP에서는 지정 인증서, 다른 환경에서는 PHP의 기본 인증서를 사용한다.
    if (is_file('C:/MAMP/certificates/cacert.pem')) {
        $options[CURLOPT_CAINFO] = 'C:/MAMP/certificates/cacert.pem';
    }
    curl_setopt_array($handle, $options);
    return $handle;
}

function getArenaDataBatch($urls, $forceRefresh = false) {
    // GitHub Pages 빌드에서는 검증한 API 스냅샷만 사용한다.
    if (isset($GLOBALS['arenaBuildSnapshot'])) {
        $results = [];
        foreach ($urls as $url) {
            if (!array_key_exists($url, $GLOBALS['arenaBuildSnapshot'])) {
                throw new RuntimeException('Missing build data: ' . $url);
            }
            $results[$url] = $GLOBALS['arenaBuildSnapshot'][$url];
        }
        return $results;
    }
    $results = [];
    $pending = [];
    $fallbacks = [];
    foreach (array_unique($urls) as $url) {
        $cached = arenaReadCache($url);
        $age = $cached ? time() - $cached['stored_at'] : PHP_INT_MAX;
        if ($cached && !$forceRefresh && $age < ARENA_CACHE_TTL) {
            $results[$url] = $cached['data'];
        } else {
            $fallbacks[$url] = $cached && $age < ARENA_STALE_TTL ? $cached['data'] : [];
            $pending[] = $url;
        }
    }
    if (!$pending) {
        return $results;
    }

    $multi = curl_multi_init();
    $active = [];
    try {
        while ($pending || $active) {
            // API에 요청이 과도하게 몰리지 않도록 동시 연결은 최대 3개로 제한한다.
            while ($pending && count($active) < 3) {
                $url = array_shift($pending);
                $handle = arenaRequestHandle($url);
                $active[spl_object_id($handle)] = ['handle' => $handle, 'url' => $url];
                curl_multi_add_handle($multi, $handle);
            }
            do {
                $status = curl_multi_exec($multi, $running);
            } while ($status === CURLM_CALL_MULTI_PERFORM);
            if ($status !== CURLM_OK) {
                break;
            }
            while ($completed = curl_multi_info_read($multi)) {
                $handle = $completed['handle'];
                $key = spl_object_id($handle);
                $url = $active[$key]['url'];
                $data = json_decode(curl_multi_getcontent($handle), true);
                if ($completed['result'] === CURLE_OK
                    && curl_getinfo($handle, CURLINFO_HTTP_CODE) === 200
                    && json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                    $results[$url] = $data;
                    arenaWriteCache($url, $data);
                } else {
                    $results[$url] = $fallbacks[$url];
                }
                curl_multi_remove_handle($multi, $handle);
                curl_close($handle);
                unset($active[$key]);
            }
            if ($active && curl_multi_select($multi, 0.5) === -1) {
                usleep(10000);
            }
        }
    } finally {
        foreach ($active as $request) {
            curl_multi_remove_handle($multi, $request['handle']);
            curl_close($request['handle']);
        }
        curl_multi_close($multi);
    }
    foreach ($urls as $url) {
        if (!isset($results[$url])) {
            $results[$url] = $fallbacks[$url] ?? [];
        }
    }
    return $results;
}

function getArenaData($url, $forceRefresh = false) {
    return getArenaDataBatch([$url], $forceRefresh)[$url];
}
