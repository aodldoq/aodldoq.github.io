<?php

function normalizeArenaProjectText($text) {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    // 실제 줄바꿈 대신 문자로 저장된 개행도 처리한다.
    if (strpos($text, "\n") === false && strpos($text, '\n') !== false) {
        $text = str_replace(['\r\n', '\n', '\r'], "\n", $text);
    }
    return trim($text);
}

function getArenaProjectText($blocks) {
    foreach ($blocks as $block) {
        if (($block['type'] ?? '') !== 'Text') {
            continue;
        }
        $content = $block['content'] ?? '';
        if (is_array($content)) {
            $text = $content['plain'] ?? $content['markdown'] ?? '';
        } else {
            $text = is_string($content) ? $content : '';
        }
        if (is_string($text) && trim($text) !== '') {
            return normalizeArenaProjectText($text);
        }
    }
    return '';
}

// Works와 상세 페이지에서 같은 규칙으로 메모의 제목을 읽는다.
function getProjectTitles($text, $channelTitle) {
    $text = normalizeArenaProjectText($text);
    $ko = "";
    $en = "";
    $rawTitle = "";
    $rawTitleEN = "";
    $header = preg_split('/^\h*(?:KO|EN):/mi', $text, 2)[0];

    if (preg_match('/^\h*Title KO:\h*(.*)$/mi', $header, $matches)) {
        $ko = trim($matches[1]);
    }
    if (preg_match('/^\h*Title EN:\h*(.*)$/mi', $header, $matches)) {
        $en = trim($matches[1]);
    }

    $firstLine = trim(preg_split('/\r\n|\r|\n/', trim($header))[0] ?? "");
    $headerLines = array_values(array_filter(array_map('trim', explode("\n", $header)), function ($line) { return $line !== ''; }));
    if ($firstLine !== "" && !preg_match('/^(?:Title KO|Title EN|Category|Type|Date|Year|Role):/i', $firstLine)) {
        if (preg_match('/^(.+[\x{AC00}-\x{D7A3}])\h+((?=[^\r\n]*[A-Za-z])[A-Za-z0-9][^\x{AC00}-\x{D7A3}\r\n]*)$/u', $firstLine, $matches)) {
            $rawTitle = $firstLine;
            $ko = $ko !== "" ? $ko : trim($matches[1]);
            $en = $en !== "" ? $en : trim($matches[2]);
        } elseif (preg_match('/[\x{AC00}-\x{D7A3}]/u', $firstLine)) {
            $rawTitle = $firstLine;
            $ko = $ko !== "" ? $ko : $firstLine;
            // 현재 메모 형식: 한글 제목 / 영문 제목 / 분야 / 상업 여부 / 날짜.
            $secondLine = $headerLines[1] ?? '';
            $thirdLine = $headerLines[2] ?? '';
            $secondLineIsCategory = preg_match('/^(?:(?:Poster|Editorial|Stationery|Calendar|Graphic|Identity|Branding|Web|Book|Packaging|Product|Business Card and Tape) Design|Photography|Typography|Illustration)$/i', $secondLine);
            if ($secondLine !== '' && $thirdLine !== ''
                && preg_match('/[A-Za-z]/', $secondLine)
                && !preg_match('/^(?:Title KO|Title EN|Category|Type|Date|Year|Role):/i', $secondLine)
                && !preg_match('/^(?:Non[\s-]*Commercial|Commercial|Personal)$/i', $secondLine)
                && (!$secondLineIsCategory || (!preg_match('/^(?:Non[\s-]*Commercial|Commercial|Personal)$/i', $thirdLine)
                    && !preg_match('/^\d{4}(?:[.\/-]\d{1,2}){0,2}\.?$/', $thirdLine)))) {
                $rawTitleEN = $secondLine;
                $en = $en !== "" ? $en : $secondLine;
            }
        }
    }

    // 제목이 없는 기존 프로젝트는 채널 제목을 사용한다.
    if ($ko === "") {
        $ko = $channelTitle;
        if ($en !== "" && substr($ko, -strlen($en)) === $en && strlen($ko) > strlen($en)) {
            $ko = trim(substr($ko, 0, -strlen($en)));
        } elseif (preg_match('/^(.+[\x{AC00}-\x{D7A3}])\h+((?=[^\r\n]*[A-Za-z])[A-Za-z0-9][^\x{AC00}-\x{D7A3}\r\n]*)$/u', $ko, $matches)) {
            $ko = trim($matches[1]);
            $en = $en !== "" ? $en : trim($matches[2]);
        }
    }

    return ["ko" => $ko, "en" => $en, "raw_title" => $rawTitle, "raw_title_en" => $rawTitleEN];
}

// Poster가 한 단어만 다음 줄에 남지 않도록 앞 단어와 연결한다.
function formatProjectEnglishTitle($title) {
    $title = preg_replace_callback('/\h+(Poster)$/iu', function ($matches) {
        return "\u{00A0}" . $matches[1];
    }, trim($title));
    return htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// 설명문에 등장하는 단어는 제외하고 메모 상단의 분류 줄만 읽는다.
function getProjectCategory($text) {
    $header = preg_split('/^\h*(?:KO|EN):/mi', normalizeArenaProjectText($text), 2)[0];
    foreach (explode("\n", $header) as $line) {
        if (preg_match('/^(?:Category:\h*)?(Editorial|Poster|Stationery)\h+Design$/i', trim($line), $matches)) {
            return strtolower($matches[1]);
        }
    }
    return '';
}