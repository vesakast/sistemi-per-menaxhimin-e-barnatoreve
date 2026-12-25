<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'recall') {
            $batchId = filter_var($_POST['batch_id'] ?? null, FILTER_VALIDATE_INT);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if (!$batchId || $reason === '' || strlen($reason) > 500) {
                throw new DomainException('Zgjidhni lotin dhe shkruani arsyen e tërheqjes (deri në 500 shenja).');
            }
            $pdo->beginTransaction();
            $batchQuery = $pdo->prepare(
                "SELECT b.id,b.nr_batch,b.sasia,p.emri FROM me_stoku_batch b
                 JOIN me_produktet p ON p.id=b.produkt_id WHERE b.id=? FOR UPDATE"
            );
            $batchQuery->execute([$batchId]);
            $batch = $batchQuery->fetch();
            if (!$batch) { throw new DomainException('Batch-i nuk u gjet.'); }
            $active = $pdo->prepare("SELECT id FROM me_batch_recalls WHERE batch_id=? AND status='active' FOR UPDATE");
            $active->execute([$batchId]);
            if ($active->fetchColumn()) { throw new DomainException('Ky batch është tashmë i bllokuar.'); }
            $insert = $pdo->prepare("INSERT INTO me_batch_recalls (batch_id,reason,recalled_by) VALUES (?, ?, ?)");
            $insert->execute([$batchId, $reason, $current_user_id]);
            $recallId = (int) $pdo->lastInsertId();
            intelligence_audit($pdo, 'Bllokoi batch-in ' . $batch['nr_batch'], 'recalls', 'batch', $batchId, null, ['product'=>$batch['emri'],'batch'=>$batch['nr_batch'],'stock'=>(int) $batch['sasia'],'reason'=>$reason]);
            $pdo->commit();
            notify_recalled_batch_customers($pdo, $recallId, $batchId, (string)$batch['emri'], (string)$batch['nr_batch'], $reason);
            flash_message('Batch-i u bllokua. Nuk mund të përdoret në porosi të reja.');
            redirect('/admin/product_recalls.php?batch_id=' . $batchId);
        }
        if ($action === 'release') {
            $recallId = filter_var($_POST['recall_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$recallId) { throw new DomainException('Rekordi i recall-it nuk është i vlefshëm.'); }
            $pdo->beginTransaction();
            $find = $pdo->prepare("SELECT id,batch_id,reason FROM me_batch_recalls WHERE id=? AND status='active' FOR UPDATE");
            $find->execute([$recallId]);
            $recall = $find->fetch();
            if (!$recall) { throw new DomainException('Recall-i aktiv nuk u gjet.'); }
            $pdo->prepare("UPDATE me_batch_recalls SET status='released',released_by=?,released_at=CURRENT_TIMESTAMP WHERE id=? AND status='active'")
                ->execute([$current_user_id, $recallId]);
            intelligence_audit($pdo, 'Liroi batch-in nga recall-i', 'recalls', 'batch', (int) $recall['batch_id'], ['recall_status'=>'active','reason'=>$recall['reason']], ['recall_status'=>'released']);
            $pdo->commit();
            flash_message('Bllokimi u lirua. Batch-i i nënshtrohet përsëri kontrollit të skadencës.');
            redirect('/admin/product_recalls.php?batch_id=' . (int) $recall['batch_id']);
        }
        throw new DomainException('Veprimi nuk njihet.');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('HerbaBloom recall operation failed: ' . $exception->getMessage());
        $error = 'Veprimi nuk u ruajt. Rifreskoni faqen dhe kontrolloni nëse batch-i është bllokuar tashmë.';
    }
}
$search = trim((string) ($_GET['q'] ?? ''));
$batchId = filter_input(INPUT_GET, 'batch_id', FILTER_VALIDATE_INT);
$sql = "SELECT b.id,b.nr_batch,b.sasia,b.data_skadence,p.emri,
        (SELECT SUM(CASE WHEN m.lloji='shitje' THEN -m.sasia WHEN m.lloji='anullim' THEN -m.sasia ELSE 0 END) FROM me_stoku_levizjet m WHERE m.batch_id=b.id) AS net_sold,
        r.id AS recall_id,r.reason,r.recalled_at,r.status AS recall_status,u.emri AS recalled_by_name
        FROM me_stoku_batch b JOIN me_produktet p ON p.id=b.produkt_id
        LEFT JOIN me_batch_recalls r ON r.batch_id=b.id AND r.status='active'
        LEFT JOIN me_perdoruesit u ON u.id=r.recalled_by
        WHERE (?='' OR p.emri LIKE ? OR b.nr_batch LIKE ?)";
