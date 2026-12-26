/**
 * 前台 / 后台通用交互脚本（无第三方依赖）
 */
(function () {
  'use strict';

  // 1) 返回顶部按钮
  //    视觉样式交由 style.css 的 .back-to-top 管理，保持与主题一致并支持悬停/点击反馈
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'back-to-top';
  btn.setAttribute('aria-label', '返回顶部');
  btn.setAttribute('title', '返回顶部');
  btn.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false">' +
    '<path d="M12 19V6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>' +
    '<path d="M6 12l6-6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>' +
    '</svg>';
  document.body.appendChild(btn);

  // 用 class 切换显隐（支持过渡动画），而非直接改 display
  var scrollHandler = function () {
    btn.classList.toggle('is-visible', window.scrollY > 300);
  };
  window.addEventListener('scroll', scrollHandler, { passive: true });
  scrollHandler(); // 初始同步一次

  btn.addEventListener('click', function () {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });

  // 2) 文章编辑页：标题为空别名时自动生成 slug（仅 ASCII 部分）
  var titleInput = document.querySelector('input[name="title"]');
  var slugInput = document.querySelector('input[name="slug"]');
  if (titleInput && slugInput) {
    titleInput.addEventListener('blur', function () {
      if (slugInput.value.trim() !== '') return;
      var s = titleInput.value.toLowerCase()
        .replace(/[^a-z0-9\u4e00-\u9fa5]+/g, '-')
        .replace(/^-+|-+$/g, '');
      slugInput.value = s;
    });
  }

  // 3) 后台写操作表单二次确认（确认文案由 data-confirm 提供）
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.dataset.confirm || '确定要执行此操作吗？')) ev.preventDefault();
    });
  });

  // 4) 明暗模式切换：只改 html[data-theme]，颜色由主题令牌层接管
  var toggle = document.querySelector('[data-theme-toggle]');
  if (toggle) {
    var root = document.documentElement;
    var sysDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;

    function currentMode() {
      var set = root.getAttribute('data-theme');
      if (set === 'dark' || set === 'light') return set;
      var def = root.getAttribute('data-default-theme');
      if (def === 'dark' || def === 'light') return def;
      return sysDark ? 'dark' : 'light';
    }
    toggle.setAttribute('aria-label', currentMode() === 'dark' ? '切换到浅色模式' : '切换到深色模式');

    toggle.addEventListener('click', function () {
      var next = currentMode() === 'dark' ? 'light' : 'dark';
      var apply = function () {
        root.setAttribute('data-theme', next);
        try { localStorage.setItem('theme_mode', next); } catch (e) {}
        toggle.setAttribute('aria-label', next === 'dark' ? '切换到浅色模式' : '切换到深色模式');
      };
      // 明暗切换用 View Transitions 交叉淡入（支持的浏览器），不支持或减弱动效时直接切换
      var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (!reduce && typeof document.startViewTransition === 'function') {
        try { document.startViewTransition(apply); return; } catch (e) {}
      }
      apply();
    });
  }
  // 5) 后台文章编辑：选图或改 URL 后即时预览封面（不影响表单提交）
  var mediaField = document.querySelector('[data-media-field]');
  if (mediaField) {
    var mediaPreview = mediaField.querySelector('[data-media-preview]');
    var mediaFile = mediaField.querySelector('[data-media-file]');
    var mediaUrl = mediaField.querySelector('[data-media-url]');
    var mediaName = mediaField.querySelector('[data-media-name]');

    var showPreview = function (src) {
      if (!mediaPreview) return;
      if (!src) {
        mediaPreview.classList.add('is-empty');
        mediaPreview.innerHTML = '<span>无封面</span>';
        return;
      }
      mediaPreview.classList.remove('is-empty');
      var img = mediaPreview.querySelector('img');
      if (!img) {
        img = document.createElement('img');
        img.alt = '封面预览';
        mediaPreview.innerHTML = '';
        mediaPreview.appendChild(img);
      }
      img.src = src;
    };

    if (mediaFile) {
      mediaFile.addEventListener('change', function () {
        var file = mediaFile.files && mediaFile.files[0];
        if (!file) return;
        if (mediaName) mediaName.textContent = file.name + ' · 保存后生效';
        if (window.URL && window.URL.createObjectURL) showPreview(window.URL.createObjectURL(file));
      });
    }
    if (mediaUrl) {
      mediaUrl.addEventListener('change', function () {
        var v = mediaUrl.value.trim();
        if (v) showPreview(v);
      });
    }
  }

  // 6) 导航图标：favicon 加载失败时降级为站点名首字，避免出现破图
  document.addEventListener('error', function (ev) {
    var img = ev.target;
    if (!img || img.tagName !== 'IMG' || !img.hasAttribute('data-nav-icon')) return;
    var span = document.createElement('span');
    span.className = 'nav-icon-letter';
    span.setAttribute('aria-hidden', 'true');
    span.textContent = (img.getAttribute('data-fallback') || '🔗').charAt(0);
    if (img.parentNode) img.parentNode.replaceChild(span, img);
  }, true);
  // 7) 链接表单：回车等于「保存」，避免误触发表单里靠前的「自动获取图标」按钮
  var iconInput = document.querySelector('[data-icon-input]');
  if (iconInput) {
    var iconForm = iconInput.closest ? iconInput.closest('form') : null;
    var primaryBtn = iconForm ? iconForm.querySelector('button.btn-primary') : null;
    if (iconForm && primaryBtn) {
      iconForm.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') return;
        var t = ev.target;
        if (!t || (t.tagName !== 'INPUT' && t.tagName !== 'SELECT')) return;
        if (t.type === 'file' || t.type === 'checkbox' || t.type === 'radio') return;
        ev.preventDefault();
        primaryBtn.click();
      });
    }
  }

  // 8) 封面加载失败：整块插画收起，避免首页留一个破图图标
  var coverImg = document.querySelector('.cover-art img');
  if (coverImg) {
    coverImg.addEventListener('error', function () {
      var box = coverImg.closest ? coverImg.closest('.cover-art') : null;
      if (box) box.style.display = 'none';
    });
  }

  // 9) 后台表单：<label> 没有 for 也没包住控件时，自动关联最近的输入框
  //    （点「标题」两个字就能聚焦输入框，屏幕阅读器也能正确朗读字段名）
  var labels = document.querySelectorAll('form label:not([for])');
  for (var li = 0; li < labels.length; li++) {
    var lb = labels[li];
    if (lb.classList.contains('inline') || lb.querySelector('input, textarea, select')) continue;
    var next = lb.nextElementSibling, guard = 0;
    while (next && guard++ < 4) {
      var ctrl = /^(INPUT|TEXTAREA|SELECT)$/.test(next.tagName)
        ? next
        : (next.querySelector ? next.querySelector('input, textarea, select') : null);
      if (ctrl && ctrl.type !== 'hidden') {
        if (!ctrl.id) ctrl.id = 'fld-' + Math.random().toString(36).slice(2, 8);
        lb.setAttribute('for', ctrl.id);
        break;
      }
      next = next.nextElementSibling;
    }
  }

  // 10) 防重复提交：连点两次「保存」不再写入两条记录
  var forms = document.querySelectorAll('form');
  for (var fi = 0; fi < forms.length; fi++) {
    (function (f) {
      if ((f.getAttribute('method') || '').toLowerCase() !== 'post') return;
      f.addEventListener('submit', function (ev) {
        // data-confirm 里用户点了「取消」，不能锁按钮
        if (ev.defaultPrevented) return;
        // 只锁本次真正触发提交的按钮（ev.submitter），避免锁到 formaction 辅助按钮（如自动获取图标）而漏锁保存按钮
        var btn = ev.submitter || f.querySelector('button[type="submit"], input[type="submit"]');
        if (!btn || btn.disabled) return;
        window.setTimeout(function () {
          btn.disabled = true;
          btn.classList.add('is-busy');
        }, 0);
      });
    })(forms[fi]);
  }
  // 11) 后台数据表：把表头文字写进单元格的 data-label。
  //     窄屏卡片化时 CSS 用 ::before 取出来当字段名，省去在 6 个 PHP 文件里逐格写标签。
  var tables = document.querySelectorAll('table.data-table');
  for (var ti = 0; ti < tables.length; ti++) {
    var tb = tables[ti];
    if (tb.hasAttribute('data-plain')) continue; // 文档说明表保持原样
    var heads = tb.querySelectorAll('thead th');
    var rows = tb.querySelectorAll('tbody tr');

    for (var ri = 0; ri < rows.length; ri++) {
      var cells = rows[ri].children;
      for (var ci = 0; ci < cells.length; ci++) {
        var head = heads[ci];
        var label = head ? head.textContent.trim() : '';
        if (label && !cells[ci].getAttribute('data-label')) {
          cells[ci].setAttribute('data-label', label);
        }
      }
    }
    // 空表：给出「暂无数据」而不是一片空白
    if (!rows.length) tb.classList.add('is-empty');
  }
  // 12) 网址导航：长描述一键展开/收起（前后台统一走 line-clamp + 切换 is-collapsed）
  document.querySelectorAll('.desc-toggle').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      // 前台卡片是 <a>，阻止跳转；后台表格内则无副作用
      if (e) { e.preventDefault(); e.stopPropagation(); }
      var cell = btn.closest('.desc-text');
      if (!cell) return;
      var expanded = btn.getAttribute('aria-expanded') === 'true';
      if (expanded) {
        cell.classList.add('is-collapsed');
        btn.textContent = '展开';
        btn.setAttribute('aria-expanded', 'false');
      } else {
        cell.classList.remove('is-collapsed');
        btn.textContent = '收起';
        btn.setAttribute('aria-expanded', 'true');
      }
    });
  });

  // 13) 描述三行截断：未超过三行则隐藏「展开」按钮并放开 clamp
  // 前台导航卡片（.nav-desc）与后台表格（.desc-cell）统一处理。
  // 测量放在字体就绪 + 下一帧之后，确保 scrollHeight/clientHeight 准确；
  // 再用 setTimeout 兜底复测一次（异步字体/图片可能晚于 load 才完成布局）。
  function measureDescOverflow() {
    document.querySelectorAll('.nav-desc.desc-text, .desc-cell .desc-text').forEach(function (cell) {
      var full = cell.querySelector('.desc-full');
      var btn = cell.querySelector('.desc-toggle');
      if (!full || !btn) return;
      var wasExpanded = btn.getAttribute('aria-expanded') === 'true';
      // 统一先按「折叠三行」量一次：窗口缩放 / 旋屏后仍能重新判断是否溢出，
      // 避免桌面端隐藏的按钮到窄屏不再出现、或手机端展开态把按钮压没了。
      cell.classList.add('is-collapsed');
      btn.style.display = '';
      var overflow = full.scrollHeight > full.clientHeight + 1;
      if (!overflow) {
        cell.classList.remove('is-collapsed');
        btn.style.display = 'none';
        btn.textContent = '展开';
        btn.setAttribute('aria-expanded', 'false');
      } else if (wasExpanded) {
        cell.classList.remove('is-collapsed');
        btn.textContent = '收起';
        btn.setAttribute('aria-expanded', 'true');
      }
    });
  }
  var descResizeTimer = 0;
  function scheduleDescMeasure() {
    var run = function () {
      measureDescOverflow();
      window.setTimeout(measureDescOverflow, 300); // 兜底复测
    };
    var fontsReady = (document.fonts && document.fonts.ready) ? document.fonts.ready : Promise.resolve();
    fontsReady.then(function () { window.requestAnimationFrame(run); });
  }
  function queueDescMeasure() {
    window.clearTimeout(descResizeTimer);
    descResizeTimer = window.setTimeout(scheduleDescMeasure, 150);
  }
  if (document.readyState === 'complete') {
    scheduleDescMeasure();
  } else {
    window.addEventListener('load', scheduleDescMeasure);
  }
  window.addEventListener('resize', queueDescMeasure, { passive: true });
  window.addEventListener('orientationchange', queueDescMeasure, { passive: true });
})();

