<?php
/**
 * 烟雨江南 · 文档头（覆盖 _base/layout/header.php）
 *
 * 在骨架结构上增加水墨氛围层与竖排诗句：
 *   - 首页：眉题 / 站名 / 副题 / 简介 / 统计 + 水墨封面与竖排诗句
 *   - 内页：紧凑页眉，保留面包屑式站名与站点描述
 *   - 导航、搜索、明暗切换、主题切换沿用骨架 class，
 *     手机端 3×2 网格与搜索展开行为与其它主题保持一致。
 */
$siteName = trim(setting('site_name', '我的博客导航'));
if ($siteName === '') {
    $siteName = '我的博客导航';
}
$currentP = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
$headMeta = theme_head_meta($vars ?? [], $siteName);
$defaultMode = theme_default_mode();
$isHome   = $currentP === 'home';

$eyebrow = trim(theme_option('jn_eyebrow', '杏花春雨 · 水墨江南'));
$subtitle = trim(theme_option('jn_subtitle', '一蓑烟雨任平生'));
$siteDesc = trim(setting('site_desc', ''));
$verseRaw = trim(theme_option('jn_verse', "小楼一夜听春雨\n深巷明朝卖杏花"));
$verseLines = $verseRaw === '' ? [] : array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $verseRaw) ?: []), static fn($l) => $l !== ''));
$sealText = trim(theme_option('jn_seal', '听雨'));
if (function_exists('mb_substr')) {
    $sealText = mb_substr($sealText, 0, 2, 'UTF-8');
} else {
    $sealText = substr($sealText, 0, 6);
}
$userSwitch = setting('theme_user_switch', '0') === '1';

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

// 首页封面：后台上传优先，其次主题自带水墨插画，最后隐藏
$coverSrc = media_url(setting('home_cover', ''));
if ($coverSrc === '') {
    $coverSrc = theme_media('assets/cover.svg');
}
$showCover = theme_supports('home_cover') && $coverSrc !== '';
$hasHeroSide = $showCover || $verseLines;
// 空选项不留空标签与占位；无侧栏时首页横幅改为单列，手机端只有诗句存在时才给题签让位
$heroGridClass = 'container jn-hero-grid' . ($verseLines ? ' has-verse' : '') . ($hasHeroSide ? '' : ' no-side');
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
  <link rel="mask-icon" href="<?= e(base_url() . '/favicon.svg') ?>" color="#456a67">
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
<body class="jn-theme"<?= $sealText !== '' ? ' data-jn-seal="' . e($sealText) . '"' : '' ?>>
<a class="sr-only" href="#jn-main">跳到正文</a>
<header class="site-header base-header jn-header">
  <div class="jn-hero-wrap">
    <div class="jn-sky" aria-hidden="true">
      <span class="jn-mist jn-mist--a"></span>
      <span class="jn-mist jn-mist--b"></span>
      <span class="jn-mist jn-mist--c"></span>
      <span class="jn-rain"></span>
      <canvas class="jn-rain-canvas" aria-hidden="true"></canvas>
    </div>

    <?php if ($isHome): ?>
    <div class="<?= e($heroGridClass) ?>">
      <div class="cover-text">
        <?php if ($eyebrow !== ''): ?><p class="eyebrow"><?= e($eyebrow) ?></p><?php endif; ?>
        <h1><?= e($siteName) ?></h1>
        <?php if ($subtitle !== ''): ?><p class="sub"><?= e($subtitle) ?></p><?php endif; ?>
        <?php if ($siteDesc !== ''): ?><p class="desc"><?= e($siteDesc) ?></p><?php endif; ?>
        <div class="stats">
          <div class="stat"><b><?= (int)($stats['posts'] ?? 0) ?></b><span>文章篇数</span></div>
          <div class="stat"><b><?= (int)($stats['cats'] ?? 0) ?></b><span>内容分类</span></div>
          <div class="stat"><b><?= (int)($stats['links'] ?? 0) ?></b><span>收录网址</span></div>
          <div class="stat"><b><?= (int)($stats['tags'] ?? 0) ?></b><span>主题标签</span></div>
        </div>
      </div>
      <?php if ($hasHeroSide): ?>
      <div class="jn-hero-side">
        <?php if ($showCover): ?>
        <div class="cover-art jn-cover-art">
          <img src="<?= e($coverSrc) ?>" alt="<?= e($siteName) ?> 水墨江南封面" decoding="async">
        </div>
        <?php endif; ?>
        <?php if ($verseLines): ?>
        <div class="jn-verse" aria-hidden="true">
          <div class="jn-verse-text"><?= implode('<br>', array_map('e', $verseLines)) ?></div>
          <span class="jn-verse-seal">雨</span>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="container jn-compact">
      <div>
        <?php if ($eyebrow !== ''): ?><p class="eyebrow"><?= e($eyebrow) ?></p><?php endif; ?>
        <h1><?= e($siteName) ?></h1>
      </div>
      <?php if ($siteDesc !== ''): ?><p class="desc"><?= e($siteDesc) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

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
    <?php if ($userSwitch): ?>
    <form class="base-theme-switch" method="get" action="<?= e(base_url() . '/index.php') ?>">
      <input type="hidden" name="p" value="theme">
      <label class="sr-only" for="jn-theme-select">切换主题</label>
      <select id="jn-theme-select" name="slug" onchange="this.form.submit()">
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
<main class="container main-content" id="jn-main">
