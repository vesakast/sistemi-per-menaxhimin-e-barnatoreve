<?php
declare(strict_types=1);

function intelligence_nav(string $active): void
{
    $items = [
        'intelligence.php' => ['Qendra', '✦'],
        'smart_pharmacy.php' => ['Smart Pharmacy', '⌁'],
        'fefo_picking.php' => ['FEFO Picking', '⇢'],
        'digital_twin.php' => ['Digital Twin', '◉'],
        'product_recalls.php' => ['Recall & lote', '⚑'],
        'supplier_intelligence.php' => ['Furnitorët', '↗'],
        'activity_replay.php' => ['Activity Replay', '◷'],
    ];
    echo '<nav class="intelligence-nav" aria-label="Intelligence Center">';
    foreach ($items as $file => [$label, $icon]) {
        $current = $active === $file ? ' aria-current="page"' : '';
        echo '<a href="' . e(app_url('/admin/' . $file)) . '"' . $current . '><span aria-hidden="true">' . e($icon) . '</span>' . e($label) . '</a>';
    }
    echo '</nav>';
}

function intelligence_products(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, sku, emri, cmimi, stoku_aktual, stoku_minimal
         FROM me_produktet_stoku WHERE aktiv=1 ORDER BY emri'
    )->fetchAll();
}

function intelligence_date(string $value): ?string
{
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function intelligence_audit(PDO $pdo, string $action, string $module, string $type, ?int $id, ?array $before = null, ?array $after = null): void
{
    audit_log($pdo, $action, [
        'module' => $module,
        'object_type' => $type,
        'object_id' => $id,
        'before' => $before,
        'after' => $after,
    ]);
}
