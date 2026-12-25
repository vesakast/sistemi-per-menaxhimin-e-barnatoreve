<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';

$canViewRevenue = $current_role === 'admin';
$search=trim((string)($_GET['q']??''));$statusFilter=(string)($_GET['status']??'');$page=max(1,(int)($_GET['page']??1));$pageSize=25;
$validClosed=['Dorëzuar','Anuluar'];if($statusFilter!==''&&!in_array($statusFilter,$validClosed,true)){$statusFilter='';}
$sql = "SELECT o.id, o.kodi_gjurmimit, o.klienti, o.telefoni, o.qyteti, o.adresa,o.statusi_pageses, "
        . ($canViewRevenue ? 'o.totali, ' : '') . "
               o.statusi, o.arsyeja_anullimit, o.data_porosise, o.data_dorezimit, u.emri AS emri_kurierit
        FROM me_porosite_online o LEFT JOIN me_perdoruesit u ON u.id = o.kurier_id
        WHERE o.statusi IN ('Dorëzuar','Anuluar')";
$filters=[];$params=[];if($current_role==='kurier'){$filters[]='o.kurier_id=?';$params[]=$current_user_id;}if($statusFilter!==''){$filters[]='o.statusi=?';$params[]=$statusFilter;}if($search!==''){$filters[]='(o.kodi_gjurmimit LIKE ? OR o.klienti LIKE ? OR o.qyteti LIKE ?)';array_push($params,'%'.$search.'%','%'.$search.'%','%'.$search.'%');}if($filters!==[]){$sql.=' AND '.implode(' AND ',$filters);}
$countSql="SELECT COUNT(*) FROM me_porosite_online o WHERE o.statusi IN ('Dorëzuar','Anuluar')".($filters!==[]?' AND '.implode(' AND ',$filters):'');$cq=$pdo->prepare($countSql);$cq->execute($params);$total=(int)$cq->fetchColumn();$page=max(1,min($page,max(1,(int)ceil($total/$pageSize))));
$sql .= ' ORDER BY COALESCE(o.data_dorezimit, o.data_porosise) DESC LIMIT '.$pageSize.' OFFSET '.(($page-1)*$pageSize);
$query = $pdo->prepare($sql);
$query->execute($params);
$orders = $query->fetchAll();

admin_header('Historiku i porosive');
?>
<section class="panel">
    <h2>Porositë e dorëzuara dhe të anuluara</h2>
    <form method="get" class="filters"><label class="field"><span>Kërko kod, klient ose qytet</span><input name="q" value="<?= e($search) ?>" maxlength="100"></label><label class="field"><span>Statusi</span><select name="status"><option value="">Të gjitha</option><?php foreach($validClosed as $s): ?><option value="<?= e($s) ?>" <?= $statusFilter===$s?'selected':'' ?>><?= e($s) ?></option><?php endforeach; ?></select></label><button class="btn secondary">Filtro</button></form>
    <?php if ($orders === []): ?><p class="empty">Nuk ka porosi të mbyllura.</p>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Gjurmimi</th><th>Klienti</th><th>Adresa</th><th>Kurieri</th><?php if ($canViewRevenue): ?><th>Totali</th><?php endif; ?><th>Statusi / arsyeja</th><th>Data</th></tr></thead><tbody>
        <?php foreach ($orders as $order): ?>
            <tr><td><?= e($order['kodi_gjurmimit']) ?><?php if($current_role!=='kurier'): ?><br><a class="text-link" href="<?= e(app_url('/admin/fatura.php?id='.$order['id'])) ?>">Fatura · <?= e($order['statusi_pageses']) ?></a><?php endif; ?></td>
                <td><?= e($order['klienti']) ?><br><span class="help"><?= e($order['telefoni']) ?></span></td>
                <td><?= e($order['qyteti']) ?> · <?= e($order['adresa']) ?></td>
                <td><?= e($order['emri_kurierit'] ?? '—') ?></td>
                <?php if ($canViewRevenue): ?><td><?= e(number_format((float) $order['totali'], 2)) ?> €</td><?php endif; ?>
                <td><span class="badge <?= $order['statusi'] === 'Anuluar' ? 'red' : 'green' ?>"><?= e($order['statusi']) ?></span>
                    <?php if ($order['arsyeja_anullimit']): ?><br><span class="help"><?= e($order['arsyeja_anullimit']) ?></span><?php endif; ?></td>
                <td><?= e($order['data_dorezimit'] ?? $order['data_porosise']) ?></td></tr>
        <?php endforeach; ?>
    </tbody></table></div><nav class="pagination" aria-label="Faqet e historikut"><?php for($p=1;$p<=max(1,(int)ceil($total/$pageSize));$p++): ?><a class="btn small <?= $p===$page?'':'secondary' ?>" href="<?= e(app_url('/admin/historiku.php?q='.rawurlencode($search).'&status='.rawurlencode($statusFilter).'&page='.$p)) ?>"><?= e($p) ?></a><?php endfor; ?><span class="help">Gjithsej <?= e($total) ?> porosi</span></nav><?php endif; ?>
</section>
<?php admin_footer(); ?>
