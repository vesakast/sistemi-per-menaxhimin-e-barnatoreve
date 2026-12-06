<?php
declare(strict_types=1);

require_once __DIR__ . '/_functions.php';

$aboutContent = hb_design_public($pdo)['content']['about'];
$aboutGallery = [];
foreach ($aboutContent['gallery'] as $mediaUrl) {
    if (!is_string($mediaUrl) || $mediaUrl === '') {
        continue;
    }
    $aboutGallery[] = [
        'url' => $mediaUrl,
        'video' => in_array(
            strtolower(pathinfo((string) parse_url($mediaUrl, PHP_URL_PATH), PATHINFO_EXTENSION)),
            ['mp4', 'webm'],
            true
        ),
    ];
}
$educationCards = [];
foreach (['one', 'two', 'three', 'four'] as $number) {
    $educationCards[] = [
        'title' => $aboutContent['education_' . $number . '_title'],
        'text' => $aboutContent['education_' . $number . '_text'],
    ];
}

web_header('Rreth nesh');
?>
<section class="page-intro" data-reveal>
    <p class="eyebrow" data-design-content="about.intro_eyebrow"><?= e($aboutContent['intro_eyebrow']) ?></p>
    <h1 class="page-title" data-design-content="about.intro_title"><?= e($aboutContent['intro_title']) ?></h1>
    <p data-design-content="about.intro_description"><?= e($aboutContent['intro_description']) ?></p>
</section>
<section class="about-story" data-reveal>
    <div class="about-image">
        <div class="about-media-grid" data-content-gallery-display="about">
            <?php if ($aboutGallery === []): ?>
                <span class="image-placeholder" role="img" aria-label="Pamje ilustruese e HerbaBloom">
                    <i class="bi bi-leaf" aria-hidden="true"></i><span>Kujdes i përzgjedhur me vëmendje</span>
                </span>
            <?php endif; ?>
            <?php foreach ($aboutGallery as $index => $media): ?>
                <figure class="about-media-card">
                    <?php if ($media['video']): ?>
                        <video src="<?= e($media['url']) ?>" aria-label="<?= e('Videoja rreth nesh ' . ($index + 1)) ?>" controls playsinline preload="metadata"></video>
                    <?php else: ?>
                        <img src="<?= e($media['url']) ?>" alt="<?= e('Fotografia rreth nesh ' . ($index + 1)) ?>" loading="lazy">
                    <?php endif; ?>
                </figure>
            <?php endforeach; ?>
        </div>
    </div>
    <article class="about-copy">
        <p class="eyebrow" data-design-content="about.story_eyebrow"><?= e($aboutContent['story_eyebrow']) ?></p>
        <h2 data-design-content="about.story_title"><?= e($aboutContent['story_title']) ?></h2>
        <p data-design-content="about.story_paragraph_one"><?= e($aboutContent['story_paragraph_one']) ?></p>
        <p data-design-content="about.story_paragraph_two"><?= e($aboutContent['story_paragraph_two']) ?></p>
        <h3 data-design-content="about.commitment_title"><?= e($aboutContent['commitment_title']) ?></h3>
        <p data-design-content="about.commitment_text"><?= e($aboutContent['commitment_text']) ?></p>
        <h3 data-design-content="about.values_title"><?= e($aboutContent['values_title']) ?></h3>
        <ul>
            <li data-design-content="about.value_one"><?= e($aboutContent['value_one']) ?></li>
            <li data-design-content="about.value_two"><?= e($aboutContent['value_two']) ?></li>
            <li data-design-content="about.value_three"><?= e($aboutContent['value_three']) ?></li>
        </ul>
    </article>
</section>
<section class="store-section about-education" data-reveal>
    <p class="eyebrow" data-design-content="about.education_eyebrow"><?= e($aboutContent['education_eyebrow']) ?></p>
    <h2 data-design-content="about.education_title"><?= e($aboutContent['education_title']) ?></h2>
    <div class="about-info-grid">
        <?php foreach ($educationCards as $index => $card): ?>
            <article class="content-card">
                <h3 data-design-content="<?= e('about.education_' . ['one', 'two', 'three', 'four'][$index] . '_title') ?>"><?= e($card['title']) ?></h3>
                <p data-design-content="<?= e('about.education_' . ['one', 'two', 'three', 'four'][$index] . '_text') ?>"><?= e($card['text']) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<aside class="notice product-info-note" role="note" data-reveal>
    <strong>Informacion për produktet:</strong> Përbërja dhe udhëzimet ndryshojnë sipas produktit. Kontrollo etiketën për përbërjen, përdorimin dhe paralajmërimet përkatëse.
</aside>
<aside class="notice confirm-copy health-notice" role="note" data-reveal>
    <strong>Shënim i rëndësishëm:</strong> Përshkrimet në këtë faqe janë informuese dhe nuk premtojnë trajtim apo parandalim të sëmundjeve; ato nuk zëvendësojnë këshillën e profesionistit shëndetësor. Përbërjen, përdorimin dhe paralajmërimet specifike kontrolloji në etiketën e secilit produkt.
    <p>Burime për lexim të mëtejshëm:
        <a href="https://www.fda.gov/consumers/consumer-updates/fda-101-dietary-supplements" target="_blank" rel="noopener noreferrer">FDA – Dietary Supplements</a>
        dhe <a href="https://www.nccih.nih.gov/health/herbsataglance" target="_blank" rel="noopener noreferrer">NCCIH – Herbs at a Glance</a>.
    </p>
</aside>
<?php web_footer(); ?>
