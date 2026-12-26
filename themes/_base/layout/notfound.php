<?php
/** 骨架 · 空状态 / 404 */
?>
<div class="empty">
  <h1 class="page-title"><?= e($title ?? '页面不存在') ?></h1>
  <p><?= e($description ?? '你访问的内容可能已被删除或移动。') ?></p>
  <p><a class="read-more" href="<?= e(url('home')) ?>">← 返回首页</a></p>
</div>
