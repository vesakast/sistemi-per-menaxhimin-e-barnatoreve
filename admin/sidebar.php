<?php
$role = $_SESSION['role'] ?? '';
$navigation = [
    'admin' => [
        ['Puna ditore', [
            ['dashboard.php', '⌂', 'Dashboard'],
            ['produkte.php', '✿', 'Produktet & stoku'],
            ['kategorite.php', '▦', 'Kategoritë'],
            ['shitjet.php', '↗', 'Porositë aktive'],
            ['kalendari.php', '▦', 'Kalendari i porosive'],
            ['historiku.php', '◷', 'Historiku'],
        ]],
        ['Menaxhimi', [
            ['raportet.php', '▤', 'Raportet'],
            ['pagesa.php', '€', 'Pagesat & faturat'],
            ['ofertat.php', '◇', 'Setet & ofertat'],
            ['mesazhet.php', '✉', 'Mesazhet'],
            ['perdoruesit.php', '♙', 'Përdoruesit'],
            ['cilesimet.php', '⚙', 'Cilësimet'],
        ]],
        ['Inteligjenca', [['intelligence.php', '✦', 'Intelligence Center']]],
    ],
    'farmacist' => [
        ['Puna ditore', [
            ['dashboard.php', '⌂', 'Dashboard'],
            ['produkte.php', '✿', 'Produktet & stoku'],
            ['shitjet.php', '↗', 'Porositë aktive'],
            ['kalendari.php', '▦', 'Kalendari i porosive'],
            ['historiku.php', '◷', 'Historiku'],
            ['mesazhet.php', '✉', 'Mesazhet'],
        ]],
        ['Llogaria', [['cilesimet.php', '⚙', 'Cilësimet']]],
    ],
    'kurier' => [
        ['Dërgesat', [
            ['shitjet.php', '↗', 'Dërgesat e mia'],
            ['kalendari.php', '▦', 'Kalendari i dërgesave'],
            ['historiku.php', '◷', 'Historiku'],
        ]],
        ['Llogaria', [['cilesimet.php', '⚙', 'Profili im']]],
    ],
];
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$intelligencePages = ['intelligence.php','smart_pharmacy.php','fefo_picking.php','digital_twin.php','product_recalls.php','supplier_intelligence.php','activity_replay.php'];
?>
<aside class="sidebar">
    <a class="brand" href="<?= e(app_url('/admin/' . ($role === 'kurier' ? 'shitjet.php' : 'dashboard.php'))) ?>">
        <img class="brand-flower" src="<?= e(app_url('/web-images/herbabloom-favicon.svg')) ?>" alt="" aria-hidden="true">
        <span><strong>HerbaBloom</strong><small>Barnatorja bimore</small></span>
    </a>
    <nav aria-label="Navigimi kryesor">
        <?php foreach ($navigation[$role] ?? [] as [$groupLabel, $items]): ?>
            <div class="nav-group"><p class="nav-section-label"><?= e($groupLabel) ?></p>
            <?php foreach ($items as [$file, $icon, $label]): ?>
                <?php $isActive = $currentPage === $file || ($file === 'intelligence.php' && in_array($currentPage, $intelligencePages, true)); ?>
                <a class="nav-link <?= $isActive ? 'active' : '' ?>" href="<?= e(app_url('/admin/' . $file)) ?>">
                    <span aria-hidden="true"><?= e($icon) ?></span><?= e($label) ?>
                </a>
            <?php endforeach; ?></div>
        <?php endforeach; ?>
    </nav>
    <form method="post" action="<?= e(app_url('/admin/logout.php')) ?>" class="logout-form">
        <?= csrf_field() ?>
        <button class="nav-link logout-button" type="submit"><span aria-hidden="true">↪</span>Dil nga sistemi</button>
    </form>
</aside>
