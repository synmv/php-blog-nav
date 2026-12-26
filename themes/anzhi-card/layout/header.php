<?php
/**
 * 安和卡片 · 文档头（覆盖 _base/layout/header.php）
 * 顶部粘性导航 + 首页横幅（标题/分类入口/统计/封面）+ 内页小横幅。
 */
$siteName = setting('site_name', '我的博客导航');
$currentP = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
$isHome   = $currentP === 'home';
$headMeta = theme_head_meta($vars ?? [], $siteName);
$defaultMode = theme_default_mode();

$side = sidebar_data();
$stats = $side['stats'] ?? [];
$heroCats = array_slice($side['cats'] ?? [], 0, 6);

$coverSrc = media_url(setting('home_cover', ''));
if ($coverSrc === '') {
    $coverSrc = theme_media('assets/cover.svg');
}
$showCover = theme_supports('home_cover') && $coverSrc !== '';
$pageHeading = '';
foreach (['pageTitle', 'title'] as $key) {
    if (!empty($vars[$key]) && is_string($vars[$key])) { $pageHeading = trim($vars[$key]); break; }
}
$userSwitch = setting('theme_user_switch', '0') === '1';
$menuItems = theme_option_json('az_menu');
if (!$menuItems) {
    $menuItems = [
        ['label' => '首页', 'url' => url('home'), 'p' => 'home'],
        ['label' => '网址导航', 'url' => url('nav'), 'p' => 'nav'],
        ['label' => '归档', 'url' => url('archive'), 'p' => 'archive'],
        ['label' => '说说', 'url' => url('essay'), 'p' => 'essay'],
        ['label' => '关于', 'url' => url('about'), 'p' => 'about'],
    ];
}
$heroTitle = trim(theme_option('az_home_title')) !== '' ? theme_option('az_home_title') : $siteName;
$heroSubtitle = trim(theme_option('az_home_subtitle')) !== '' ? theme_option('az_home_subtitle') : setting('site_desc', '');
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
  <?php foreach (theme_stylesheets() as $href): ?>
  <link rel="stylesheet" href="<?= e($href) ?>">
  <?php endforeach; ?>
  <script>
  /* 先于渲染应用明暗偏好（手动选择优先，其次主题默认），避免闪白 */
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
<a class="az-skip-link" href="#az-main">跳到正文</a>
<header class="az-topbar">
  <div class="container az-topbar-inner">
    <a class="az-brand" href="<?= e(url('home')) ?>">
      <span class="az-brand-mark" aria-hidden="true"><?= e(mb_substr($siteName, 0, 1, 'UTF-8')) ?></span>
      <span><?= e($siteName) ?></span>
    </a>
    <nav class="az-nav" aria-label="主导航">
      <?php foreach ($menuItems as $item): ?>
        <?php
          $itemLabel = is_array($item) && is_string($item['label'] ?? null) ? trim($item['label']) : '';
          $itemUrl = is_array($item) && is_string($item['url'] ?? null) ? trim($item['url']) : '';
          if ($itemLabel === '' || $itemUrl === '') continue;
          $itemP = is_array($item) && is_scalar($item['p'] ?? null) ? (string)$item['p'] : '';
          if ($itemP === '' && preg_match('/[?&]p=([a-z-]+)/', $itemUrl, $m)) $itemP = $m[1];
          $isActive = $itemP !== '' && $itemP === $currentP;
        ?>
      <a href="<?= e($itemUrl) ?>" class="<?= $isActive ? 'active' : '' ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><?= e($itemLabel) ?></a>
      <?php endforeach; ?>
      <a class="az-nav-admin" href="<?= e(admin_url()) ?>">后台管理</a>
    </nav>
    <div class="az-topbar-tools">
      <form class="az-search" method="get" action="<?= e(base_url() . '/index.php') ?>" role="search">
        <input type="hidden" name="p" value="search">
        <label class="sr-only" for="az-search-q">搜索文章与网址</label>
        <input id="az-search-q" type="search" name="q" placeholder="搜索文章与网址…" autocomplete="off" data-search-index="<?= e(url('search-index')) ?>" value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>">
        <button type="submit" aria-label="搜索"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M16.5 16.5 21 21" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>
        <div class="az-search-results" data-search-results role="listbox" aria-label="即时搜索结果"></div>
      </form>
      <?php if ($userSwitch): ?>
      <form class="az-theme-switch" method="get" action="<?= e(base_url() . '/index.php') ?>">
        <input type="hidden" name="p" value="theme">
        <label class="sr-only" for="az-theme-select">切换主题</label>
        <select id="az-theme-select" name="slug" data-theme-switch>
          <?php foreach (theme_available() as $slug => $meta): ?>
          <option value="<?= e($slug) ?>"<?= $slug === theme_current() ? ' selected' : '' ?>><?= e($meta['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
      <?php if (theme_supports('dark_mode')): ?>
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="切换深色/浅色模式" title="切换深色/浅色模式">
        <span class="theme-toggle-icon" aria-hidden="true"></span>
      </button>
      <?php endif; ?>
      <a class="az-admin-link" href="<?= e(admin_url()) ?>" aria-label="后台管理" title="后台管理"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg></a>
    </div>
  </div>
</header>

<?php if ($isHome): ?>
<section class="az-hero">
  <div class="container az-hero-inner">
    <div>
      <p class="az-hero-eyebrow">Blog &amp; Directory</p>
      <h1><?= e($heroTitle) ?></h1>
      <p class="az-hero-desc"><?= nl2br(e($heroSubtitle)) ?></p>
      <?php if ($heroCats): ?>
      <div class="az-hero-chips">
        <?php foreach ($heroCats as $c): ?>
        <a href="<?= e(url('category', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <div class="az-hero-stats stats">
        <div class="stat"><b><?= (int)($stats['posts'] ?? 0) ?></b><span>文章</span></div>
        <div class="stat"><b><?= (int)($stats['cats'] ?? 0) ?></b><span>分类</span></div>
        <div class="stat"><b><?= (int)($stats['links'] ?? 0) ?></b><span>网址</span></div>
        <div class="stat"><b><?= (int)($stats['tags'] ?? 0) ?></b><span>标签</span></div>
      </div>
    </div>
    <?php if ($showCover): ?>
    <div class="az-hero-cover cover-art">
      <img src="<?= e($coverSrc) ?>" alt="<?= e($siteName) ?> 首页封面" width="640" height="420" fetchpriority="high" decoding="async" data-hero-cover>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php elseif ($pageHeading !== '' && $currentP !== 'post'): ?>
<section class="az-page-hero">
  <div class="container az-page-hero-inner">
    <h1><?= e($pageHeading) ?></h1>
    <p><?= e(setting('site_desc', '')) ?></p>
  </div>
</section>
<?php endif; ?>
<main class="container main-content" id="az-main">
