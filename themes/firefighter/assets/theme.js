/* ==========================================================
   烈火消防 FIRETECH · 主题动态层（NERV 应急作战终端）
   对齐参考稿 eva-fire-interceptor.html 的交互状态：
     1) A.T.力场六边形网格（canvas，随鼠标泛红）
     2) NERV 警报横幅 + 暴走模式 THE BEAST 切换
     3) 遥测矩阵（电源倒计时 + 同步率波形）
     4) MAGI 三体表决灯（悬停分类/标签时点亮）
     5) 文章卡片 EPISODE 副标题条
     6) EJECT 弹射脉冲（配合骨架已有 .back-to-top）
     7) 滚动渐现 IntersectionObserver

   设计原则：渐进增强，零功能依赖，响应式明暗切换。
   - 所有元素通过 JS 创建并追加，不修改/替换任何既有 DOM；
   - 任何一步失败都 try/catch 静默降级，不影响页面原有功能；
   - 尊重 prefers-reduced-motion；
   - 【关键】氛围层（力场网格 / 警报条 / 遥测 / 弹射）在「白天 + 黑夜」
     两种模式下都正常显示，仅配色随 data-theme 实时切换；
     页面加载时按当前模式注入，模式切换后通过 MutationObserver
     实时刷新，无需刷新首页即可恢复/切换动态效果。
   ========================================================== */
