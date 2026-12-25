<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';

$dateFrom=trim((string)($_GET['from']??date('Y-m-d',strtotime('-11 months'))));
$dateTo=trim((string)($_GET['to']??date('Y-m-d')));
foreach([$dateFrom,$dateTo] as $dateValue) { $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$dateValue); if(!$parsed||$parsed->format('Y-m-d')!==$dateValue) { http_response_code(400); exit('Datat e raportit nuk janë të vlefshme.'); } }
if($dateFrom>$dateTo) { http_response_code(400); exit('Data e fillimit duhet të jetë para datës së përfundimit.'); }
$monthlyQuery=$pdo->prepare("SELECT DATE_FORMAT(data_dorezimit,'%Y-%m') AS muaji,COALESCE(SUM(totali),0) AS te_ardhura,COUNT(*) AS porosi FROM me_porosite_online WHERE statusi='Dorëzuar' AND data_dorezimit>=? AND data_dorezimit<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE_FORMAT(data_dorezimit,'%Y-%m') ORDER BY muaji");$monthlyQuery->execute([$dateFrom,$dateTo]);$monthly=$monthlyQuery->fetchAll();
$topQuery=$pdo->prepare("SELECT i.emri_produktit,SUM(i.sasia) AS sasi,SUM(i.cmimi*i.sasia) AS te_ardhura FROM me_porosi_items i JOIN me_porosite_online o ON o.id=i.porosia_id WHERE o.statusi='Dorëzuar' AND o.data_dorezimit>=? AND o.data_dorezimit<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY i.emri_produktit ORDER BY sasi DESC,te_ardhura DESC LIMIT 10");$topQuery->execute([$dateFrom,$dateTo]);$topProducts=$topQuery->fetchAll();
$totalsQuery=$pdo->prepare("SELECT COALESCE(SUM(nentotali),0) AS te_ardhura,COUNT(*) AS porosi,COALESCE(AVG(totali),0) AS mesatarja FROM me_porosite_online WHERE statusi='Dorëzuar' AND data_dorezimit>=? AND data_dorezimit<DATE_ADD(?,INTERVAL 1 DAY)");$totalsQuery->execute([$dateFrom,$dateTo]);$totals=$totalsQuery->fetch();
$costQuery=$pdo->prepare("SELECT COALESCE(SUM(-l.sasia*c.unit_cost),0) AS kosto,COALESCE(SUM(CASE WHEN c.unit_cost IS NULL THEN -l.sasia ELSE 0 END),0) AS pa_kosto FROM me_stoku_levizjet l JOIN me_porosite_online o ON o.id=l.porosia_id LEFT JOIN (SELECT received_batch_id,SUM(unit_cost*received_quantity)/NULLIF(SUM(received_quantity),0) AS unit_cost FROM me_supply_order_items WHERE received_batch_id IS NOT NULL AND received_quantity>0 GROUP BY received_batch_id) c ON c.received_batch_id=l.batch_id WHERE l.lloji='shitje' AND l.sasia<0 AND o.statusi='Dorëzuar' AND o.data_dorezimit>=? AND o.data_dorezimit<DATE_ADD(?,INTERVAL 1 DAY)");$costQuery->execute([$dateFrom,$dateTo]);$costs=$costQuery->fetch();
$grossProfit=(float)$totals['te_ardhura']-(float)$costs['kosto'];
if(($_GET['export']??'')==='csv') { header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="herbabloom-raport-' . $dateFrom . '-' . $dateTo . '.csv"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Periudha',$dateFrom.' - '.$dateTo]);fputcsv($out,['Të ardhura',number_format((float)$totals['te_ardhura'],2,'.','')]);fputcsv($out,['Kosto e njohur',number_format((float)$costs['kosto'],2,'.','')]);fputcsv($out,['Fitimi bruto i llogaritshëm',number_format($grossProfit,2,'.','')]);fputcsv($out,['Njësi pa kosto historike',(int)$costs['pa_kosto']]);fputcsv($out,[]);fputcsv($out,['Produkt','Sasi','Të ardhura']);foreach($topProducts as $row){fputcsv($out,[$row['emri_produktit'],$row['sasi'],$row['te_ardhura']]);}fclose($out);exit; }
$chartLabels = array_column($monthly, 'muaji');
$chartRevenue = array_map(static fn(array $row): float => (float) $row['te_ardhura'], $monthly);

admin_header('Raportet financiare');
?>
<section class="panel"><form method="get" class="filters"><label class="field"><span>Nga data</span><input type="date" name="from" value="<?= e($dateFrom) ?>" required></label><label class="field"><span>Deri më</span><input type="date" name="to" value="<?= e($dateTo) ?>" required></label><button class="btn" type="submit">Apliko periudhën</button><a class="btn secondary" href="<?= e(app_url('/admin/raportet.php?from='.rawurlencode($dateFrom).'&to='.rawurlencode($dateTo).'&export=csv')) ?>">Eksporto CSV</a><button class="btn secondary" type="button" onclick="window.print()">Printo / Ruaj si PDF</button></form></section>
<section class="stats-grid">
    <article class="stat-card"><span>Të ardhura të dorëzuara</span><strong><?= e(number_format((float) $totals['te_ardhura'], 2)) ?> €</strong></article>
    <article class="stat-card"><span>Porosi të dorëzuara</span><strong><?= e($totals['porosi']) ?></strong></article>
    <article class="stat-card"><span>Vlera mesatare e porosisë</span><strong><?= e(number_format((float) $totals['mesatarja'], 2)) ?> €</strong></article>
    <article class="stat-card"><span>Kosto historike e njohur</span><strong><?= e(number_format((float)$costs['kosto'],2)) ?> €</strong><small><?= e((int)$costs['pa_kosto']) ?> njësi pa kosto historike</small></article>
    <article class="stat-card"><span>Fitimi bruto i llogaritshëm</span><strong><?= e(number_format($grossProfit,2)) ?> €</strong><small>Të ardhura minus kostoja e njohur</small></article>
</section>
<section class="panel"><h2>Të ardhurat mujore · <?= e($dateFrom) ?> – <?= e($dateTo) ?></h2><canvas id="revenueChart" height="100" aria-label="Grafiku i të ardhurave"></canvas></section>
<section class="panel">
    <h2>Produktet më të shitura</h2>
    <?php if ($topProducts === []): ?><p class="empty">Nuk ka shitje të dorëzuara për raportim.</p>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Sasia e shitur</th><th>Të ardhurat</th></tr></thead><tbody>
        <?php foreach ($topProducts as $product): ?><tr><td><?= e($product['emri_produktit']) ?></td><td><?= e($product['sasi']) ?></td><td><?= e(number_format((float) $product['te_ardhura'], 2)) ?> €</td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const revenueLabels = <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const revenueValues = <?= json_encode($chartRevenue, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
new Chart(document.getElementById('revenueChart'), {
    type: 'line',
    data: { labels: revenueLabels, datasets: [{ label: 'Të ardhura (€)', data: revenueValues, borderColor: '#ad1457', backgroundColor: 'rgba(236,64,122,.16)', fill: true, tension: .35 }] },
    options: { responsive: true, scales: { y: { beginAtZero: true } } }
});
</script>
<?php admin_footer(); ?>