/* 导航页分类栏：滚动高亮当前分类 */
(function () {
  var links = document.querySelectorAll('.nav-cats a[href^="#nav-cat-"]');
  if (!links.length || !('IntersectionObserver' in window)) return;
  var map = {};
  links.forEach(function (a) { map[a.getAttribute('href').slice(1)] = a; });
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) {
      if (en.isIntersecting) {
        links.forEach(function (a) { a.classList.remove('active'); });
        if (map[en.target.id]) map[en.target.id].classList.add('active');
      }
    });
  }, { rootMargin: '-20% 0px -70% 0px' });
  document.querySelectorAll('.nav-group[id^="nav-cat-"]').forEach(function (s) { io.observe(s); });
})();

/* 文章目录（全主题）：左侧栏，窄屏回退右栏顶部 */
(function () {
  if (document.querySelector('.az-toc, .post-toc')) return;
  var content = document.querySelector('.article-content');
  var sidebar = document.querySelector('.sidebar');
  if (!content) return;
  var headings = Array.prototype.slice.call(content.querySelectorAll('h2, h3'));
  if (headings.length < 2) return;
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var card = document.createElement('section');
  card.className = 'widget post-toc';
  var title = document.createElement('h3');
  title.textContent = '文章目录';
  card.appendChild(title);
  var nav = document.createElement('nav');
  nav.setAttribute('aria-label', '文章目录');
  var links = [];
  headings.forEach(function (h, i) {
    if (!h.id) h.id = 'post-heading-' + (i + 1);
    var a = document.createElement('a');
    a.href = '#' + h.id;
    a.textContent = h.textContent.trim();
    if (h.tagName === 'H3') a.className = 'lv3';
    a.addEventListener('click', function (ev) {
      ev.preventDefault();
      h.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
      try { history.replaceState(null, '', '#' + h.id); } catch (err) {}
    });
    nav.appendChild(a);
    links.push(a);
  });
  card.appendChild(nav);
  var layout = document.querySelector('.content-layout');
  var mainCol = document.querySelector('.main-col');
  var rail = null;
  function removeRail() {
    if (rail && rail.parentNode === layout) layout.removeChild(rail);
    if (layout) layout.classList.remove('has-toc-rail');
  }
  function placeToc() {
    if (layout && mainCol && window.matchMedia('(min-width: 1100px)').matches) {
      if (!rail) {
        rail = document.createElement('aside');
        rail.className = 'post-toc-rail';
      }
      rail.appendChild(card);
      if (rail.parentNode !== layout) layout.insertBefore(rail, mainCol);
      layout.classList.add('has-toc-rail');
      card.classList.remove('post-toc-inline');
    } else if (mainCol) {
      removeRail();
      mainCol.insertBefore(card, mainCol.firstChild);
      card.classList.add('post-toc-inline');
    } else {
      removeRail();
      card.classList.remove('post-toc-inline');
      if (sidebar) sidebar.insertBefore(card, sidebar.firstChild);
      else if (content.parentNode) content.parentNode.insertBefore(card, content);
    }
  }
  placeToc();
  // 跨 1100px 断点缩放时在左侧目录轨道与正文顶部之间迁移同一个目录节点（不重复生成）
  if (window.matchMedia) {
    var mqToc = window.matchMedia('(min-width: 1100px)');
    var onTocMq = function () { placeToc(); };
    if (mqToc.addEventListener) mqToc.addEventListener('change', onTocMq);
    else if (mqToc.addListener) mqToc.addListener(onTocMq);
  }
  if ('IntersectionObserver' in window) {
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var idx = headings.indexOf(entry.target);
        links.forEach(function (a, i) { a.classList.toggle('is-active', i === idx); });
      });
    }, { rootMargin: '-80px 0px -70% 0px' });
    headings.forEach(function (h) { observer.observe(h); });
  }
})();

