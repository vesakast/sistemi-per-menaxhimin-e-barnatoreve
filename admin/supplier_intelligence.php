<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'add_supplier') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if ($name === '' || strlen($name) > 150 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || strlen($phone) > 40 || strlen($notes) > 5000) {
                throw new DomainException('Kontrolloni emrin, email-in, telefonin dhe shënimet e furnitorit.');
            }
            $insert = $pdo->prepare('INSERT INTO me_suppliers (name,email,phone,notes,created_by) VALUES (?,?,?,?,?)');
            $insert->execute([$name, $email === '' ? null : $email, $phone === '' ? null : $phone, $notes === '' ? null : $notes, $current_user_id]);
            $supplierId = (int) $pdo->lastInsertId();
            intelligence_audit($pdo, 'Krijoi furnitorin ' . $name, 'supplier', 'supplier', $supplierId, null, ['name'=>$name]);
            flash_message('Furnitori u regjistrua.');
            redirect('/admin/supplier_intelligence.php');
        }

        if ($action === 'create_supply') {
            $supplierId = filter_var($_POST['supplier_id'] ?? null, FILTER_VALIDATE_INT);
            $expectedDate = trim((string) ($_POST['expected_at'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $productIds = $_POST['product_id'] ?? [];
            $batchNumbers = $_POST['batch_number'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            $costs = $_POST['unit_cost'] ?? [];
            $expiryDates = $_POST['expiry_date'] ?? [];
            if (!$supplierId || !is_array($productIds) || count($productIds) < 1 || count($productIds) > 30 || strlen($notes) > 500) {
                throw new DomainException('Zgjidhni furnitorin dhe të paktën një artikull (deri në 30).');
            }
            $expected = $expectedDate === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $expectedDate);
            if ($expectedDate !== '' && (!$expected || $expected->format('Y-m-d') !== $expectedDate)) {
                throw new DomainException('Data e pritshme nuk është e vlefshme.');
            }
            $supplierCheck = $pdo->prepare('SELECT id FROM me_suppliers WHERE id=? AND active=1');
            $supplierCheck->execute([$supplierId]);
            if (!$supplierCheck->fetchColumn()) { throw new DomainException('Furnitori nuk është aktiv.'); }
            $lines = [];
            foreach ($productIds as $index => $rawProductId) {
                $productId = filter_var($rawProductId, FILTER_VALIDATE_INT);
                $batch = trim((string) ($batchNumbers[$index] ?? ''));
                $quantity = filter_var($quantities[$index] ?? null, FILTER_VALIDATE_INT);
                $cost = filter_var($costs[$index] ?? null, FILTER_VALIDATE_FLOAT);
                $expiry = trim((string) ($expiryDates[$index] ?? ''));
                if (!$productId && $batch === '' && ($quantities[$index] ?? '') === '' && ($costs[$index] ?? '') === '' && $expiry === '') { continue; }
                $expiryDate = $expiry === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);
                if (!$productId || $batch === '' || strlen($batch) > 50 || $quantity === false || $quantity < 1 || $quantity > 100000 || $cost === false || $cost < 0 || $cost > 99999999 || ($expiry !== '' && (!$expiryDate || $expiryDate->format('Y-m-d') !== $expiry))) {
                    throw new DomainException('Një artikull ka produkt, batch, sasi, çmim ose skadencë të pavlefshme.');
                }
                $lines[] = [$productId,$batch,$quantity,number_format((float) $cost, 2, '.', ''),$expiry === '' ? null : $expiry];
            }
            if ($lines === []) { throw new DomainException('Shtoni të paktën një artikull të plotësuar.'); }
            $pdo->beginTransaction();
            $order = $pdo->prepare('INSERT INTO me_supply_orders (supplier_id,expected_at,notes,created_by) VALUES (?,?,?,?)');
            $order->execute([$supplierId, $expected ? $expected->format('Y-m-d 23:59:59') : null, $notes === '' ? null : $notes, $current_user_id]);
            $orderId = (int) $pdo->lastInsertId();
            $item = $pdo->prepare('INSERT INTO me_supply_order_items (supply_order_id,product_id,batch_number,quantity,unit_cost,expiry_date) VALUES (?,?,?,?,?,?)');
            foreach ($lines as [$productId,$batch,$quantity,$cost,$expiry]) { $item->execute([$orderId,$productId,$batch,$quantity,$cost,$expiry]); }
            intelligence_audit($pdo, 'Regjistroi draftin e furnizimit #' . $orderId, 'supplier', 'supply_order', $orderId, null, ['supplier_id'=>$supplierId,'items'=>count($lines)]);
            $pdo->commit();
            flash_message('Drafti i furnizimit u ruajt. Stoku ndryshon vetëm kur shënohet pranimi.');
            redirect('/admin/supplier_intelligence.php');
        }

        if ($action === 'receive_supply') {
            $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$orderId) { throw new DomainException('Furnizimi nuk është i vlefshëm.'); }
            $pdo->beginTransaction();
            $orderQuery = $pdo->prepare("SELECT id,status FROM me_supply_orders WHERE id=? FOR UPDATE");
            $orderQuery->execute([$orderId]);
            $order = $orderQuery->fetch();
            if (!$order || $order['status'] !== 'draft') { throw new DomainException('Vetëm drafti i hapur mund të pranohet.'); }
            $itemsQuery = $pdo->prepare('SELECT id,product_id,batch_number,quantity,unit_cost,expiry_date FROM me_supply_order_items WHERE supply_order_id=? ORDER BY id FOR UPDATE');
            $itemsQuery->execute([$orderId]);
            $items = $itemsQuery->fetchAll();
            if ($items === []) { throw new DomainException('Drafti nuk ka artikuj.'); }
            foreach ($items as $item) {
                $existing = $pdo->prepare('SELECT id,data_skadence FROM me_stoku_batch WHERE produkt_id=? AND nr_batch=? FOR UPDATE');
                $existing->execute([$item['product_id'],$item['batch_number']]);
                $batch = $existing->fetch();
                if ($batch && $batch['data_skadence'] !== $item['expiry_date']) { throw new DomainException('Batch-i ekziston me datë tjetër skadence; pranimi u ndal për siguri.'); }
                if ($batch) {
                    $recallCheck=$pdo->prepare("SELECT 1 FROM me_batch_recalls WHERE batch_id=? AND status='active' LIMIT 1");
                    $recallCheck->execute([$batch['id']]);
                    if ($recallCheck->fetchColumn()) { throw new DomainException('Ky batch është i bllokuar me recall aktiv dhe nuk mund të rritet nga furnizimi.'); }
                }
                if ($batch) {
                    $batchId = (int) $batch['id'];
                    $pdo->prepare('UPDATE me_stoku_batch SET sasia=sasia+? WHERE id=?')->execute([$item['quantity'],$batchId]);
                } else {
                    $pdo->prepare('INSERT INTO me_stoku_batch (produkt_id,nr_batch,sasia,data_skadence) VALUES (?,?,?,?)')->execute([$item['product_id'],$item['batch_number'],$item['quantity'],$item['expiry_date']]);
                    $batchId = (int) $pdo->lastInsertId();
                }
                $pdo->prepare("INSERT INTO me_stoku_levizjet (produkt_id,batch_id,sasia,lloji,nga_user_id) VALUES (?,?,?,'shtim',?)")
                    ->execute([$item['product_id'],$batchId,$item['quantity'],$current_user_id]);
                $pdo->prepare('UPDATE me_supply_order_items SET received_batch_id=? WHERE id=?')->execute([$batchId,$item['id']]);
            }
            $pdo->prepare("UPDATE me_supply_orders SET status='received',received_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$orderId]);
            $pdo->prepare(
                "INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,ref_tipi,ref_id)
                 VALUES ('stok','Furnizimi u pranua',?,'admin','stock_movement',?)"
            )->execute(["Furnizimi #{$orderId} u pranua; sasitë u shtuan në batch-et përkatëse.", $orderId]);
            intelligence_audit($pdo, 'Pranoi furnizimin #' . $orderId, 'supplier', 'supply_order', $orderId, ['status'=>'draft'], ['status'=>'received','items'=>count($items)]);
            $pdo->commit();
            flash_message('Furnizimi u pranua dhe stoku u përditësua në transaksion.');
            redirect('/admin/supplier_intelligence.php');
        }
        throw new DomainException('Veprimi nuk njihet.');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('HerbaBloom supplier operation failed: ' . $exception->getMessage());
        $error = 'Veprimi nuk u ruajt. Kontrolloni të dhënat dhe provoni përsëri.';
    }
}

