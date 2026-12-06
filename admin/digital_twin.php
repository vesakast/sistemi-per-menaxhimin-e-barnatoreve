<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';

$error = '';
$products = intelligence_products($pdo);
$scenarioId = filter_input(INPUT_GET, 'scenario_id', FILTER_VALIDATE_INT);
$scenario = null;
$editableScenarioId = 0;
$parameters = ['name'=>'', 'product_id'=>0, 'horizon_days'=>30, 'demand_change_percent'=>0, 'supplier_delay_days'=>0, 'cost_increase_percent'=>0, 'expiry_loss_units'=>0];
if ($scenarioId) {
    $load = $pdo->prepare('SELECT id,name,product_id,parameters_json FROM me_simulation_scenarios WHERE id=? AND created_by=?');
    $load->execute([$scenarioId, $current_user_id]);
    $scenario = $load->fetch() ?: null;
    if ($scenario) {
        $editableScenarioId = (int) $scenario['id'];
        $saved = json_decode((string) $scenario['parameters_json'], true);
        if (is_array($saved)) {
            $parameters = array_merge($parameters, $saved, ['name' => $scenario['name'], 'product_id' => (int) $scenario['product_id']]);
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'delete_scenario') {
        $deleteId = filter_var($_POST['scenario_id'] ?? null, FILTER_VALIDATE_INT);
        if ($deleteId) {
            $pdo->beginTransaction();
            $delete = $pdo->prepare('DELETE FROM me_simulation_scenarios WHERE id=? AND created_by=?');
            $delete->execute([$deleteId, $current_user_id]);
            if ($delete->rowCount() === 1) {
                intelligence_audit($pdo, 'Fshiu skenarin e simulimit', 'digital_twin', 'scenario', (int) $deleteId);
                $pdo->commit();
                flash_message('Skenari u fshi. Të dhënat reale nuk u prekën.');
            } else {
                $pdo->rollBack();
            }
        }
        redirect('/admin/digital_twin.php');
    }
    if ($action === 'save_scenario') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        $horizon = filter_var($_POST['horizon_days'] ?? null, FILTER_VALIDATE_INT);
        $demand = filter_var($_POST['demand_change_percent'] ?? null, FILTER_VALIDATE_INT);
        $delay = filter_var($_POST['supplier_delay_days'] ?? null, FILTER_VALIDATE_INT);
        $cost = filter_var($_POST['cost_increase_percent'] ?? null, FILTER_VALIDATE_INT);
        $expiryLoss = filter_var($_POST['expiry_loss_units'] ?? null, FILTER_VALIDATE_INT);
        $validHorizons = [7,14,30,60,90];
        $productCheck = $pdo->prepare('SELECT id FROM me_produktet WHERE id=? AND aktiv=1');
        $productCheck->execute([$productId]);
        if ($name === '' || strlen($name) > 120 || !$productId || !$productCheck->fetchColumn()
            || !in_array($horizon, $validHorizons, true) || $demand === false || $demand < -90 || $demand > 500
            || $delay === false || $delay < 0 || $delay > 180 || $cost === false || $cost < 0 || $cost > 300
            || $expiryLoss === false || $expiryLoss < 0) {
            $error = 'Kontrolloni emrin, produktin dhe vlerat e skenarit.';
        } else {
            $parameters = ['name'=>$name, 'product_id'=>$productId, 'horizon_days'=>$horizon, 'demand_change_percent'=>$demand, 'supplier_delay_days'=>$delay, 'cost_increase_percent'=>$cost, 'expiry_loss_units'=>$expiryLoss];
            $snapshot = $pdo->prepare('SELECT stoku_aktual FROM me_produktet_stoku WHERE id=?');
            $snapshot->execute([$productId]);
            $availableStock = (int) $snapshot->fetchColumn();
            if ($expiryLoss > $availableStock) {
                $error = 'Humbja e simuluar nga skadenca nuk mund të jetë më e madhe se stoku aktual.';
            } else {
                $json = json_encode($parameters, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                $pdo->beginTransaction();
                try {
                    $beforeScenario = null;
                    if ($editableScenarioId > 0) {
                        $existingScenario = $pdo->prepare('SELECT name,product_id,parameters_json FROM me_simulation_scenarios WHERE id=? AND created_by=? FOR UPDATE');
                        $existingScenario->execute([$editableScenarioId,$current_user_id]);
                        $beforeScenario = $existingScenario->fetch();
                        if (!$beforeScenario) { throw new DomainException('Skenari nuk u gjet ose nuk ju përket.'); }
                        $save = $pdo->prepare('UPDATE me_simulation_scenarios SET name=?,product_id=?,parameters_json=? WHERE id=? AND created_by=?');
                        $save->execute([$name,$productId,$json,$editableScenarioId,$current_user_id]);
                        $scenarioId = $editableScenarioId;
                    } else {
                        $save = $pdo->prepare('INSERT INTO me_simulation_scenarios (name,product_id,parameters_json,created_by) VALUES (?,?,?,?)');
                        $save->execute([$name, $productId, $json, $current_user_id]);
                        $scenarioId = (int) $pdo->lastInsertId();
                    }
                    intelligence_audit($pdo, $editableScenarioId > 0 ? 'Përditësoi skenarin e simulimit' : 'Ruajti skenarin e simulimit', 'digital_twin', 'scenario', $scenarioId, $beforeScenario ? ['name'=>$beforeScenario['name'],'product_id'=>(int)$beforeScenario['product_id']] : null, ['name'=>$name,'product_id'=>$productId,'parameters'=>$parameters]);
                    $pdo->commit();
                    redirect('/admin/digital_twin.php?scenario_id=' . $scenarioId);
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    throw $exception;
                }
            }
        }
    }
}
$selectedId = (int) ($parameters['product_id'] ?? 0);
$productQuery = $pdo->prepare('SELECT id,emri,stoku_aktual,stoku_minimal FROM me_produktet_stoku WHERE id=? AND aktiv=1');
$productQuery->execute([$selectedId]);
$product = $productQuery->fetch() ?: null;
$units30 = 0;
$latestUnitCost = null;
$result = null;
if ($product) {
    $sales = $pdo->prepare(
        "SELECT COALESCE(SUM(i.sasia),0) FROM me_porosi_items i JOIN me_porosite_online o ON o.id=i.porosia_id
         WHERE i.produkt_id=? AND o.statusi='Dorëzuar' AND o.data_dorezimit>=DATE_SUB(CURDATE(), INTERVAL 30 DAY)"
    );
    $sales->execute([$selectedId]);
    $units30 = (int) $sales->fetchColumn();
    $costQuery = $pdo->prepare(
        "SELECT i.unit_cost FROM me_supply_order_items i JOIN me_supply_orders o ON o.id=i.supply_order_id
         WHERE i.product_id=? AND o.status='received' ORDER BY o.received_at DESC,i.id DESC LIMIT 1"
    );
    $costQuery->execute([$selectedId]);
    $costValue = $costQuery->fetchColumn();
    $latestUnitCost = $costValue === false ? null : (float) $costValue;
    $daily = $units30 / 30;
    $demand = (float) $parameters['demand_change_percent'];
    $projectedDaily = max(0.0, $daily * (1 + $demand / 100));
    $stock = (int) $product['stoku_aktual'];
    $effectiveStock = max(0, $stock - (int) $parameters['expiry_loss_units']);
    $daysToOut = $projectedDaily > 0 ? $effectiveStock / $projectedDaily : null;
    $horizon = (int) $parameters['horizon_days'];
    $projectedDemand = $projectedDaily * $horizon;
    $shortage = max(0.0, $projectedDemand - $effectiveStock);
    $delayGap = max(0.0, $projectedDaily * (int) $parameters['supplier_delay_days'] - $effectiveStock);
    $newUnitCost = $latestUnitCost === null ? null : $latestUnitCost * (1 + (int) $parameters['cost_increase_percent'] / 100);
    $result = ['daily'=>$daily,'projected_daily'=>$projectedDaily,'effective_stock'=>$effectiveStock,'days_to_out'=>$daysToOut,'demand'=>$projectedDemand,'shortage'=>$shortage,'delay_gap'=>$delayGap,'new_unit_cost'=>$newUnitCost];
}
$scenarioList = $pdo->prepare('SELECT id,name,created_at FROM me_simulation_scenarios WHERE created_by=? ORDER BY updated_at DESC LIMIT 50');
$scenarioList->execute([$current_user_id]);
$savedScenarios = $scenarioList->fetchAll();

admin_header('Pharmacy Digital Twin');
intelligence_nav('digital_twin.php');
render_flash();
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel">
    <div class="panel-heading-copy"><h2>Simulo një skenar të izoluar</h2><p class="panel-intro">Vlerat ruhen si parametra të skenarit. Llogaritjet janë vetëm për shfaqje dhe nuk ndryshojnë stokun, shitjet, çmimet ose porositë reale.</p></div>
    <form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_scenario"><input type="hidden" name="scenario_id" value="<?= e($editableScenarioId ?: '') ?>">
        <label class="field"><span>Emri i skenarit</span><input name="name" maxlength="120" value="<?= e($parameters['name']) ?>" required></label>
        <label class="field"><span>Produkti</span><select name="product_id" required><option value="">Zgjidh produktin</option><?php foreach ($products as $item): ?><option value="<?= e($item['id']) ?>" <?= $selectedId === (int) $item['id'] ? 'selected' : '' ?>><?= e($item['emri']) ?> · stok <?= e($item['stoku_aktual']) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Horizonti</span><select name="horizon_days"><?php foreach ([7,14,30,60,90] as $days): ?><option value="<?= $days ?>" <?= (int) $parameters['horizon_days'] === $days ? 'selected' : '' ?>><?= $days ?> ditë</option><?php endforeach; ?></select></label>
        <label class="field"><span>Ndryshimi i kërkesës (%)</span><input name="demand_change_percent" type="number" min="-90" max="500" value="<?= e($parameters['demand_change_percent']) ?>" required></label>
        <label class="field"><span>Vonesa e furnitorit (ditë)</span><input name="supplier_delay_days" type="number" min="0" max="180" value="<?= e($parameters['supplier_delay_days']) ?>" required></label>
        <label class="field"><span>Rritja e çmimit të furnizimit (%)</span><input name="cost_increase_percent" type="number" min="0" max="300" value="<?= e($parameters['cost_increase_percent']) ?>" required></label>
        <label class="field"><span>Humbje e simuluar nga skadenca (njësi)</span><input name="expiry_loss_units" type="number" min="0" max="100000" value="<?= e($parameters['expiry_loss_units']) ?>" required></label>
        <button class="btn" type="submit"><?= $editableScenarioId ? 'Përditëso skenarin' : 'Ruaj dhe llogarit' ?></button>
    </form>
</section>
<?php if ($product && $result): ?>
<section class="panel twin-results">
    <div class="panel-heading-copy"><h2>Rezultati për <?= e($product['emri']) ?></h2><p class="panel-intro">Bazë: <?= e($units30) ?> njësi të shitura në 30 ditët e fundit (<?= e(number_format($result['daily'], 2)) ?> njësi/ditë).</p></div>
    <div class="stats-grid">
        <article class="stat-card"><span>Stok pas humbjes së simuluar</span><strong><?= e($result['effective_stock']) ?></strong></article>
        <article class="stat-card"><span>Kërkesë e parashikuar / ditë</span><strong><?= e(number_format($result['projected_daily'], 2)) ?></strong></article>
        <article class="stat-card"><span>Ditë deri në mbarim</span><strong><?= $result['days_to_out'] === null ? '—' : e(number_format($result['days_to_out'], 1)) ?></strong></article>
        <article class="stat-card"><span>Mungesë në <?= e($parameters['horizon_days']) ?> ditë</span><strong><?= e(number_format($result['shortage'], 1)) ?></strong></article>
    </div>
    <div class="twin-bars" aria-label="Krahasimi i stokut me kërkesën e parashikuar">
        <?php $scale = max(1, $result['effective_stock'], $result['demand']); $stockWidth = min(100, $result['effective_stock'] / $scale * 100); $demandWidth = min(100, $result['demand'] / $scale * 100); ?>
        <div><span>Stok efektiv</span><div class="twin-track"><i style="width:<?= e(number_format($stockWidth, 2, '.', '')) ?>%"></i></div><strong><?= e(number_format($result['effective_stock'], 1)) ?></strong></div>
        <div><span>Kërkesë për <?= e($parameters['horizon_days']) ?> ditë</span><div class="twin-track demand"><i style="width:<?= e(number_format($demandWidth, 2, '.', '')) ?>%"></i></div><strong><?= e(number_format($result['demand'], 1)) ?></strong></div>
    </div>
    <p class="help">Me vonesë furnizimi prej <?= e($parameters['supplier_delay_days']) ?> ditësh, mungesa e mundshme para mbërritjes është <?= e(number_format($result['delay_gap'], 1)) ?> njësi.</p>
    <?php if ($latestUnitCost === null): ?><p class="notice">Nuk ka çmim furnizimi të regjistruar për këtë produkt; ndikimi i çmimit nuk mund të shndërrohet në vlerë monetare.</p><?php else: ?><p class="help">Çmimi i fundit i regjistruar: <?= e(number_format($latestUnitCost, 2)) ?> €; me rritjen e simuluar: <?= e(number_format((float) $result['new_unit_cost'], 2)) ?> €.</p><?php endif; ?>
    <?php if ($units30 === 0): ?><p class="notice">Nuk ka shitje të dorëzuara në 30 ditët e fundit. Parashikimi i kërkesës është 0 dhe ditët deri në mbarim nuk llogariten.</p><?php endif; ?>
</section>
<?php elseif ($selectedId && !$product): ?><div class="alert error">Produkti i zgjedhur nuk është aktiv ose nuk u gjet.</div><?php endif; ?>
<section class="panel">
    <h2>Skenarët e ruajtur</h2>
    <?php if ($savedScenarios === []): ?><p class="empty">Nuk ka skenarë të ruajtur ende.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Emri</th><th>Krijuar</th><th>Veprime</th></tr></thead><tbody>
    <?php foreach ($savedScenarios as $savedScenario): ?><tr><td><?= e($savedScenario['name']) ?></td><td><?= e($savedScenario['created_at']) ?></td><td><a class="btn secondary small" href="<?= e(app_url('/admin/digital_twin.php?scenario_id=' . $savedScenario['id'])) ?>">Hap</a> <form class="inline-form" method="post" data-confirm-message="Fshini këtë skenar të ruajtur? Të dhënat e skenarit do të hiqen përgjithmonë." data-confirm-title="Fshi skenarin" data-confirm-label="Po, fshi" data-confirm-danger="true"><?= csrf_field() ?><input type="hidden" name="action" value="delete_scenario"><input type="hidden" name="scenario_id" value="<?= e($savedScenario['id']) ?>"><button class="btn danger small" type="submit">Fshi</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php admin_footer(); ?>
