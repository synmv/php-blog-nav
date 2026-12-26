<?php
/**
 * 分类管理
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/_layout.php';
require_login();

$action = $_GET['action'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

if ($action === 'delete' && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('categories.php'));
    }
    DB::execute("DELETE FROM categories WHERE id = ?", [$id]);
    flash('分类已删除（其下文章变为未分类）。');
    redirect(admin_url('categories.php'));
}

if ($action === 'save') {
    if (!csrf_check()) {
        flash('表单校验失败。', 'error');
        redirect(admin_url('categories.php'));
    }
    $back = $id ? admin_url('categories.php', ['action' => 'edit', 'id' => $id]) : admin_url('categories.php');
    $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
    if ($name === '') {
        flash('分类名称不能为空。', 'error');
        redirect($back);
    }
    if (($lenErr = text_len_error($name, 50, '分类名称')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $dup = DB::fetch("SELECT id FROM categories WHERE name = ? AND id <> ? LIMIT 1", [$name, $id]);
    if ($dup) {
        flash('分类名称已存在。', 'error');
        redirect($back);
    }
    $slugInput = trim(is_string($_POST['slug'] ?? null) ? $_POST['slug'] : '');
    $slug = unique_slug('categories', $slugInput !== '' ? $slugInput : $name, $id, 50);
    $desc = trim(is_string($_POST['description'] ?? null) ? $_POST['description'] : '');
    if (($lenErr = text_len_error($desc, 255, '分类描述')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $sort = (int)($_POST['sort_order'] ?? 0);
    if ($id) {
        DB::execute("UPDATE categories SET name=?, slug=?, description=?, sort_order=? WHERE id=?", [$name, $slug, $desc, $sort, $id]);
    } else {
        DB::execute("INSERT INTO categories (name, slug, description, sort_order) VALUES (?, ?, ?, ?)", [$name, $slug, $desc, $sort]);
    }
    flash('分类已保存。');
    redirect(admin_url('categories.php'));
}

$edit = $action === 'edit' ? DB::fetch("SELECT * FROM categories WHERE id = ?", [$id]) : null;
$cats = DB::fetchAll(
    "SELECT c.*, (SELECT COUNT(*) FROM posts p WHERE p.category_id=c.id) AS post_count
     FROM categories c ORDER BY c.sort_order, c.id"
);

admin_header('分类管理');
?>
<div class="panel">
  <h2><?= $edit ? '编辑分类' : '新增分类' ?></h2>
  <form method="post" class="inline-form" action="<?= admin_url('categories.php', ['action' => 'save', 'id' => $id]) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input name="name" placeholder="分类名称" value="<?= e($edit['name'] ?? '') ?>" maxlength="50" required>
    <input name="slug" placeholder="别名" value="<?= e($edit['slug'] ?? '') ?>" maxlength="50">
    <input name="description" placeholder="描述" value="<?= e($edit['description'] ?? '') ?>" maxlength="255">
    <input name="sort_order" type="number" placeholder="排序" value="<?= e($edit['sort_order'] ?? 0) ?>" style="width:90px">
    <button type="submit" class="btn-primary btn-sm"><?= $edit ? '更新' : '添加' ?></button>
    <?php if ($edit): ?><a class="btn-ghost btn-sm" href="<?= admin_url('categories.php') ?>">取消</a><?php endif; ?>
  </form>
</div>
<div class="panel">
  <table class="data-table">
    <thead><tr><th>ID</th><th>名称</th><th>别名</th><th>描述</th><th>文章数</th><th>排序</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($cats as $c): ?>
      <tr>
        <td><?= (int)$c['id'] ?></td>
        <td><?= e($c['name']) ?></td>
        <td><code><?= e($c['slug']) ?></code></td>
        <td><?= e($c['description'] ?? '') ?></td>
        <td><?= (int)$c['post_count'] ?></td>
        <td><?= (int)$c['sort_order'] ?></td>
        <td class="actions">
          <a href="<?= admin_url('categories.php', ['action' => 'edit', 'id' => $c['id']]) ?>">编辑</a>
          <?php admin_action_form('categories.php', 'delete', (int)$c['id'], '删除', '确定删除该分类？其下文章将变为未分类。', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php
admin_footer();
