<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';

$period = filter_input(INPUT_GET, 'days', FILTER_VALIDATE_INT);
$period = in_array($period, [7, 30, 90], true) ? $period : 30;
$salesSummary = [];
foreach ([1 => 'today', 7 => 'week', 30 => 'month'] as $days => $key) {
    $sql = $days === 1
        ? "SELECT COALESCE(SUM(i.sasia),0) units, COALESCE(SUM(i.sasia*i.cmimi),0) revenue FROM me_porosi_items i JOIN me_porosite_online o ON o.id=i.porosia_id WHERE o.statusi='Dorëzuar' AND DATE(o.data_dorezimit)=CURDATE()"
        : "SELECT COALESCE(SUM(i.sasia),0) units, COALESCE(SUM(i.sasia*i.cmimi),0) revenue FROM me_porosi_items i JOIN me_porosite_online o ON o.id=i.porosia_id WHERE o.statusi='Dorëzuar' AND o.data_dorezimit>=DATE_SUB(CURDATE(), INTERVAL " . ($days - 1) . " DAY)";
    $salesSummary[$key] = $pdo->query($sql)->fetch();
}
$productRows = $pdo->query(
    "SELECT p.id,p.sku,p.emri,p.cmimi,p.stoku_minimal,s.stoku_aktual,
       COALESCE(SUM(CASE WHEN o.statusi='Dorëzuar' AND o.data_dorezimit>=DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN i.sasia ELSE 0 END),0) AS units_30,
       COALESCE(SUM(CASE WHEN o.statusi='Dorëzuar' AND o.data_dorezimit>=DATE_SUB(CURDATE(), INTERVAL 90 DAY) THEN i.sasia ELSE 0 END),0) AS units_90
     FROM me_produktet p JOIN me_produktet_stoku s ON s.id=p.id
     LEFT JOIN me_porosi_items i ON i.produkt_id=p.id
     LEFT JOIN me_porosite_online o ON o.id=i.porosia_id
     WHERE p.aktiv=1 GROUP BY p.id ORDER BY p.emri"
)->fetchAll();
$top = $productRows;
usort($top, static fn(array $a, array $b): int => ((int) $b['units_90'] <=> (int) $a['units_90']) ?: ((int) $b['units_30'] <=> (int) $a['units_30']));
$top = array_slice(array_values(array_filter($top, static fn(array $row): bool => (int) $row['units_90'] > 0)), 0, 8);
$slow = $productRows;
usort($slow, static fn(array $a, array $b): int => ((int) $a['units_90'] <=> (int) $b['units_90']) ?: strcmp((string) $a['emri'], (string) $b['emri']));
$slow = array_slice($slow, 0, 8);
$suggestions = [];
$stockoutSoon = 0;
foreach ($productRows as $product) {
    $daily = (int) $product['units_30'] / 30;
    $stock = (int) $product['stoku_aktual'];
    $reorderPoint = ($daily * 30) + (int) $product['stoku_minimal'];
    $daysLeft = $daily > 0 ? $stock / $daily : null;
    if ($daysLeft !== null && $daysLeft <= 7) {
        $stockoutSoon++;
    }
    if ($stock <= $reorderPoint && ($daily > 0 || $stock <= (int) $product['stoku_minimal'])) {
        $product['daily_average'] = $daily;
        $product['days_left'] = $daysLeft;
        $product['suggested_qty'] = max(0, (int) ceil($reorderPoint - $stock));
        $suggestions[] = $product;
    }
}
usort($suggestions, static fn(array $a, array $b): int => (($a['days_left'] ?? INF) <=> ($b['days_left'] ?? INF)));
$suggestions = array_slice($suggestions, 0, 12);
$expiryQuery = $pdo->query(
    "SELECT p.emri,b.nr_batch,b.sasia,b.data_skadence
     FROM me_stoku_batch b JOIN me_produktet p ON p.id=b.produkt_id
     WHERE b.sasia>0 AND b.data_skadence BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)
       AND NOT EXISTS (SELECT 1 FROM me_batch_recalls r WHERE r.batch_id=b.id AND r.status='active')
     ORDER BY b.data_skadence,b.id LIMIT 12"
);
$expiring = $expiryQuery->fetchAll();
$trendQuery = $pdo->prepare(
    "SELECT DATE(o.data_dorezimit) AS sale_day, COALESCE(SUM(i.sasia),0) units, COALESCE(SUM(i.sasia*i.cmimi),0) revenue
     FROM me_porosite_online o JOIN me_porosi_items i ON i.porosia_id=o.id
     WHERE o.statusi='Dorëzuar' AND o.data_dorezimit>=DATE_SUB(CURDATE(), INTERVAL ? DAY)
     GROUP BY DATE(o.data_dorezimit) ORDER BY sale_day"
);
$trendQuery->execute([$period - 1]);
$trend = $trendQuery->fetchAll();
$trendLabels = array_column($trend, 'sale_day');
$trendValues = array_map(static fn(array $row): int => (int) $row['units'], $trend);
$stockoutCount = $stockoutSoon;

