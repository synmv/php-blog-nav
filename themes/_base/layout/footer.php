<?php
/** 骨架 · 文档尾 */
?>
</main>
<footer class="site-footer">
  <div class="container">
    <span><?= e(setting('footer_text', '© 2026 我的博客导航')) ?></span>
    <span class="serif"><?= e(theme_available()[theme_current()]['name'] ?? '') ?> · Blog &amp; Directory</span>
  </div>
</footer>
<script src="<?= e(asset_url('assets/js/main.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/theme-fx.js')) ?>"></script>
</body>
</html>
