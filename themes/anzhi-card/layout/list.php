<?php
/**
 * 安和卡片 · 列表页（覆盖 _base/layout/list.php）
 * 变量：$title、$posts、$pg、$showFeatured、$searchLinks
 */
?>
<?php if (!empty($showFeatured) && theme_supports('featured_nav')): ?>
  <?php theme_view('partials/featured-nav', $vars); ?>
<?php endif; ?>

<?php if (!empty($searchLinks)): ?>
  <section class="search-links">
    <div class="az-section-head"><h2>匹配的网址</h2><span>共 <?= count($searchLinks) ?> 条</span></div>
    <div class="nav-grid">
      <?php foreach ($searchLinks as $l): ?>
        <a class="nav-card" href="<?= e(base_url() . '/go.php?id=' . (int)$l['id']) ?>" target="_blank" rel="noopener">
          <div class="nav-icon"><?= nav_icon_html($l['icon'] ?? '', $l['url'] ?? '', $l['name']) ?></div>
          <div class="nav-info">
            <strong><?= e($l['name']) ?></strong>
            <span><?= e($l['cat_name'] ?? '') ?> · <?= e($l['description'] ?? '') ?></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<div class="az-section-head">
  <h2><?= e($title) ?></h2>
  <?php if (!empty($pg['total'])): ?><span>共 <?= (int)$pg['total'] ?> 篇</span><?php endif; ?>
</div>

<?php if (!$posts): ?>
  <p class="empty">暂无文章，去后台发布一篇吧。</p>
<?php else: ?>
<div class="az-post-grid">
  <?php foreach ($posts as $post): ?>
    <?php theme_view('partials/post-card', ['post' => $post]); ?>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php theme_view('partials/pagination', ['pg' => $pg, 'pageLink' => $pageLink ?? 'page_link']); ?>
