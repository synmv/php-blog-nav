<?php /** 骨架 · 文章归档（按年月分组） 变量：$archive, $total */ ?>
<section class="az-archive">
  <div class="sec-head"><h2>文章归档</h2><span class="muted">共 <?= (int)($total ?? 0) ?> 篇</span></div>
  <?php if (empty($archive)): ?>
    <p class="empty">还没有文章。</p>
  <?php endif; ?>
  <?php foreach (($archive ?? []) as $month => $rows): ?>
    <div class="az-archive-group">
      <h3><?= e($month) ?> <small><?= count($rows) ?> 篇</small></h3>
      <ul class="az-archive-list">
        <?php foreach ($rows as $row): ?>
          <li>
            <time><?= e(substr((string)$row['created_at'], 5, 5)) ?></time>
            <a href="<?= e(url('post', ['slug' => $row['slug']])) ?>"><?= e($row['title']) ?></a>
            <?php if (!empty($row['cat_name'])): ?><span class="az-archive-cat"><?= e($row['cat_name']) ?></span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endforeach; ?>
</section>