/* 文章图片失效兜底：外链图 404 时换成本地占位图 */
(function () {
  var scriptSrc = (document.currentScript && document.currentScript.src) || '';
  var fallback = scriptSrc.replace(/assets\/js\/main\.js.*$/, 'assets/img/fallback.svg');
  function guard(img) {
    if (img.dataset.fallbackDone) return;
    img.dataset.fallbackDone = '1';
    img.addEventListener('error', function () {
      if (img.src.indexOf(fallback) === -1) img.src = fallback;
    });
    if (img.complete && img.naturalWidth === 0 && img.src) img.src = fallback;
  }
  document.querySelectorAll('.article-content img, .az-post-cover img, .post-cover img, .az-moment-images img')
    .forEach(guard);
})();

/* 手机端搜索框自动展开（全主题统一）：聚焦时展开、移开或点「取消」收起 */
(function () {
  var forms = document.querySelectorAll('.search-form, .az-search');
  if (!forms.length) return;
  forms.forEach(function (form) {
    var input = form.querySelector('input[type="search"], input[name="q"]');
    if (!input) return;
    var scope = form.closest('.hero-inner, .inner-brand, .cover-nav, .az-topbar-inner');
    if (!scope) return;

    var cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'search-cancel';
    cancel.textContent = '取消';
    cancel.setAttribute('aria-label', '收起搜索框');
    form.appendChild(cancel);

    function open() { scope.classList.add('search-expanded'); }
    function close() { scope.classList.remove('search-expanded'); }

    form.addEventListener('focusin', open);
    form.addEventListener('focusout', function (ev) {
      if (ev.relatedTarget && form.contains(ev.relatedTarget)) return;
      close();
    });
    cancel.addEventListener('click', function () {
      input.blur();
      close();
    });
    input.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') { input.value = ''; input.blur(); close(); }
    });
    // 搜索页带回已有关键词时保持展开，便于查看和修改
    if (input.value.trim() !== '') open();
  });
})();

