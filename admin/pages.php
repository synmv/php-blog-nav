<?php
/**
 * 自定义页管理（第 2 期）：装备页、音乐页等独立页面，?p=page&slug= 访问。
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/migrate.php';
require_once __DIR__ . '/_layout.php';
require_login();
ensure_schema();

$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : 'list';
$id = (int)($_GET['id'] ?? 0);

if ($action === 'delete' && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('pages.php'));
    }
    DB::execute("DELETE FROM pages WHERE id = ?", [$id]);
    cache_flush();
    flash('页面已删除。');
    redirect(admin_url('pages.php'));
}

if ($action === 'save') {
    if (!csrf_check()) {
        flash('表单校验失败。', 'error');
        redirect(admin_url('pages.php'));
    }
    $back = $id ? admin_url('pages.php', ['action' => 'edit', 'id' => $id]) : admin_url('pages.php');
    $title = trim(is_string($_POST['title'] ?? null) ? $_POST['title'] : '');
    $content = trim(is_string($_POST['content'] ?? null) ? $_POST['content'] : '');
    if ($title === '' || mb_strlen($title, 'UTF-8') > 200 || $content === '') {
        flash('标题（≤200 字）与内容不能为空。', 'error');
        redirect($back);
    }
    if (($lenErr = text_len_error($content, 200000, '页面内容')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $slug = unique_slug('pages', trim(is_string($_POST['slug'] ?? null) ? $_POST['slug'] : '') ?: $title, $id, 100);
    $status = (($_POST['status'] ?? '0') === '1') ? 1 : 0;
    $sort = (int)($_POST['sort_order'] ?? 0);
    if ($id) {
        DB::execute("UPDATE pages SET slug=?, title=?, content=?, status=?, sort_order=? WHERE id=?",
            [$slug, $title, $content, $status, $sort, $id]);
    } else {
        DB::execute("INSERT INTO pages (slug, title, content, status, sort_order) VALUES (?, ?, ?, ?, ?)",
            [$slug, $title, $content, $status, $sort]);
    }
    cache_flush();
    flash('页面已保存，访问地址：' . url('page', ['slug' => $slug]));
    redirect(admin_url('pages.php'));
}

$edit = $action === 'edit' ? DB::fetch("SELECT * FROM pages WHERE id = ?", [$id]) : null;
$pages = DB::fetchAll("SELECT * FROM pages ORDER BY sort_order, id");

admin_header('自定义页');
?>
<div class="panel">
  <h2><?= $edit ? '编辑页面' : '新增页面' ?></h2>
  <form method="post" action="<?= admin_url('pages.php', ['action' => 'save', 'id' => $id]) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <div class="row">
      <div>
        <label>标题</label>
        <input name="title" value="<?= e($edit['title'] ?? '') ?>" maxlength="200" required>
      </div>
      <div>
        <label>别名 slug（访问 ?p=page&amp;slug=别名）</label>
        <input name="slug" value="<?= e($edit['slug'] ?? '') ?>" maxlength="100" placeholder="留空按标题生成">
      </div>
      <div>
        <label>排序</label>
        <input name="sort_order" type="number" value="<?= e($edit['sort_order'] ?? 0) ?>">
      </div>
    </div>
    <label>内容（支持 Markdown / HTML）</label>
    <textarea name="content" rows="14" maxlength="200000" spellcheck="false" style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px;line-height:1.6" required><?= e($edit['content'] ?? '') ?></textarea>
    <label style="display:flex;align-items:center;gap:8px;font-weight:400">
      <input type="checkbox" name="status" value="1" style="width:auto" <?= (!$edit || (int)$edit['status'] === 1) ? 'checked' : '' ?>> 发布
    </label>
    <div class="form-actions">
      <button type="submit" class="btn-primary btn-sm"><?= $edit ? '更新' : '创建' ?></button>
      <?php if ($edit): ?><a class="btn-ghost btn-sm" href="<?= admin_url('pages.php') ?>">取消</a><?php endif; ?>
    </div>
  </form>
</div>
<div class="panel">
  <table class="data-table">
    <thead><tr><th>ID</th><th>标题</th><th>别名</th><th>状态</th><th>更新时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($pages as $pg): ?>
      <tr>
        <td><?= (int)$pg['id'] ?></td>
        <td><?= e($pg['title']) ?></td>
        <td><code><?= e($pg['slug']) ?></code></td>
        <td><?= (int)$pg['status'] === 1 ? '发布' : '草稿' ?></td>
        <td><?= e($pg['updated_at']) ?></td>
        <td class="actions">
          <a href="<?= e(url('page', ['slug' => $pg['slug']])) ?>" target="_blank" rel="noopener">查看</a>
          <a href="<?= admin_url('pages.php', ['action' => 'edit', 'id' => $pg['id']]) ?>">编辑</a>
          <?php admin_action_form('pages.php', 'delete', (int)$pg['id'], '删除', '确定删除该页面？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$pages): ?><tr><td colspan="6" class="muted">还没有自定义页。</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php
admin_footer();
