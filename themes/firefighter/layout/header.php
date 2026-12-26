<?php
/**
 * 烈火消防 FIRETECH · 文档头（覆盖 _base/layout/header.php）
 *
 * 在骨架基础上实现「现代消防装备制造企业官网」品牌区：
 *   - FIRETECH 品牌 LOGO（火焰符号 + 中英文组合）
 *   - 深石墨黑企业导航栏（红色交互强调）
 *   - 首页主视觉 Banner（品牌文案 + 真实消防车摄影）
 * 保留骨架全部变量与信息架构，仅调整结构与品牌呈现。
 */
$siteName = setting('site_name', '烈火消防');
$currentP = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
$headMeta = theme_head_meta($vars ?? [], $siteName, 'FIRETECH');
$defaultMode = theme_default_mode();
$isHome   = $currentP === 'home';

// 品牌：中文站名 + 英文 FIRETECH 固定组合
$brandCn = e($siteName);
$brandEn = 'FIRETECH';
$brandTagline = theme_option('ft_tagline', 'Fire Apparatus Technology');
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

// Banner 主视觉：后台上传优先，其次主题自带封面插画，最后隐藏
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
  <link rel="mask-icon" href="<?= e(base_url() . '/favicon.svg') ?>" color="#d71920">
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

<?php if ($isHome): ?>
<!-- ============ 首页主视觉 Banner ============ -->
<header class="site-header hero">
  <div class="container hero-inner">
    <div class="hero-brand">
      <a class="brand-logo" href="<?= url('home') ?>" aria-label="烈火消防 FIRETECH 首页">
        <span class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 32 32" width="28" height="28" role="presentation">
            <path d="M16 2 C18 9 24 11 26 17 C27 21 23 25 19 25 C20 21 18 18 16 15 C15 20 12 23 8 23 C5 23 4 21 4 18 C4 12 10 8 16 2 Z" fill="#ffffff"/>
            <path d="M16 6 C15 12 12 15 9 17 C11 15 13 11 14 8 C13 11 12 14 16 6 Z" fill="#d71920"/>
          </svg>
        </span>
        <span class="brand-text">
          <strong><?= $brandCn ?></strong>
          <em><?= $brandEn ?></em>
        </span>
      </a>
    </div>
    <div class="hero-nav">
      <nav class="main-nav">
        <a href="<?= url('home') ?>" class="<?= $currentP === 'home' ? 'active' : '' ?>">首页</a>
        <a href="<?= url('nav') ?>" class="<?= $currentP === 'nav' ? 'active' : '' ?>">网址导航</a>
        <a href="<?= url('archive') ?>" class="<?= $currentP === 'archive' ? 'active' : '' ?>">归档</a>
        <a href="<?= url('essay') ?>" class="<?= $currentP === 'essay' ? 'active' : '' ?>">说说</a>
        <a href="<?= url('about') ?>" class="<?= $currentP === 'about' ? 'active' : '' ?>">关于</a>
        <a href="<?= admin_url() ?>" class="admin-link">后台管理</a>
      </nav>
      <form class="search-form" method="get" action="<?= base_url() ?>/index.php">
        <input type="hidden" name="p" value="search">
        <input type="search" name="q" placeholder="<?= e(theme_option('ft_search_placeholder', '搜索消防技术与网址...')) ?>" value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>">
        <button type="submit" aria-label="搜索"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M16.5 16.5 21 21" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>
      </form>
      <?php if (theme_supports('dark_mode')): ?>
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="切换深色/浅色模式" title="切换深色/浅色模式">
        <span class="theme-toggle-icon" aria-hidden="true"></span>
      </button>
      <?php endif; ?>
      <?php if ($userSwitch): ?>
      <form class="ft-theme-switch" method="get" action="<?= e(base_url() . '/index.php') ?>">
        <input type="hidden" name="p" value="theme">
        <label class="sr-only" for="ft-theme-select-<?= $isHome ? 'home' : 'inner' ?>">切换主题</label>
        <select id="ft-theme-select-<?= $isHome ? 'home' : 'inner' ?>" name="slug" data-theme-switch onchange="this.form.submit()">
          <?php foreach (theme_available() as $slug => $meta): ?>
          <option value="<?= e($slug) ?>"<?= $slug === theme_current() ? ' selected' : '' ?>><?= e($meta['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="container hero-banner">
    <div class="hero-copy">
      <p class="eyebrow"><?= $brandEn ?> · <?= e(theme_option('ft_eyebrow', '消防车技术研究与工程知识')) ?></p>
      <h1><?= $brandCn ?> <span class="hero-en"><?= $brandEn ?></span></h1>
      <p class="sub"><?= e($brandTagline) ?></p>
      <p class="desc"><?= e(setting('site_desc', '专注消防装备技术，探索消防车辆工程设计。')) ?></p>
      <div class="stats">
        <div class="stat"><b><?= (int)($stats['posts'] ?? 0) ?></b><span>技术文章</span></div>
        <div class="stat"><b><?= (int)($stats['cats'] ?? 0) ?></b><span>内容分类</span></div>
        <div class="stat"><b><?= (int)($stats['links'] ?? 0) ?></b><span>收录网址</span></div>
        <div class="stat"><b><?= (int)($stats['tags'] ?? 0) ?></b><span>主题标签</span></div>
      </div>
    </div>
    <?php if ($showCover): ?>
    <div class="hero-art">
      <img src="<?= e($coverSrc) ?>" alt="红色云梯消防车" decoding="async">
    </div>
    <?php endif; ?>
  </div>
</header>

<?php else: ?>
<!-- ============ 内页：品牌导航 ============ -->
<header class="site-header">
  <div class="container inner-brand">
    <a class="brand-logo" href="<?= url('home') ?>" aria-label="烈火消防 FIRETECH 首页">
      <span class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 32 32" width="26" height="26" role="presentation">
          <path d="M16 2 C18 9 24 11 26 17 C27 21 23 25 19 25 C20 21 18 18 16 15 C15 20 12 23 8 23 C5 23 4 21 4 18 C4 12 10 8 16 2 Z" fill="#ffffff"/>
          <path d="M16 6 C15 12 12 15 9 17 C11 15 13 11 14 8 C13 11 12 14 16 6 Z" fill="#d71920"/>
        </svg>
      </span>
      <span class="brand-text">
        <strong><?= $brandCn ?></strong>
        <em><?= $brandEn ?></em>
      </span>
    </a>
    <nav class="main-nav">
      <a href="<?= url('home') ?>" class="<?= $currentP === 'home' ? 'active' : '' ?>">首页</a>
      <a href="<?= url('nav') ?>" class="<?= $currentP === 'nav' ? 'active' : '' ?>">网址导航</a>
        <a href="<?= url('archive') ?>" class="<?= $currentP === 'archive' ? 'active' : '' ?>">归档</a>
        <a href="<?= url('essay') ?>" class="<?= $currentP === 'essay' ? 'active' : '' ?>">说说</a>
      <a href="<?= url('about') ?>" class="<?= $currentP === 'about' ? 'active' : '' ?>">关于</a>
      <a href="<?= admin_url() ?>" class="admin-link">后台管理</a>
    </nav>
    <form class="search-form" method="get" action="<?= base_url() ?>/index.php">
      <input type="hidden" name="p" value="search">
      <input type="search" name="q" placeholder="搜索..." value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>">
      <button type="submit" aria-label="搜索"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M16.5 16.5 21 21" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>
    </form>
    <?php if (theme_supports('dark_mode')): ?>
    <button type="button" class="theme-toggle" data-theme-toggle aria-label="切换深色/浅色模式" title="切换深色/浅色模式">
      <span class="theme-toggle-icon" aria-hidden="true"></span>
    </button>
    <?php endif; ?>
    <?php if ($userSwitch): ?>
    <form class="ft-theme-switch" method="get" action="<?= e(base_url() . '/index.php') ?>">
      <input type="hidden" name="p" value="theme">
      <label class="sr-only" for="ft-theme-select-<?= $isHome ? 'home' : 'inner' ?>">切换主题</label>
      <select id="ft-theme-select-<?= $isHome ? 'home' : 'inner' ?>" name="slug" data-theme-switch onchange="this.form.submit()">
        <?php foreach (theme_available() as $slug => $meta): ?>
        <option value="<?= e($slug) ?>"<?= $slug === theme_current() ? ' selected' : '' ?>><?= e($meta['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php endif; ?>
  </div>
</header>
<?php endif; ?>
<main class="container main-content">