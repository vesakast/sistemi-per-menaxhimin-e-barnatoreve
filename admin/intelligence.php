<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';

$metrics = [
    'low_stock' => (int) $pdo->query("SELECT COUNT(*) FROM me_produktet_stoku WHERE aktiv=1 AND stoku_aktual <= stoku_minimal")->fetchColumn(),
    'expiring' => (int) $pdo->query("SELECT COUNT(*) FROM me_stoku_batch b WHERE b.sasia>0 AND b.data_skadence BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY) AND NOT EXISTS (SELECT 1 FROM me_batch_recalls r WHERE r.batch_id=b.id AND r.status='active')")->fetchColumn(),
    'recalls' => (int) $pdo->query("SELECT COUNT(*) FROM me_batch_recalls WHERE status='active'")->fetchColumn(),
];
$scenarioCount = $pdo->prepare('SELECT COUNT(*) FROM me_simulation_scenarios WHERE created_by=?');
$scenarioCount->execute([$current_user_id]);
$metrics['scenarios'] = (int) $scenarioCount->fetchColumn();
$supplierCount = (int) $pdo->query('SELECT COUNT(*) FROM me_suppliers WHERE active=1')->fetchColumn();
$receivedCount = (int) $pdo->query("SELECT COUNT(*) FROM me_supply_orders WHERE status='received'")->fetchColumn();

admin_header('INTELLIGENCE CENTER');
intelligence_nav('intelligence.php');
?>
<section class="intelligence-intro panel">
    <p class="eyebrow">Analizë e bazuar në databazën e HerbaBloom</p>
    <h2>Vendime më të qarta për stokun dhe operacionet</h2>
    <p>Parashikimet përdorin porositë e dorëzuara dhe lotet aktuale. Llogaritjet janë statistikore; sistemi nuk pretendon se përdor inteligjencë artificiale.</p>
</section>
<section class="stats-grid">
    <article class="stat-card"><span>Produkte në ose nën minimum</span><strong><?= e($metrics['low_stock']) ?></strong></article>
    <article class="stat-card"><span>Lote që skadojnë në 60 ditë</span><strong><?= e($metrics['expiring']) ?></strong></article>
    <article class="stat-card"><span>Lote të bllokuara</span><strong><?= e($metrics['recalls']) ?></strong></article>
    <article class="stat-card"><span>Furnizime të pranuara</span><strong><?= e($receivedCount) ?></strong></article>
</section>
<section class="intelligence-cards">
    <a class="intelligence-card" href="<?= e(app_url('/admin/smart_pharmacy.php')) ?>"><span class="module-icon">⌁</span><div><h2>Smart Pharmacy Intelligence</h2><p>Shitjet, shpejtësia e shitjes, rreziku i mbarimit dhe sugjerimet për rimbushje.</p></div><span class="module-link">Hap modulin →</span></a>
    <a class="intelligence-card" href="<?= e(app_url('/admin/fefo_picking.php')) ?>"><span class="module-icon">⇢</span><div><h2>FEFO Smart Picking</h2><p>Shiko radhën e loteve që duhen përdorur sipas datës së skadencës.</p></div><span class="module-link">Hap modulin →</span></a>
    <a class="intelligence-card" href="<?= e(app_url('/admin/digital_twin.php')) ?>"><span class="module-icon">◉</span><div><h2>Pharmacy Digital Twin</h2><p>Simulo ndryshime në kërkesë dhe furnizim pa prekur të dhënat reale.</p><small><?= e($metrics['scenarios']) ?> skenarë të ruajtur</small></div><span class="module-link">Hap modulin →</span></a>
    <a class="intelligence-card" href="<?= e(app_url('/admin/product_recalls.php')) ?>"><span class="module-icon">⚑</span><div><h2>Product Recall & Batch Traceability</h2><p>Blloko lote, shiko sasinë në stok dhe gjurmo lëvizjet e tyre.</p><small><?= e($metrics['recalls']) ?> lote aktive të bllokuara</small></div><span class="module-link">Hap modulin →</span></a>
    <a class="intelligence-card" href="<?= e(app_url('/admin/supplier_intelligence.php')) ?>"><span class="module-icon">↗</span><div><h2>Supplier Intelligence</h2><p>Regjistro furnitorë e pranime dhe krahaso afatet e çmimet nga të dhënat e regjistruara.</p><small><?= e($supplierCount) ?> furnitorë aktivë</small></div><span class="module-link">Hap modulin →</span></a>
    <a class="intelligence-card" href="<?= e(app_url('/admin/activity_replay.php')) ?>"><span class="module-icon">◷</span><div><h2>Pharmacy Activity Replay</h2><p>Timeline i veprimeve, përdoruesve dhe ndryshimeve të regjistruara.</p><span class="module-link">Hap modulin →</span></div></a>
</section>
<?php admin_footer(); ?>
