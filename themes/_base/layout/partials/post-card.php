<?php
/**
 * 骨架 · 文章卡片
 * 变量：$post
 */
?>
<article class="post-card">
  <a class="post-cover" href="<?= e(url('post', ['slug' => $post['slug']])) ?>">
    <?php if (!empty($post['cover'])): ?>
      <img src="<?= e(media_url($post['cover'])) ?>" alt="<?= e($post['title']) ?>" loading="lazy">
    <?php else: ?>
      <span class="cover-mark">✦</span>
    <?php endif; ?>
  </a>
  <div class="post-body">
    <h2>
      <a href="<?= e(url('post', ['slug' => $post['slug']])) ?>"><?= e($post['title']) ?></a><?php if (!empty($post['slug'])): ?><em><?= e($post['slug']) ?></em><?php endif; ?>
    </h2>
    <div class="post-meta">
      <span><?= e($post['cat_name'] ?? '未分类') ?></span>
      <span><?= e(time_ago($post['created_at'])) ?></span>
      <span>👁 <?= (int)$post['views'] ?></span>
    </div>
    <p class="post-excerpt"><?= e(trim((string)($post['excerpt'] ?? '')) !== '' ? $post['excerpt'] : excerpt($post['content'])) ?></p>
    <a class="read-more" href="<?= e(url('post', ['slug' => $post['slug']])) ?>">阅读全文 →</a>
  </div>
</article>
