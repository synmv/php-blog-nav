<?php
/**
 * 骨架 · 文档头
 *
 * 只负责结构与主题装配，不含任何品牌专有内容：
 *   - 样式表按「骨架 → 令牌 → 皮肤」三层加载
 *   - 首页封面按「后台上传 → 主题自带 → 内置兜底」降级
 *   - 明暗切换由令牌层驱动，无需重新加载样式
 */
$siteName = setting('site_name', '我的博客导航');
$currentP = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
$headMeta = theme_head_meta($vars ?? [], $siteName);
$defaultMode = theme_default_mode();
$isHome   = $currentP === 'home';

// 首页统计：缓存 60 秒，避免每次访问 4 次 COUNT
if ($isHome) {
    $stats = cache_remember('home:stats:v2', 60, function () {
        return [
            'posts' => (int)(DB::fetch("SELECT COUNT(*) c FROM posts WHERE status = 1")['c'] ?? 0),
            'links' => (int)(DB::fetch("SELECT COUNT(*) c FROM nav_links WHERE status = 1")['c'] ?? 0),
            'cats'  => (int)(DB::fetch("SELECT COUNT(*) c FROM categories")['c'] ?? 0),
            'tags'  => (int)(DB::fetch("SELECT COUNT(*) c FROM tags")['c'] ?? 0),
        ];
    });
}

// 封面：后台上传优先，其次主题自带插画，最后隐藏
$coverSrc = media_url(setting('home_cover', ''));
if ($coverSrc === '') {
    $coverSrc = theme_media('assets/cover.svg');
}
$showCover = theme_supports('home_cover') && $coverSrc !== '';
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme-slug="<?= e(theme_current()) ?>"<?= $defaultMode !== '' ? ' data-default-theme="' . e($defaultMode) . '"' : '' ?>>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($headMeta['title']) ?></title>
  <meta name="description" content="<?= e($headMeta['description']) ?>">
  <meta name="keywords" content="<?= e(setting('keywords', '')) ?>">
  <?php $favicon = theme_media('assets/favicon.svg'); ?>
  <link rel="icon" href="<?= e($favicon !== '' ? $favicon : base_url() . '/favicon.svg') ?>" type="image/svg+xml">
  <link rel="mask-icon" href="<?= e(base_url() . '/favicon.svg') ?>" color="#33513a">
  <?php foreach (theme_stylesheets() as $href): ?>
  <link rel="stylesheet" href="<?= e($href) ?>">
  <?php endforeach; ?>
  <script>
  /* 先于渲染应用用户明暗偏好，避免闪白 */
  (function () {
    try {
      var t = localStorage.getItem('theme_mode');
      if (t !== 'dark' && t !== 'light') t = document.documentElement.getAttribute('data-default-theme');
      if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
    } catch (e) {}
  })();
  </script>
</head>
<body>
<header class="site-header base-header">
<?php if ($isHome): ?>
  <div class="container cover-inner">
    <div class="cover-text">
      <p class="eyebrow">Blog &amp; Directory · 博客与网址导航</p>
      <h1><?= e($siteName) ?></h1>
      <p class="sub">Notes, Ideas &amp; Curated Links</p>
      <p class="desc"><?= e(setting('site_desc', '')) ?></p>
      <div class="stats">
        <div class="stat"><b><?= (int)($stats['posts'] ?? 0) ?></b><span>文章篇数</span></div>
        <div class="stat"><b><?= (int)($stats['cats'] ?? 0) ?></b><span>内容分类</span></div>
        <div class="stat"><b><?= (int)($stats['links'] ?? 0) ?></b><span>收录网址</span></div>
        <div class="stat"><b><?= (int)($stats['tags'] ?? 0) ?></b><span>主题标签</span></div>
      </div>
    </div>
    <?php if ($showCover): ?>
    <div class="cover-art">
      <img src="<?= e($coverSrc) ?>" alt="<?= e($siteName) ?> 首页封面" decoding="async">
    </div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="container compact-head">
    <div>
      <p class="eyebrow">Blog &amp; Directory · 博客与网址导航</p>
      <h1><?= e($siteName) ?></h1>
    </div>
    <p class="desc"><?= e(setting('site_desc', '')) ?></p>
  </div>
<?php endif; ?>
  <div class="container cover-nav">
    <div class="cover-brand">
      <a class="cover-brand-link" href="<?= e(url('home')) ?>" aria-label="<?= e($siteName) ?> 首页">
        <span class="cover-brand-mark" aria-hidden="true"><?= e(mb_substr($siteName, 0, 1, 'UTF-8')) ?></span>
        <span class="cover-brand-name"><?= e($siteName) ?></span>
      </a>
    </div>
    <nav class="main-nav">
      <a href="<?= url('home') ?>" class="<?= $currentP === 'home' ? 'active' : '' ?>">首页</a>
      <a href="<?= url('nav') ?>" class="<?= $currentP === 'nav' ? 'active' : '' ?>">网址导航</a>
      <a href="<?= url('archive') ?>" class="<?= $currentP === 'archive' ? 'active' : '' ?>">归档</a>
      <a href="<?= url('essay') ?>" class="<?= $currentP === 'essay' ? 'active' : '' ?>">说说</a>
      <a href="<?= url('about') ?>" class="<?= $currentP === 'about' ? 'active' : '' ?>">关于</a>
      <a href="<?= admin_url() ?>" class="admin-link">后台管理</a>
    </nav>
    <?php if (theme_supports('dark_mode')): ?>
    <button type="button" class="theme-toggle" data-theme-toggle aria-label="切换深色/浅色模式" title="切换深色/浅色模式">
      <span class="theme-toggle-icon" aria-hidden="true"></span>
    </button>
    <?php endif; ?>
    <?php if (setting('theme_user_switch', '0') === '1'): ?>
    <form class="base-theme-switch" method="get" action="<?= e(base_url() . '/index.php') ?>">
      <input type="hidden" name="p" value="theme">
      <label class="sr-only" for="base-theme-select">切换主题</label>
      <select id="base-theme-select" name="slug" onchange="this.form.submit()">
        <?php foreach (theme_available() as $slug => $meta): ?>
        <option value="<?= e($slug) ?>"<?= $slug === theme_current() ? ' selected' : '' ?>><?= e($meta['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php endif; ?>
    <form class="search-form" method="get" action="<?= base_url() ?>/index.php">
      <input type="hidden" name="p" value="search">
      <input type="search" name="q" placeholder="检索文章与网址..." value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>">
      <button type="submit" aria-label="搜索"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M16.5 16.5 21 21" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>
    </form>
  </div>
</header>
<main class="container main-content">
