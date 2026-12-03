<?php $categoryLinkPrefix = isset($isLandscapePreview) ? '' : 'index.php'; ?>
<header class="site-header">
    <a href="index.php" class="site-logo">junyoung seo</a>
    <nav class="site-nav" aria-label="Main navigation">
        <a href="index.php">Works</a>
        <details class="category-menu">
            <summary>Categories</summary>
            <div class="project-filters" role="group" aria-label="Filter projects" lang="en">
                <a href="<?php echo $categoryLinkPrefix; ?>#category-all" data-filter="all">All</a>
                <a href="<?php echo $categoryLinkPrefix; ?>#category-editorial" data-filter="editorial">Editorial</a>
                <a href="<?php echo $categoryLinkPrefix; ?>#category-poster" data-filter="poster">Poster</a>
                <a href="<?php echo $categoryLinkPrefix; ?>#category-stationery" data-filter="stationery">Stationery</a>
            </div>
        </details>
        <a href="about.php">About</a>
    </nav>
</header>
