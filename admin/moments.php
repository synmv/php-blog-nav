<?php
/**
 * 说说管理（第 2 期）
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
        redirect(admin_url('moments.php'));
    }
    DB::execute("DELETE FROM moments WHERE id = ?", [$id]);
    cache_flush();
    flash('说说已删除。');
    redirect(admin_url('moments.php'));
}

if ($action === 'save') {
    if (!csrf_check()) {
        flash('表单校验失败。', 'error');
        redirect(admin_url('moments.php'));
    }
    $back = $id ? admin_url('moments.php', ['action' => 'edit', 'id' => $id]) : admin_url('moments.php');
    $content = trim(is_string($_POST['content'] ?? null) ? $_POST['content'] : '');
    if ($content === '' || mb_strlen($content, 'UTF-8') > 2000) {
        flash('说说内容不能为空且不超过 2000 字。', 'error');
        redirect($back);
    }
    // 图片：一行一个地址，逐个校验后存 JSON
    $images = [];
    foreach (preg_split('/\r\n|\r|\n/', is_string($_POST['images'] ?? null) ? $_POST['images'] : '') as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (validate_media_src($line) === '') {
            flash('图片地址不合法：' . $line, 'error');
            redirect($back);
        }
        if (($lenErr = text_len_error($line, 500, '图片地址')) !== '') {
            flash($lenErr, 'error');
            redirect($back);
        }
        $images[] = $line;
        if (count($images) >= 9) break;
    }
    $status = (($_POST['status'] ?? '0') === '1') ? 1 : 0;
    $imagesJson = $images ? json_encode($images, JSON_UNESCAPED_SLASHES) : null;
    if ($id) {
        DB::execute("UPDATE moments SET content=?, images=?, status=? WHERE id=?",
            [$content, $imagesJson, $status, $id]);
    } else {
        DB::execute("INSERT INTO moments (content, images, status) VALUES (?, ?, ?)",
            [$content, $imagesJson, $status]);
    }
    cache_flush();
    flash('说说已保存。');
    redirect(admin_url('moments.php'));
}

$edit = $action === 'edit' ? DB::fetch("SELECT * FROM moments WHERE id = ?", [$id]) : null;
$editImages = '';
if ($edit && !empty($edit['images'])) {
    $decoded = json_decode((string)$edit['images'], true);
    if (is_array($decoded)) $editImages = implode("\n", $decoded);
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$total = (int)(DB::fetch("SELECT COUNT(*) c FROM moments")['c'] ?? 0);
$mPg = paginate($total, $perPage, $page);
$moments = DB::fetchAll("SELECT * FROM moments ORDER BY created_at DESC, id DESC LIMIT $perPage OFFSET " . (int)$mPg['offset']);

admin_header('说说管理');
?>
<div class="panel">
  <h2><?= $edit ? '编辑说说' : '发一条说说' ?></h2>
  <form method="post" action="<?= admin_url('moments.php', ['action' => 'save', 'id' => $id]) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <label>内容（支持 Markdown / HTML）</label>
    <textarea name="content" rows="4" maxlength="2000" required><?= e($edit['content'] ?? '') ?></textarea>
    <label>图片地址（一行一个，最多 9 张，选填）</label>
    <textarea name="images" rows="3" spellcheck="false" placeholder="https://example.com/a.jpg"><?= e($editImages) ?></textarea>
    <label style="display:flex;align-items:center;gap:8px;font-weight:400">
      <input type="checkbox" name="status" value="1" style="width:auto" <?= (!$edit || (int)$edit['status'] === 1) ? 'checked' : '' ?>> 前台显示
    </label>
    <div class="form-actions">
      <button type="submit" class="btn-primary btn-sm"><?= $edit ? '更新' : '发布' ?></button>
      <?php if ($edit): ?><a class="btn-ghost btn-sm" href="<?= admin_url('moments.php') ?>">取消</a><?php endif; ?>
      <a class="btn-ghost btn-sm" href="<?= e(url('essay')) ?>" target="_blank" rel="noopener">查看说说页</a>
    </div>
  </form>
</div>
<div class="panel">
  <table class="data-table">
    <thead><tr><th>ID</th><th>内容</th><th>图片</th><th>状态</th><th>时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($moments as $m): ?>
      <?php $imgs = json_decode((string)($m['images'] ?? ''), true); ?>
      <tr>
        <td><?= (int)$m['id'] ?></td>
        <td><?= e(mb_substr(strip_tags((string)$m['content']), 0, 60, 'UTF-8')) ?></td>
        <td><?= is_array($imgs) ? count($imgs) . ' 张' : '—' ?></td>
        <td><?= (int)$m['status'] === 1 ? '显示' : '隐藏' ?></td>
        <td><?= e($m['created_at']) ?></td>
        <td class="actions">
          <a href="<?= admin_url('moments.php', ['action' => 'edit', 'id' => $m['id']]) ?>">编辑</a>
          <?php admin_action_form('moments.php', 'delete', (int)$m['id'], '删除', '确定删除这条说说？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$moments): ?><tr><td colspan="6" class="muted">还没有说说。</td></tr><?php endif; ?>
    </tbody>
  </table>
  <?php if ($mPg['pages'] > 1): ?>
    <nav class="pagination">
      <?php foreach (pagination_window((int)$mPg['current'], (int)$mPg['pages']) as $i): ?>
        <?php if ($i === 0): ?>
          <span class="page-gap" aria-hidden="true">…</span>
        <?php else: ?>
          <a class="<?= $i === (int)$mPg['current'] ? 'current' : '' ?>" href="<?= e(admin_url('moments.php', ['page' => $i])) ?>"><?= $i ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
</div>
<?php
admin_footer();
