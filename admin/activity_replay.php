<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';

$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT) ?: null;
$module = trim((string) ($_GET['module'] ?? ''));
$queryText = trim((string) ($_GET['q'] ?? ''));
$from = intelligence_date((string) ($_GET['from'] ?? ''));
$to = intelligence_date((string) ($_GET['to'] ?? ''));
$error = '';
if (($_GET['from'] ?? '') !== '' && $from === null) { $error = 'Data e fillimit nuk është e vlefshme.'; }
if (($_GET['to'] ?? '') !== '' && $to === null) { $error = 'Data e përfundimit nuk është e vlefshme.'; }
if ($from && $to && $from > $to) { $error = 'Data e fillimit duhet të jetë para datës së përfundimit.'; }
$users = $pdo->query('SELECT id,username FROM me_perdoruesit ORDER BY username')->fetchAll();
$modules = $pdo->query("SELECT DISTINCT module FROM me_activity_replay WHERE module IS NOT NULL ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);
$events = [];
if ($error === '') {
    $params = [];
    $newWhere = [];
    $legacyWhere = [];
    if ($userId) { $newWhere[] = 'r.user_id=:user_new'; $legacyWhere[] = 'a.perdorues_id=:user_old'; $params['user_new']=$userId; $params['user_old']=$userId; }
    if ($module !== '') {
        if ($module === 'legacy') {
            $newWhere[] = '1=0';
        } else {
            $newWhere[] = 'r.module=:module_new'; $params['module_new']=$module;
            $legacyWhere[] = '1=0';
        }
    }
    if ($queryText !== '') {
        $newWhere[] = '(r.action LIKE :q_new OR r.object_type LIKE :q_new_type OR r.username LIKE :q_new_user)';
        $legacyWhere[] = '(a.veprimi LIKE :q_old OR a.perdoruesi LIKE :q_old_user)';
        $like='%'.$queryText.'%'; $params['q_new']=$like; $params['q_new_type']=$like; $params['q_new_user']=$like; $params['q_old']=$like; $params['q_old_user']=$like;
    }
    if ($from) { $newWhere[]='r.created_at>=:from_new'; $legacyWhere[]='a.koha>=:from_old'; $params['from_new']=$from.' 00:00:00'; $params['from_old']=$from.' 00:00:00'; }
    if ($to) { $newWhere[]='r.created_at<DATE_ADD(:to_new, INTERVAL 1 DAY)'; $legacyWhere[]='a.koha<DATE_ADD(:to_old, INTERVAL 1 DAY)'; $params['to_new']=$to.' 00:00:00'; $params['to_old']=$to.' 00:00:00'; }
    $newSql='SELECT r.id,r.created_at,r.user_id,r.username,r.action,r.module,r.object_type,r.object_id,r.before_json,r.after_json FROM me_activity_replay r'.($newWhere?' WHERE '.implode(' AND ',$newWhere):'');
    $legacySql="SELECT a.id,a.koha AS created_at,a.perdorues_id AS user_id,a.perdoruesi AS username,a.veprimi AS action,'legacy' AS module,NULL AS object_type,NULL AS object_id,NULL AS before_json,NULL AS after_json FROM me_audit_log a WHERE NOT EXISTS (SELECT 1 FROM me_activity_replay r WHERE r.username=a.perdoruesi AND r.action=a.veprimi AND r.created_at=a.koha)".($legacyWhere?' AND '.implode(' AND ',$legacyWhere):'');
    $sql='SELECT * FROM ('.$newSql.' UNION ALL '.$legacySql.') timeline ORDER BY created_at DESC LIMIT 500';
    $statement=$pdo->prepare($sql); $statement->execute($params); $events=$statement->fetchAll();
}

admin_header('Pharmacy Activity Replay');
intelligence_nav('activity_replay.php');
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel"><div class="panel-heading-copy"><h2>Filtra historikun</h2><p class="panel-intro">Shfaqen aktivitetet e reja me detaje të sigurta dhe hyrjet e vjetra që ruhen në regjistrin ekzistues. Vlerat sekrete nuk ruhen në pamjet para/pas.</p></div>
<form method="get" class="filters"><label class="field"><span>Përdoruesi</span><select name="user_id"><option value="">Të gjithë</option><?php foreach($users as $user): ?><option value="<?= e($user['id']) ?>" <?= $userId===(int)$user['id']?'selected':'' ?>><?= e($user['username']) ?></option><?php endforeach; ?></select></label><label class="field"><span>Moduli</span><select name="module"><option value="">Të gjithë</option><option value="legacy" <?= $module==='legacy'?'selected':'' ?>>Aktivitet i vjetër</option><?php foreach($modules as $item): ?><option value="<?= e($item) ?>" <?= $module===$item?'selected':'' ?>><?= e($item) ?></option><?php endforeach; ?></select></label><label class="field"><span>Veprimi / objekti</span><input name="q" maxlength="100" value="<?= e($queryText) ?>"></label><label class="field"><span>Nga data</span><input type="date" name="from" value="<?= e($from??'') ?>"></label><label class="field"><span>Deri më</span><input type="date" name="to" value="<?= e($to??'') ?>"></label><button class="btn" type="submit">Filtro</button><a class="btn secondary" href="<?= e(app_url('/admin/activity_replay.php')) ?>">Pastro</a></form></section>
<section class="panel"><h2>Timeline · deri në 500 hyrje</h2><?php if($events===[]): ?><p class="empty">Nuk u gjet aktivitet për këta filtra.</p><?php else: ?><ol class="activity-timeline"><?php foreach($events as $event): ?><li class="activity-event"><div class="activity-event-meta"><strong><?= e($event['username']) ?></strong><time><?= e($event['created_at']) ?></time></div><p><?= e($event['action']) ?></p><div class="activity-event-meta"><span><?= e($event['module']??'—') ?><?= $event['object_type']?' · '.e($event['object_type']).' #'.e($event['object_id']):'' ?></span></div><?php if($event['before_json']!==null||$event['after_json']!==null): ?><details><summary>Shiko ndryshimet e sigurta</summary><div class="activity-snapshots"><?php foreach(['Para'=>'before_json','Pas'=>'after_json'] as $label=>$field): if($event[$field]===null) continue; ?><div><strong><?= e($label) ?></strong><pre><?= e(json_encode(json_decode($event[$field],true),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre></div><?php endforeach; ?></div></details><?php endif; ?></li><?php endforeach; ?></ol><?php endif; ?></section>
<?php admin_footer(); ?>
