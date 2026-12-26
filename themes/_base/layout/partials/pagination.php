<?php
/**
 * 骨架 · 分页
 * 变量：$pg（paginate() 结果）、$pageLink（可选，生成第 N 页链接的回调）
 * 默认使用 page_link()，它会自动保留当前路由（分类/标签/搜索）。
 */
$mk = $pageLink ?? 'page_link';
$win = pagination_window((int)$pg['current'], (int)$pg['pages']);
if (!$win) return;
?>
<nav class="pagination" aria-label="分页导航">
  <?php if ($pg['current'] > 1): ?>
    <a class="page-nav" href="<?= e($mk($pg['current'] - 1)) ?>" rel="prev">← 上一页</a>
  <?php endif; ?>

  <?php foreach ($win as $i): ?>
    <?php if ($i === 0): ?>
      <span class="page-gap" aria-hidden="true">…</span>
    <?php else: ?>
      <a class="<?= $i === (int)$pg['current'] ? 'current' : '' ?>"
         href="<?= e($mk($i)) ?>"
         <?= $i === (int)$pg['current'] ? 'aria-current="page"' : '' ?>><?= (int)$i ?></a>
    <?php endif; ?>
  <?php endforeach; ?>

  <?php if ($pg['current'] < $pg['pages']): ?>
    <a class="page-nav" href="<?= e($mk($pg['current'] + 1)) ?>" rel="next">下一页 →</a>
  <?php endif; ?>
</nav>
