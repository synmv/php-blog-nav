/**
 * 主题动效增强层（2026-12-15，无第三方依赖）
 *
 * 通过 <html data-theme-slug="..."> 为各主题挂载专属轻量动效：
 *   naturalist  左侧生长藤蔓（随阅读进度长出叶片） + 文末落款印章
 *   minimal     标题字距收拢入场
 *   anzhi-card  光标聚光卡片 + 封面加载微光
 *   firefighter 卡片动效由主题自身 theme.js 接管（本文件只做通用暂停）
 *
 * 通用：页面切到后台时给 <html> 加 .fx-hidden，CSS 暂停全站循环动画。
 * 原则：渐进增强、全部 try/catch 静默降级、尊重 prefers-reduced-motion，
 *       不改动既有 DOM 结构，不阻塞首屏。
 */
(function () {
  'use strict';

  var docEl = document.documentElement;
  var slug = docEl.getAttribute('data-theme-slug') || '';
  var reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  var hoverFine = !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);

  function safe(fn) { try { fn(); } catch (e) { /* 静默降级，不影响页面功能 */ } }
  function each(list, fn) { Array.prototype.forEach.call(list, fn); }
  function onReady(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  /* ---------- 0) 页面不可见时暂停 CSS 动画（恢复可见自动续播） ---------- */
  function toggleHidden(hidden) { docEl.classList.toggle('fx-hidden', !!hidden); }
  toggleHidden(document.hidden);
  document.addEventListener('visibilitychange', function () { toggleHidden(document.hidden); });

  /* ---------- 1) 博物学图鉴：生长藤蔓 + 落款印章 ---------- */
  function initNaturalist() {
    if (slug !== 'naturalist') return;
    var article = document.querySelector('.article');
    var content = article && article.querySelector('.article-content');
    if (!article || !content) return;

    /* 1.1 落款印章：滚到文末时“盖”下去 */
    var sealWrap = document.createElement('div');
    sealWrap.className = 'nat-seal-wrap';
    sealWrap.setAttribute('aria-hidden', 'true');
    sealWrap.innerHTML = '<span class="nat-seal"><i>博</i><i>物</i></span>';
    article.appendChild(sealWrap);
    var seal = sealWrap.firstChild;
    if (reduce || !('IntersectionObserver' in window)) {
      seal.classList.add('is-in');
    } else {
      var sealIO = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) return;
          seal.classList.add('is-in');
          sealIO.disconnect();
        });
      }, { threshold: 0.35 });
      sealIO.observe(sealWrap);
    }

    /* 1.2 左侧藤蔓：贴着文章卡片内边距向上/下攀爬，随阅读进度生长 */
    var vine = document.createElement('div');
    vine.className = 'nat-vine';
    vine.setAttribute('aria-hidden', 'true');
    vine.innerHTML =
      '<svg class="nat-vine-stem" viewBox="0 0 24 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">' +
        '<path pathLength="1" d="M11 0 C 4 90, 19 170, 11 250 C 3 330, 20 410, 12 490 C 4 570, 19 650, 11 730 C 4 800, 18 880, 12 1000"/>' +
      '</svg>';
    article.insertBefore(vine, article.firstChild);

    var leaves = [];
    var leafPlan = [
      [8, 'r', 26], [16, 'l', 22], [25, 'r', 30], [34, 'l', -24], [43, 'r', 24],
      [52, 'l', 28], [61, 'r', -20], [70, 'l', 22], [79, 'r', 30], [88, 'l', -26], [95, 'r', 20]
    ];
    leafPlan.forEach(function (item) {
      var leaf = document.createElement('span');
      leaf.className = 'nat-leaf nat-leaf--' + item[1];
      leaf.style.top = item[0] + '%';
      leaf.style.setProperty('--rot', item[2] + 'deg');
      leaf.setAttribute('aria-hidden', 'true');
      vine.appendChild(leaf);
      leaves.push({ el: leaf, at: item[0] / 100 });
    });
    var budPlan = [[21, 12], [47, 68], [75, 40]];
    budPlan.forEach(function (item) {
      var bud = document.createElement('span');
      bud.className = 'nat-bud';
      bud.style.top = item[0] + '%';
      bud.style.left = item[1] + '%';
      bud.setAttribute('aria-hidden', 'true');
      vine.appendChild(bud);
      leaves.push({ el: bud, at: item[0] / 100 });
    });

    var stem = vine.querySelector('.nat-vine-stem path');
    if (reduce) {
      if (stem) stem.style.strokeDashoffset = '0';
      leaves.forEach(function (item) { item.el.classList.add('is-in'); });
    } else if (stem) {
      var ticking = false;
      var updateVine = function () {
        ticking = false;
        if (document.hidden) return;
        if (window.innerWidth <= 899) return; // 窄屏侧藤已由 CSS 隐藏，避免无意义计算
        var rect = article.getBoundingClientRect();
        var vh = window.innerHeight || 800;
        var articleTop = rect.top + (window.scrollY || 0);
        var doc = document.documentElement;
        var maxScroll = Math.max(1, doc.scrollHeight - vh);
        // 文章进入视口 60% 处开始生长，读到文章末尾（或页面底部）时刚好长满
        var start = Math.max(0, articleTop - vh * 0.6);
        var end = Math.min(maxScroll, articleTop + rect.height - vh * 0.6);
        if (end <= start) end = Math.min(maxScroll, start + 1);
        var p = Math.max(0, Math.min(1, ((window.scrollY || 0) - start) / (end - start)));
        stem.style.strokeDashoffset = (1 - p).toFixed(3);
        leaves.forEach(function (item) {
          if (p >= item.at * 0.97 && !item.el.classList.contains('is-in')) item.el.classList.add('is-in');
        });
      };
      var onScroll = function () {
        if (ticking) return;
        ticking = true;
        window.requestAnimationFrame(updateVine);
      };
      window.addEventListener('scroll', onScroll, { passive: true });
      window.addEventListener('resize', onScroll, { passive: true });
      document.addEventListener('visibilitychange', function () { if (!document.hidden) onScroll(); });
      updateVine();
    }

    /* 1.3 窄屏文章顶部的一小枝藤蔓：进入视口播一次生长 */
    var sprig = document.createElement('div');
    sprig.className = 'nat-vine-inline';
    sprig.setAttribute('aria-hidden', 'true');
    sprig.innerHTML =
      '<svg viewBox="0 0 220 42" fill="none" aria-hidden="true" focusable="false">' +
        '<path class="nat-sprig-stem" pathLength="1" d="M4 30 C 42 10, 80 36, 116 22 C 150 9, 184 26, 214 16"/>' +
        '<g class="nat-sprig-leaf" style="--d:.12s"><path d="M50 22 C 55 11, 67 10, 74 16 C 67 23, 56 25, 50 22 Z"/></g>' +
        '<g class="nat-sprig-leaf" style="--d:.3s"><path d="M86 24 C 90 34, 101 37, 108 31 C 102 24, 92 21, 86 24 Z"/></g>' +
        '<g class="nat-sprig-leaf" style="--d:.48s"><path d="M124 18 C 129 8, 140 7, 146 13 C 140 20, 130 22, 124 18 Z"/></g>' +
        '<g class="nat-sprig-leaf" style="--d:.66s"><path d="M162 16 C 167 6, 179 6, 185 12 C 178 18, 168 20, 162 16 Z"/></g>' +
      '</svg>';
    article.insertBefore(sprig, content);
    if (reduce || !('IntersectionObserver' in window)) {
      sprig.classList.add('is-grown');
    } else {
      var sprigIO = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) return;
          sprig.classList.add('is-grown');
          sprigIO.disconnect();
        });
      }, { threshold: 0.4 });
      sprigIO.observe(sprig);
    }
  }

  /* ---------- 2) 简约靛蓝：标题字距收拢入场 ---------- */
  function initMinimal() {
    if (slug !== 'minimal' || reduce) return;
    var titles = document.querySelectorAll('.page-title, .sec-head h2');
    if (!titles.length) return;
    if (!('IntersectionObserver' in window)) {
      each(titles, function (el) { el.classList.add('min-title-in'); });
      return;
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        en.target.classList.add('min-title-in');
        io.unobserve(en.target);
      });
    }, { threshold: 0.5 });
    each(titles, function (el) { io.observe(el); });
  }

  /* ---------- 3) 安和卡片：聚光跟随 + 封面加载微光 ---------- */
  function initAnzhi() {
    if (slug !== 'anzhi-card') return;

    // 3.1 光标聚光：写入 --mx / --my 百分比，由 CSS 径向渐变承接
    if (hoverFine && !reduce) {
      var spotSel = '.az-post-card, .az-widget, .nav-card, .az-index-card';
      document.addEventListener('pointermove', function (ev) {
        var t = ev.target;
        var el = t && t.closest ? t.closest(spotSel) : null;
        if (!el) return;
        var r = el.getBoundingClientRect();
        if (!r.width || !r.height) return;
        el.style.setProperty('--mx', (((ev.clientX - r.left) / r.width) * 100).toFixed(1) + '%');
        el.style.setProperty('--my', (((ev.clientY - r.top) / r.height) * 100).toFixed(1) + '%');
      }, { passive: true });
    }

    // 3.2 封面加载微光：未加载完成的封面显示扫光，加载完淡入
    var imgs = document.querySelectorAll('.az-post-cover img, .az-article-cover img, .az-hero-cover img');
    each(imgs, function (img) {
      if (img.complete) return;
      var box = img.parentElement;
      if (!box) return;
      box.classList.add('is-img-loading');
      var clear = function () {
        box.classList.remove('is-img-loading');
        img.removeEventListener('load', clear);
        img.removeEventListener('error', clear);
      };
      img.addEventListener('load', clear);
      img.addEventListener('error', clear);
    });
  }

  onReady(function () {
    safe(initNaturalist);
    safe(initMinimal);
    safe(initAnzhi);
  });
})();
