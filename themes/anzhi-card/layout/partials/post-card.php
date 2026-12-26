<?php
/** 安和卡片 · 文章卡片（覆盖 _base partial）变量：$post */
$excerpt = trim((string)($post['excerpt'] ?? ''));
if ($excerpt === '') $excerpt = excerpt((string)$post['content']);
// 无封面时按分类名哈希选渐变色相，避免所有卡片一个样
$coverTone = abs(crc32((string)($post['cat_name'] ?? $post['title']))) % 6;
?>
<article class="az-post-card">
  <a class="az-post-cover az-cover-tone-<?= $coverTone ?>" href="<?= e(url('post', ['slug' => $post['slug']])) ?>" tabindex="-1" aria-hidden="true">
    <?php if (!empty($post['cover'])): ?>
      <img src="<?= e(media_url($post['cover'])) ?>" alt="" width="640" height="340" loading="lazy" decoding="async">
    <?php else: ?>
      <span class="cover-mark"><?= e(mb_substr((string)$post['title'], 0, 1, 'UTF-8')) ?></span>
    <?php endif; ?>
    <?php if (!empty($post['cat_name'])): ?><span class="az-cat-chip"><?= e($post['cat_name']) ?></span><?php endif; ?>
  </a>
  <div class="az-post-body">
    <h2><a href="<?= e(url('post', ['slug' => $post['slug']])) ?>"><?= e($post['title']) ?></a></h2>
    <p class="az-post-excerpt"><?= e($excerpt) ?></p>
    <div class="az-post-meta">
      <span class="az-meta-item"><svg viewBox="0 0 24 24" width="13" height="13" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><?= e(time_ago($post['created_at'])) ?></span>
      <span class="az-meta-item"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/></svg><?= (int)$post['views'] ?></span>
      <span><?= e($post['cat_name'] ?? '未分类') ?></span>
    </div>
  </div>
</article>