$query = $pdo->prepare($sql . ' ORDER BY (r.id IS NULL), b.data_skadence IS NULL,b.data_skadence,b.id DESC LIMIT 300');
$like = '%' . $search . '%';
$query->execute([$search, $like, $like]);
$batches = $query->fetchAll();
$selectable = $pdo->query(
    "SELECT b.id,b.nr_batch,b.sasia,b.data_skadence,p.emri FROM me_stoku_batch b
     JOIN me_produktet p ON p.id=b.produkt_id ORDER BY p.emri,b.data_skadence IS NULL,b.data_skadence"
)->fetchAll();
$history = [];
if ($batchId) {
    $historyQuery = $pdo->prepare(
        "SELECT l.sasia,l.lloji,l.porosia_id,l.koha,u.emri AS username
         FROM me_stoku_levizjet l LEFT JOIN me_perdoruesit u ON u.id=l.nga_user_id
         WHERE l.batch_id=? ORDER BY l.koha DESC,l.id DESC LIMIT 100"
    );
    $historyQuery->execute([$batchId]);
    $history = $historyQuery->fetchAll();
}
$activeRecalls = (int) $pdo->query("SELECT COUNT(*) FROM me_batch_recalls WHERE status='active'")->fetchColumn();
$recallHistory = $pdo->query(
    'SELECT r.id,b.id AS batch_id,p.emri,b.nr_batch,r.reason,r.status,r.recalled_at,ru.emri AS recalled_by, r.released_at,lu.emri AS released_by
     FROM me_batch_recalls r JOIN me_stoku_batch b ON b.id=r.batch_id JOIN me_produktet p ON p.id=b.produkt_id
     LEFT JOIN me_perdoruesit ru ON ru.id=r.recalled_by LEFT JOIN me_perdoruesit lu ON lu.id=r.released_by
     ORDER BY r.recalled_at DESC,r.id DESC LIMIT 100'
)->fetchAll();
$customerNotices = $pdo->query("SELECT n.notified_at,n.channel,o.kodi_gjurmimit,o.klienti,o.telefoni,o.email,p.emri,b.nr_batch FROM me_customer_recall_notices n JOIN me_porosite_online o ON o.id=n.porosia_id JOIN me_batch_recalls r ON r.id=n.recall_id JOIN me_stoku_batch b ON b.id=r.batch_id JOIN me_produktet p ON p.id=b.produkt_id ORDER BY n.notified_at DESC LIMIT 100")->fetchAll();

admin_header('Product Recall & Batch Traceability');
intelligence_nav('product_recalls.php');
render_flash();
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="stats-grid"><article class="stat-card"><span>Lote të bllokuara</span><strong><?= e($activeRecalls) ?></strong></article><article class="stat-card"><span>Lote të regjistruara</span><strong><?= e(count($selectable)) ?></strong></article></section>
<section class="panel">
    <div class="panel-heading-copy"><h2>Blloko ose tërhiq një batch</h2><p class="panel-intro">Bllokimi përjashton lotin menjëherë nga FEFO dhe nga stoku i disponueshëm në dyqan/API. Historia e recall-it ruhet edhe pas lirimit.</p></div>
    <form method="post" class="form-grid" data-confirm-message="Bllokohet ky lot dhe ndalohet përdorimi i tij në porosi të reja?" data-confirm-title="Blloko lotin" data-confirm-label="Po, blloko">
        <?= csrf_field() ?><input type="hidden" name="action" value="recall">
        <label class="field"><span>Produkti / batch</span><select name="batch_id" required><option value="">Zgjidh batch-in</option><?php foreach ($selectable as $item): ?><option value="<?= e($item['id']) ?>" <?= (int) $batchId === (int) $item['id'] ? 'selected' : '' ?>><?= e($item['emri']) ?> · <?= e($item['nr_batch']) ?> · stok <?= e($item['sasia']) ?> · skad. <?= e($item['data_skadence'] ?? 'pa datë') ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Arsyeja</span><input name="reason" maxlength="500" required></label>
        <button class="btn danger" type="submit">Blloko batch-in</button>
    </form>