$suppliers = $pdo->query("SELECT s.id,s.name,s.active,COUNT(d.id) AS deliveries,COALESCE(SUM(d.total_value),0) AS total_value,AVG(CASE WHEN d.expected_at IS NOT NULL THEN d.days_to_receive END) AS avg_days,AVG(CASE WHEN d.expected_at IS NOT NULL THEN d.on_time_percent END) AS on_time_percent FROM me_suppliers s LEFT JOIN (SELECT o.id,o.supplier_id,o.expected_at,TIMESTAMPDIFF(HOUR,o.created_at,o.received_at)/24 AS days_to_receive,(o.received_at<=o.expected_at)*100 AS on_time_percent,SUM(i.quantity*i.unit_cost) AS total_value FROM me_supply_orders o LEFT JOIN me_supply_order_items i ON i.supply_order_id=o.id WHERE o.status='received' GROUP BY o.id) d ON d.supplier_id=s.id GROUP BY s.id ORDER BY s.name")->fetchAll();
$products = intelligence_products($pdo);
$orders = $pdo->query("SELECT o.id,o.status,o.created_at,o.expected_at,o.received_at,s.name,COALESCE(SUM(i.quantity*i.unit_cost),0) AS total FROM me_supply_orders o JOIN me_suppliers s ON s.id=o.supplier_id LEFT JOIN me_supply_order_items i ON i.supply_order_id=o.id GROUP BY o.id ORDER BY o.id DESC LIMIT 100")->fetchAll();
$priceHistory = $pdo->query("SELECT p.emri AS product_name,s.name AS supplier_name,i.unit_cost,o.received_at, LAG(i.unit_cost) OVER (PARTITION BY i.product_id,s.id ORDER BY o.received_at,i.id) AS previous_cost FROM me_supply_order_items i JOIN me_supply_orders o ON o.id=i.supply_order_id JOIN me_suppliers s ON s.id=o.supplier_id JOIN me_produktet p ON p.id=i.product_id WHERE o.status='received' ORDER BY o.received_at DESC,i.id DESC LIMIT 100")->fetchAll();

