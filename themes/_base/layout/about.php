<?php
/**
 * 骨架 · 关于页
 * 标题与正文均为后台设置项（站点设置），缺省值取自 about_defaults()。
 *
 * 正文改用与文章页同一套渲染入口 render_content()：先按 sanitize_post_html
 * 净化，再按内容特征分流（纯 HTML 直出 = 文章页行为；含 Markdown 则解析），
 * 因此后台可直接书写 HTML 或 Markdown 标记。
 *
 * 首段仍是「站点描述」：该字段同时用于 <meta name="description"> 与全站头部，
 * 必须保持纯文本，不能解析标记，故单独按 e() + nl2br() 输出。
 */
$defaults     = about_defaults();
$aboutContent = setting('about_content', $defaults['about_content']);
?>
<h1 class="page-title"><?= e(setting('about_title', $defaults['about_title'])) ?></h1>
<div class="article-content">
  <p><?= nl2br(e(setting('site_desc', ''))) ?></p>
  <?php if (trim($aboutContent) !== ''): ?>
    <?= render_content($aboutContent, false) ?>
  <?php endif; ?>
</div>