</section>
<section class="panel">
    <div class="topline"><h2>Gjurmimi i loteve</h2><form method="get" class="filters compact-filter"><label class="field"><span class="help">Kërko produkt ose batch</span><input name="q" value="<?= e($search) ?>" maxlength="100"></label><button class="btn secondary" type="submit">Kërko</button></form></div>
    <?php if ($batches === []): ?><p class="empty">Nuk ka batch-e që përputhen me kërkimin.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Batch</th><th>Skadenca</th><th>Në stok</th><th>Shitur neto</th><th>Gjendja</th><th>Veprime</th></tr></thead><tbody>
    <?php foreach ($batches as $batch): ?><tr><td><?= e($batch['emri']) ?></td><td><?= e($batch['nr_batch']) ?></td><td><?= e($batch['data_skadence'] ?? 'Pa datë') ?></td><td><?= e($batch['sasia']) ?></td><td><?= e(max(0, (int) ($batch['net_sold'] ?? 0))) ?></td><td><?= $batch['recall_id'] ? '<span class="badge red">Bllokuar</span><br><span class="help">' . e($batch['reason']) . '</span>' : '<span class="badge green">Aktiv</span>' ?></td><td><a class="btn secondary small" href="<?= e(app_url('/admin/product_recalls.php?batch_id=' . $batch['id'])) ?>">Historiku</a>
        <?php if ($batch['recall_id']): ?><form class="inline-form" method="post" data-confirm-message="Liroje këtë batch nga recall-i? Batch-i do të kthehet në kontroll të zakonshëm." data-confirm-title="Liro bllokimin" data-confirm-label="Po, liro" data-confirm-danger="false"><?= csrf_field() ?><input type="hidden" name="action" value="release"><input type="hidden" name="recall_id" value="<?= e($batch['recall_id']) ?>"><button class="btn small" type="submit">Liro bllokimin</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="panel"><h2>Historiku i recall-eve</h2>
    <?php if ($recallHistory === []): ?><p class="empty">Nuk është regjistruar recall deri tani.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti / batch</th><th>Arsyeja</th><th>Statusi</th><th>Bllokuar nga</th><th>Bllokuar më</th><th>Liruar nga</th><th>Liruar më</th></tr></thead><tbody><?php foreach($recallHistory as $recall): ?><tr><td><?= e($recall['emri']) ?> · <?= e($recall['nr_batch']) ?></td><td><?= e($recall['reason']) ?></td><td><?= e($recall['status']) ?></td><td><?= e($recall['recalled_by']??'—') ?></td><td><?= e($recall['recalled_at']) ?></td><td><?= e($recall['released_by']??'—') ?></td><td><?= e($recall['released_at']??'—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="panel"><h2>Klientët e prekur nga lote të bllokuara</h2><p class="panel-intro">Shfaqen vetëm porosi të dorëzuara që kanë lëvizje të regjistruar nga loti. Email-i dërgohet kur SMTP është konfiguruar; rastet e tjera kërkojnë kontakt manual.</p><?php if($customerNotices===[]): ?><p class="empty">Nuk ka njoftime klientësh të regjistruara.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Klienti</th><th>Kontakti</th><th>Porosia</th><th>Produkti / loti</th><th>Njoftimi</th><th>Data</th></tr></thead><tbody><?php foreach($customerNotices as $notice): ?><tr><td><?= e($notice['klienti']) ?></td><td><?= e($notice['email']?:$notice['telefoni']) ?></td><td><?= e($notice['kodi_gjurmimit']) ?></td><td><?= e($notice['emri']) ?> · <?= e($notice['nr_batch']) ?></td><td><?= $notice['channel']==='email'?'Email dërguar':'Kontakt manual' ?></td><td><?= e($notice['notified_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php if ($batchId): ?><section class="panel"><h2>Historiku i lëvizjeve · batch #<?= e($batchId) ?></h2>
    <?php if ($history === []): ?><p class="empty">Nuk ka lëvizje të regjistruara për këtë batch.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Data</th><th>Lloji</th><th>Sasia</th><th>Porosia</th><th>Përdoruesi</th></tr></thead><tbody><?php foreach ($history as $move): ?><tr><td><?= e($move['koha']) ?></td><td><?= e($move['lloji']) ?></td><td><?= e($move['sasia']) ?></td><td><?= e($move['porosia_id'] ?? '—') ?></td><td><?= e($move['username'] ?? 'Sistem') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section><?php endif; ?>
<?php admin_footer(); ?>