admin_header('Supplier Intelligence');
intelligence_nav('supplier_intelligence.php');
render_flash();
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel"><div class="panel-heading-copy"><h2>Shto furnitor</h2><p class="panel-intro">Vlerësimet shfaqen vetëm pasi të regjistrohen pranime reale. Email-i dhe telefoni nuk kopjohen në Activity Replay.</p></div><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="add_supplier"><label class="field"><span>Emri</span><input name="name" maxlength="150" required></label><label class="field"><span>Email</span><input name="email" type="email" maxlength="150"></label><label class="field"><span>Telefoni</span><input name="phone" maxlength="40"></label><label class="field"><span>Shënime</span><input name="notes" maxlength="500"></label><button class="btn" type="submit">Ruaj furnitorin</button></form></section>
<section class="panel"><div class="panel-heading-copy"><h2>Regjistro draft furnizimi</h2><p class="panel-intro">Drafti nuk prek stokun. Pranimi krijon ose shton batch dhe lëvizjen përkatëse.</p></div>
<?php if ($suppliers === []): ?><p class="empty">Shto fillimisht një furnitor për të regjistruar furnizim.</p><?php else: ?><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="create_supply"><label class="field"><span>Furnitori</span><select name="supplier_id" required><?php foreach ($suppliers as $supplier): if (!(int)$supplier['active']) continue; ?><option value="<?= e($supplier['id']) ?>"><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label><label class="field"><span>Data e pritshme</span><input type="date" name="expected_at"></label><label class="field"><span>Shënime</span><input name="notes" maxlength="500"></label><div class="table-wrap" style="grid-column:1/-1"><table id="supply-lines"><thead><tr><th>Produkt</th><th>Batch</th><th>Sasi</th><th>Kosto/njësi (€)</th><th>Skadenca</th></tr></thead><tbody><?php for($i=0;$i<3;$i++): $required=$i===0?' required':''; ?><tr><td><select name="product_id[]"<?= $required ?>><option value="">Zgjidh</option><?php foreach($products as $product): ?><option value="<?= e($product['id']) ?>"><?= e($product['emri']) ?> · <?= e($product['sku']) ?></option><?php endforeach; ?></select></td><td><input name="batch_number[]" maxlength="50"<?= $required ?>></td><td><input name="quantity[]" type="number" min="1" max="100000"<?= $required ?>></td><td><input name="unit_cost[]" type="number" min="0" step="0.01"<?= $required ?>></td><td><input name="expiry_date[]" type="date"></td></tr><?php endfor; ?></tbody></table></div><button class="btn secondary" type="button" id="add-supply-line">+ Artikull</button><button class="btn" type="submit">Ruaj draftin</button></form><?php endif; ?></section>
<section class="panel"><h2>Performanca sipas të dhënave të regjistruara</h2><?php if ($suppliers === []): ?><p class="empty">Nuk ka të dhëna për furnitorë ende.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Furnitori</th><th>Pranime</th><th>Vlera totale</th><th>Mes. ditë</th><th>Në kohë</th></tr></thead><tbody><?php foreach($suppliers as $supplier): ?><tr><td><?= e($supplier['name']) ?></td><td><?= e($supplier['deliveries']) ?></td><td><?= e(number_format((float)$supplier['total_value'],2)) ?> €</td><td><?= $supplier['avg_days']===null?'Të dhëna të pamjaftueshme':e(number_format((float)$supplier['avg_days'],1)) ?></td><td><?= $supplier['on_time_percent']===null?'Të dhëna të pamjaftueshme':e(number_format((float)$supplier['on_time_percent'],1)).'%' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><p class="help">Koha mesatare llogaritet nga krijimi i draftit deri në pranim. Përqindja në kohë mat pranimin deri në datën e pritshme dhe shfaqet vetëm kur data është regjistruar.</p></section>
<section class="panel"><h2>Historiku i furnizimeve</h2><?php if ($orders === []): ?><p class="empty">Nuk ka furnizime të regjistruara.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>#</th><th>Furnitori</th><th>Statusi</th><th>Vlera</th><th>Krijuar</th><th>Pritet</th><th>Pranuar</th><th>Veprim</th></tr></thead><tbody><?php foreach($orders as $order): ?><tr><td><?= e($order['id']) ?></td><td><?= e($order['name']) ?></td><td><?= e($order['status']) ?></td><td><?= e(number_format((float)$order['total'],2)) ?> €</td><td><?= e($order['created_at']) ?></td><td><?= e($order['expected_at']??'—') ?></td><td><?= e($order['received_at']??'—') ?></td><td><?php if($order['status']==='draft'): ?><form method="post" class="receive-supply-form" data-supplier="<?= e($order['name']) ?>" data-total="<?= e(number_format((float)$order['total'],2,'.','')) ?>" data-order="<?= e($order['id']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="receive_supply"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>"><button class="btn small" type="submit">Prano</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<dialog class="supply-receive-dialog" id="supply-receive-dialog" aria-labelledby="supply-receive-title" aria-describedby="supply-receive-description">
    <div class="supply-receive-icon" aria-hidden="true">✓</div>
    <p class="eyebrow">KONFIRMIM I FURNIZIMIT</p>
    <h2 id="supply-receive-title">Prano furnizimin?</h2>
    <p id="supply-receive-description" class="supply-receive-description">Pas pranimit, sasitë regjistrohen në stok dhe drafti mbyllet.</p>
    <div class="supply-receive-summary">
        <div><span>Furnitori</span><strong data-receive-supplier>—</strong></div>
        <div><span>Vlera e furnizimit</span><strong><span data-receive-total>0.00</span> €</strong></div>
        <div><span>Referenca</span><strong>#<span data-receive-order>—</span></strong></div>
    </div>
    <p class="supply-receive-note">Kontrollo furnitorin dhe vlerën para se të vazhdosh. Sasia reale merret nga artikujt e këtij drafti.</p>
    <div class="supply-receive-actions">
        <button class="btn secondary" type="button" data-receive-cancel>Jo, kthehu</button>
        <button class="btn" type="button" data-receive-confirm>Po, pranoje</button>
    </div>
