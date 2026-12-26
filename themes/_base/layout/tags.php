<?php /** 骨架 · 标签索引 变量：$tags（含 cnt） */ ?>
<section class="az-index">
  <div class="sec-head"><h2>标签</h2></div>
  <?php if (empty($tags)): ?><p class="empty">还没有标签。</p><?php endif; ?>
  <div class="az-tag-cloud">
    <?php foreach (($tags ?? []) as $tag): ?>
      <a href="<?= e(url('tag', ['id' => (int)$tag['id']])) ?>"><?= e($tag['name']) ?> <small><?= (int)$tag['cnt'] ?></small></a>
    <?php endforeach; ?>
  </div>
</section>
