<?php
/**
 * 标签管理
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/_layout.php';
require_login();

$action = $_GET['action'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

if ($action === 'delete' && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('tags.php'));
    }
    DB::execute("DELETE FROM tags WHERE id = ?", [$id]);
    flash('标签已删除。');
    redirect(admin_url('tags.php'));
}

if ($action === 'save') {
    if (!csrf_check()) {
        flash('表单校验失败。', 'error');
        redirect(admin_url('tags.php'));
    }
    $back = $id ? admin_url('tags.php', ['action' => 'edit', 'id' => $id]) : admin_url('tags.php');
    $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
    if ($name === '') {
        flash('标签名不能为空。', 'error');
        redirect($back);
    }
    if (($lenErr = text_len_error($name, 50, '标签名')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $dup = DB::fetch("SELECT id FROM tags WHERE name = ? AND id <> ? LIMIT 1", [$name, $id]);
    if ($dup) {
        flash('标签名已存在。', 'error');
        redirect($back);
    }
    $slugInput = trim(is_string($_POST['slug'] ?? null) ? $_POST['slug'] : '');
    $slug = unique_slug('tags', $slugInput !== '' ? $slugInput : $name, $id, 50);
    if ($id) {
        DB::execute("UPDATE tags SET name=?, slug=? WHERE id=?", [$name, $slug, $id]);
    } else {
        DB::execute("INSERT INTO tags (name, slug) VALUES (?, ?)", [$name, $slug]);
    }
    flash('标签已保存。');
    redirect(admin_url('tags.php'));
}

$edit = $action === 'edit' ? DB::fetch("SELECT * FROM tags WHERE id = ?", [$id]) : null;
$tags = DB::fetchAll(
    "SELECT t.*, COUNT(pt.post_id) AS used FROM tags t
     LEFT JOIN post_tags pt ON pt.tag_id = t.id GROUP BY t.id ORDER BY t.id"
);

admin_header('标签管理');
?>
<div class="panel">
  <h2><?= $edit ? '编辑标签' : '新增标签' ?></h2>
  <form method="post" class="inline-form" action="<?= admin_url('tags.php', ['action' => 'save', 'id' => $id]) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input name="name" placeholder="标签名" value="<?= e($edit['name'] ?? '') ?>" maxlength="50" required>
    <input name="slug" placeholder="别名" value="<?= e($edit['slug'] ?? '') ?>" maxlength="50">
    <button type="submit" class="btn-primary btn-sm"><?= $edit ? '更新' : '添加' ?></button>
    <?php if ($edit): ?><a class="btn-ghost btn-sm" href="<?= admin_url('tags.php') ?>">取消</a><?php endif; ?>
  </form>
</div>
<div class="panel">
  <table class="data-table">
    <thead><tr><th>ID</th><th>标签名</th><th>别名</th><th>文章数</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($tags as $t): ?>
      <tr>
        <td><?= (int)$t['id'] ?></td>
        <td><?= e($t['name']) ?></td>
        <td><code><?= e($t['slug']) ?></code></td>
        <td><?= (int)$t['used'] ?></td>
        <td class="actions">
          <a href="<?= admin_url('tags.php', ['action' => 'edit', 'id' => $t['id']]) ?>">编辑</a>
          <?php admin_action_form('tags.php', 'delete', (int)$t['id'], '删除', '确定删除该标签？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php
admin_footer();