</dialog><section class="panel"><h2>Ndryshimet e çmimeve të furnizimit</h2><?php if ($priceHistory === []): ?><p class="empty">Nuk ka çmime furnizimi të regjistruara ende.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Furnitori</th><th>Çmimi</th><th>Çmimi i mëparshëm</th><th>Data</th></tr></thead><tbody><?php foreach($priceHistory as $row): ?><tr><td><?= e($row['product_name']) ?></td><td><?= e($row['supplier_name']) ?></td><td><?= e(number_format((float)$row['unit_cost'],2)) ?> €</td><td><?= $row['previous_cost']===null?'Nuk ka bazë krahasimi':e(number_format((float)$row['previous_cost'],2)).' €' ?></td><td><?= e($row['received_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<script>
(() => {
    const table = document.querySelector('#supply-lines tbody');
    const addButton = document.getElementById('add-supply-line');
    if (!table || !addButton) return;
    addButton.addEventListener('click', () => {
        if (table.rows.length >= 30) {
            addButton.disabled = true;
            return;
        }
        const row = table.rows[table.rows.length - 1].cloneNode(true);
        row.querySelectorAll('select,input').forEach((field) => {
            field.value = '';
            field.required = false;
        });
        table.appendChild(row);
        if (table.rows.length >= 30) addButton.disabled = true;
    });
})();
</script><script>
(() => {
    const dialog = document.getElementById('supply-receive-dialog');
    if (!(dialog instanceof HTMLDialogElement)) return;
    const supplierOutput = dialog.querySelector('[data-receive-supplier]');
    const totalOutput = dialog.querySelector('[data-receive-total]');
    const orderOutput = dialog.querySelector('[data-receive-order]');
    const cancelButton = dialog.querySelector('[data-receive-cancel]');
    const confirmButton = dialog.querySelector('[data-receive-confirm]');
    let pendingForm = null;

    document.querySelectorAll('.receive-supply-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') {
                delete form.dataset.confirmed;
                return;
            }
            event.preventDefault();
            pendingForm = form;
            supplierOutput.textContent = form.dataset.supplier || '—';
            totalOutput.textContent = form.dataset.total || '0.00';
            orderOutput.textContent = form.dataset.order || '—';
            dialog.showModal();
        });
    });

    cancelButton?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { pendingForm = null; });
    confirmButton?.addEventListener('click', () => {
        if (!pendingForm) return;
        const form = pendingForm;
        pendingForm = null;
        form.dataset.confirmed = 'true';
        dialog.close();
        form.requestSubmit();
    });
})();
</script><?php admin_footer(); ?>
