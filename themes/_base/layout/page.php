<?php /** 骨架 · 自定义页 变量：$customPage */ ?>
<article class="article az-custom-page">
  <h1 class="page-title"><?= e($customPage['title']) ?></h1>
  <div class="article-content"><?= render_content((string)$customPage['content'], false) ?></div>
</article>
