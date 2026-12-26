<?php
/**
 * 骨架 · 侧边栏
 * 数据来自 sidebar_data()（内部缓存 60 秒）。
 */
$data  = sidebar_data();
$cats  = $data['cats']  ?? [];
$tags  = $data['tags']  ?? [];
$hot   = $data['hot']   ?? [];
$links = $data['links'] ?? [];
?>
<aside class="sidebar">
  <section class="widget card-widget">
    <h3>分类 / Categories</h3>
    <ul class="cat-list">
      <?php foreach ($cats as $c): ?>
        <li>
          <a href="<?= e(url('category', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a>
          <span><?= (int)$c['cnt'] ?></span>
        </li>
      <?php endforeach; ?>
      <?php if (!$cats): ?>
        <li class="muted">暂无分类</li>
      <?php endif; ?>
    </ul>
    <div class="tip">按分类浏览文章，也可通过标签与热门列表快速定位内容。</div>
  </section>

  <section class="widget card-widget">
    <h3>标签 / Tags</h3>
    <div class="tag-cloud">
      <?php foreach ($tags as $t): ?>
        <a href="<?= e(url('tag', ['id' => $t['id']])) ?>"><?= e($t['name']) ?></a>
      <?php endforeach; ?>
      <?php if (!$tags): ?><span class="muted">暂无标签</span><?php endif; ?>
    </div>
  </section>

  <section class="widget card-widget">
    <h3>热门 / Popular</h3>
    <ol class="hot-list">
      <?php foreach ($hot as $h): ?>
        <li><a href="<?= e(url('post', ['slug' => $h['slug']])) ?>"><?= e($h['title']) ?></a></li>
      <?php endforeach; ?>
      <?php if (!$hot): ?><li class="muted">暂无文章</li><?php endif; ?>
    </ol>
  </section>

  <section class="widget card-widget">
    <h3>推荐网址 / Links</h3>
    <div class="side-links">
      <?php foreach ($links as $l): ?>
        <a href="<?= e(base_url() . '/go.php?id=' . (int)$l['id']) ?>" target="_blank" rel="noopener">
          <span class="side-icon"><?= nav_icon_html($l['icon'] ?? '', $l['url'] ?? '', $l['name']) ?></span> <?= e($l['name']) ?>
        </a>
      <?php endforeach; ?>
      <?php if (!$links): ?><span class="muted">暂无链接</span><?php endif; ?>
    </div>
  </section>
</aside>
