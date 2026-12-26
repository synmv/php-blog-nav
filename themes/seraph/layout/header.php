<?php
/**
 * 天使圣裁 · 文档头（覆盖 _base/layout/header.php）
 *
 * 视觉母题来自圣裁天使人物参考图：
 *   - 脑后十字星芒环 → 背景缓转圣环 / 眉题纹章 / 页脚圣徽
 *   - 白羽翼片 → 圣龛两侧羽翎衬饰与背景光羽微尘
 *   - 银甲与古金 → 圣龛双层金属画框、护角与细金线
 *   - 圣剑与十字盾 → 分隔线与盾形品牌符号
 *
 * 未覆盖的 list / post / nav / about / archive 等模板自动继承 _base。
 */
$siteName = trim((string)setting('site_name', '我的博客导航'));
if ($siteName === '') {
    $siteName = '我的博客导航';
}
$currentP = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
$headMeta = theme_head_meta($vars ?? [], $siteName);
$defaultMode = theme_default_mode();
$isHome   = $currentP === 'home';

$eyebrow  = trim((string)theme_option('sj_eyebrow', 'Seraphic Judgment · 圣光与裁断'));
$subtitle = trim((string)theme_option('sj_subtitle', '执白翼为誓 · 以圣剑明断'));
$siteDesc = trim((string)setting('site_desc', ''));
$verseRaw = trim((string)theme_option('sj_verse', "以光明为铠\n以正义为剑"));
$verseLines = $verseRaw === '' ? [] : array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $verseRaw) ?: []), static fn($l) => $l !== ''));
$verseLines = array_slice($verseLines, 0, 4);
$userSwitch = setting('theme_user_switch', '0') === '1';
$sealText = trim((string)theme_option('sj_seal', '圣裁'));
if (function_exists('mb_substr')) {
    $sealText = mb_substr($sealText, 0, 2, 'UTF-8');
} else {
    $sealText = substr($sealText, 0, 6);
}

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

