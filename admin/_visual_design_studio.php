<?php
declare(strict_types=1);

function hb_design_admin_path_name(string $path): string
{
    return 'design[' . str_replace('.', '][', $path) . ']';
}

function hb_design_admin_image_picker(
    string $path,
    string $label,
    string $value,
    string $uploadField,
    string $localLabel,
    array $localImages
): void {
    $fileId = 'design-upload-' . str_replace('.', '-', $path);
    $pickerId = 'design-local-' . str_replace('.', '-', $path);
    echo '<input type="hidden" name="' . e(hb_design_admin_path_name($path)) . '" value="' . e($value)
        . '" data-design-value data-design-path="' . e($path) . '">';
    echo '<div class="field"><label for="' . e($fileId) . '">' . e($label) . '</label>';
    echo '<input id="' . e($fileId) . '" type="file" name="' . e($uploadField)
        . '" accept="image/jpeg,image/png,image/webp,image/avif" data-design-upload-path="' . e($path) . '">';
    echo '<p class="help">JPG, PNG, WebP ose AVIF; maksimumi 8 MB.</p>';
    echo '<label for="' . e($pickerId) . '">' . e($localLabel) . '</label>';
    echo '<select id="' . e($pickerId) . '" data-design-media-picker="' . e($path) . '">';
    echo '<option value="">Zgjidh një fotografi ekzistuese ose bosh</option>';
    foreach ($localImages as $url => $name) {
        echo '<option value="' . e($url) . '"' . ($value === $url ? ' selected' : '') . '>'
            . e($name) . '</option>';
    }
    echo '</select></div>';
}

function hb_design_admin_gallery(string $section, array $gallery): void
{
    echo '<div class="design-media-list" data-content-media-list="' . e($section) . '">';
    if ($gallery === []) {
        echo '<p class="help">Nuk ka media të publikuara në këtë galeri.</p>';
    }
    foreach ($gallery as $index => $mediaUrl) {
        if (!is_string($mediaUrl) || $mediaUrl === '') {
            continue;
        }
        $isVideo = in_array(
            strtolower(pathinfo((string) parse_url($mediaUrl, PHP_URL_PATH), PATHINFO_EXTENSION)),
            ['mp4', 'webm'],
            true
        );
        echo '<figure class="design-media-item">';
        echo '<input type="hidden" name="design[content][' . e($section) . '][gallery][]" value="' . e($mediaUrl)
            . '" data-content-gallery-item="' . e($section) . '" data-content-media-index="' . e((string) $index) . '">';
        echo '<button class="design-media-open" type="button" data-design-media-open data-media-url="' . e($mediaUrl)
            . '" data-media-type="' . ($isVideo ? 'video' : 'image') . '" aria-label="Shiko '
            . ($isVideo ? 'videon' : 'fotografinë') . ' në madhësi të plotë">';
        if ($isVideo) {
            echo '<video src="' . e($mediaUrl) . '" muted playsinline preload="metadata"></video>';
        } else {
            echo '<img src="' . e($mediaUrl) . '" alt="" loading="lazy">';
        }
        echo '</button>';
        echo '<label><input type="checkbox" name="content_remove[' . e($section) . '][]" value="' . e($mediaUrl)
            . '" data-content-remove="' . e($section) . '" data-content-media-index="' . e((string) $index) . '"> Hiqe nga faqja</label>';
        echo '</figure>';
    }
    echo '</div>';
}

function hb_design_admin_input(string $path, string $label, mixed $value, string $type = 'text', array $attributes = []): void
{
    $id = 'design-' . str_replace('.', '-', $path);
    $name = hb_design_admin_path_name($path);
    $attributeText = '';
    foreach ($attributes as $key => $attributeValue) {
        $attributeText .= ' ' . e($key) . '="' . e((string) $attributeValue) . '"';
    }

    if ($type === 'checkbox') {
        echo '<div class="field"><label class="design-toggle"><input type="hidden" name="' . e($name) . '" value="0">';
        echo '<input id="' . e($id) . '" type="checkbox" name="' . e($name)
            . '" value="1" data-design-value data-design-path="' . e($path) . '"'
            . ((bool) $value ? ' checked' : '') . '><span>' . e($label) . '</span></label></div>';
        return;
    }

    echo '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>';
    if ($type === 'color') {
        echo '<div class="design-color-control"><input id="' . e($id) . '" type="color" value="' . e((string) $value)
            . '" data-design-color data-design-path="' . e($path) . '" aria-label="' . e($label) . '">';
        echo '<input type="text" value="' . e((string) $value) . '" maxlength="7" pattern="#[0-9a-fA-F]{6}"'
            . ' data-design-color-text data-design-path="' . e($path) . '" aria-label="' . e($label) . ' HEX">';
        echo '<input type="hidden" name="' . e($name) . '" value="' . e((string) $value) . '"'
            . ' data-design-value data-design-path="' . e($path) . '"></div>';
    } elseif ($type === 'textarea') {
        echo '<textarea id="' . e($id) . '" name="' . e($name) . '" data-design-value data-design-path="' . e($path)
            . '"' . $attributeText . '>' . e((string) $value) . '</textarea>';
    } else {
        echo '<input id="' . e($id) . '" type="' . e($type) . '" name="' . e($name) . '" value="' . e((string) $value)
            . '" data-design-value data-design-path="' . e($path) . '"' . $attributeText . '>';
    }
    echo '</div>';
}

