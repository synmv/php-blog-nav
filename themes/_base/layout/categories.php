<?php /** 骨架 · 分类索引 变量：$cats（含 cnt） */ ?>
<section class="az-index">
  <div class="sec-head"><h2>分类</h2></div>
  <?php if (empty($cats)): ?><p class="empty">还没有分类。</p><?php endif; ?>
  <div class="az-index-grid">
    <?php foreach (($cats ?? []) as $cat): ?>
      <a class="az-index-card" href="<?= e(url('category', ['id' => (int)$cat['id']])) ?>">
        <strong><?= e($cat['name']) ?></strong>
        <span><?= (int)$cat['cnt'] ?> 篇文章</span>
        <?php if (!empty($cat['description'])): ?><p><?= e($cat['description']) ?></p><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>
