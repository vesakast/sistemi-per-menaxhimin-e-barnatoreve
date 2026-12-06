<?php
if (!defined('HB_ADMIN_USERS_PAGE')) {
    http_response_code(404);
    exit;
}

$pdo->exec("UPDATE me_user_sessions SET logout_at=NOW(),ended_reason='timeout'
            WHERE logout_at IS NULL AND last_seen_at < DATE_SUB(NOW(),INTERVAL 30 MINUTE)");
$sessions = $pdo->query(
    "SELECT id,account_type,account_label,role_label,ip,user_agent,login_at,last_seen_at,logout_at,ended_reason,
       CASE WHEN logout_at IS NOT NULL THEN 'closed'
            WHEN last_seen_at >= DATE_SUB(NOW(),INTERVAL 5 MINUTE) THEN 'online' ELSE 'idle' END AS live_state
     FROM me_user_sessions ORDER BY login_at DESC LIMIT 200"
)->fetchAll();
$counts = ['online' => 0, 'idle' => 0, 'closed' => 0];
foreach ($sessions as $session) {
    $counts[$session['live_state']]++;
}
$attempts = $pdo->query(
    "SELECT 'Staf' AS account_type,username AS account_label,ip,koha,sukses FROM me_login_tentativa
     UNION ALL
     SELECT 'Klient' AS account_type,email AS account_label,ip,koha,sukses FROM me_klient_login_tentativa
     ORDER BY koha DESC LIMIT 100"
)->fetchAll();
?>
<style>
.session-page{max-width:1500px;margin:auto}.session-intro{color:var(--muted);margin:.25rem 0 1.25rem}
.session-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:18px 0 24px}
.session-stat{background:var(--panel);border:1px solid var(--line);border-radius:var(--radius);padding:16px 20px;box-shadow:var(--shadow-sm)}
.session-stat span{display:block;color:var(--muted);font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em}
.session-stat strong{display:block;font-size:1.65rem;line-height:1.2;margin-top:5px;color:var(--forest-deep)}
.session-panel{background:var(--panel);border:1px solid var(--line);border-radius:var(--radius);padding:20px;margin:20px 0;box-shadow:var(--shadow-sm)}
.session-panel h2{margin:0 0 5px;font-size:1.35rem}.session-table-wrap{overflow:auto;margin-top:15px}
.session-table{width:100%;border-collapse:collapse;min-width:860px}.session-table th,.session-table td{padding:11px 12px;border-bottom:1px solid var(--line);text-align:left;vertical-align:middle}
.session-table th{font-size:.76rem;letter-spacing:.04em;text-transform:uppercase;color:var(--muted);background:#f5f3ec;white-space:nowrap}
.session-table td small{display:block;color:var(--muted);max-width:270px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.session-badge{display:inline-flex;border-radius:99px;padding:4px 10px;background:#e7eee4;color:#29563b;font-size:.8rem;font-weight:700;white-space:nowrap}
.session-badge.idle{background:#f6edda;color:#835c18}.session-badge.closed,.session-badge.failed{background:#f7e6e1;color:#923f32}
.session-actions button{border:1px solid var(--line-strong);background:#fff;border-radius:8px;padding:7px 11px;color:var(--ink);cursor:pointer}
.session-empty{padding:22px;text-align:center;color:var(--muted)}
@media(max-width:760px){.session-stats{grid-template-columns:1fr}.session-panel{padding:14px}}
</style>
<section class="session-page" id="hyrjet-sesionet">
  <h2>Hyrjet dhe sesionet</h2>
  <p class="session-intro">Shiko aktivitetin e fundit të stafit dhe klientëve, historikun e hyrjeve dhe provo të mbyllësh një sesion nga distanca.</p>
  <section class="session-stats" aria-label="Përmbledhja e sesioneve">
    <div class="session-stat"><span>Aktiv tani · 5 min</span><strong><?= (int) $counts['online'] ?></strong></div>
    <div class="session-stat"><span>Joaktiv, por brenda afatit</span><strong><?= (int) $counts['idle'] ?></strong></div>
    <div class="session-stat"><span>Hyrje të regjistruara</span><strong><?= count($sessions) ?></strong></div>
  </section>
  <section class="session-panel">
    <h2>Sesione dhe hyrje të fundit</h2>
    <p class="session-intro">Aktiviteti përditësohet kur përdoruesi hap faqe. Sesionet skadojnë pas 30 minutash pa aktivitet.</p>
    <?php if (!$sessions): ?><div class="session-empty">Nuk ka hyrje të regjistruara ende.</div><?php else: ?>
    <div class="session-table-wrap"><table class="session-table"><thead><tr><th>Llogaria</th><th>Lloji / roli</th><th>IP / pajisja</th><th>Hyrja</th><th>Aktiviteti fundit</th><th>Gjendja</th><th>Veprimi</th></tr></thead><tbody>
    <?php foreach ($sessions as $row): $stateLabel = ['online'=>'Aktiv tani','idle'=>'Joaktiv','closed'=>['logout'=>'Doli','timeout'=>'Skadoi','revoked'=>'Mbyllur nga admini'][$row['ended_reason'] ?? ''] ?? 'Mbyllur'][$row['live_state']]; ?>
      <tr><td><strong><?= e($row['account_label']) ?></strong><small><?= e($row['account_type'] === 'staff' ? 'Staf' : 'Klient') ?></small></td>
      <td><?= e($row['role_label']) ?></td><td><?= e($row['ip'] ?: '—') ?><small title="<?= e($row['user_agent'] ?? '') ?>"><?= e($row['user_agent'] ?: 'Pajisje e panjohur') ?></small></td>
      <td><?= e($row['login_at']) ?></td><td><?= e($row['last_seen_at']) ?></td><td><span class="session-badge <?= e($row['live_state']) ?>"><?= e($stateLabel) ?></span></td>
      <td class="session-actions"><?php if ($row['live_state'] !== 'closed'): ?><form method="post" action="<?= e(app_url('/admin/perdoruesit.php#hyrjet-sesionet')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="revoke_session"><input type="hidden" name="session_id" value="<?= (int) $row['id'] ?>"><button type="submit">Mbylle</button></form><?php else: ?>—<?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>
  <section class="session-panel"><h2>Tentativa të hyrjes</h2><p class="session-intro">Përfshin hyrjet e suksesshme dhe të dështuara të stafit dhe klientëve.</p>
    <?php if (!$attempts): ?><div class="session-empty">Nuk ka tentativa të regjistruara.</div><?php else: ?>
    <div class="session-table-wrap"><table class="session-table"><thead><tr><th>Llogaria</th><th>Lloji</th><th>IP</th><th>Koha</th><th>Rezultati</th></tr></thead><tbody>
    <?php foreach ($attempts as $attempt): ?><tr><td><?= e($attempt['account_label']) ?></td><td><?= e($attempt['account_type']) ?></td><td><?= e($attempt['ip']) ?></td><td><?= e($attempt['koha']) ?></td><td><span class="session-badge <?= (int) $attempt['sukses'] ? '' : 'failed' ?>"><?= (int) $attempt['sukses'] ? 'Sukses' : 'Dështoi' ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>
</section>