// 封面：后台上传自定义封面时明暗共用一张；未上传则用主题自带「圣白 / 夜祷」双版本自动随模式切换
$customCover = media_url(setting('home_cover', ''));
$coverLight = $customCover !== '' ? $customCover : theme_media('assets/cover.jpg');
$coverDark  = $customCover !== '' ? '' : theme_media('assets/cover-dark.jpg');
$showCover  = theme_supports('home_cover') && $coverLight !== '';
$hasHeroSide = $showCover || $verseLines;
$heroGridClass = 'container sj-hero' . ($hasHeroSide ? ' has-side' : ' no-side') . ($verseLines && $showCover ? ' has-verse' : '');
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
  <link rel="mask-icon" href="<?= e($favicon !== '' ? $favicon : base_url() . '/favicon.svg') ?>" color="#23272e">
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
<body class="sj-theme"<?= $sealText !== '' ? ' data-sj-seal="' . e($sealText) . '"' : '' ?>>
<a class="sr-only" href="#sj-main">跳到正文</a>
<header class="site-header base-header sj-header">
  <div class="sj-hero-wrap">
    <div class="sj-sky" aria-hidden="true">
      <span class="sj-sky-glow"></span>
      <span class="sj-rays" aria-hidden="true"><i></i><i></i><i></i></span>
      <canvas class="sj-motes-canvas" aria-hidden="true"></canvas>
    </div>

    <?php if ($isHome): ?>
    <div class="<?= e($heroGridClass) ?>">
      <div class="cover-text">
        <?php if ($eyebrow !== ''): ?>
        <p class="eyebrow">
          <svg class="sj-eyebrow-mark" viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false">
            <circle cx="12" cy="12" r="7.5" fill="none" stroke="currentColor" stroke-width="1.2"/>
            <path d="M12 1v22M1 12h22" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/>
          </svg>
          <span><?= e($eyebrow) ?></span>
        </p>
        <?php endif; ?>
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
      <div class="sj-hero-side">
        <?php if ($showCover): ?>
        <div class="sj-frame-stage">
        <span class="sj-gild" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
        <div class="sj-frame-halo" aria-hidden="true">
          <svg viewBox="0 0 400 400" focusable="false">
            <g class="sj-halo-inner" fill="none" stroke="currentColor">
              <circle cx="200" cy="200" r="139" stroke-width="1" stroke-dasharray="1 6.5" opacity=".5"/>
              <circle cx="200" cy="200" r="132" stroke-width=".5" opacity=".35"/>
              <g stroke-width="1" opacity=".55" stroke-linecap="round">
                <path d="M200 56v10M200 334v10M56 200h10M334 200h10"/>
                <g transform="rotate(45 200 200)"><path d="M200 56v10M200 334v10M56 200h10M334 200h10"/></g>
                <g transform="rotate(22.5 200 200)" opacity=".55"><path d="M200 60v5M200 335v5M60 200h5M335 200h5"/></g>
                <g transform="rotate(67.5 200 200)" opacity=".55"><path d="M200 60v5M200 335v5M60 200h5M335 200h5"/></g>
              </g>
            </g>
            <g class="sj-halo-sparks" fill="currentColor">
              <g transform="rotate(45 200 200)"><path class="sj-spark" d="M200 22l2.4 8.6 8.6 2.4-8.6 2.4-2.4 8.6-2.4-8.6-8.6-2.4 8.6-2.4z"/></g>
              <g transform="rotate(135 200 200)"><path class="sj-spark" d="M200 22l2.4 8.6 8.6 2.4-8.6 2.4-2.4 8.6-2.4-8.6-8.6-2.4 8.6-2.4z"/></g>
              <g transform="rotate(225 200 200)"><path class="sj-spark" d="M200 22l2.4 8.6 8.6 2.4-8.6 2.4-2.4 8.6-2.4-8.6-8.6-2.4 8.6-2.4z"/></g>
              <g transform="rotate(315 200 200)"><path class="sj-spark" d="M200 22l2.4 8.6 8.6 2.4-8.6 2.4-2.4 8.6-2.4-8.6-8.6-2.4 8.6-2.4z"/></g>
            </g>
            <g class="sj-halo-spin">
              <circle cx="200" cy="200" r="164" fill="none" stroke="currentColor" stroke-width="1.1"/>
              <circle cx="200" cy="200" r="155" fill="none" stroke="currentColor" stroke-width=".6" opacity=".6"/>
              <g stroke="currentColor" fill="none" stroke-linecap="round">
                <path d="M200 6v54M187 19h26" stroke-width="1.6"/>
                <path d="M200 394v-54M187 381h26" stroke-width="1.6"/>
                <path d="M6 200h54M19 187v26" stroke-width="1.6"/>
                <path d="M394 200h-54M381 187v26" stroke-width="1.6"/>
                <path d="M103 27.2l27 46.8M91 34l16 12" stroke-width="1.25"/>
                <path d="M297 372.8l-27-46.8M309 366l-16-12" stroke-width="1.25"/>
                <path d="M27.2 103l46.8 27M34 91l12 16" stroke-width="1.25"/>
                <path d="M372.8 297l-46.8-27M366 309l-12-16" stroke-width="1.25"/>
                <path d="M27.2 297l46.8-27M34 309l12-16" stroke-width="1.25"/>
                <path d="M372.8 103l-46.8 27M366 91l-12 16" stroke-width="1.25"/>
                <path d="M103 372.8l27-46.8M91 366l16-12" stroke-width="1.25"/>
                <path d="M297 27.2l-27 46.8M309 34l-16 12" stroke-width="1.25"/>
              </g>
            </g>
            <g fill="currentColor" opacity=".8">
              <path d="M200 26l3 7-3 7-3-7zM200 360l3 7-3 7-3-7zM26 200l7-3 7 3-7 3zM360 200l7-3 7 3-7 3z"/>
            </g>
          </svg>
        </div>
        <div class="cover-art sj-icon-frame">
          <span class="sj-frame-crest" aria-hidden="true">
            <svg viewBox="0 0 28 28" width="22" height="22" focusable="false">
              <circle cx="14" cy="14" r="9" fill="none" stroke="currentColor" stroke-width="1.2"/>
              <path d="M14 1v26M1 14h26" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
            </svg>
          </span>
          <div class="sj-frame-mat">
            <?php if ($coverDark !== ''): ?>
            <img class="sj-cover-light" src="<?= e($coverLight) ?>" alt="<?= e($siteName) ?> 圣裁天使封面" decoding="async">
            <img class="sj-cover-dark" src="<?= e($coverDark) ?>" alt="" decoding="async" aria-hidden="true">
            <?php else: ?>
            <img src="<?= e($coverLight) ?>" alt="<?= e($siteName) ?> 封面" decoding="async">
            <?php endif; ?>
          </div>
        </div>
        </div>
        <?php endif; ?>
        <?php if ($verseLines): ?>
        <div class="sj-verse" aria-hidden="true">
          <span class="sj-verse-cap"></span>
          <div class="sj-verse-text">
            <?php foreach ($verseLines as $line): ?><span><?= e($line) ?></span><?php endforeach; ?>
          </div>
          <span class="sj-verse-gem"></span>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="container compact-head sj-compact">
      <div>
        <?php if ($eyebrow !== ''): ?>
        <p class="eyebrow">
          <svg class="sj-eyebrow-mark" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
            <circle cx="12" cy="12" r="7.5" fill="none" stroke="currentColor" stroke-width="1.2"/>
            <path d="M12 1v22M1 12h22" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/>
          </svg>
          <span><?= e($eyebrow) ?></span>
        </p>
        <?php endif; ?>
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
    <nav class="main-nav" aria-label="主导航">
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
      <label class="sr-only" for="sj-theme-select">切换主题</label>
      <select id="sj-theme-select" name="slug" onchange="this.form.submit()">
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
<main class="container main-content" id="sj-main">
