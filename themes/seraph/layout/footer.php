<?php
/**
 * 天使圣裁 · 文档尾（覆盖 _base/layout/footer.php）
 * 圣徽十字环 + 剑形分隔线 + 题记；脚本顺序与骨架一致。
 */
$siteName = trim((string)setting('site_name', '我的博客导航'));
if ($siteName === '') {
    $siteName = '我的博客导航';
}
$footerNote = trim((string)theme_option('sj_footer_note', '白翼为誓 · 圣光长明'));
$themeName = (string)(theme_available()[theme_current()]['name'] ?? '天使圣裁');
?>
</main>
<footer class="site-footer sj-footer">
  <div class="container sj-footer-inner">
    <div class="sj-footer-brand">
      <span class="sj-footer-emblem" aria-hidden="true">
        <svg viewBox="0 0 48 48" width="38" height="38" focusable="false">
          <circle cx="24" cy="24" r="14" fill="none" stroke="currentColor" stroke-width="1.2"/>
          <path d="M24 2v12M24 34v12M2 24h12M34 24h12" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
          <path d="M24 17v14M19 22h10" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/>
        </svg>
      </span>
      <div class="sj-footer-text">
        <strong><?= e($siteName) ?></strong>
        <span><?= e(setting('footer_text', '© 2026 我的博客导航')) ?></span>
      </div>
    </div>
    <div class="sj-footer-meta">
      <?php if ($footerNote !== ''): ?><span class="sj-footer-note"><?= e($footerNote) ?></span><?php endif; ?>
      <span class="sj-footer-theme"><?= e($themeName) ?> · Seraphic Judgment</span>
    </div>
  </div>
</footer>
<script src="<?= e(asset_url('assets/js/main.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/theme-fx.js')) ?>"></script>
<script src="<?= e(theme_asset('assets/theme.js')) ?>"></script>
</body>
</html>
