<?php
/**
 * 骨架 · 列表页（首页 / 分类 / 标签 / 搜索共用）
 *
 * 变量：
 *   $title        页面标题
 *   $posts        文章数组
 *   $pg           paginate() 结果
 *   $showFeatured 是否在标题下方插入「精选导航」
 *   $searchLinks  搜索结果中的网址数组（可选）
 */
?>
<h1 class="page-title"><?= e($title) ?></h1>

<?php if (!empty($showFeatured) && theme_supports('featured_nav')): ?>
  <?php theme_view('partials/featured-nav', $vars); ?>
<?php endif; ?>

<?php if (!empty($searchLinks)): ?>
  <section class="search-links">
    <h2>匹配的网址（<?= count($searchLinks) ?>）</h2>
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

<?php if (!$posts): ?>
  <p class="empty">暂无文章，去后台发布一篇吧。</p>
<?php endif; ?>

<?php foreach ($posts as $post): ?>
  <?php theme_view('partials/post-card', ['post' => $post]); ?>
<?php endforeach; ?>

<?php theme_view('partials/pagination', ['pg' => $pg, 'pageLink' => $pageLink ?? 'page_link']); ?>