admin_header('Smart Pharmacy Intelligence');
intelligence_nav('smart_pharmacy.php');
?>
<section class="stats-grid">
    <article class="stat-card"><span>Shitje sot · njësi</span><strong><?= e($salesSummary['today']['units']) ?></strong><small><?= e(number_format((float) $salesSummary['today']['revenue'], 2)) ?> €</small></article>
    <article class="stat-card"><span>7 ditët e fundit · njësi</span><strong><?= e($salesSummary['week']['units']) ?></strong><small><?= e(number_format((float) $salesSummary['week']['revenue'], 2)) ?> €</small></article>
    <article class="stat-card"><span>30 ditët e fundit · njësi</span><strong><?= e($salesSummary['month']['units']) ?></strong><small><?= e(number_format((float) $salesSummary['month']['revenue'], 2)) ?> €</small></article>
    <article class="stat-card"><span>Rrezik mbarimi brenda 7 ditësh</span><strong><?= e($stockoutCount) ?></strong></article>
</section>
<div class="grid-two">
    <section class="panel">
        <div class="topline"><h2>Shitjet e dorëzuara</h2>
            <form method="get" class="filters compact-filter"><label class="field"><span class="help">Periudha</span><select name="days" onchange="this.form.submit()"><?php foreach ([7,30,90] as $option): ?><option value="<?= $option ?>" <?= $period === $option ? 'selected' : '' ?>><?= $option ?> ditë</option><?php endforeach; ?></select></label></form>
        </div>
        <?php if ($trend === []): ?><p class="empty">Nuk ka shitje të dorëzuara në këtë periudhë për grafik.</p>
        <?php else: ?><canvas id="salesTrend" height="115" aria-label="Sasitë e shitura sipas ditës"></canvas><?php endif; ?>
        <p class="help">Grafiku bazohet në datën e dorëzimit të porosisë; nuk përfshin porositë në pritje ose të anuluara.</p>
    </section>
    <section class="panel">
        <h2>Produkte që shiten më shumë · 90 ditë</h2>
        <?php if ($top === []): ?><p class="empty">Nuk ka shitje të dorëzuara në 90 ditët e fundit.</p>
        <?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Njësi</th><th>Stok aktual</th></tr></thead><tbody><?php foreach ($top as $row): ?><tr><td><?= e($row['emri']) ?></td><td><?= e($row['units_90']) ?></td><td><?= e($row['stoku_aktual']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
</div>
<section class="panel">
    <div class="panel-heading-copy"><h2>Sugjerime për rimbushje</h2><p class="panel-intro">Mesatarja përdor shitjet e dorëzuara në 30 ditët e fundit. Pragu i rimbushjes = kërkesa mesatare për 30 ditë + stoku minimal i produktit.</p></div>
    <?php if ($suggestions === []): ?><p class="empty">Nuk ka produkte që plotësojnë pragun e sugjeruar të rimbushjes.</p>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Shitur / 30 ditë</th><th>Mes. ditore</th><th>Stok</th><th>Ditë deri në mbarim</th><th>Sugjerim (njësi)</th></tr></thead><tbody>
    <?php foreach ($suggestions as $row): ?><tr><td><?= e($row['emri']) ?></td><td><?= e($row['units_30']) ?></td><td><?= e(number_format((float) $row['daily_average'], 2)) ?></td><td><?= e($row['stoku_aktual']) ?></td><td><?= $row['days_left'] === null ? 'Nuk llogaritet' : e(number_format((float) $row['days_left'], 1)) ?></td><td><strong><?= e($row['suggested_qty']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <p class="help">Përshkrimi: parashikimi është mesatare e thjeshtë, jo AI. Produktet pa shitje historike nuk marrin vlerësim të ditëve deri në mbarim.</p>
</section>
<div class="grid-two">
    <section class="panel"><h2>Shitje të ulëta · 90 ditë</h2>
        <?php if ($slow === []): ?><p class="empty">Nuk ka produkte aktive për analizë.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Njësi</th><th>Stok</th></tr></thead><tbody><?php foreach ($slow as $row): ?><tr><td><?= e($row['emri']) ?></td><td><?= e($row['units_90']) ?></td><td><?= e($row['stoku_aktual']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <section class="panel"><h2>Lote që skadojnë brenda 60 ditësh</h2>
        <?php if ($expiring === []): ?><p class="empty">Nuk ka lote aktive me skadencë në këtë periudhë.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Batch</th><th>Sasi</th><th>Skadenca</th></tr></thead><tbody><?php foreach ($expiring as $row): ?><tr><td><?= e($row['emri']) ?></td><td><?= e($row['nr_batch']) ?></td><td><?= e($row['sasia']) ?></td><td><?= e($row['data_skadence']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
</div>
<?php if ($trend !== []): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const hbTrendLabels = <?= json_encode($trendLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const hbTrendValues = <?= json_encode($trendValues, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
new Chart(document.getElementById('salesTrend'), {type:'line',data:{labels:hbTrendLabels,datasets:[{label:'Njësi të shitura',data:hbTrendValues,borderColor:'#2f4a36',backgroundColor:'rgba(47,74,54,.12)',fill:true,tension:.28}]},options:{responsive:true,scales:{y:{beginAtZero:true,ticks:{precision:0}}}}});
</script>
<?php endif; ?>
<?php admin_footer(); ?>
