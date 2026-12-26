/**
 * 安和卡片 · 主题交互（无第三方依赖）
 * 阅读进度 / 文章目录 / 代码复制 / 图片放大 / 封面取色 / 主题切换。
 * init 幂等：重复调用不会重复绑定（为将来 PJAX 预留）。
 */
(function () {
  'use strict';
  if (window.__anzhiCardInit) return;
  window.__anzhiCardInit = true;

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* 1) 阅读进度条 */
  var progress = document.createElement('div');
  progress.className = 'az-progress';
  progress.setAttribute('aria-hidden', 'true');
  document.body.appendChild(progress);
  var ticking = false;
  function updateProgress() {
    ticking = false;
    var max = document.documentElement.scrollHeight - window.innerHeight;
    var ratio = max > 0 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;
    progress.style.width = (ratio * 100).toFixed(2) + '%';
  }
  window.addEventListener('scroll', function () {
    if (!ticking) { ticking = true; window.requestAnimationFrame(updateProgress); }
  }, { passive: true });
  updateProgress();

  /* 2) 访客自选主题：下拉即切换（服务端写 Cookie 后回跳） */
  document.querySelectorAll('[data-theme-switch]').forEach(function (select) {
    select.addEventListener('change', function () {
      if (select.form) select.form.submit();
    });
  });

  /* 3) 文章目录已移至 assets/js/main.js 通用实现 */

  /* 4) 代码块复制按钮 */
  document.querySelectorAll('.article-content pre').forEach(function (pre) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'az-code-copy';
    btn.textContent = '复制';
    btn.addEventListener('click', function () {
      var code = pre.querySelector('code');
      var text = code ? code.innerText : pre.innerText;
      function done() {
        btn.textContent = '已复制';
        window.setTimeout(function () { btn.textContent = '复制'; }, 1600);
      }
      function legacyCopy() {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        document.body.removeChild(ta);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        // 非 HTTPS 或权限被拒时 Promise 会 reject，降级回 execCommand
        navigator.clipboard.writeText(text).then(done, legacyCopy);
      } else {
        legacyCopy();
      }
    });
    pre.appendChild(btn);
  });

  /* 5) 正文图片点击放大（原生 dialog） */
  var dialog = null;
  document.querySelectorAll('.article-content img').forEach(function (img) {
    img.addEventListener('click', function () {
      if (!dialog) {
        dialog = document.createElement('dialog');
        dialog.className = 'az-lightbox';
        dialog.innerHTML = '<img alt="">';
        dialog.addEventListener('click', function () { dialog.close(); });
        document.body.appendChild(dialog);
      }
      var big = dialog.querySelector('img');
      big.src = img.currentSrc || img.src;
      big.alt = img.alt || '';
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else if (big.src) window.open(big.src, '_blank', 'noopener'); // 不支持 <dialog> 的旧浏览器直接新窗看大图
    });
  });

  /* 6) 首页封面取色：同源图片采样主色，写入横幅光晕变量；跨域静默跳过 */
  var heroImg = document.querySelector('[data-hero-cover]');
  if (heroImg) {
    var sample = function () {
      try {
        var canvas = document.createElement('canvas');
        canvas.width = 24; canvas.height = 24;
        var ctx = canvas.getContext('2d');
        ctx.drawImage(heroImg, 0, 0, 24, 24);
        var data = ctx.getImageData(0, 0, 24, 24).data;
        var r = 0, g = 0, b = 0, n = 0;
        for (var i = 0; i < data.length; i += 16) {
          r += data[i]; g += data[i + 1]; b += data[i + 2]; n++;
        }
        if (n > 0) {
          document.documentElement.style.setProperty(
            '--az-hero-tint',
            'rgb(' + Math.round(r / n) + ',' + Math.round(g / n) + ',' + Math.round(b / n) + ')'
          );
        }
      } catch (e) { /* 跨域图片污染画布时保持默认主色 */ }
    };
    if (heroImg.complete && heroImg.naturalWidth > 0) sample();
    else heroImg.addEventListener('load', sample, { once: true });
  }
})();

/* ---------- 即时搜索（本地索引，失败时静默回退整页搜索） ---------- */
(function initInstantSearch() {
  var input = document.querySelector('[data-search-index]');
  var box = document.querySelector('[data-search-results]');
  if (!input || !box || input.dataset.azSearchBound) return;
  input.dataset.azSearchBound = '1';
  var items = null, loading = false, active = -1;

  function close() { box.classList.remove('is-open'); box.innerHTML = ''; active = -1; }
  function render(list) {
    if (!list.length) { close(); return; }
    box.innerHTML = list.map(function (item) {
      var a = document.createElement('a');
      a.href = item.url; a.setAttribute('role', 'option');
      var strong = document.createElement('strong'); strong.textContent = item.title;
      var span = document.createElement('span');
      span.textContent = [item.cat, item.date].filter(Boolean).join(' · ');
      a.appendChild(strong); a.appendChild(span);
      return a.outerHTML;
    }).join('');
    box.classList.add('is-open'); active = -1;
  }
  function search(q) {
    q = q.trim().toLowerCase();
    if (!q || !items) { close(); return; }
    render(items.filter(function (item) {
      return (item.title + ' ' + item.desc + ' ' + item.cat).toLowerCase().indexOf(q) !== -1;
    }).slice(0, 8));
  }
  input.addEventListener('input', function () {
    if (items) { search(input.value); return; }
    if (loading) return;
    loading = true;
    fetch(input.dataset.searchIndex, { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) { items = (data && data.items) || []; search(input.value); })
      .catch(function () { items = []; })
      .finally(function () { loading = false; });
  });
  input.addEventListener('keydown', function (ev) {
    var links = box.querySelectorAll('a');
    if (!links.length) return;
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
      ev.preventDefault();
      active = ev.key === 'ArrowDown'
        ? Math.min(active + 1, links.length - 1)
        : Math.max(active - 1, 0);
      links.forEach(function (a, i) { a.classList.toggle('is-active', i === active); });
    } else if (ev.key === 'Enter' && active >= 0) {
      ev.preventDefault();
      window.location.href = links[active].href;
    } else if (ev.key === 'Escape') {
      close();
    }
  });
  document.addEventListener('click', function (ev) {
    if (!box.contains(ev.target) && ev.target !== input) close();
  });
})();
