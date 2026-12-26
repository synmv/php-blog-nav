<?php
/**
 * 骨架 · 网址导航页
 * 变量：$groups（导航分类）、$byCat（按分类分组的链接）
 */
?>
<h1 class="page-title">网址导航</h1>
<p class="muted">精选实用网站，按分类整理，点击直达。</p>

<div class="nav-layout">
<?php theme_view('partials/nav-cats', ['groups' => $groups, 'byCat' => $byCat]); ?>
<div class="nav-main">
<?php $gi = 1; ?>
<?php foreach ($groups as $g): ?>
  <?php $items = $byCat[(int)$g['id']] ?? []; ?>
  <?php if (!$items) continue; ?>
  <section class="nav-group" id="nav-cat-<?= (int)$g['id'] ?>">
    <h2>
      <span class="sec-no"><?= sprintf('%02d', $gi++) ?></span><?= e($g['name']) ?>
      <small><?= e($g['description'] ?? '') ?></small>
    </h2>
    <div class="nav-grid">
      <?php foreach ($items as $item): ?>
        <a class="nav-card" href="<?= e(base_url() . '/go.php?id=' . (int)$item['id']) ?>" target="_blank" rel="noopener">
          <div class="nav-icon"><?= nav_icon_html($item['icon'] ?? '', $item['url'] ?? '', $item['name']) ?></div>
          <div class="nav-info">
            <strong><?= e($item['name']) ?></strong>
            <?= nav_desc_html($item['description'] ?? '') ?>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>

</div>
</div>

<?php if (!$groups): ?>
  <p class="empty">还没有导航分类，去后台添加吧。</p>
<?php endif; ?>

<?php theme_view('partials/friend-apply', ['groups' => $groups]); ?>
