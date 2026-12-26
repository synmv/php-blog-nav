<?php
/**
 * 骨架 · 页面容器
 *
 * 负责：站点头部 → 闪存消息 → 主内容 + 侧栏 → 页脚
 * 控制器只需告知「用哪个页面模板」以及该模板需要的数据。
 */
$flash = flash_get();
theme_view('header', $vars);
?>
<?php if ($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
<?php endif; ?>
<div class="content-layout">
  <div class="main-col">
    <?php theme_view((string)$view, $vars); ?>
  </div>
  <?php if (theme_supports('sidebar')): ?>
    <?php theme_view('partials/sidebar', $vars); ?>
  <?php endif; ?>
</div>
<?php theme_view('footer', $vars); ?>
