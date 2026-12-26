<?php
/**
 * 评论管理：待审 / 通过 / 删除
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/_layout.php';
require_login();

$action = $_GET['action'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

if (in_array($action, ['approve', 'reject', 'delete'], true) && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('comments.php'));
    }
    if ($action === 'delete') {
        DB::execute("DELETE FROM comments WHERE id = ?", [$id]);
        flash('评论已删除。');
    } else {
        DB::execute("UPDATE comments SET status = ? WHERE id = ?", [$action === 'approve' ? 1 : 0, $id]);
        flash($action === 'approve' ? '评论已通过审核。' : '评论已退回待审。');
    }
    redirect(admin_url('comments.php'));
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$total = (int)(DB::fetch("SELECT COUNT(*) c FROM comments")['c'] ?? 0);
$pg = paginate($total, $perPage, $page);
$comments = DB::fetchAll(
    "SELECT c.*, p.title AS post_title FROM comments c
     LEFT JOIN posts p ON p.id = c.post_id ORDER BY c.created_at DESC LIMIT $perPage OFFSET " . $pg['offset']
);

admin_header('评论管理');
?>
<div class="panel">
  <table class="data-table">
    <thead><tr><th>ID</th><th>文章</th><th>昵称</th><th>内容</th><th>状态</th><th>时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($comments as $c): ?>
      <tr>
        <td><?= (int)$c['id'] ?></td>
        <td title="<?= e($c['post_title'] ?? '') ?>"><?= e(mb_strimwidth($c['post_title'] ?? '-', 0, 28, '…')) ?></td>
        <td><?= e($c['author']) ?><?= $c['email'] ? '<br><small>' . e($c['email']) . '</small>' : '' ?></td>
        <td title="<?= e($c['content']) ?>"><?= e(mb_strimwidth($c['content'], 0, 60, '…')) ?></td>
        <td><span class="badge <?= $c['status'] ? 'badge-ok' : 'badge-warn' ?>"><?= $c['status'] ? '已通过' : '待审核' ?></span></td>
        <td><?= e($c['created_at']) ?></td>
        <td class="actions">
          <?php if (!$c['status']): ?>
            <?php admin_action_form('comments.php', 'approve', (int)$c['id'], '通过', '通过这条评论？'); ?>
          <?php else: ?>
            <?php admin_action_form('comments.php', 'reject', (int)$c['id'], '撤回', '撤回这条评论？'); ?>
          <?php endif; ?>
          <?php admin_action_form('comments.php', 'delete', (int)$c['id'], '删除', '确定删除该评论？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($pg['pages'] > 1): ?>
    <nav class="pagination">
      <?php foreach (pagination_window((int)$pg['current'], (int)$pg['pages']) as $i): ?>
        <?php if ($i === 0): ?>
          <span class="page-gap" aria-hidden="true">…</span>
        <?php else: ?>
          <a class="<?= $i === (int)$pg['current'] ? 'current' : '' ?>" href="<?= e(admin_url('comments.php', ['page' => $i])) ?>"><?= $i ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
</div>
<?php
admin_footer();
