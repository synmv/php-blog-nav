<?php
/** 安和卡片 · 文档尾（覆盖 _base/layout/footer.php） */
$siteName = setting('site_name', '我的博客导航');
?>
</main>
<footer class="az-footer">
  <div class="container az-footer-inner">
    <div>
      <div class="az-footer-brand"><?= e($siteName) ?></div>
      <div><?= e(setting('footer_text', '© 2026 我的博客导航')) ?></div>
    </div>
    <div>
      <?= e(theme_available()[theme_current()]['name'] ?? '') ?> · Blog &amp; Directory
      <?php if (setting('theme_user_switch', '0') === '1'): ?>
      <form class="az-theme-switch az-footer-switch" method="get" action="<?= e(base_url() . '/index.php') ?>">
        <input type="hidden" name="p" value="theme">
        <label class="sr-only" for="az-theme-select-footer">切换主题</label>
        <select id="az-theme-select-footer" name="slug" data-theme-switch>
          <?php foreach (theme_available() as $slug => $meta): ?>
          <option value="<?= e($slug) ?>"<?= $slug === theme_current() ? ' selected' : '' ?>><?= e($meta['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
    </div>
  </div>
</footer>
<script src="<?= e(asset_url('assets/js/main.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/theme-fx.js')) ?>"></script>
<script src="<?= e(theme_asset('assets/theme.js')) ?>"></script>
</body>
</html>