/* 滚动浮现（全主题，强度由各主题 CSS 变量决定） */
(function () {
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  if (!('IntersectionObserver' in window)) return;
  var els = document.querySelectorAll('.post-card, .nav-card, .widget, .az-card, .az-widget, .az-index-card, .az-moment, .az-archive-group');
  if (!els.length) return;
  els.forEach(function (el, i) {
    el.classList.add('reveal');
    el.style.transitionDelay = (Math.min(i % 6, 5) * 45) + 'ms';
  });
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) {
      if (en.isIntersecting) { en.target.classList.add('revealed'); io.unobserve(en.target); }
    });
  }, { rootMargin: '0px 0px -6% 0px' });
  els.forEach(function (el) { io.observe(el); });
})();

/* 顶部阅读进度条（全主题；安和卡片自带 .az-progress，后台不显示） */
(function () {
  if (document.body.classList.contains('admin-body')) return;
  if (document.querySelector('.az-topbar')) return;
  var bar = document.createElement('div');
  bar.className = 'read-progress';
  bar.setAttribute('aria-hidden', 'true');
  document.body.appendChild(bar);
  var ticking = false;
  var update = function () {
    ticking = false;
    var max = document.documentElement.scrollHeight - window.innerHeight;
    var ratio = max > 0 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;
    bar.style.transform = 'scaleX(' + ratio.toFixed(4) + ')';
  };
  var onScroll = function () {
    if (!ticking) { ticking = true; window.requestAnimationFrame(update); }
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });
  update();
})();

