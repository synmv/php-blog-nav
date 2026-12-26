<?php
/**
 * 烈火消防 FIRETECH · 文档尾（覆盖 _base/layout/footer.php）
 * 深石墨黑品牌页脚：品牌标识 + 定位说明 + 版权 + 标语。
 */
$brandCn = e(setting('site_name', '烈火消防'));
?>
</main>
<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-brand">
      <div class="footer-logo">
        <span class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 32 32" width="30" height="30" role="presentation">
            <path d="M16 2 C18 9 24 11 26 17 C27 21 23 25 19 25 C20 21 18 18 16 15 C15 20 12 23 8 23 C5 23 4 21 4 18 C4 12 10 8 16 2 Z" fill="#ffffff"/>
            <path d="M16 6 C15 12 12 15 9 17 C11 15 13 11 14 8 C13 11 12 14 16 6 Z" fill="#d71920"/>
          </svg>
        </span>
        <span class="brand-text">
          <strong><?= $brandCn ?></strong>
          <em>FIRETECH</em>
        </span>
      </div>
      <p class="footer-desc"><?= nl2br(e(theme_option('ft_footer_desc', '专注消防装备技术，探索消防车辆工程设计。'))) ?></p>
    </div>
    <div class="footer-meta">
      <span><?= e(setting('footer_text', '© 2026 烈火消防 FIRETECH')) ?></span>
      <span class="footer-tag">Fire Apparatus · Engineering · Technology</span>
    </div>
  </div>
</footer>
<script src="<?= e(asset_url('assets/js/main.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/theme-fx.js')) ?>"></script>
<script src="<?= e(theme_asset('assets/theme.js')) ?>"></script>
</body>
</html>