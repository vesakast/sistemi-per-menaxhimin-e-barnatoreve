<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';

$products = intelligence_products($pdo);
$productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_GET, 'quantity', FILTER_VALIDATE_INT);
$quantity = $quantity && $quantity > 0 ? min($quantity, 100000) : 1;
$selectedProduct = null;
$batches = [];
$allocation = [];
$available = 0;
if ($productId) {
    $productQuery = $pdo->prepare('SELECT id,emri FROM me_produktet WHERE id=? AND aktiv=1');
    $productQuery->execute([$productId]);
    $selectedProduct = $productQuery->fetch() ?: null;
    if ($selectedProduct) {
        $batchQuery = $pdo->prepare(
            "SELECT b.id,b.nr_batch,b.sasia,b.data_skadence,
                    NOT EXISTS(SELECT 1 FROM me_batch_recalls r WHERE r.batch_id=b.id AND r.status='active') AS eligible
             FROM me_stoku_batch b WHERE b.produkt_id=? AND b.sasia>0
               AND (b.data_skadence IS NULL OR b.data_skadence>=CURDATE())
             ORDER BY b.data_skadence IS NULL,b.data_skadence,b.id"
        );
        $batchQuery->execute([$productId]);
        foreach ($batchQuery->fetchAll() as $batch) {
            if ((int) $batch['eligible'] !== 1) {
                continue;
            }
            $batches[] = $batch;
            $available += (int) $batch['sasia'];
        }
        $left = $quantity;
        foreach ($batches as $batch) {
            if ($left <= 0) {
                break;
            }
            $pick = min($left, (int) $batch['sasia']);
            $allocation[] = ['batch' => $batch, 'quantity' => $pick];
            $left -= $pick;
        }
    }
}

admin_header('FEFO Smart Picking');
intelligence_nav('fefo_picking.php');
?>
<section class="panel">
    <div class="panel-heading-copy"><h2>Rradha e përzgjedhjes së loteve</h2><p class="panel-intro">FEFO zgjedh lotin me skadencën më të afërt. Lotet e skaduara dhe lotet me recall aktiv përjashtohen.</p></div>
    <form method="get" class="filters">
        <label class="field"><span>Produkti</span><select name="product_id" required><option value="">Zgjidh produktin</option><?php foreach ($products as $product): ?><option value="<?= e($product['id']) ?>" <?= (int) $productId === (int) $product['id'] ? 'selected' : '' ?>><?= e($product['emri']) ?> · <?= e($product['sku']) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Sasia e kërkuar</span><input name="quantity" type="number" min="1" max="100000" value="<?= e($quantity) ?>" required></label>
        <button class="btn" type="submit">Përgatit radhën</button>
    </form>
</section>
<?php if ($productId && !$selectedProduct): ?><div class="alert error" role="alert">Produkti nuk u gjet ose nuk është aktiv.</div><?php endif; ?>
<?php if ($selectedProduct): ?>
<section class="stats-grid">
    <article class="stat-card"><span>Produkti</span><strong class="stat-text"><?= e($selectedProduct['emri']) ?></strong></article>
    <article class="stat-card"><span>Sasia e kërkuar</span><strong><?= e($quantity) ?></strong></article>
    <article class="stat-card"><span>Sasia e disponueshme FEFO</span><strong><?= e($available) ?></strong></article>
    <article class="stat-card"><span>Gjendja</span><strong class="stat-text"><?= $available >= $quantity ? 'Mjafton' : 'Mungojnë ' . max(0, $quantity - $available) ?></strong></article>
</section>
<section class="panel">
    <h2>Plani i marrjes për <?= e($selectedProduct['emri']) ?></h2>
    <?php if ($allocation === []): ?><p class="empty">Nuk ka lote të vlefshme për marrje.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Renditja FEFO</th><th>Batch</th><th>Skadenca</th><th>Stok</th><th>Sasia për t’u marrë</th></tr></thead><tbody>
    <?php foreach ($allocation as $index => $item): ?><tr><td><?= e($index + 1) ?></td><td><?= e($item['batch']['nr_batch']) ?></td><td><?= e($item['batch']['data_skadence'] ?? 'Pa datë') ?></td><td><?= e($item['batch']['sasia']) ?></td><td><strong><?= e($item['quantity']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php if ($available < $quantity): ?><div class="alert error" role="status">Stoku FEFO nuk mjafton. Plani shfaq sasinë që mund të merret dhe mungesën.</div><?php endif; ?>
    <p class="help">Ky ekran është pamje për përgatitje. Porositë online, API dhe porositë manuale zbresin realisht lotet në të njëjtën radhë brenda transaksionit.</p>
</section>
<?php endif; ?>
<?php admin_footer(); ?>
