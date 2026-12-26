<?php
/**
 * 安和卡片 · 首页精选导航（覆盖 _base partial）
 * 数据口径与骨架一致：前 4 个导航分类、每类最多 4 条；
 * 视觉去掉图鉴式编号与英文副题，与卡片风统一。
 */
$cats = DB::fetchAll("SELECT id, name FROM nav_categories ORDER BY sort_order, id LIMIT 4");
if (!$cats) return;

$ids = array_map(static fn($c) => (int)$c['id'], $cats);
$ph  = implode(',', array_fill(0, count($ids), '?'));
$links = DB::fetchAll(
    "SELECT id, category_id, name, url, icon, description FROM nav_links
     WHERE status = 1 AND category_id IN ($ph)
     ORDER BY clicks DESC, sort_order, id LIMIT 200",
    $ids
);

$grouped = [];
foreach ($links as $link) {
    $cid = (int)$link['category_id'];
    if (count($grouped[$cid] ?? []) < 4) {
        $grouped[$cid][] = $link;
    }
}
?>
<section class="featured-nav">
  <div class="featured-head">
    <h2>精选导航</h2>
    <a href="<?= e(url('nav')) ?>">全部网址 →</a>
  </div>
  <?php foreach ($cats as $cat): ?>
    <?php $cid = (int)$cat['id']; if (empty($grouped[$cid])) continue; ?>
    <div class="featured-group">
      <h3><?= e($cat['name']) ?></h3>
      <div class="featured-links">
        <?php foreach ($grouped[$cid] as $link): ?>
          <a class="featured-link"
             href="<?= e(base_url() . '/go.php?id=' . (int)$link['id']) ?>"
             target="_blank" rel="noopener"
             title="<?= e($link['description'] ?? '') ?>">
            <span class="featured-icon"><?= nav_icon_html($link['icon'] ?? '', $link['url'] ?? '', $link['name']) ?></span><?= e($link['name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
</section>