/* 统计数字递增：首次进入视口时从 0 滚到目标值（尊重减弱动效偏好） */
(function () {
  if (document.body.classList.contains('admin-body')) return;
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var nodes = document.querySelectorAll('.stats .stat b');
  if (!nodes.length) return;
  var items = [];
  Array.prototype.forEach.call(nodes, function (el) {
    var raw = (el.textContent || '').trim();
    if (!/^\d+$/.test(raw)) return;
    var target = parseInt(raw, 10);
    if (target <= 0 || target > 100000) return;
    items.push({ el: el, target: target, done: false });
  });
  if (!items.length) return;
  var run = function (item) {
    if (item.done) return;
    item.done = true;
    var start = null, dur = 900;
    var step = function (ts) {
      if (start === null) start = ts;
      var p = Math.min(1, (ts - start) / dur);
      var eased = 1 - Math.pow(1 - p, 3);
      item.el.textContent = String(Math.round(item.target * eased));
      if (p < 1) window.requestAnimationFrame(step);
    };
    window.requestAnimationFrame(step);
  };
  if (!('IntersectionObserver' in window)) { items.forEach(run); return; }
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) {
      if (!en.isIntersecting) return;
      for (var i = 0; i < items.length; i++) {
        if (items[i].el === en.target) { run(items[i]); break; }
      }
      io.unobserve(en.target);
    });
  }, { threshold: .2 });
  items.forEach(function (item) { io.observe(item.el); });
})();
