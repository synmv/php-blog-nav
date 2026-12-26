<?php
/**
 * 后台仪表盘
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/_layout.php';
require_login();

$stats = [
    'posts'    => (int)(DB::fetch("SELECT COUNT(*) c FROM posts")['c'] ?? 0),
    'drafts'   => (int)(DB::fetch("SELECT COUNT(*) c FROM posts WHERE status = 0")['c'] ?? 0),
    'pending'  => (int)(DB::fetch("SELECT COUNT(*) c FROM comments WHERE status = 0")['c'] ?? 0),
    'links'    => (int)(DB::fetch("SELECT COUNT(*) c FROM nav_links")['c'] ?? 0),
    'cats'     => (int)(DB::fetch("SELECT COUNT(*) c FROM categories")['c'] ?? 0),
    'tags'     => (int)(DB::fetch("SELECT COUNT(*) c FROM tags")['c'] ?? 0),
];
$recent = DB::fetchAll("SELECT p.id, p.title, p.created_at, p.views, c.name AS cat FROM posts p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.created_at DESC LIMIT 6");

admin_header('仪表盘');
?>
<div class="stat-grid">
  <div class="stat-card"><span>文章总数</span><strong><?= $stats['posts'] ?></strong></div>
  <div class="stat-card"><span>草稿</span><strong><?= $stats['drafts'] ?></strong></div>
  <div class="stat-card"><span>待审评论</span><strong><?= $stats['pending'] ?></strong></div>
  <div class="stat-card"><span>导航链接</span><strong><?= $stats['links'] ?></strong></div>
  <div class="stat-card"><span>分类</span><strong><?= $stats['cats'] ?></strong></div>
  <div class="stat-card"><span>标签</span><strong><?= $stats['tags'] ?></strong></div>
</div>
<div class="panel">
  <h2>最近文章</h2>
  <table class="data-table">
    <thead><tr><th>ID</th><th>标题</th><th>分类</th><th>阅读</th><th>时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $r): ?>
      <tr>
        <td><?= (int)$r['id'] ?></td>
        <td><?= e($r['title']) ?></td>
        <td><?= e($r['cat'] ?? '未分类') ?></td>
        <td><?= (int)$r['views'] ?></td>
        <td><?= e($r['created_at']) ?></td>
        <td class="actions"><a href="<?= admin_url('posts.php', ['action' => 'edit', 'id' => $r['id']]) ?>">编辑</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php
admin_footer();