function hb_design_admin_select(string $path, string $label, string $value, array $options): void
{
    $id = 'design-' . str_replace('.', '-', $path);
    echo '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>';
    echo '<select id="' . e($id) . '" name="' . e(hb_design_admin_path_name($path))
        . '" data-design-value data-design-path="' . e($path) . '">';
    foreach ($options as $optionValue => $optionLabel) {
        echo '<option value="' . e((string) $optionValue) . '"'
            . ((string) $value === (string) $optionValue ? ' selected' : '') . '>'
            . e((string) $optionLabel) . '</option>';
    }
    echo '</select></div>';
}

$designSchemaReady = hb_design_is_ready($pdo);
$designDefaults = hb_design_defaults();
$designDraft = $designSchemaReady ? (hb_design_read($pdo, 'draft_json') ?? hb_design_defaults()) : hb_design_defaults();
$designPublished = $designSchemaReady ? (hb_design_read($pdo, 'published_json') ?? hb_design_defaults()) : hb_design_defaults();
$designMeta = $designSchemaReady
    ? $pdo->query('SELECT updated_at,published_at,updated_by,published_by FROM me_web_design WHERE id=1')->fetch()
    : false;
$designProducts = $pdo->query(
    "SELECT slug,emri FROM me_produktet
     WHERE aktiv=1 AND i_dukshem_ne_web=1 ORDER BY emri"
)->fetchAll();
$designLocalImages = [];
$designLocalVideos = [];
foreach (glob(dirname(__DIR__) . '/web-images/*') ?: [] as $assetPath) {
    if (!is_file($assetPath)) {
        continue;
    }
    $extension = strtolower(pathinfo($assetPath, PATHINFO_EXTENSION));
    $url = app_url('/web-images/' . rawurlencode(basename($assetPath)));
    if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'avif'], true)) {
        $designLocalImages[$url] = basename($assetPath);
    } elseif (in_array($extension, ['mp4', 'webm'], true)) {
        $designLocalVideos[$url] = basename($assetPath);
    }
}
$designPreviewSlug = (string) ($designProducts[0]['slug'] ?? '');
$designInitialJson = json_encode(
    $designDraft,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$designDefaultsJson = json_encode(
    $designDefaults,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
?>
<section class="panel visual-design-studio" id="visual-design-studio">
    <div class="design-heading">
        <div>
            <p class="eyebrow">HerbaBloom Visual Design Studio</p>
            <h2>Personalizimi i dizajnit</h2>
            <p class="help">Ndryshimet shfaqen në preview. Vizitorët i shohin vetëm pasi të publikohen.</p>
        </div>
        <span class="design-status"><?= $designMeta && $designMeta['published_at'] ? 'Publikuar: ' . e($designMeta['published_at']) : 'Dizajni bazë është aktiv' ?></span>
    </div>

    <?php if (!$designSchemaReady): ?>
        <div class="alert error" role="alert">
            Visual Design Studio nuk mund të ruajë konfigurime derisa të krijohet tabela e tij.
            Ekzekutoni një herë migrimin <code>database/migrations/003_visual_design_studio.sql</code>.
            Të dhënat ekzistuese nuk preken.
        </div>
    <?php else: ?>
        <div class="design-workspace">
            <form method="post" enctype="multipart/form-data" class="design-controls" data-design-form
                data-initial-config="<?= e($designInitialJson) ?>"
                data-default-config="<?= e($designDefaultsJson) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_design_draft" data-design-action>
                <input type="hidden" name="<?= e(hb_design_admin_path_name('palette.preset')) ?>" value="<?= e($designDraft['palette']['preset']) ?>" data-design-value data-design-path="palette.preset">

                <div class="design-quick-guide" role="note">
                    <strong>Si ta ndryshosh dizajnin</strong>
                    <span>1. Zgjidh temën</span><span>2. Ndrysho seksionet</span><span>3. Shiko parapamjen</span><span>4. Ruaj ose publiko</span>
                </div>
                <nav class="design-section-nav" aria-label="Seksionet e dizajnit">
                    <a href="#design-snow">Bora</a><a href="#design-palette">Tema dhe ngjyra</a><a href="#design-background">Sfondi</a>
                    <a href="#design-content">Ballina dhe rreth nesh</a><a href="#design-typography">Tipografia</a><a href="#design-products">Produktet</a>
                    <a href="#design-hero">Ballina</a><a href="#design-header-footer">Header dhe footer</a>
                </nav>
                <div class="design-action-dock">
                    <div class="design-actions">
                        <button class="btn btn-outline-forest" type="button" data-design-preview>Shiko parapamjen</button>
                        <button class="btn btn-forest" type="submit" data-design-submit="draft">Ruaj draftin</button>
                        <button class="btn btn-forest" type="submit" data-design-submit="publish">Publiko dizajnin</button>
                        <button class="btn btn-outline-forest" type="button" data-design-reset>Rivendos ndryshimet e paruajtura</button>
                        <button class="btn btn-outline-forest" type="button" data-design-default>Ngarko dizajnin fillestar</button>
                    </div>
                    <p class="help" data-design-message aria-live="polite"></p>
                </div>

                <fieldset class="design-fieldset" id="design-snow">
                    <legend>Bora</legend>
                    <div hidden><?php hb_design_admin_input('effects.snow', 'Aktivizo borën', $designDraft['effects']['snow'], 'checkbox'); ?></div>
                    <div class="design-actions" role="group" aria-label="Animacioni i borës">
                        <button type="button" class="btn btn-outline-forest" data-snow-setting="1" aria-pressed="<?= $designDraft['effects']['snow'] ? 'true' : 'false' ?>">Shto borën</button>
                        <button type="button" class="btn btn-outline-forest" data-snow-setting="0" aria-pressed="<?= $designDraft['effects']['snow'] ? 'false' : 'true' ?>">Hiq borën</button>
                    </div>
                    <p class="help">Zgjidh gjendjen, kontrollo parapamjen dhe publiko dizajnin për ta zbatuar në dyqan dhe panel.</p>
                </fieldset>

                <fieldset class="design-fieldset" id="design-palette">
                    <legend>Paleta e ngjyrave</legend>
                    <div class="design-preset-list" aria-label="Tema të gatshme">
                        <button type="button" class="btn btn-outline-forest" data-design-preset="yellow" aria-pressed="<?= $designDraft['palette']['preset'] === 'yellow' ? 'true' : 'false' ?>">Golden Meadow</button>
                        <button type="button" class="btn btn-outline-forest" data-design-preset="bright" aria-pressed="<?= $designDraft['palette']['preset'] === 'bright' ? 'true' : 'false' ?>">Vivid Bloom</button>
                        <button type="button" class="btn btn-outline-forest" data-design-preset="earth" aria-pressed="<?= $designDraft['palette']['preset'] === 'earth' ? 'true' : 'false' ?>">Earth &amp; Beige</button>
                        <button type="button" class="btn btn-outline-forest" data-design-preset="sky" aria-pressed="<?= $designDraft['palette']['preset'] === 'sky' ? 'true' : 'false' ?>">Sky Blue</button>
                        <button type="button" class="btn btn-outline-forest" data-design-preset="rose" aria-pressed="<?= $designDraft['palette']['preset'] === 'rose' ? 'true' : 'false' ?>">Rose Garden</button>
                        <button type="button" class="btn btn-outline-forest" data-design-preset="original" aria-pressed="<?= $designDraft['palette']['preset'] === 'original' ? 'true' : 'false' ?>">Original HerbaBloom</button>
                    </div>
                    <p class="help design-preset-help">Zgjidh një temë si pikënisje. Pastaj mund t’i ndryshosh ngjyrat veç e veç te fushat më poshtë.</p>
                    <?php
                    $paletteLabels = [
                        'primary' => 'Primary', 'secondary' => 'Secondary', 'accent' => 'Accent',
                        'page_background' => 'Sfondi i faqes', 'header_background' => 'Sfondi i header-it',
                        'footer_background' => 'Sfondi i footer-it', 'card_background' => 'Sfondi i kartës',
                        'product_title' => 'Titulli i produktit', 'body_text' => 'Teksti i faqes',
                        'price' => 'Çmimi', 'button_background' => 'Sfondi i butonit',
                        'button_text' => 'Teksti i butonit', 'hover' => 'Hover',
                        'sale_badge' => 'Etiketa e ofertës', 'out_of_stock_badge' => 'Etiketa pa stok',
                        'announcement_background' => 'Sfondi i shiritit lëvizës',
                        'announcement_text' => 'Teksti i shiritit lëvizës',
                        'benefit_background' => 'Sfondi i përfitimeve',
                        'benefit_accent' => 'Ngjyra dytësore e përfitimeve',
                        'benefit_text' => 'Teksti dhe ikonat e përfitimeve',
                        'benefit_muted' => 'Teksti i vogël i përfitimeve',
                    ];
                    foreach ($paletteLabels as $key => $label) {
                        hb_design_admin_input('palette.' . $key, $label, $designDraft['palette'][$key], 'color');
                    }
                    ?>
                </fieldset>

                <fieldset class="design-fieldset" id="design-background">
                    <legend>Sfondi dhe fotografitë</legend>
                    <?php hb_design_admin_input('background.enabled', 'Aktivizo sfondin', $designDraft['background']['enabled'], 'checkbox'); ?>
                    <?php hb_design_admin_image_picker('background.image', 'Fotografia e sfondit', $designDraft['background']['image'], 'design_background_image', 'Zgjidh nga fotografitë lokale', $designLocalImages); ?>
                    <?php hb_design_admin_select('background.position', 'Pozicioni', $designDraft['background']['position'], array_combine(['center center','center top','center bottom','left center','right center'], ['Qendër','Sipër','Poshtë','Majtas','Djathtas'])); ?>
                    <?php hb_design_admin_select('background.size', 'Madhësia', $designDraft['background']['size'], ['cover' => 'Cover', 'contain' => 'Contain', 'auto' => 'Auto']); ?>
                    <?php hb_design_admin_input('background.opacity', 'Opaciteti i imazhit (%)', $designDraft['background']['opacity'], 'number', ['min' => 0, 'max' => 100, 'step' => 1]); ?>
                    <?php hb_design_admin_input('background.overlay_color', 'Ngjyra overlay', $designDraft['background']['overlay_color'], 'color'); ?>
                    <?php hb_design_admin_input('background.overlay_opacity', 'Transparenca overlay (%)', $designDraft['background']['overlay_opacity'], 'number', ['min' => 0, 'max' => 100, 'step' => 1]); ?>
                    <?php hb_design_admin_input('background.blur', 'Blur (px)', $designDraft['background']['blur'], 'number', ['min' => 0, 'max' => 20, 'step' => 1]); ?>
                    <div class="design-checks">
                        <?php hb_design_admin_input('background.sections.body', 'Sfondi i faqes', $designDraft['background']['sections']['body'], 'checkbox'); ?>
                        <?php hb_design_admin_input('background.sections.hero', 'Sfondi i Hero Section', $designDraft['background']['sections']['hero'], 'checkbox'); ?>
                        <?php hb_design_admin_input('background.sections.content', 'Sfondi i seksioneve/kartave', $designDraft['background']['sections']['content'], 'checkbox'); ?>
                    </div>
                </fieldset>

                <fieldset class="design-fieldset design-content-fieldset" id="design-content">
                    <legend>Përmbajtja e faqes</legend>
                    <p class="help design-content-intro">Ndrysho tekstet dhe mediat e ballinës ose faqes “Rreth nesh”. Zgjidh “Hiqe nga faqja” për median që nuk dëshiron më.</p>
                    <div class="design-content-section">
                        <h3>Ballina · Galeria dhe kategoritë</h3>
                        <?php hb_design_admin_input('content.home.gallery_eyebrow', 'Nëntitulli i galerisë', $designDraft['content']['home']['gallery_eyebrow'], 'text', ['maxlength' => 100]); ?>
                        <?php hb_design_admin_input('content.home.gallery_title', 'Titulli i galerisë', $designDraft['content']['home']['gallery_title'], 'text', ['maxlength' => 180]); ?>
                        <div class="field"><label for="content-home-gallery">Shto foto/video në ballinë</label>
                            <input id="content-home-gallery" type="file" name="content_uploads[home][]" accept="image/jpeg,image/png,image/webp,image/avif,video/mp4,video/webm" multiple data-content-upload="home">
                            <p class="help">Zgjidh disa skedarë nga kompjuteri. Fotot deri në 8 MB, videot deri në 50 MB secila; maksimumi 24 media.</p>
                        </div>
                        <?php hb_design_admin_gallery('home', $designDraft['content']['home']['gallery']); ?>
                        <?php hb_design_admin_input('content.home.categories_eyebrow', 'Nëntitulli i kategorive', $designDraft['content']['home']['categories_eyebrow'], 'text', ['maxlength' => 100]); ?>
                        <?php hb_design_admin_input('content.home.categories_title', 'Titulli i kategorive', $designDraft['content']['home']['categories_title'], 'text', ['maxlength' => 180]); ?>
                        <?php foreach ([
                            'barna-dhe-medikamente' => 'Përshkrimi: Barna dhe medikamente',
                            'cajra-bimore' => 'Përshkrimi: Çajra bimorë',
                            'kremra-salca-bimore' => 'Përshkrimi: Kremra dhe salca',
                            'vajra-esenciale' => 'Përshkrimi: Vajra esencialë',
                        ] as $slug => $label): ?>
                            <?php hb_design_admin_input('content.home.category_texts.' . $slug, $label, $designDraft['content']['home']['category_texts'][$slug], 'textarea', ['maxlength' => 500, 'rows' => 3]); ?>
                        <?php endforeach; ?>
                    </div>
                    <div class="design-content-section">
                        <h3>Ballina · Baneri informues</h3>
                        <?php hb_design_admin_input('content.home.banner_eyebrow', 'Nëntitulli', $designDraft['content']['home']['banner_eyebrow'], 'text', ['maxlength' => 100]); ?>
                        <?php hb_design_admin_input('content.home.banner_title', 'Titulli', $designDraft['content']['home']['banner_title'], 'text', ['maxlength' => 180]); ?>
                        <?php hb_design_admin_input('content.home.banner_description', 'Përshkrimi', $designDraft['content']['home']['banner_description'], 'textarea', ['maxlength' => 800, 'rows' => 3]); ?>
                        <?php hb_design_admin_input('content.home.banner_button', 'Teksti i butonit', $designDraft['content']['home']['banner_button'], 'text', ['maxlength' => 60]); ?>
                    </div>
                    <div class="design-content-section">
                        <h3>Rreth nesh · Fotografi/video</h3>
                        <div class="field"><label for="content-about-gallery">Shto foto/video te “Rreth nesh”</label>
                            <input id="content-about-gallery" type="file" name="content_uploads[about][]" accept="image/jpeg,image/png,image/webp,image/avif,video/mp4,video/webm" multiple data-content-upload="about">
                            <p class="help">Zgjidh disa fotografi ose video. Fotot deri në 8 MB, videot deri në 50 MB secila; maksimumi 24 media.</p>
                        </div>
                        <?php hb_design_admin_gallery('about', $designDraft['content']['about']['gallery']); ?>
                    </div>
                    <div class="design-content-section">
                        <h3>Rreth nesh · Hyrja dhe historia</h3>
                        <?php hb_design_admin_input('content.about.intro_eyebrow', 'Nëntitulli i hyrjes', $designDraft['content']['about']['intro_eyebrow'], 'text', ['maxlength' => 100]); ?>
                        <?php hb_design_admin_input('content.about.intro_title', 'Titulli i hyrjes', $designDraft['content']['about']['intro_title'], 'text', ['maxlength' => 180]); ?>
                        <?php hb_design_admin_input('content.about.intro_description', 'Përshkrimi i hyrjes', $designDraft['content']['about']['intro_description'], 'textarea', ['maxlength' => 800, 'rows' => 3]); ?>
                        <?php hb_design_admin_input('content.about.story_eyebrow', 'Nëntitulli i historisë', $designDraft['content']['about']['story_eyebrow'], 'text', ['maxlength' => 100]); ?>
                        <?php hb_design_admin_input('content.about.story_title', 'Titulli i historisë', $designDraft['content']['about']['story_title'], 'text', ['maxlength' => 220]); ?>
                        <?php hb_design_admin_input('content.about.story_paragraph_one', 'Historia · paragrafi 1', $designDraft['content']['about']['story_paragraph_one'], 'textarea', ['maxlength' => 1200, 'rows' => 4]); ?>
                        <?php hb_design_admin_input('content.about.story_paragraph_two', 'Historia · paragrafi 2', $designDraft['content']['about']['story_paragraph_two'], 'textarea', ['maxlength' => 1200, 'rows' => 4]); ?>
                        <?php hb_design_admin_input('content.about.commitment_title', 'Titulli i përkushtimit', $designDraft['content']['about']['commitment_title'], 'text', ['maxlength' => 120]); ?>
                        <?php hb_design_admin_input('content.about.commitment_text', 'Përshkrimi i përkushtimit', $designDraft['content']['about']['commitment_text'], 'textarea', ['maxlength' => 800, 'rows' => 3]); ?>
                        <?php hb_design_admin_input('content.about.values_title', 'Titulli i vlerave', $designDraft['content']['about']['values_title'], 'text', ['maxlength' => 120]); ?>
                        <?php hb_design_admin_input('content.about.value_one', 'Vlera 1', $designDraft['content']['about']['value_one'], 'textarea', ['maxlength' => 500, 'rows' => 2]); ?>
                        <?php hb_design_admin_input('content.about.value_two', 'Vlera 2', $designDraft['content']['about']['value_two'], 'textarea', ['maxlength' => 500, 'rows' => 2]); ?>
                        <?php hb_design_admin_input('content.about.value_three', 'Vlera 3', $designDraft['content']['about']['value_three'], 'textarea', ['maxlength' => 500, 'rows' => 2]); ?>
                    </div>
                    <div class="design-content-section">
                        <h3>Rreth nesh · Informacionet</h3>
                        <?php hb_design_admin_input('content.about.education_eyebrow', 'Nëntitulli', $designDraft['content']['about']['education_eyebrow'], 'text', ['maxlength' => 100]); ?>
                        <?php hb_design_admin_input('content.about.education_title', 'Titulli', $designDraft['content']['about']['education_title'], 'text', ['maxlength' => 180]); ?>
                        <?php foreach (['one' => 'Barna dhe medikamente', 'two' => 'Vitamina dhe suplemente', 'three' => 'Çajra dhe produkte bimore', 'four' => 'Vajra dhe kremra'] as $number => $defaultTitle): ?>
                            <?php hb_design_admin_input('content.about.education_' . $number . '_title', 'Titulli: ' . $defaultTitle, $designDraft['content']['about']['education_' . $number . '_title'], 'text', ['maxlength' => 120]); ?>
                            <?php hb_design_admin_input('content.about.education_' . $number . '_text', 'Përshkrimi: ' . $defaultTitle, $designDraft['content']['about']['education_' . $number . '_text'], 'textarea', ['maxlength' => 1200, 'rows' => 4]); ?>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <fieldset class="design-fieldset" id="design-typography">
                    <legend>Tipografia</legend>
                    <?php
                    $fontOptions = array_combine(
                        array_keys(hb_design_font_options()),
                        array_keys(hb_design_font_options())
                    );
                    foreach ([
                        'heading_font' => 'Fonti i titujve',
                        'description_font' => 'Fonti i përshkrimeve',
                        'body_font' => 'Fonti i tekstit',
                        'decorative_font' => 'Fonti dekorativ',
                        'price_font' => 'Fonti i çmimeve',
                    ] as $key => $label) {
                        hb_design_admin_select('typography.' . $key, $label, $designDraft['typography'][$key], $fontOptions);
                    }
                    hb_design_admin_input('typography.heading_size', 'Madhësia e titullit (px)', $designDraft['typography']['heading_size'], 'number', ['min' => 22, 'max' => 72]);
                    hb_design_admin_input('typography.body_size', 'Madhësia e tekstit (px)', $designDraft['typography']['body_size'], 'number', ['min' => 12, 'max' => 22]);
                    hb_design_admin_input('typography.weight', 'Trashësia (300–700)', $designDraft['typography']['weight'], 'number', ['min' => 300, 'max' => 700, 'step' => 100]);
                    hb_design_admin_input('typography.line_height', 'Lartësia e rreshtit', $designDraft['typography']['line_height'], 'number', ['min' => 1.2, 'max' => 2.2, 'step' => 0.05]);
                    ?>
                </fieldset>

                <fieldset class="design-fieldset" id="design-products">
                    <legend>Kartat e produkteve</legend>
                    <?php hb_design_admin_select('cards.size', 'Madhësia e kartës', $designDraft['cards']['size'], ['small' => 'E vogël', 'medium' => 'Mesatare', 'large' => 'E madhe']); ?>
                    <?php hb_design_admin_input('cards.radius', 'Rrumbullakësia (px)', $designDraft['cards']['radius'], 'number', ['min' => 0, 'max' => 40]); ?>
                    <?php hb_design_admin_input('cards.shadow', 'Hije', $designDraft['cards']['shadow'], 'checkbox'); ?>
                    <?php hb_design_admin_input('cards.border', 'Kufi', $designDraft['cards']['border'], 'checkbox'); ?>
                    <?php hb_design_admin_input('cards.background_opacity', 'Transparenca e kartës (%)', $designDraft['cards']['background_opacity'], 'number', ['min' => 0, 'max' => 100]); ?>
                    <?php hb_design_admin_select('cards.hover', 'Efekti gjatë hover', $designDraft['cards']['hover'], ['none' => 'Asnjë', 'lift' => 'Ngritje', 'scale' => 'Zmadhim i lehtë']); ?>
                    <?php hb_design_admin_select('cards.image_fit', 'Paraqitja e fotos', $designDraft['cards']['image_fit'], ['cover' => 'Cover', 'contain' => 'Contain']); ?>
                    <?php hb_design_admin_input('cards.image_height', 'Lartësia e fotos (px)', $designDraft['cards']['image_height'], 'number', ['min' => 120, 'max' => 420]); ?>
                    <?php hb_design_admin_input('cards.columns', 'Kolonat në desktop', $designDraft['cards']['columns'], 'number', ['min' => 2, 'max' => 6]); ?>
                </fieldset>

                <fieldset class="design-fieldset" id="design-hero">
                    <legend>Hero Section</legend>
                    <?php hb_design_admin_input('hero.enabled', 'Shfaq Hero Section', $designDraft['hero']['enabled'], 'checkbox'); ?>
                    <?php hb_design_admin_input('hero.height', 'Lartësia (px)', $designDraft['hero']['height'], 'number', ['min' => 300, 'max' => 900]); ?>
                    <?php hb_design_admin_input('hero.min_height', 'Lartësia minimale (px)', $designDraft['hero']['min_height'], 'number', ['min' => 240, 'max' => 900]); ?>
                    <?php hb_design_admin_input('hero.max_height', 'Lartësia maksimale (px)', $designDraft['hero']['max_height'], 'number', ['min' => 300, 'max' => 1100]); ?>
                    <?php hb_design_admin_input('hero.width', 'Gjerësia (%)', $designDraft['hero']['width'], 'number', ['min' => 60, 'max' => 100]); ?>
                    <?php hb_design_admin_input('hero.padding', 'Hapësira e brendshme (px)', $designDraft['hero']['padding'], 'number', ['min' => 8, 'max' => 100]); ?>
                    <?php hb_design_admin_image_picker('hero.background_image', 'Fotografia e Hero Section', $designDraft['hero']['background_image'], 'design_hero_image', 'Zgjidh fotografi lokale për Hero', $designLocalImages); ?>
                    <?php hb_design_admin_input('hero.video_url', 'URL e videos (MP4/WebM)', $designDraft['hero']['video_url'], 'text', ['maxlength' => 2048]); ?>
                    <div class="field"><label for="design-hero-video-upload">Ngarko video për Hero Section</label>
                        <input id="design-hero-video-upload" type="file" name="design_hero_video" accept="video/mp4,video/webm" data-design-upload-path="hero.video_url">
                        <p class="help">MP4 ose WebM; maksimumi 50 MB.</p>
                    </div>
                    <div class="field"><label for="design-hero-video-local">Video lokale</label>
                        <select id="design-hero-video-local" data-design-media-picker="hero.video_url"><option value="">Zgjidh video lokale</option>
                            <?php foreach ($designLocalVideos as $url => $name): ?><option value="<?= e($url) ?>" <?= $designDraft['hero']['video_url'] === $url ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php hb_design_admin_image_picker('hero.poster', 'Poster / foto rezervë', $designDraft['hero']['poster'], 'design_hero_poster', 'Zgjidh poster lokal', $designLocalImages); ?>
                    <?php hb_design_admin_input('hero.overlay_color', 'Ngjyra overlay e videos', $designDraft['hero']['overlay_color'], 'color'); ?>
                    <?php hb_design_admin_input('hero.overlay_opacity', 'Transparenca overlay (%)', $designDraft['hero']['overlay_opacity'], 'number', ['min' => 0, 'max' => 100]); ?>
                    <?php hb_design_admin_select('hero.position', 'Pozicioni i medias', $designDraft['hero']['position'], array_combine(['center center','center top','center bottom','left center','right center'], ['Qendër','Sipër','Poshtë','Majtas','Djathtas'])); ?>
                    <?php hb_design_admin_input('hero.eyebrow', 'Nëntitulli i vogël', $designDraft['hero']['eyebrow'], 'text', ['maxlength' => 100]); ?>
                    <?php hb_design_admin_input('hero.title', 'Titulli kryesor', $designDraft['hero']['title'], 'text', ['maxlength' => 180]); ?>
                    <?php hb_design_admin_input('hero.description', 'Përshkrimi', $designDraft['hero']['description'], 'text', ['maxlength' => 500]); ?>
                    <?php hb_design_admin_select('hero.title_font', 'Fonti i titullit', $designDraft['hero']['title_font'], $fontOptions); ?>
                    <?php hb_design_admin_select('hero.decorative_font', 'Fonti dekorativ', $designDraft['hero']['decorative_font'], $fontOptions); ?>
                    <?php hb_design_admin_input('hero.text_color', 'Ngjyra e tekstit', $designDraft['hero']['text_color'], 'color'); ?>
                    <?php hb_design_admin_input('hero.button_text', 'Teksti i butonit', $designDraft['hero']['button_text'], 'text', ['maxlength' => 60]); ?>
                    <?php hb_design_admin_input('hero.button_url', 'Lidhja e butonit', $designDraft['hero']['button_url'], 'text', ['maxlength' => 2048]); ?>
                </fieldset>

                <fieldset class="design-fieldset" id="design-header-footer">
                    <legend>Header dhe footer</legend>
                    <?php hb_design_admin_input('header.opacity', 'Transparenca e header-it (%)', $designDraft['header']['opacity'], 'number', ['min' => 50, 'max' => 100]); ?>
                    <?php hb_design_admin_input('header.height', 'Lartësia e header-it (px)', $designDraft['header']['height'], 'number', ['min' => 54, 'max' => 140]); ?>
                    <?php hb_design_admin_input('header.logo_width', 'Gjerësia e ikonës së logos (px)', $designDraft['header']['logo_width'], 'number', ['min' => 20, 'max' => 60]); ?>
                    <?php hb_design_admin_input('header.menu_color', 'Ngjyra e menusë', $designDraft['header']['menu_color'], 'color'); ?>
                    <?php hb_design_admin_input('header.menu_hover', 'Ngjyra hover e menusë', $designDraft['header']['menu_hover'], 'color'); ?>
                    <?php hb_design_admin_input('header.sticky', 'Header ngjitës (sticky)', $designDraft['header']['sticky'], 'checkbox'); ?>
                    <?php hb_design_admin_input('footer.text_color', 'Teksti i footer-it', $designDraft['footer']['text_color'], 'color'); ?>
                    <?php hb_design_admin_input('footer.heading_color', 'Titujt e footer-it', $designDraft['footer']['heading_color'], 'color'); ?>
                    <?php hb_design_admin_input('footer.spacing', 'Hapësira e footer-it (px)', $designDraft['footer']['spacing'], 'number', ['min' => 8, 'max' => 80]); ?>
                </fieldset>

            </form>

            <dialog class="design-media-dialog" data-design-media-dialog aria-label="Parapamja e medias">
                <button class="design-media-dialog-close" type="button" data-design-media-close aria-label="Mbyll parapamjen">&times;</button>
                <img data-design-media-dialog-image alt="" hidden>
                <video data-design-media-dialog-video controls playsinline hidden></video>
            </dialog>

            <dialog class="design-publish-dialog" data-design-publish-dialog aria-labelledby="design-publish-title">
                <div class="design-publish-icon" aria-hidden="true"><i class="bi bi-globe2"></i></div>
                <p class="eyebrow">HerbaBloom Visual Design Studio</p>
                <h3 id="design-publish-title">Publiko ndryshimet?</h3>
                <p>Vizitorët e faqes do ta shohin menjëherë dizajnin, tekstet dhe mediat e përditësuara.</p>
                <div class="design-publish-actions">
                    <button class="btn btn-outline-forest" type="button" data-design-publish-cancel>Anulo</button>
                    <button class="btn btn-forest" type="button" data-design-publish-confirm>Po, publikoje</button>
                </div>
            </dialog>

            <aside class="design-preview-panel" aria-label="Parapamja e faqes">
                <div class="design-preview-toolbar">
                    <label for="design-preview-page">Faqja</label>
                    <select id="design-preview-page" data-preview-page>
                        <option value="index.php">Ballina</option>
                        <option value="produktet.php">Produktet</option>
                        <option value="product-detail">Detajet e produktit</option>
                        <option value="bestseller.php">Bestseller</option>
                        <option value="oferta.php">Ofertat</option>
                        <option value="rreth-nesh.php">Rreth nesh</option>
                        <option value="kontakti.php">Kontakt</option>
                        <option value="llogaria.php">Llogaria</option>
                        <option value="shporta.php">Shporta</option>
                        <option value="gjurmo.php">Gjurmimi i porosisë</option>
                        <option value="checkout.php">Përfundo porosinë</option>
                    </select>
                    <select aria-label="Zgjidh produktin për preview" data-preview-product>
                        <?php foreach ($designProducts as $product): ?>
                            <option value="<?= e($product['slug']) ?>"><?= e($product['emri']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="design-device-picker" role="group" aria-label="Përmasat e pajisjes">
                        <button type="button" data-preview-width="100%" aria-pressed="true">Desktop</button>
                        <button type="button" data-preview-width="768px" aria-pressed="false">Tablet</button>
                        <button type="button" data-preview-width="390px" aria-pressed="false">Mobile</button>
                    </div>
                </div>
                <div class="design-preview-frame-wrap">
                    <iframe
                        title="Preview real i dyqanit HerbaBloom"
                        data-design-preview-frame
                        src="<?= e(app_url('/web/index.php?visual_preview=1')) ?>"
                        loading="lazy"
                        referrerpolicy="same-origin"
                    ></iframe>
                </div>
                <p class="help">Preview përdor faqet dhe të dhënat reale të dyqanit. Ndryshimet këtu nuk publikohen.</p>
            </aside>
        </div>
    <?php endif; ?>
</section>
