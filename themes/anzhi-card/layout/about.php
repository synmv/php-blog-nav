<?php
/**
 * 安和卡片 · 关于页（覆盖 _base/layout/about.php）
 * 作者卡 + 站点描述 + 后台 about_content（HTML / Markdown）。
 */
$defaults     = about_defaults();
$aboutContent = setting('about_content', $defaults['about_content']);
$siteName     = setting('site_name', '我的博客导航');
$stats        = sidebar_data()['stats'] ?? [];
?>
<section class="az-about">
  <div class="az-author" style="padding-top:6px">
    <div class="az-avatar" aria-hidden="true"><?= e(mb_substr($siteName, 0, 1, 'UTF-8')) ?></div>
    <p class="az-author-name"><?= e(setting('about_title', $defaults['about_title'])) ?></p>
    <p class="az-author-desc"><?= e(setting('site_desc', '')) ?></p>
    <div class="az-author-stats" style="max-width:420px;margin:0 auto">
      <a href="<?= e(url('home')) ?>"><b><?= (int)($stats['posts'] ?? 0) ?></b><span>文章</span></a>
      <a href="<?= e(url('nav')) ?>"><b><?= (int)($stats['links'] ?? 0) ?></b><span>网址</span></a>
      <span><b><?= (int)($stats['cats'] ?? 0) ?></b><span>分类</span></span>
      <span><b><?= (int)($stats['tags'] ?? 0) ?></b><span>标签</span></span>
    </div>
  </div>
  <div class="article-content" style="margin-top:26px">
    <?php if (trim($aboutContent) !== ''): ?>
      <?= render_content($aboutContent, false) ?>
    <?php endif; ?>
  </div>
</section>
