/**
 * 烟雨江南 · 主题动效（无第三方依赖）
 *
 * 与其它主题保持同一扩展方式：本文件由主题 footer.php 在 main.js /
 * theme-fx.js 之后引入，渐进增强、全部静默降级：
 *   1) 首页水墨雾层的轻微视差滚动（桌面精确指针/非减弱动效才启用）
 *   2) 文章末尾朱砂闲章：滚到文末时轻轻“盖”下
 *   3) 页眉落雨画布：雨滴分远近两层下落，近层触底泛起细小涟漪；
 *      离开视口/切到后台自动暂停，减弱动效不启动
 * 背景雾气的漂移、湿雾带与雨丝由 theme.css 的 CSS 动画完成；
 * 页面切到后台暂停循环动画沿用全局 theme-fx.js 的 html.fx-hidden。
 */
(function () {
  'use strict';

  var reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  var finePointer = !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);

  function safe(fn) {
    try { fn(); } catch (e) { /* 静默降级，不影响页面功能 */ }
  }
  function onReady(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  /* 1) 首页雾层视差：只移动 .jn-sky（装饰层），页面滚出首屏后停止计算 */
  function initHeroParallax() {
    var hero = document.querySelector('.jn-hero-wrap');
    var sky = hero && hero.querySelector('.jn-sky');
    if (!hero || !sky || reduce || !finePointer) return;

    var mobileMQ = window.matchMedia ? window.matchMedia('(max-width: 900px)') : null;
    var ticking = false;
    var lastY = -1;

    function update() {
      ticking = false;
      if (document.hidden) return;
      if (mobileMQ && mobileMQ.matches) {
        if (lastY !== 0) { sky.style.transform = ''; lastY = 0; }
        return;
      }
      var y = window.scrollY || window.pageYOffset || 0;
      var limit = hero.offsetHeight + 160;
      if (y > limit) {
        if (lastY !== 0) { sky.style.transform = 'translate3d(0,0,0)'; lastY = 0; }
        return;
      }
      if (y === lastY) return;
      lastY = y;
      sky.style.transform = 'translate3d(0,' + (y * 0.16).toFixed(1) + 'px,0)';
    }

    function onScroll() {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(update);
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) onScroll();
    });
    update();
  }

  /* 2) 文章末尾闲章：文字来自 <body data-jn-seal="…">，无配置则不显示 */
  function initColophonSeal() {
    var article = document.querySelector('.article');
    var text = (document.body.getAttribute('data-jn-seal') || '').replace(/\s+/g, '');
    if (!article || !text) return;

    var chars = Array.prototype.slice.call(text).slice(0, 2);
    var wrap = document.createElement('div');
    wrap.className = 'jn-colophon';
    wrap.setAttribute('aria-hidden', 'true');

    var line = document.createElement('span');
    line.className = 'jn-colophon-line';
    wrap.appendChild(line);

    var seal = document.createElement('span');
    seal.className = 'jn-seal';
    chars.forEach(function (ch) {
      var i = document.createElement('i');
      i.textContent = ch;
      seal.appendChild(i);
    });
    wrap.appendChild(seal);

    // 插在标签/正文之后、评论区之前
    article.appendChild(wrap);

    if (reduce || !('IntersectionObserver' in window)) {
      seal.classList.add('is-in');
      return;
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        seal.classList.add('is-in');
        io.disconnect();
      });
    }, { threshold: 0.35 });
    io.observe(wrap);
  }

  /* 3) 页眉落雨：一张 canvas 画远/近两层雨滴 + 水面涟漪（无第三方依赖） */
  function initRainCanvas() {
    var canvas = document.querySelector('.jn-rain-canvas');
    if (!canvas || reduce) return;
    var ctx = canvas.getContext && canvas.getContext('2d', { alpha: true });
    var sky = canvas.parentNode;
    var hero = sky && sky.parentNode;
    if (!ctx || !hero || !hero.classList || !hero.classList.contains('jn-hero-wrap')) return;

    var W = 0, H = 0, dpr = 1, rgb = '95, 130, 125';
    var drops = [], ripples = [];
    var raf = 0, last = 0, running = false, inView = true;
    var allowRipples = !!hero.querySelector('.jn-hero-grid');
    var MAX_RIPPLES = 8;

    function parseRgb(str) {
      var m = /rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)/i.exec(str || '');
      return m ? Math.round(+m[1]) + ', ' + Math.round(+m[2]) + ', ' + Math.round(+m[3]) : rgb;
    }
    function refreshInk() {
      try { rgb = parseRgb(window.getComputedStyle(canvas).color); } catch (e) {}
    }

    function buildDrops() {
      var count = Math.round((W * H) / 7000);
      count = Math.max(12, Math.min(84, count));
      if (W <= 640) count = Math.max(12, Math.round(count * 0.72));
      drops = [];
      for (var i = 0; i < count; i++) {
        var near = Math.random() < 0.36;
        drops.push({
          x: Math.random() * (W + 80) - 40,
          y: 0.1 * H + Math.random() * 0.8 * H,
          len: near ? 13 + Math.random() * 16 : 7 + Math.random() * 8,
          spd: near ? 500 + Math.random() * 260 : 250 + Math.random() * 170,
          slope: -(0.16 + Math.random() * 0.09), /* 与静态雨丝同向：略向左斜落 */
          alpha: near ? 0.34 + Math.random() * 0.22 : 0.12 + Math.random() * 0.14,
          near: near,
          w: near ? 1.3 : 1
        });
      }
    }

    function spawnRipple(x, y) {
      if (ripples.length >= MAX_RIPPLES) return;
      ripples.push({ x: x, y: y, r0: 1.5, r1: 9 + Math.random() * 12, t: 0, dur: 1.1 + Math.random() * 0.8 });
    }

    /* dt 秒；可见区域约在画布 10%~90%（.jn-sky 比页眉四周各多出 10%/4% 供视差） */
    function draw(dt) {
      ctx.clearRect(0, 0, W, H);
      ctx.lineCap = 'round';
      ctx.strokeStyle = 'rgb(' + rgb + ')';
      var i, d, p, k, ease, rad;

      /* 3.1 涟漪：扁椭圆向外淡出，像雨点落在水面 */
      ctx.lineWidth = 1;
      for (i = ripples.length - 1; i >= 0; i--) {
        p = ripples[i];
        p.t += dt;
        k = p.t / p.dur;
        if (k >= 1) { ripples.splice(i, 1); continue; }
        ease = 1 - (1 - k) * (1 - k);
        rad = p.r0 + (p.r1 - p.r0) * ease;
        ctx.globalAlpha = (1 - k) * 0.26;
        ctx.beginPath();
        if (ctx.ellipse) ctx.ellipse(p.x, p.y, rad, rad * 0.3, 0, 0, Math.PI * 2);
        else ctx.arc(p.x, p.y, rad, 0, Math.PI * 2);
        ctx.stroke();
      }

      /* 3.2 雨滴：与静态雨丝同向（略向左斜落），远层细淡慢、近层略粗亮快 */
      var topY = 0.1 * H, bottomY = 0.9 * H;
      for (i = 0; i < drops.length; i++) {
        d = drops[i];
        d.y += d.spd * dt;
        d.x += d.spd * d.slope * dt;
        if (d.y > bottomY + 4) {
          if (allowRipples && d.near && d.x > W * 0.06 && d.x < W * 0.94 && Math.random() < 0.3) {
            spawnRipple(d.x, bottomY - 4 - Math.random() * 16);
          }
          d.y = topY - d.len - Math.random() * (H * 0.22);
          d.x = Math.random() * (W + 120) - 40;
          continue;
        }
        if (d.x < -30) d.x = W + 24;
        ctx.globalAlpha = d.alpha;
        ctx.lineWidth = d.w;
        ctx.beginPath();
        ctx.moveTo(d.x - d.len * d.slope, d.y - d.len);
        ctx.lineTo(d.x, d.y);
        ctx.stroke();
      }
      ctx.globalAlpha = 1;
    }

    function frame(ts) {
      if (!running) return;
      if (!last) last = ts;
      var dt = (ts - last) / 1000;
      last = ts;
      if (dt > 0.05) dt = 0.05; /* 后台恢复或掉帧时不让雨滴瞬移 */
      draw(dt);
      raf = window.requestAnimationFrame(frame);
    }

    function start() {
      if (running || reduce || document.hidden || !inView) return;
      running = true;
      last = 0;
      raf = window.requestAnimationFrame(frame);
    }
    function stop() {
      running = false;
      if (raf) { window.cancelAnimationFrame(raf); raf = 0; }
    }

    function resize() {
      var w = canvas.clientWidth || 0;
      var h = canvas.clientHeight || 0;
      if (!w || !h) return;
      dpr = Math.min(window.devicePixelRatio || 1, 2);
      W = w;
      H = h;
      canvas.width = Math.round(w * dpr);
      canvas.height = Math.round(h * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      refreshInk();
      buildDrops();
      if (running) draw(0);
    }

    resize();

    var resizeTimer = 0;
    function onResize() {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(resize, 140);
    }
    window.addEventListener('resize', onResize, { passive: true });
    window.addEventListener('orientationchange', onResize, { passive: true });

    /* 滚出页眉即停表，只为可见区域消耗帧 */
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          inView = en.isIntersecting;
          if (inView) start(); else stop();
        });
      }, { threshold: 0.01 });
      io.observe(hero);
    }

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) stop(); else start();
    });

    /* 手动切换明暗或系统配色变化时，雨滴颜色跟着当前墨色走 */
    if (window.MutationObserver) {
      try {
        new MutationObserver(refreshInk).observe(document.documentElement, {
          attributes: true,
          attributeFilter: ['data-theme']
        });
      } catch (e) { /* 静默降级 */ }
    }
    if (window.matchMedia) {
      var schemeMQ = window.matchMedia('(prefers-color-scheme: dark)');
      if (schemeMQ.addEventListener) schemeMQ.addEventListener('change', refreshInk);
      else if (schemeMQ.addListener) schemeMQ.addListener(refreshInk);
    }

    start();
  }

  onReady(function () {
    safe(initHeroParallax);
    safe(initColophonSeal);
    safe(initRainCanvas);
  });
})();
