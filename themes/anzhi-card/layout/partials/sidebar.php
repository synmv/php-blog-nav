<?php
/**
 * 安和卡片 · 侧边栏（覆盖 _base partial）
 * 作者卡 / 公告 / 分类 / 标签 / 热门 / 最新评论 / 推荐网址 / 站点信息。
 * 文章目录卡由 assets/theme.js 在有标题时注入到侧栏顶部。
 */
$data  = sidebar_data();
$cats  = $data['cats'] ?? [];
$tags  = $data['tags'] ?? [];
$hot   = $data['hot'] ?? [];
$links = $data['links'] ?? [];
$recent = $data['recent_comments'] ?? [];
$stats = $data['stats'] ?? [];
$siteName = setting('site_name', '我的博客导航');
$authorName = trim(theme_option('az_author_name')) !== '' ? theme_option('az_author_name') : $siteName;
$authorDesc = trim(theme_option('az_author_desc')) !== '' ? theme_option('az_author_desc') : setting('site_desc', '');
$avatarSrc = media_url(theme_option('az_avatar'));
$socialLinks = theme_option_json('az_social');
?>
<aside class="sidebar">
  <section class="az-widget az-author">
    <div class="az-avatar az-author-avatar" aria-hidden="true"><?php if ($avatarSrc !== ''): ?><img src="<?= e($avatarSrc) ?>" alt="" width="96" height="96" loading="lazy" decoding="async"><?php else: ?><?= e(mb_substr($authorName, 0, 1, 'UTF-8')) ?><?php endif; ?></div>
    <p class="az-author-name"><?= e($authorName) ?></p>
    <p class="az-author-desc"><?= nl2br(e($authorDesc)) ?></p>
    <div class="az-author-stats">
      <a href="<?= e(url('home')) ?>"><b><?= (int)($stats['posts'] ?? 0) ?></b><span>文章</span></a>
      <a href="<?= e(url('nav')) ?>"><b><?= (int)($stats['links'] ?? 0) ?></b><span>网址</span></a>
      <a href="<?= e(url('categories')) ?>"><b><?= (int)($stats['cats'] ?? 0) ?></b><span>分类</span></a>
      <a href="<?= e(url('tags')) ?>"><b><?= (int)($stats['tags'] ?? 0) ?></b><span>标签</span></a>
    </div>
    <?php if ($socialLinks): ?>
    <div class="az-social">
      <?php foreach ($socialLinks as $item): ?>
        <?php $label = is_array($item) && is_string($item['label'] ?? null) ? trim($item['label']) : ''; $href = is_array($item) && is_string($item['url'] ?? null) ? trim($item['url']) : ''; ?>
        <?php if ($label !== '' && (validate_url($href) !== '' || (str_starts_with($href, '/') && !str_starts_with($href, '//')) || str_starts_with($href, '?'))): ?>
        <a href="<?= e($href) ?>" target="_blank" rel="noopener"><?= e($label) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <?php $announcement = trim(setting('az_announcement', '')); ?>
  <?php if ($announcement !== ''): ?>
  <section class="az-widget">
    <h3>公告</h3>
    <p class="az-announce"><?= nl2br(e($announcement)) ?></p>
  </section>
  <?php endif; ?>

  <section class="az-widget">
    <h3>分类</h3>
    <ul class="az-cat-list">
      <?php foreach ($cats as $c): ?>
      <li><a href="<?= e(url('category', ['id' => $c['id']])) ?>"><?= e($c['name']) ?><span><?= (int)$c['cnt'] ?></span></a></li>
      <?php endforeach; ?>
      <?php if (!$cats): ?><li class="muted">暂无分类</li><?php endif; ?>
    </ul>
  </section>

  <section class="az-widget">
    <h3>标签</h3>
    <div class="az-tag-cloud">
      <?php foreach ($tags as $t): ?>
      <a href="<?= e(url('tag', ['id' => $t['id']])) ?>"><?= e($t['name']) ?></a>
      <?php endforeach; ?>
      <?php if (!$tags): ?><span class="muted">暂无标签</span><?php endif; ?>
    </div>
  </section>

  <section class="az-widget">
    <h3>热门文章</h3>
    <ol class="az-hot-list">
      <?php foreach ($hot as $h): ?>
      <li><a href="<?= e(url('post', ['slug' => $h['slug']])) ?>"><?= e($h['title']) ?></a></li>
      <?php endforeach; ?>
      <?php if (!$hot): ?><li class="muted">暂无文章</li><?php endif; ?>
    </ol>
  </section>

  <?php if ($recent): ?>
  <section class="az-widget">
    <h3>最新评论</h3>
    <ul class="az-recent-comments">
      <?php foreach ($recent as $c): ?>
      <li>
        <span class="who"><?= e($c['author']) ?></span>
        <span class="what"><?= e(excerpt((string)$c['content'], 60)) ?></span>
        <a class="on" href="<?= e(url('post', ['slug' => $c['post_slug']])) ?>#comments">《<?= e($c['post_title']) ?>》</a>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <section class="az-widget">
    <h3>推荐网址</h3>
    <div class="az-side-links">
      <?php foreach ($links as $l): ?>
      <a href="<?= e(base_url() . '/go.php?id=' . (int)$l['id']) ?>" target="_blank" rel="noopener">
        <span class="side-icon"><?= nav_icon_html($l['icon'] ?? '', $l['url'] ?? '', $l['name']) ?></span><?= e($l['name']) ?>
      </a>
      <?php endforeach; ?>
      <?php if (!$links): ?><span class="muted">暂无链接</span><?php endif; ?>
    </div>
  </section>

  <section class="az-widget">
    <h3>站点信息</h3>
    <ul class="az-webinfo">
      <li><span>文章数目</span><b><?= (int)($stats['posts'] ?? 0) ?></b></li>
      <li><span>收录网址</span><b><?= (int)($stats['links'] ?? 0) ?></b></li>
      <li><span>内容分类</span><b><?= (int)($stats['cats'] ?? 0) ?></b></li>
      <li><span>主题标签</span><b><?= (int)($stats['tags'] ?? 0) ?></b></li>
    </ul>
  </section>
</aside>
