
<?php

require_once __DIR__ . '/project-titles.php';

require_once __DIR__ . '/arena-client.php';

$isLandscapePreview = ($worksLayout ?? '') === 'landscape';

// 메모 상단의 제작 날짜를 정렬용 숫자로 변환한다.
function getProjectDateSortKey($text) {
    $text = normalizeArenaProjectText($text);
    $header = preg_split('/^\h*(?:KO|EN):/mi', $text, 2)[0];
    $date = "";
    if (preg_match('/^\h*(?:Date|Year):\h*([^\r\n]*)/mi', $header, $matches)) {
        $date = trim($matches[1]);
    } else {
        foreach (preg_split('/\r\n|\r|\n/', $header) as $line) {
            if (preg_match('/^\d{4}(?:[.\/-]\d{1,2}){0,2}\.?$/', trim($line))) {
                $date = trim($line);
                break;
            }
        }
    }

    if (!preg_match('/^(\d{4})(?:[.\/-](\d{1,2}))?(?:[.\/-](\d{1,2}))?\.?$/', $date, $parts)) {
        return 0;
    }
    $year = (int)$parts[1];
    $month = isset($parts[2]) ? (int)$parts[2] : 1;
    $day = isset($parts[3]) ? (int)$parts[3] : 1;
    return checkdate($month, $day, $year) ? $year * 10000 + $month * 100 + $day : 0;
}

// 메인 채널의 프로젝트 목록
$forceRefresh = ($_GET['refresh'] ?? '') === '1';
$portfolio = getArenaData(
    "https://api.are.na/v3/channels/portfolio-cpwgarmmce8/contents?per=100",
    $forceRefresh
);

$projects = [];
$contentUrls = [];
foreach (($portfolio['data'] ?? []) as $channel) {
    if (($channel['type'] ?? '') === 'Channel') {
        $contentUrls[] = 'https://api.are.na/v3/channels/' . $channel['id'] . '/contents?per=100';
    }
}
$channelContents = getArenaDataBatch($contentUrls, $forceRefresh);

foreach (($portfolio["data"] ?? []) as $channel) {

    if (($channel["type"] ?? "") !== "Channel") {
        continue;
    }

    $id = $channel["id"];
    $title = $channel["title"] ?? "UNTITLED";

    // 프로젝트 채널에서 대표 이미지 가져오기
    $contentUrl = "https://api.are.na/v3/channels/" . $id . "/contents?per=100";
    $contents = $channelContents[$contentUrl] ?? [];

    $cover = null;
    $coverSrcset = '';
    $coverWidth = 0;
    $coverHeight = 0;

    foreach (($contents["data"] ?? []) as $block) {
        if (($block["type"] ?? "") === "Image") {
            $image = $block['image'] ?? [];
            $animatedFormat = in_array($image['content_type'] ?? '', ['image/gif', 'image/webp'], true);
            if ($animatedFormat) {
                // GIF와 WebP는 원본을 사용해 애니메이션을 유지한다.
                $cover = $image['src'] ?? $image['large']['src'] ?? null;
            } else {
                $cover = $image['small']['src'] ?? $image['display']['src']
                    ?? $image['medium']['src'] ?? $image['large']['src'] ?? null;
                $smallWidth = (int)($image['small']['width'] ?? 0);
                $retina = $image['small']['src_2x'] ?? null;
                if ($cover && $smallWidth > 0 && $retina && $retina !== $cover) {
                    $retinaWidth = min($smallWidth * 2, (int)($image['width'] ?? $smallWidth * 2));
                    $coverSrcset = $cover . ' ' . $smallWidth . 'w, ' . $retina . ' ' . $retinaWidth . 'w';
                }
            }
            $coverWidth = (int)($image['width'] ?? 0);
            $coverHeight = (int)($image['height'] ?? 0);

            if ($cover) {
                break;
            }
        }
    }

    // 상세 페이지와 같은 첫 유효 Text 블록에서 제목과 날짜를 가져온다.
    $text = getArenaProjectText($contents["data"] ?? []);
    $titles = getProjectTitles($text, $title);

    $projects[] = [
        "id" => $id,
        "title" => $titles["ko"],
        "title_en" => $titles["en"],
        "category" => getProjectCategory($text),
        "cover" => $cover,
        "cover_srcset" => $coverSrcset,
        "cover_width" => $coverWidth,
        "cover_height" => $coverHeight,
        "date_sort" => getProjectDateSortKey($text),
        "original_order" => count($projects)
    ];
}

// 최신 작업부터 표시. 날짜가 없으면 뒤로, 같은 날짜면 기존 순서 유지.
usort($projects, function ($a, $b) {
    return ($b["date_sort"] <=> $a["date_sort"])
        ?: ($a["original_order"] <=> $b["original_order"]);
});

