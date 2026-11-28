<?php

require_once __DIR__ . '/project-titles.php';

// 프로젝트 ID 가져오기
$id = $_GET["id"] ?? "";

// 숫자 ID만 허용
if (!ctype_digit((string)$id)) {
    http_response_code(400);
    exit("Invalid project ID");
}

require_once __DIR__ . '/arena-client.php';

// 프로젝트 정보
$project = getArenaData(
    "https://api.are.na/v3/channels/" . $id
);
// 프로젝트 이미지 목록
$contents = getArenaData(
    "https://api.are.na/v3/channels/" . $id . "/contents?per=100"
);

$title = $project["title"] ?? "UNTITLED";
$images = [];

$projectText = getArenaProjectText($contents["data"] ?? []);
// 프로젝트 정보 및 한영 설명 분리
$projectYear = "";
$projectCategory = "";
$projectRole = "";
$projectTitleEN = "";
$projectType = "";
$preamble = [];
$descriptionKO = "";
$descriptionEN = "";

$section = "";

foreach (preg_split('/\r\n|\r|\n/', $projectText) as $line) {
    $line = trim($line);

    if ($line === "") {
        continue;
    }

    if (preg_match('/^(?:Year|Date):\s*(.*)$/i', $line, $matches)) {
        $projectYear = $matches[1];
        $section = "";
    } elseif (preg_match('/^Title KO:\s*(.*)$/i', $line, $matches)) {
        $section = "";
    } elseif (preg_match('/^Title EN:\s*(.*)$/i', $line, $matches)) {
        $projectTitleEN = $matches[1];
        $section = "";
    } elseif (preg_match('/^Type:\s*(.*)$/i', $line, $matches)) {
        $projectType = $matches[1];
        $section = "";
    } elseif (preg_match('/^Category:\s*(.*)$/i', $line, $matches)) {
        $projectCategory = $matches[1];
        $section = "";
    } elseif (preg_match('/^Role:\s*(.*)$/i', $line, $matches)) {
        $projectRole = $matches[1];
        $section = "";
    } elseif (preg_match('/^KO:\s*(.*)$/i', $line, $matches)) {
        $section = "KO";
        $descriptionKO .= $matches[1];
    } elseif (preg_match('/^EN:\s*(.*)$/i', $line, $matches)) {
        $section = "EN";
        $descriptionEN .= $matches[1];
    } elseif ($section === "KO") {
        $descriptionKO .= ($descriptionKO !== "" ? "\n" : "") . $line;
    } elseif ($section === "EN") {
        $descriptionEN .= ($descriptionEN !== "" ? "\n" : "") . $line;
    } else {
        $preamble[] = $line;
    }
}

// 이름표 없이 작성한 기존 정보도 지원: 제목, 분야, 상업 여부, 날짜.
$titles = getProjectTitles($projectText, $title);
$projectTitleEN = $titles["en"];
foreach ($preamble as $line) {
    if ($line === $titles["raw_title"] || $line === $titles["raw_title_en"]) {
        continue;
    } elseif (preg_match('/^(Non[\s-]*Commercial|Commercial)$/i', $line)) {
        if ($projectType === "") {
            $projectType = stripos($line, 'Non') === 0 ? 'Non-Commercial' : 'Commercial';
        }
    } elseif (preg_match('/^\d{4}(?:[.\/-]\d{1,2}){0,2}\.?$/', $line)) {
        if ($projectYear === "") {
            $projectYear = $line;
        }
    } elseif ($line === $title) {
        continue;
    } elseif (strpos($line, $title) === 0) {
        if ($projectTitleEN === "") {
            $projectTitleEN = trim(substr($line, strlen($title)));
        }
    } elseif ($projectCategory === "") {
        $projectCategory = $line;
    }
}
$title = $titles["ko"];
foreach (($contents["data"] ?? []) as $block) {

    if (($block["type"] ?? "") !== "Image") {
        continue;
    }

    $image = $block["image"]["large"]["src"]
        ?? $block["image"]["display"]["src"]
        ?? null;

    if ($image) {
        $images[] = [
            "src" => $image,
            "title" => $block["title"] ?? ""
        ];
    }
}

?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title); ?></title>
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
</head>

<body>


<header class="site-header">

    <a href="index.php" class="site-logo">junyoung seo</a>

    <nav class="site-nav">
        <a href="index.php">Works</a>
        <a href="about.php">About</a>
        <a href="about.php#contact">Contact</a>
    </nav>

</header>

<main class="project-detail">

    <a href="index.php" class="back-link">← BACK TO WORK</a>



<section class="project-info-grid">

    <div class="project-info-title">
        <h1 class="project-title">
            <?php if ($projectTitleEN !== ""): ?>
                <span class="project-title-en" lang="en"><?php echo htmlspecialchars($projectTitleEN, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
            <span class="project-title-ko" lang="ko"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></span>
        </h1>
        <?php $metadata = array_filter([$projectCategory, $projectType, $projectYear, $projectRole], function ($value) { return $value !== ""; }); ?>
        <?php if ($metadata): ?>
            <div class="project-metadata">
                <?php foreach ($metadata as $value): ?>
                    <p><?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="project-info-description">

        <div class="project-text-grid">

            <div class="project-text-en" lang="en">
                <?php echo nl2br(htmlspecialchars($descriptionEN, ENT_QUOTES, 'UTF-8')); ?>
            </div>

            <div class="project-text-ko" lang="ko">
                <?php echo nl2br(htmlspecialchars($descriptionKO, ENT_QUOTES, 'UTF-8')); ?>
            </div>

        </div>

    </div>

</section>
    <section class="project-images">

        <?php foreach ($images as $image): ?>

            <figure>
                <img
                    src="<?php echo htmlspecialchars($image["src"], ENT_QUOTES, 'UTF-8'); ?>"
                    alt="<?php echo htmlspecialchars($image["title"], ENT_QUOTES, 'UTF-8'); ?>"
                    loading="lazy"
                >
            </figure>

        <?php endforeach; ?>

    </section>

</main>

<footer>
    © 2026 junyoung seo
</footer>

</body>
</html>
