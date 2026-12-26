<?php
/**
 * 烟雨江南 · 文档尾（覆盖 _base/layout/footer.php）
 * 宣纸页脚 + 朱砂闲章 + 题记，并按骨架顺序加载三个脚本。
 */
$siteName = trim(setting('site_name', '我的博客导航'));
if ($siteName === '') {
    $siteName = '我的博客导航';
}
$sealText = trim(theme_option('jn_seal', '听雨'));
if (function_exists('mb_substr')) {
    $sealText = mb_substr($sealText, 0, 2, 'UTF-8');
} else {
    $sealText = substr($sealText, 0, 6);
}
$footerNote = trim(theme_option('jn_footer_note', '白墙黛瓦 · 烟雨长廊'));
$themeName = (string)(theme_available()[theme_current()]['name'] ?? '烟雨江南');
?>
</main>
<footer class="site-footer jn-footer">
  <div class="container jn-footer-inner">
    <div class="jn-footer-brand">
      <?php if ($sealText !== ''): ?>
      <span class="jn-footer-seal" aria-hidden="true"><?= e($sealText) ?></span>
      <?php endif; ?>
      <div class="jn-footer-text">
        <strong><?= e($siteName) ?></strong>
        <span><?= e(setting('footer_text', '© 2026 我的博客导航')) ?></span>
      </div>
    </div>
    <div class="jn-footer-meta">
      <?php if ($footerNote !== ''): ?><span class="jn-footer-note"><?= e($footerNote) ?></span><?php endif; ?>
      <span><?= e($themeName) ?> · 水墨 · 留白</span>
    </div>
  </div>
</footer>
<script src="<?= e(asset_url('assets/js/main.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/theme-fx.js')) ?>"></script>
<script src="<?= e(theme_asset('assets/theme.js')) ?>"></script>
</body>
</html>