(function () {
  'use strict';

  var root = document.documentElement;
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var isLight = function () {
    return root.getAttribute('data-theme') === 'light';
  };
  // 氛围层配色随明暗实时取「是否白天」，不再依赖初始化那一刻的静态判断
  var currentDecor = function () { return isLight() ? 'light' : 'dark'; };

  /* ---------- 1) A.T.力场六边形网格 ----------
     两种模式都绘制；白天用更淡的红，黑夜用亮红。 */
  var atField = { canvas: null, ctx: null, mouse: { x: -9999, y: -9999 }, hexR: 24, running: false };

  function initAtField() {
    if (reduceMotion) return;
    var canvas = document.createElement('canvas');
    canvas.id = 'atFieldCanvas';
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;z-index:0;pointer-events:none;';
    document.body.insertBefore(canvas, document.body.firstChild);
    var ctx = canvas.getContext && canvas.getContext('2d');
    if (!ctx) return;
    atField.canvas = canvas;
    atField.ctx = ctx;
    atField.running = true;

    function resize() {
      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      canvas.width = Math.floor(window.innerWidth * dpr);
      canvas.height = Math.floor(window.innerHeight * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    resize();
    window.addEventListener('resize', function () { resize(); requestDraw(); }, { passive: true });
    // 只在精确指针（鼠标/触控板）设备上追踪热区：触屏滚动时若每次 touchmove 都重绘整屏六边形，
    // 低端手机会明显掉帧耗电；触屏保留一张静态网格即可。
    var fineHover = !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
    if (fineHover) {
      window.addEventListener('mousemove', function (e) {
        atField.mouse.x = e.clientX; atField.mouse.y = e.clientY;
        requestDraw();
      }, { passive: true });
    }

    function hex(cx, cy, r, hot, alpha, light) {
      ctx.beginPath();
      for (var i = 0; i < 6; i++) {
        var a = (Math.PI / 3) * i - Math.PI / 6;
        var px = cx + r * Math.cos(a), py = cy + r * Math.sin(a);
        if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
      }
      ctx.closePath();
      var base, hotC;
      if (light) { base = 'rgba(120,14,22,'; hotC = 'rgba(215,25,32,'; }
      else { base = 'rgba(120,14,22,'; hotC = 'rgba(255,42,56,'; }
      ctx.strokeStyle = hot ? hotC + alpha.toFixed(3) + ')' : base + '.12)';
      ctx.lineWidth = hot ? 1.2 : .65;
      ctx.stroke();
    }

    // 仅在需要时重绘（鼠标/触摸移动、窗口变化、切回前台、明暗切换），
    // 不再每帧空转 requestAnimationFrame，避免移动端与后台持续耗电。
    var rafId = 0;
    function requestDraw() {
      if (rafId) return;
      rafId = requestAnimationFrame(function () { rafId = 0; draw(); });
    }

    function draw() {
      if (document.hidden) return;
      var light = isLight();
      // 白天整体透明度更低，避免干扰阅读
      canvas.style.opacity = light ? '.28' : '.5';
      var w = window.innerWidth, h = window.innerHeight;
      ctx.clearRect(0, 0, w, h);
      var hexR = atField.hexR;
      var dx = hexR * Math.sqrt(3), dy = hexR * 1.5;
      var cols = Math.ceil(w / dx) + 2, rows = Math.ceil(h / dy) + 2;
      var radius = 150;
      for (var row = -1; row < rows; row++) {
        for (var col = -1; col < cols; col++) {
          var cx = col * dx + (row % 2 !== 0 ? dx * .5 : 0);
          var cy = row * dy;
          var d = Math.hypot(cx - atField.mouse.x, cy - atField.mouse.y);
          if (d < radius) hex(cx, cy, hexR - 1.5, true, (1 - d / radius) * .85, light);
          else hex(cx, cy, hexR - 1.5, false, .12, light);
        }
      }
    }
    atField.redraw = requestDraw;
    document.addEventListener('visibilitychange', function () { if (!document.hidden) requestDraw(); });
    requestDraw();
  }

  /* ---------- 2) NERV 警报横幅 + 暴走模式 ---------- */
  function initAlertBar() {
    var header = document.querySelector('.site-header');
    if (!header || document.querySelector('.nerv-alert-bar')) return;

    var bar = document.createElement('div');
    bar.className = 'nerv-alert-bar';
    bar.innerHTML =
      '<div class="nerv-alert-inner">' +
        '<span class="alert-pulse"><span class="alert-dot"></span>EMERGENCY // 第壱種警戒態勢 // PATTERN: CRIMSON-02</span>' +
        '<div class="nerv-alert-right">' +
          '<span class="alert-code">NERV HEAVY RESCUE // TERMINAL ONLINE</span>' +
          '<button type="button" class="beast-toggle" aria-pressed="false">[ LIMITER: LOCKED ]</button>' +
        '</div>' +
      '</div>';
    document.body.insertBefore(bar, document.body.firstChild);

    var btn = bar.querySelector('.beast-toggle');
    if (btn) {
      btn.addEventListener('click', function () {
        var on = document.body.classList.toggle('beast-mode');
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.textContent = on ? '[ CODE: THE BEAST // 暴走中 ]' : '[ LIMITER: LOCKED ]';
      });
    }
  }

  /* ---------- 3) 遥测矩阵（电源倒计时 + 同步率波形） ---------- */
  function initTelemetry() {
    if (reduceMotion) return;
    var copy = document.querySelector('.hero-copy') || document.querySelector('.cover-text');
    var stats = copy && copy.querySelector('.stats');
    if (!copy || !stats) return;

    var strip = document.createElement('div');
    strip.className = 'telemetry-strip';
    strip.innerHTML =
      '<div class="tele-box"><span>INTERNAL PWR</span><strong id="ftPwr">04:59:99</strong></div>' +
      '<div class="tele-box"><span>SYNC HARMONIC</span>' +
        '<svg id="ftWave" viewBox="0 0 78 18" aria-hidden="true" style="width:78px;height:18px;display:block">' +
          '<path d="M0 9 Q 10 2, 19 9 T 39 9 T 59 9 T 78 9" fill="none" stroke="#ff2a38" stroke-width="1.5"/>' +
        '</svg><strong id="ftSync">98.4%</strong></div>';
    copy.insertBefore(strip, stats);

    var pwr = strip.querySelector('#ftPwr');
    var wave = strip.querySelector('#ftWave path');
    var sync = strip.querySelector('#ftSync');
    var cs = 29999, phase = 0;
    var pad = function (n) { return n < 10 ? '0' + n : '' + n; };

    // 切到后台或遥测条滚出视口时暂停计数与波形绘制
    var onScreen = true;
    if ('IntersectionObserver' in window) {
      var stripIO = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) { onScreen = en.isIntersecting; });
      }, { threshold: 0 });
      stripIO.observe(strip);
    }

    if (pwr) setInterval(function () {
      if (document.hidden || !onScreen) return;
      cs -= 5; if (cs < 0) cs = 29999;
      var s = Math.floor(cs / 100), c = cs % 100;
      pwr.textContent = pad(Math.floor(s / 60)) + ':' + pad(s % 60) + ':' + pad(c);
    }, 50);

    if (wave) setInterval(function () {
      if (document.hidden || !onScreen) return;
      phase += .35;
      var beast = document.body.classList.contains('beast-mode');
      var amp = beast ? 7.5 : 4.5;
      var d = 'M0 9';
      for (var x = 0; x <= 78; x += 6) d += ' L' + x + ' ' + (9 + Math.sin(x * .14 + phase) * amp).toFixed(1);
      wave.setAttribute('d', d);
      // 白天用深红，黑夜用亮红（随模式实时取）
      wave.setAttribute('stroke', beast ? (isLight() ? '#c21720' : '#ff4754') : (isLight() ? '#c21720' : '#ff2a38'));
      if (sync) sync.textContent = beast ? '400.0%' : '98.4%';
    }, 60);
  }

  /* ---------- 4) MAGI 三体表决灯 ---------- */
  function initMagi() {
    var widget = document.querySelector('.toc-widget');
    var list = widget && widget.querySelector('.cat-list');
    if (!widget || !list || widget.querySelector('.magi-bar')) return;
    var bar = document.createElement('div');
    bar.className = 'magi-bar';
    bar.innerHTML =
      '<div class="magi-node is-lit">MELCHIOR·1</div>' +
      '<div class="magi-node is-lit">BALTHASAR·2</div>' +
      '<div class="magi-node is-lit">CASPER·3</div>';
    widget.insertBefore(bar, list);

    var nodes = bar.querySelectorAll('.magi-node');
    var links = document.querySelectorAll('.cat-list a, .tag-cloud a, .side-links a');
    Array.prototype.forEach.call(links, function (link, i) {
      link.addEventListener('mouseenter', function () {
        var n = nodes[i % nodes.length];
        if (!n) return;
        n.classList.remove('is-lit');
        void n.offsetWidth;
        n.classList.add('is-lit');
      });
    });
  }

  /* ---------- 5) 文章卡片 EPISODE 副标题条 ---------- */
  function initEpisode() {
    var cards = document.querySelectorAll('.post-card');
    Array.prototype.forEach.call(cards, function (card, i) {
      var body = card.querySelector('.post-body');
      if (!body || body.querySelector('.ep-strip')) return;
      var strip = document.createElement('span');
      strip.className = 'ep-strip';
      strip.textContent = 'EPISODE:' + pad2(i + 1) + ' // TACTICAL ARCHIVE';
      body.insertBefore(strip, body.firstChild);
    });
  }
  /* ---------- 5.1 文章 / 网址卡片：HUD 目标锁定角 + 扫描线 ---------- */
  function initLock() {
    var cards = document.querySelectorAll('.post-card, .nav-card');
    Array.prototype.forEach.call(cards, function (card) {
      if (card.querySelector('.ft-lock')) return;
      var lock = document.createElement('span');
      lock.className = 'ft-lock';
      lock.setAttribute('aria-hidden', 'true');
      card.appendChild(lock);
    });
  }

  function pad2(n) { return n < 10 ? '0' + n : '' + n; }

  /* ---------- 6) EJECT 弹射脉冲（配合骨架已有按钮） ---------- */
  function initEject() {
    if (reduceMotion) return;
    var flash = document.createElement('div');
    flash.className = 'eject-flash';
    flash.setAttribute('aria-hidden', 'true');
    document.body.appendChild(flash);

    document.addEventListener('click', function (e) {
      var t = e.target;
      var btn = t && t.closest && t.closest('.back-to-top');
      if (!btn) return;
      document.body.classList.add('is-ejecting');
      setTimeout(function () { document.body.classList.remove('is-ejecting'); }, 450);
    });
  }

  /* ---------- 7) 滚动渐现 ---------- */
  function initReveal() {
    if (reduceMotion) return;
    var els = document.querySelectorAll('.post-card, .nav-card, .card-widget, .toc-widget');
    if (!('IntersectionObserver' in window)) return;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('reveal', 'is-in'); io.unobserve(en.target); }
      });
    }, { threshold: .08 });
    Array.prototype.forEach.call(els, function (el) { io.observe(el); });
  }

  /* ---------- 安全启动：每步独立 try/catch ---------- */
  function safe(fn) {
    try { fn(); } catch (e) { /* 静默降级，不影响页面功能 */ }
  }
  function boot() {
    safe(initAtField);
    safe(initAlertBar);
    safe(initTelemetry);
    safe(initMagi);
    safe(initEpisode);
    safe(initLock);
    safe(initEject);
    safe(initReveal);
  }

  /* ---------- 响应式明暗切换：监听 data-theme 变化，实时刷新氛围层 ----------
     主题氛围层（力场/警报条/遥测/弹射）两种模式都保留；
     切换模式时，CSS 令牌层自动接管颜色，此处仅同步 canvas 透明度与波形颜色，
     这些已由 render / setInterval 内部每次读取 isLight() 实时刷新，无需重建 DOM。
     保留 MutationObserver 以便未来扩展（如挂载/卸载氛围层），并确保首次进入
     白天模式时氛围层也已被注入（不再因初始 isLight 而跳过）。 */
  function watchTheme() {
    if (typeof MutationObserver === 'undefined') return;
    var mo = new MutationObserver(function () {
      // 颜色/透明度已在渲染循环内实时读取，无需额外处理；
      // 此处留作状态同步钩子，保证切换后立即触发一次重绘。
      if (atField.canvas) {
        atField.canvas.style.opacity = isLight() ? '.28' : '.5';
        if (typeof atField.redraw === 'function') atField.redraw();
      }
    });
    mo.observe(root, { attributes: true, attributeFilter: ['data-theme'] });
  }

  function start() {
    boot();
    watchTheme();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
