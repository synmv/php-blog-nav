/* 天使圣裁 · 氛围动效：圣光微尘 + 白羽飘落（同 Canvas，angel 羽毛层融合）+ 入龛仪式 + 圣环视差/光柱滚动视差 + 文末圣裁印 + 页脚圣徽点亮
 * 降级：prefers-reduced-motion 关闭一切动态与 canvas；离屏 / 后台标签页自动暂停 rAF；DPR 上限 2。 */
(function () {
  'use strict';

  var reduceMq = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var fineMq = window.matchMedia ? window.matchMedia('(hover: hover) and (pointer: fine)') : null;
  function isReduced() { return !!(reduceMq && reduceMq.matches); }

  /* ---------- 1. 圣龛入龛仪式（一次性 CSS 类触发，无 JS / 减弱动效时直接呈现完整终态） ---------- */
  var stage = document.querySelector('.sj-frame-stage');
  if (stage && !isReduced()) {
    window.requestAnimationFrame(function () {
      window.requestAnimationFrame(function () {
        stage.classList.add('sj-rite');
        window.setTimeout(function () { stage.classList.remove('sj-rite'); }, 2600);
      });
    });
  }

  /* ---------- 2. 首屏圣环与画框轻微反向视差（仅精确指针，CSS transition 平滑） ---------- */
  var heroWrap = document.querySelector('.sj-hero-wrap');
  if (heroWrap && stage && fineMq && fineMq.matches) {
    heroWrap.addEventListener('pointermove', function (ev) {
      if (isReduced() || (fineMq && !fineMq.matches)) return;
      var r = heroWrap.getBoundingClientRect();
      if (!r.width || !r.height) return;
      var nx = (ev.clientX - r.left) / r.width - 0.5;
      var ny = (ev.clientY - r.top) / r.height - 0.5;
      stage.style.setProperty('--sj-hx', (nx * 10).toFixed(2) + 'px');
      stage.style.setProperty('--sj-hy', (ny * 8).toFixed(2) + 'px');
      stage.style.setProperty('--sj-fx', (nx * -6).toFixed(2) + 'px');
      stage.style.setProperty('--sj-fy', (ny * -4.5).toFixed(2) + 'px');
    }, { passive: true });
    heroWrap.addEventListener('pointerleave', function () {
      stage.style.removeProperty('--sj-hx');
      stage.style.removeProperty('--sj-hy');
      stage.style.removeProperty('--sj-fx');
      stage.style.removeProperty('--sj-fy');
    }, { passive: true });
  }

  /* ---------- 3. 页脚圣徽滚入视野点亮一次 ---------- */
  var emblem = document.querySelector('.sj-footer-emblem');
  if (emblem && !isReduced() && 'IntersectionObserver' in window) {
    try {
      var emblemIo = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting) {
            emblem.classList.add('is-lit');
            emblemIo.disconnect();
          }
        });
      }, { threshold: 0.4 });
      emblemIo.observe(emblem);
    } catch (e) {}
  }


  /* ---------- 3.5 文末圣裁印（angel 荆棘光环印记 → seraph 十字星芒环+羽翼，朱红字） ---------- */
  (function initSeal() {
    var article = document.querySelector('.article');
    var text = (document.body.getAttribute('data-sj-seal') || '').replace(/\s+/g, '');
    if (!article || !text) return;
    var chars = Array.prototype.slice.call(text).slice(0, 2);
    var wrap = document.createElement('div');
    wrap.className = 'sj-colophon';
    wrap.setAttribute('aria-hidden', 'true');
    var line = document.createElement('span');
    line.className = 'sj-colophon-line';
    wrap.appendChild(line);
    var seal = document.createElement('span');
    seal.className = 'sj-seal';
    seal.innerHTML = '<svg viewBox="0 0 140 72" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-linecap="round"><path class="sj-seal-wing" d="M56 44 C40 32 24 30 8 38 C22 40 30 44 34 50 C26 50 18 52 12 56 C28 58 44 56 56 52 Z"/><path class="sj-seal-wing" d="M84 44 C100 32 116 30 132 38 C118 40 110 44 106 50 C114 50 122 52 128 56 C112 58 96 56 84 52 Z"/></g><g class="sj-seal-halo" fill="none" stroke="currentColor" stroke-linecap="round"><circle cx="70" cy="30" r="16" stroke-width="1.4"/><circle cx="70" cy="30" r="13.2" stroke-width="0.7" opacity=".55"/><path d="M70 6v10M64 11h12M70 44v10M64 49h12M46 30h10M51 24v12M84 30h10M89 24v12" stroke-width="1.3"/><path d="M53 13l7 7M87 13l-7 7M53 47l7-7M87 47l-7-7" stroke-width="1"/></g></svg>';
    var label = document.createElement('span');
    label.className = 'sj-seal-text';
    label.textContent = chars.join('');
    seal.appendChild(label);
    wrap.appendChild(seal);
    var line2 = document.createElement('span');
    line2.className = 'sj-colophon-line sj-colophon-line--r';
    wrap.appendChild(line2);
    article.appendChild(wrap);
    if (isReduced() || !('IntersectionObserver' in window)) { seal.classList.add('is-in'); return; }
    try {
      var sealIo = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) return;
          seal.classList.add('is-in');
          sealIo.disconnect();
        });
      }, { threshold: 0.35 });
      sealIo.observe(wrap);
    } catch (e) { seal.classList.add('is-in'); }
  })();

  /* ---------- 3.6 光柱滚动视差（angel .aj-sky 视差 → seraph .sj-rays，精确指针） ---------- */
  (function initRayParallax() {
    var rays = document.querySelector('.sj-rays');
    if (!rays || !heroWrap || isReduced() || !(fineMq && fineMq.matches)) return;
    var ticking = false, lastY = -1;
    function update() {
      ticking = false;
      if (document.hidden || isReduced()) return;
      var y = window.scrollY || 0;
      if (y > heroWrap.offsetHeight + 160) {
        if (lastY !== 0) { rays.style.transform = ''; lastY = 0; }
        return;
      }
      if (y === lastY) return;
      lastY = y;
      rays.style.transform = 'translate3d(0,' + (y * 0.12).toFixed(1) + 'px,0)';
    }
    function onScroll() { if (!ticking) { ticking = true; window.requestAnimationFrame(update); } }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
    update();
  })();

  /* ---------- 4. 圣光微尘 + 白羽飘落 Canvas ---------- */
  var canvas = document.querySelector('.sj-motes-canvas');
  if (!canvas || !canvas.getContext) return;

  var wrap = canvas.parentElement ? canvas.parentElement.parentElement : canvas.parentElement;
  if (!wrap) wrap = canvas.parentElement;

  var ctx = canvas.getContext('2d');
  var particles = [];
  var feathers = [];
  var w = 0, h = 0, dpr = 1;
  var running = false, inView = true, rafId = 0, lastTs = 0;
  var featherTimer = 0.9; // 首片白羽约 0.9 秒后飘落（angel 羽毛层融合）
  var tint = { r: 178, g: 142, b: 78 };

  function hexToRgb(str) {
    var m = /^\s*#([0-9a-f]{6}|[0-9a-f]{3})\s*$/i.exec(str || '');
    if (!m) return null;
    var s = m[1];
    if (s.length === 3) s = s[0] + s[0] + s[1] + s[1] + s[2] + s[2];
    return { r: parseInt(s.slice(0, 2), 16), g: parseInt(s.slice(2, 4), 16), b: parseInt(s.slice(4, 6), 16) };
  }

  function readTint() {
    try {
      var cs = getComputedStyle(document.documentElement).getPropertyValue('--sj-brass');
      var rgb = hexToRgb(cs);
      if (rgb) tint = rgb;
    } catch (e) {}
  }

  function isDark() {
    var html = document.documentElement;
    var mode = html.getAttribute('data-theme');
    if (mode === 'dark') return true;
    if (mode === 'light') return false;
    return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  }

  function targetCount() {
    // 圣龛页眉细密、内页紧凑页眉稀疏；手机端数量减半
    var base = (w * h) / 36000;
    var cap = h > 260 ? 24 : 12; // 微尘退为辅助层，给羽毛让密度
    return Math.max(8, Math.min(cap, Math.round(base)));
  }

  function makeParticle(randY) {
    return {
      x: Math.random() * w,
      y: randY ? Math.random() * h : -8,
      r: 0.8 + Math.random() * 1.6,
      vy: 6 + Math.random() * 12,
      sway: 6 + Math.random() * 12,
      phase: Math.random() * Math.PI * 2,
      alpha: 0.14 + Math.random() * 0.22
    };
  }

  function makeFeather(randY) {
    var small = w < 520;
    return {
      x: w * (0.1 + Math.random() * 0.8),
      y: randY ? Math.random() * h * 0.45 : -28,
      size: (small ? 22 : 29) + Math.random() * (small ? 8 : 11),
      vy: 15 + Math.random() * 10,          // 每秒 15–25px，羽毛缓落
      sway: 16 + Math.random() * 18,
      freq: 0.9 + Math.random() * 0.6,
      phase: Math.random() * Math.PI * 2,
      baseRot: (Math.random() - 0.5) * 1.4,
      flip: Math.random() < 0.5 ? 1 : -1,
      alpha: small ? 0.72 : 0.84
    };
  }

  function drawFeather(f, dark) {
    ctx.save();
    ctx.translate(f.x, f.y);
    ctx.rotate(f.rot);
    var s = f.size / 30;
    ctx.scale(s * f.flip, s);
    // 羽瓣（左右略带不对称的细长贝塞尔羽片）
    ctx.beginPath();
    ctx.moveTo(0, -17);
    ctx.bezierCurveTo(8, -12, 9.5, 2, 3, 15);
    ctx.quadraticCurveTo(0.8, 17, 0, 18);
    ctx.quadraticCurveTo(-1.2, 17, -3.5, 14);
    ctx.bezierCurveTo(-8.5, 1, -6.5, -11, 0, -17);
    ctx.closePath();
    ctx.fillStyle = dark ? 'rgba(232, 214, 170, 0.58)' : 'rgba(253, 251, 245, 0.95)';
    if (dark) { ctx.shadowColor = 'rgba(212, 183, 124, 0.55)'; ctx.shadowBlur = 4; }
    ctx.fill();
    ctx.strokeStyle = dark ? 'rgba(212, 183, 124, 0.26)' : 'rgba(138, 118, 80, 0.36)';
    ctx.lineWidth = 0.8;
    ctx.stroke();
    // 羽轴与几道极淡羽枝纹
    ctx.beginPath();
    ctx.moveTo(0, -15);
    ctx.quadraticCurveTo(0.9, 0, 0, 21);
    ctx.moveTo(0, -4); ctx.lineTo(4.6, -7.5);
    ctx.moveTo(0, 2);  ctx.lineTo(4.4, -1.6);
    ctx.moveTo(0, -4); ctx.lineTo(-4.2, -7.8);
    ctx.moveTo(0, 2);  ctx.lineTo(-3.9, -1.8);
    ctx.strokeStyle = dark ? 'rgba(212, 183, 124, 0.44)' : 'rgba(150, 128, 86, 0.5)';
    ctx.lineWidth = 0.75;
    ctx.stroke();
    // angel 式羽枝：左右各三道斜枝，暗色淡金微光
    ctx.beginPath();
    for (var b = -2; b <= 2; b++) {
      var by = b * 5.2;
      ctx.moveTo(0, by); ctx.lineTo(4.8, by - 3.4);
      ctx.moveTo(0, by); ctx.lineTo(-4.4, by - 3.6);
    }
    ctx.globalAlpha *= 0.55;
    ctx.stroke();
    ctx.restore();
  }

  function resize() {
    var rect = (wrap || canvas).getBoundingClientRect();
    w = Math.max(1, Math.round(rect.width));
    h = Math.max(1, Math.round(rect.height));
    dpr = Math.min(2, window.devicePixelRatio || 1);
    canvas.width = Math.round(w * dpr);
    canvas.height = Math.round(h * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var n = targetCount();
    while (particles.length < n) particles.push(makeParticle(true));
    if (particles.length > n) particles.length = n;
    if (h < 260 && feathers.length) feathers.length = 0; // 紧凑内页页眉只留微尘
    if (h >= 300 && !feathers.length && !isReduced()) {
      var seed = w < 520 ? 2 : 3;
      for (var si = 0; si < seed; si++) feathers.push(makeFeather(true));
    }
    drawFrame(0);
  }

  function drawFrame(dt) {
    ctx.clearRect(0, 0, w, h);
    var dark = isDark();

    // 稀疏白羽层：首屏高度足够（≥300px）时偶发生成，场上最多 2 片
    if (dt > 0 && h >= 300) {
      featherTimer -= dt;
      if (featherTimer <= 0) {
        var maxFeathers = w < 520 ? 3 : 5;
        if (feathers.length < maxFeathers) feathers.push(makeFeather(false));
        featherTimer = 3.5 + Math.random() * 2.5; // 每 3.5–6 秒一片，场上最多 5 片（手机 3）
      }
    }

    for (var i = 0; i < particles.length; i++) {
      var p = particles[i];
      if (dt > 0) {
        p.y += p.vy * dt;
        p.phase += dt * 0.45;
        p.x += Math.sin(p.phase) * p.sway * dt;
        if (p.y > h + 8) particles[i] = p = makeParticle(false);
        if (p.x < -8) p.x = w + 6;
        if (p.x > w + 8) p.x = -6;
      }
      var a = p.alpha * (dark ? 1.5 : 1);
      var grad = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, p.r * 3);
      grad.addColorStop(0, 'rgba(' + tint.r + ',' + tint.g + ',' + tint.b + ',' + a.toFixed(3) + ')');
      grad.addColorStop(1, 'rgba(' + tint.r + ',' + tint.g + ',' + tint.b + ',0)');
      ctx.fillStyle = grad;
      ctx.beginPath();
      ctx.arc(p.x, p.y, p.r * 3, 0, Math.PI * 2);
      ctx.fill();
    }

    for (var j = feathers.length - 1; j >= 0; j--) {
      var f = feathers[j];
      if (dt > 0) {
        f.phase += dt * f.freq;
        f.y += f.vy * dt;
        f.x += Math.sin(f.phase) * f.sway * dt;
        f.rot = f.baseRot + Math.sin(f.phase * 0.85) * 0.42;
      }
      if (f.y > h + 26) { feathers.splice(j, 1); continue; }
      var fadeIn = Math.min(1, Math.max(0, (f.y + 28) / 45));
      var fadeOut = Math.min(1, Math.max(0, (h - f.y + 6) / 70));
      ctx.globalAlpha = f.alpha * fadeIn * fadeOut;
      drawFeather(f, dark);
      ctx.globalAlpha = 1;
    }
  }

  function tick(ts) {
    if (!running) return;
    var dt = lastTs ? Math.min(0.05, (ts - lastTs) / 1000) : 0;
    lastTs = ts;
    drawFrame(dt);
    if (running) rafId = window.requestAnimationFrame(tick);
  }

  function syncRun() {
    var should = inView && !document.hidden && !isReduced();
    if (should && !running) {
      running = true;
      lastTs = 0;
      rafId = window.requestAnimationFrame(tick);
    } else if (!should && running) {
      running = false;
      if (rafId) window.cancelAnimationFrame(rafId);
      rafId = 0;
    }
  }

  readTint();
  resize();
  if (isReduced()) return; // 减弱动效：不启动循环、不画动态羽毛，仅保留首帧静态微尘
  syncRun();

  var resizeTimer = 0;
  window.addEventListener('resize', function () {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(function () { resize(); syncRun(); }, 120);
  }, { passive: true });

  document.addEventListener('visibilitychange', syncRun);

  if ('IntersectionObserver' in window && wrap) {
    try {
      var io = new IntersectionObserver(function (entries) {
        inView = entries.some(function (en) { return en.isIntersecting; });
        syncRun();
      }, { threshold: 0.02 });
      io.observe(wrap);
    } catch (e) {}
  }

  // 明暗切换后刷新微尘与羽毛色值
  if ('MutationObserver' in window) {
    var mo = new MutationObserver(function () {
      readTint();
      drawFrame(0);
    });
    mo.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  }

  if (reduceMq) {
    var onReduce = function () {
      if (isReduced()) {
        ctx.clearRect(0, 0, w, h);
        feathers.length = 0;
        stage && stage.classList.remove('sj-rite');
      }
      syncRun();
    };
    if (reduceMq.addEventListener) reduceMq.addEventListener('change', onReduce);
    else if (reduceMq.addListener) reduceMq.addListener(onReduce);
  }
})();