// 썸네일의 실제 폭(공통 여백과 이미지 90% 크기)을 기준으로 선택한다.
$thumbnailSizes = '(min-width: 1460px) 370px, (min-width: 901px) calc(28.2vw - 42px), (min-width: 601px) calc(45vw - 73.8px), calc(90vw - 64.8px)';

?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Graphic design portfolio of junyoung seo.">
    <meta property="og:type" content="website">
    <meta property="og:title" content="junyoung seo">
    <meta property="og:site_name" content="junyoung seo">
    <meta property="og:description" content="Graphic design portfolio of junyoung seo.">
    <meta property="og:url" content="https://seohjunyoung.github.io/">
    <title><?php echo $isLandscapePreview ? 'Works 가로 썸네일 비교 — junyoung seo' : 'junyoung seo'; ?></title>
    <link rel="preconnect" href="https://images.are.na">
    <link rel="preconnect" href="https://d2w9rnfcy7mm78.cloudfront.net">
    <?php if (!empty($projects[0]['cover'])): ?>
        <link rel="preload" as="image"
              href="<?php echo htmlspecialchars($projects[0]['cover'], ENT_QUOTES, 'UTF-8'); ?>"
              <?php if ($projects[0]['cover_srcset'] !== ''): ?>
                  imagesrcset="<?php echo htmlspecialchars($projects[0]['cover_srcset'], ENT_QUOTES, 'UTF-8'); ?>"
                  imagesizes="<?php echo $thumbnailSizes; ?>"
              <?php endif; ?>
              fetchpriority="high">
    <?php endif; ?>
    <?php require __DIR__ . '/font-links.php'; ?>
<link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
    <?php if ($isLandscapePreview): ?>
        <meta name="robots" content="noindex, nofollow">
        <link rel="stylesheet" href="works-landscape.css?v=<?php echo filemtime(__DIR__ . '/works-landscape.css'); ?>">
    <?php endif; ?>
</head>

<body class="works-page<?php echo $isLandscapePreview ? ' works-landscape' : ''; ?>">
<span id="category-all" class="filter-target" aria-hidden="true"></span>
<span id="category-editorial" class="filter-target" aria-hidden="true"></span>
<span id="category-poster" class="filter-target" aria-hidden="true"></span>
<span id="category-stationery" class="filter-target" aria-hidden="true"></span>


<?php require __DIR__ . '/header.php'; ?>


<main>
    <h2>SELECTED WORKS</h2>

    <?php if ($isLandscapePreview): ?>
        <div class="layout-preview-bar">
            <span>가로 썸네일 비교 / 3열 / 4:3</span>
            <a href="index.php" target="_blank" rel="noopener">기존 Works 열기 ↗</a>
        </div>
    <?php endif; ?>

<section class="projects" aria-label="Projects">

        <?php foreach ($projects as $projectIndex => $project): ?>

            <a class="project-card"
               data-category="<?php echo htmlspecialchars($project['category'], ENT_QUOTES, 'UTF-8'); ?>"
               href="project.php?id=<?php echo urlencode((string)$project['id']); ?>">

                <div class="thumbnail">
                    <?php if ($project["cover"]): ?>
                        <img
                            src="<?php echo htmlspecialchars($project['cover'], ENT_QUOTES, 'UTF-8'); ?>"
                            alt="<?php echo htmlspecialchars($project['title'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?php if ($project['cover_srcset'] !== ''): ?>
                                srcset="<?php echo htmlspecialchars($project['cover_srcset'], ENT_QUOTES, 'UTF-8'); ?>"
                                sizes="<?php echo $thumbnailSizes; ?>"
                            <?php endif; ?>
                            <?php if ($project['cover_width'] > 0 && $project['cover_height'] > 0): ?>
                                width="<?php echo $project['cover_width']; ?>"
                                height="<?php echo $project['cover_height']; ?>"
                            <?php endif; ?>
                            loading="<?php echo $projectIndex === 0 ? 'eager' : 'lazy'; ?>"
                            decoding="async"
                            fetchpriority="<?php echo $projectIndex === 0 ? 'high' : 'auto'; ?>"
                        >
                    <?php else: ?>
                        <span>NO IMAGE</span>
                    <?php endif; ?>
                </div>

                <p>
                    <?php if ($project["title_en"] !== ""): ?>
                        <span lang="en"><?php echo formatProjectEnglishTitle($project["title_en"]); ?></span><br>
                    <?php endif; ?>
                    <?php echo htmlspecialchars($project["title"], ENT_QUOTES, 'UTF-8'); ?>
                </p>

            </a>

        <?php endforeach; ?>

    </section>
</main>

<footer>
    © 2026 junyoung seo
</footer>

</body>
</html>
