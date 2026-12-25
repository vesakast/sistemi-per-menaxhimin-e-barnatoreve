<?php
declare(strict_types=1);
require_once __DIR__ . '/auth_check.php';

$error = '';
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'save') {
            $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $name = trim((string) ($_POST['emri'] ?? ''));
            $description = trim((string) ($_POST['pershkrimi'] ?? ''));
            $source = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
            $slug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/', '-', (string) $source), '-'));
            if ($name === '' || mb_strlen($name, 'UTF-8') > 100 || $slug === '' || strlen($slug) > 120 || mb_strlen($description, 'UTF-8') > 2000) {
                throw new DomainException('Emri, slug ose përshkrimi i kategorisë nuk është i vlefshëm.');
            }
            if ($id) {
                $pdo->prepare('UPDATE me_kategorite SET emri=?,slug=?,pershkrimi=? WHERE id=?')->execute([$name,$slug,$description ?: null,$id]);
            } else {
                $pdo->prepare("INSERT INTO me_kategorite (emri,slug,pershkrimi,statusi) VALUES (?,?,?,'Aktiv')")->execute([$name,$slug,$description ?: null]);
            }
            audit_log($pdo, ($id ? 'Përditësoi' : 'Krijoi') . ' kategorinë ' . $name, ['module'=>'products','object_type'=>'category','object_id'=>$id ?: (int)$pdo->lastInsertId(),'after'=>['name'=>$name,'slug'=>$slug]]);
            flash_message('Kategoria u ruajt.');
            redirect('/admin/kategorite.php');
        }
        if ($action === 'toggle') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $query = $pdo->prepare("UPDATE me_kategorite SET statusi=IF(statusi='Aktiv','Inaktiv','Aktiv') WHERE id=?");
            $query->execute([$id]);
            if ($query->rowCount() !== 1) { throw new DomainException('Kategoria nuk u gjet.'); }
            audit_log($pdo, 'Ndryshoi statusin e kategorisë #' . $id, ['module'=>'products','object_type'=>'category','object_id'=>$id]);
            flash_message('Statusi i kategorisë u ndryshua.');
            redirect('/admin/kategorite.php');
        }
        throw new DomainException('Veprimi nuk njihet.');
    } catch (DomainException $exception) { $error=$exception->getMessage(); }
    catch (PDOException $exception) { $error=($exception->errorInfo[0]??'')==='23000'?'Emri ose slug ekziston tashmë.':'Kategoria nuk u ruajt.'; }
}
$edit = null;
if ($editId) { $q=$pdo->prepare('SELECT * FROM me_kategorite WHERE id=?'); $q->execute([$editId]); $edit=$q->fetch() ?: null; }
$categories=$pdo->query("SELECT c.*,COUNT(p.id) AS product_count FROM me_kategorite c LEFT JOIN me_produktet p ON p.kategoria_id=c.id GROUP BY c.id ORDER BY c.emri")->fetchAll();
admin_header('Kategoritë'); render_flash();
?>
<?php if ($error!==''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel"><h2><?= $edit?'Ndrysho kategorinë':'Shto kategori' ?></h2><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($edit['id']??0) ?>"><label class="field"><span>Emri</span><input name="emri" maxlength="100" value="<?= e($edit['emri']??'') ?>" required></label><label class="field"><span>Përshkrimi</span><textarea name="pershkrimi" maxlength="2000"><?= e($edit['pershkrimi']??'') ?></textarea></label><button class="btn">Ruaj kategorinë</button><?php if($edit): ?><a class="btn secondary" href="<?= e(app_url('/admin/kategorite.php')) ?>">Anulo</a><?php endif; ?></form></section>
<section class="panel"><h2>Kategoritë ekzistuese</h2><div class="table-wrap"><table><thead><tr><th>Emri</th><th>Slug</th><th>Produkte</th><th>Statusi</th><th>Veprime</th></tr></thead><tbody><?php foreach($categories as $category): ?><tr><td><?= e($category['emri']) ?></td><td><?= e($category['slug']) ?></td><td><?= e($category['product_count']) ?></td><td><?= e($category['statusi']) ?></td><td><a class="btn secondary small" href="<?= e(app_url('/admin/kategorite.php?edit='.$category['id'])) ?>">Ndrysho</a><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= e($category['id']) ?>"><button class="btn small" type="submit"><?= $category['statusi']==='Aktiv'?'Çaktivizo':'Aktivizo' ?></button></form></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php admin_footer(); ?>
