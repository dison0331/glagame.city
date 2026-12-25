/**
 * 管理后台 /console —— 交互脚本（仅 console 页使用）
 * 原生 JS，零依赖：
 *  - 视图路由（/console/?view=dashboard|games|hot|comments|users|settings）
 *  - 总览统计、最近收录
 *  - 游戏管理（读取 data/all.json + data/hot.json，本地草稿 localStorage['console-draft']，
 *    搜索 / 筛选 / 分页 / 选择批量 / 新增 / 编辑 / 删除 / 热门开关 / 导出 JSON / 重置演示）
 *  - 热门推荐（排序上移下移、移除热门）
 *  - 用户管理（/api/admin/users.php 列表搜索筛选分页、角色与账号状态修改）
 *  - 总览统计（/api/admin/stats.php 注册用户数；评论未接入保持占位）
 *  - 主题切换（读写 site-theme）、外观三态与系统跟随
 *  - 移动端抽屉、退出登录
 */
(function () {
  'use strict';

  var THEME_KEY = 'site-theme';
  var STORAGE_KEY = 'console-draft';
  var PLACEHOLDER_IMG = '/assets/img/placeholder.svg';
  var layout;

  function $(s, r) { return (r || document).querySelector(s); }
  function $all(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined) node.textContent = text;
    return node;
  }
  function setVal(sel, v) {
    var node = $(sel);
    if (node) node.value = v;
  }
  function setText(sel, v) {
    var node = $(sel);
    if (node) node.textContent = v;
  }

  /* ---------- 管理接口请求（/api/admin/*.php） ---------- */
  function adminApi(path, opts) {
    opts = opts || {};
    var headers = { 'Accept': 'application/json' };
    var init = {
      method: opts.method || 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: headers
    };
    if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(opts.body);
    }
    return fetch(path, init).catch(function () {
      var e = new Error('无法连接管理服务，请确认已通过 PHP 运行本站');
      throw e;
    }).then(function (res) {
      return res.text().then(function (text) {
        var data = null;
        try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
        if (!res.ok || !data || data.ok === false) {
          var msg = (data && data.message) ? data.message : ('请求失败（HTTP ' + res.status + '）');
          var err = new Error(msg);
          err.status = res.status;
          err.code = data && data.code;
          throw err;
        }
        return data;
      });
    });
  }

  function handleAdminError(err, fallback) {
    if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) {
      return true;
    }
    if (err && Number(err.status) === 403) {
      toast(err.message || '无权限执行此操作');
      return true;
    }
    if (err && Number(err.status) === 404) {
      toast(err.message || '资源不存在');
      return true;
    }
    return false;
  }

  /* ---------- 轻提示 ---------- */
  var toastTimer;
  function toast(msg) {
    var node = $('#consoleToast');
    if (!node) {
      node = el('div', 'console-toast');
      node.id = 'consoleToast';
      node.setAttribute('role', 'status');
      document.body.appendChild(node);
    }
    node.textContent = msg;
    node.classList.add('is-show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { node.classList.remove('is-show'); }, 1800);
  }

  /* ---------- 主题 ---------- */
  function effective(choice) {
    if (choice === 'system') {
      return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    return choice;
  }
  function currentChoice() {
    try {
      var v = localStorage.getItem(THEME_KEY);
      return (v === 'light' || v === 'dark' || v === 'system') ? v : 'system';
    } catch (e) { return 'system'; }
  }
  function syncThemeBtns() {
    var c = currentChoice();
    $all('.console-theme-btn').forEach(function (b) {
      b.classList.toggle('is-active', b.getAttribute('data-set-theme') === c);
    });
  }
  function applyTheme(choice) {
    try { localStorage.setItem(THEME_KEY, choice); } catch (e) { /* 忽略 */ }
    document.documentElement.setAttribute('data-theme', effective(choice));
    document.documentElement.setAttribute('data-theme-choice', choice);
    syncThemeBtns();
  }
  function initTheme() {
    $all('.console-theme-btn').forEach(function (b) {
      b.addEventListener('click', function () { applyTheme(b.getAttribute('data-set-theme')); });
    });
    syncThemeBtns();
    var mql = window.matchMedia('(prefers-color-scheme: dark)');
    var onSysChange = function () {
      if (currentChoice() === 'system') applyTheme('system');
    };
    if (mql.addEventListener) mql.addEventListener('change', onSysChange);
    else if (mql.addListener) mql.addListener(onSysChange);
  }

  /* ---------- 抽屉 ---------- */
  function openDrawer() {
    if (!layout) return;
    layout.classList.add('is-open');
    var sc = $('#consoleScrim'); if (sc) sc.hidden = false;
    var b = $('#consoleMenuBtn'); if (b) b.setAttribute('aria-expanded', 'true');
  }
  function closeDrawer() {
    if (!layout) return;
    var wasOpen = layout.classList.contains('is-open');
    layout.classList.remove('is-open');
    var sc = $('#consoleScrim'); if (sc) sc.hidden = true;
    var b = $('#consoleMenuBtn'); if (b) b.setAttribute('aria-expanded', 'false');
    return wasOpen;
  }
  function initDrawer() {
    layout = $('.console-layout');
    var btn = $('#consoleMenuBtn'), sc = $('#consoleScrim');
    if (btn) {
      btn.addEventListener('click', function () {
        if (layout && layout.classList.contains('is-open')) closeDrawer();
        else openDrawer();
      });
    }
    if (sc) sc.addEventListener('click', closeDrawer);
  }

  /* ---------- 退出登录 ---------- */
  function initLogout() {
    var btn = $('#consoleLogout');
    if (!btn) return;
    btn.addEventListener('click', function () {
      if (window.Auth && window.Auth.logout) {
        window.Auth.logout().then(function (ok) {
          if (ok) {
            window.location.href = '/login';
          } else {
            toast('退出失败，请稍后重试');
          }
        }).catch(function () {
          toast('退出失败，请稍后重试');
        });
      } else {
        window.location.href = '/login';
      }
    });
  }

  /* ---------- 管理员信息 ---------- */
  function applyAdminInfo(info) {
    if (!info) return;
    var name = info.displayName || info.username || '管理员';
    setText('#adminName', name);
    setText('#adminHandle', '@' + (info.username || 'admin'));
    var avatar = $('.console-admin .console-avatar');
    if (avatar) avatar.textContent = String(name).trim().charAt(0).toUpperCase() || '管';
  }

  function initAdminInfo() {
    var cached = (window.Auth && window.Auth.get) ? window.Auth.get() : null;
    if (cached) applyAdminInfo(cached);
    if (window.Auth && window.Auth.ready) {
      window.Auth.ready().then(function (user) {
        if (user) applyAdminInfo(user);
      });
    }
  }

  /* ============================================================
   * 数据层：data/*.json + localStorage 草稿
   * ============================================================ */
  var store = {
    loaded: false,
    error: '',
    all: [],
    hot: [],
    baseAll: [],
    baseHot: [],
    usingDraft: false
  };

  function copyGame(g) {
    return {
      name: String(g && g.name != null ? g.name : ''),
      img: String(g && g.img != null ? g.img : ''),
      author: String(g && g.author != null ? g.author : ''),
      desc: String(g && g.desc != null ? g.desc : ''),
      link: String(g && g.link != null ? g.link : '')
    };
  }
  function normalizeList(arr) {
    if (!Array.isArray(arr)) return [];
    return arr.filter(function (x) { return x && typeof x === 'object'; }).map(copyGame);
  }
  function rootUrl(path) {
    if (!path) return '';
    if (/^(https?:|data:|\/)/.test(path)) return path;
    return '/' + path.replace(/^\.?\//, '');
  }
  function resolveImg(src) {
    if (!src) return PLACEHOLDER_IMG;
    return rootUrl(src);
  }

  function readDraft() {
    try {
      var raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return null;
      var data = JSON.parse(raw);
      if (!data || !Array.isArray(data.all) || !Array.isArray(data.hot)) return null;
      return { all: normalizeList(data.all), hot: normalizeList(data.hot) };
    } catch (e) { return null; }
  }
  function persist() {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify({ all: store.all, hot: store.hot }));
      store.usingDraft = true;
    } catch (e) {
      toast('保存本地草稿失败：浏览器存储不可用');
    }
  }
  function normalizeHot() {
    var seen = {};
    store.hot = store.hot.filter(function (h) {
      if (!h.name || seen[h.name]) return false;
      var inAll = store.all.some(function (g) { return g.name === h.name; });
      if (!inAll) return false;
      seen[h.name] = true;
      return true;
    });
  }

  function fetchJson(url) {
    return fetch(url, { cache: 'no-store' }).then(function (res) {
      if (!res.ok) throw new Error('HTTP ' + res.status);
      return res.json();
    }).then(function (data) {
      if (Array.isArray(data)) return data;
      if (data && Array.isArray(data.games)) return data.games;
      return [];
    });
  }

  function loadStore() {
    var cfg = window.SITE_CONFIG || {};
    var allUrl = rootUrl(cfg.allDataUrl || 'data/all.json');
    var hotUrl = rootUrl(cfg.hotDataUrl || 'data/hot.json');
    return Promise.all([fetchJson(allUrl), fetchJson(hotUrl)]).then(function (pair) {
      store.baseAll = normalizeList(pair[0]);
      store.baseHot = normalizeList(pair[1]);
      var draft = readDraft();
      if (draft) {
        store.all = draft.all;
        store.hot = draft.hot;
        store.usingDraft = true;
      } else {
        store.all = normalizeList(store.baseAll);
        store.hot = normalizeList(store.baseHot);
        store.usingDraft = false;
      }
      store.loaded = true;
      store.error = '';
      normalizeHot();
      return store;
    }).catch(function (err) {
      store.loaded = true;
      store.error = (err && err.message) ? err.message : '加载失败';
      store.all = [];
      store.hot = [];
      store.baseAll = [];
      store.baseHot = [];
      return store;
    });
  }

  function findGame(name) {
    for (var i = 0; i < store.all.length; i++) {
      if (store.all[i].name === name) return store.all[i];
    }
    return null;
  }
  function isHot(name) {
    return store.hot.some(function (h) { return h.name === name; });
  }
  function addGame(game) {
    store.all.push(copyGame(game));
    persist();
  }
  function updateGame(originalName, game) {
    var g = copyGame(game);
    for (var i = 0; i < store.all.length; i++) {
      if (store.all[i].name === originalName) { store.all[i] = g; break; }
    }
    for (var j = 0; j < store.hot.length; j++) {
      if (store.hot[j].name === originalName) store.hot[j] = copyGame(g);
    }
    persist();
  }
  function removeGames(names) {
    var set = {};
    names.forEach(function (n) { set[n] = true; });
    store.all = store.all.filter(function (g) { return !set[g.name]; });
    store.hot = store.hot.filter(function (g) { return !set[g.name]; });
    persist();
  }
  function setHotBatch(names, on) {
    var changed = false;
    names.forEach(function (name) {
      var g = findGame(name);
      if (!g) return;
      if (on) {
        if (!isHot(name)) { store.hot.push(copyGame(g)); changed = true; }
      } else if (isHot(name)) {
        store.hot = store.hot.filter(function (h) { return h.name !== name; });
        changed = true;
      }
    });
    if (changed) persist();
    return changed;
  }
  function moveHot(name, dir) {
    var idx = -1;
    for (var i = 0; i < store.hot.length; i++) {
      if (store.hot[i].name === name) { idx = i; break; }
    }
    var target = idx + dir;
    if (idx < 0 || target < 0 || target >= store.hot.length) return false;
    var tmp = store.hot[idx];
    store.hot[idx] = store.hot[target];
    store.hot[target] = tmp;
    persist();
    return true;
  }
  function resetStore() {
    try { localStorage.removeItem(STORAGE_KEY); } catch (e) { /* 忽略 */ }
    store.all = normalizeList(store.baseAll);
    store.hot = normalizeList(store.baseHot);
    store.usingDraft = false;
    normalizeHot();
  }

  /* ============================================================
   * 视图路由
   * ============================================================ */
  var VIEWS = ['dashboard', 'games', 'hot', 'comments', 'users', 'settings'];
  var VIEW_TITLES = {
    dashboard: '总览',
    games: '游戏管理',
    hot: '热门推荐',
    comments: '评论审核',
    users: '用户管理',
    settings: '站点设置'
  };
  var currentView = 'dashboard';

  function readView() {
    try {
      var v = new URLSearchParams(window.location.search).get('view');
      return (v && VIEWS.indexOf(v) >= 0) ? v : 'dashboard';
    } catch (e) { return 'dashboard'; }
  }
  function consoleUrl(view) {
    return '/console/?view=' + encodeURIComponent(view);
  }
  function showView(view, opts) {
    if (VIEWS.indexOf(view) < 0) view = 'dashboard';
    currentView = view;
    $all('.console-view').forEach(function (p) {
      p.classList.toggle('is-active', p.getAttribute('data-view-panel') === view);
    });
    $all('.console-nav-item[data-view]').forEach(function (a) {
      a.classList.toggle('is-active', a.getAttribute('data-view') === view);
    });
    var title = VIEW_TITLES[view] || '管理后台';
    setText('#consoleTitle', title);
    document.title = title + ' — 管理后台 · 雾港·纸月';
    closeDrawer();
    if (!(opts && opts.silent)) {
      try { window.history.pushState({ view: view }, '', consoleUrl(view)); } catch (e) { /* 忽略 */ }
    }
    if (view === 'users') loadUsers();
    if (store.loaded) {
      if (view === 'games') renderGames();
      else if (view === 'hot') renderHot();
      else if (view === 'dashboard') renderDashboard();
    }
  }
  function initViews() {
    $all('.console-nav-item[data-view]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        showView(a.getAttribute('data-view'));
      });
    });
    document.addEventListener('click', function (e) {
      var t = (e.target && e.target.closest) ? e.target.closest('[data-goto]') : null;
      if (!t) return;
      e.preventDefault();
      showView(t.getAttribute('data-goto'));
    });

    var initial = readView();
    showView(initial, { silent: true });
    // 规范化地址：/console、/console/index.html → /console/?view=…
    try {
      var url = new URL(window.location.href);
      if (/\/console\/index\.html$/i.test(url.pathname) || /\/console$/i.test(url.pathname)) {
        url.pathname = '/console/';
      }
      url.searchParams.set('view', initial);
      if ((window.location.pathname + window.location.search) !== (url.pathname + url.search)) {
        window.history.replaceState({ view: initial }, '', url.toString());
      }
    } catch (e) { /* 忽略 */ }
    window.addEventListener('popstate', function () { showView(readView(), { silent: true }); });
  }

  /* ============================================================
   * 弹窗通用
   * ============================================================ */
  function anyModalOpen() {
    return !!document.querySelector('.console-modal:not([hidden])');
  }
  function openModalEl(modal) {
    if (!modal) return;
    modal.hidden = false;
    document.body.classList.add('modal-open');
  }
  var confirmCb = null;
  function closeModalEl(modal) {
    if (!modal) return;
    modal.hidden = true;
    if (modal.id === 'confirmModal') confirmCb = null;
    if (!anyModalOpen()) document.body.classList.remove('modal-open');
  }

  /* ---------- 确认弹窗 ---------- */
  function askConfirm(title, text, onOk) {
    var modal = $('#confirmModal');
    if (!modal) return;
    setText('#confirmTitle', title || '确认操作');
    setText('#confirmText', text || '');
    confirmCb = onOk || null;
    openModalEl(modal);
    var ok = $('#confirmOk');
    if (ok) ok.focus();
  }
  function initConfirm() {
    $all('[data-close-confirm]').forEach(function (n) {
      n.addEventListener('click', function () { closeModalEl($('#confirmModal')); });
    });
    var ok = $('#confirmOk');
    if (ok) {
      ok.addEventListener('click', function () {
        var cb = confirmCb;
        var modal = $('#confirmModal');
        confirmCb = null;
        closeModalEl(modal);
        if (cb) cb();
      });
    }
  }

  /* ---------- 导出弹窗 ---------- */
  function copyText(text, okMsg) {
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.left = '-9999px';
      document.body.appendChild(ta);
      ta.select();
      try {
        document.execCommand('copy');
        toast(okMsg);
      } catch (e) {
        toast('复制失败，请手动选择文本复制');
      }
      document.body.removeChild(ta);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () { toast(okMsg); }, fallback);
    } else {
      fallback();
    }
  }
  function openExport() {
    var modal = $('#exportModal');
    if (!modal) return;
    setVal('#exportAll', JSON.stringify(store.all, null, 2));
    setVal('#exportHot', JSON.stringify(store.hot, null, 2));
    openModalEl(modal);
  }
  function initExport() {
    $all('[data-close-export]').forEach(function (n) {
      n.addEventListener('click', function () { closeModalEl($('#exportModal')); });
    });
    $all('[data-copy]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-copy');
        var ta = document.getElementById(id);
        if (!ta) return;
        copyText(ta.value, '已复制 ' + (id === 'exportAll' ? 'all.json' : 'hot.json'));
      });
    });
  }

  /* ============================================================
   * 总览
   * ============================================================ */
  function thumbImg(game) {
    var img = el('img', 'console-thumb');
    img.alt = game.name;
    img.loading = 'lazy';
    img.src = resolveImg(game.img);
    img.onerror = function () {
      this.onerror = null;
      this.src = PLACEHOLDER_IMG;
    };
    return img;
  }

  var statsState = {
    users: null,
    comments: null,
    commentsReady: false,
    loaded: false,
    loading: false,
    error: ''
  };

  function loadStats() {
    if (statsState.loading) return Promise.resolve();
    statsState.loading = true;
    statsState.error = '';
    return adminApi('/api/admin/stats.php').then(function (data) {
      var s = (data && data.stats) ? data.stats : {};
      statsState.loading = false;
      statsState.loaded = true;
      statsState.users = (typeof s.users === 'number') ? s.users : null;
      statsState.commentsReady = !!s.commentsReady;
      statsState.comments = (typeof s.pendingComments === 'number') ? s.pendingComments : null;
      renderDashboard();
    }).catch(function (err) {
      statsState.loading = false;
      statsState.loaded = true;
      statsState.error = (err && err.message) ? err.message : '加载失败';
      if (!handleAdminError(err, '统计加载失败')) {
        renderDashboard();
      }
    });
  }

  function renderDashboard() {
    setText('#statGames', store.loaded ? String(store.all.length) : '–');
    setText('#statHot', store.loaded ? String(store.hot.length) : '–');
    setText('#statUsers', statsState.users === null ? '–' : String(statsState.users));
    var usersSub = $('#statUsersSub');
    if (usersSub) usersSub.textContent = statsState.error ? '统计加载失败' : 'gc_users 表';
    // 评论功能尚未接入：仅当后端声明 commentsReady 时显示数量，否则保持占位
    setText('#statComments', (statsState.commentsReady && statsState.comments !== null) ? String(statsState.comments) : '–');

    var recent = $('#consoleRecentGames');
    if (!recent) return;
    recent.textContent = '';
    if (!store.loaded) {
      recent.appendChild(el('div', 'console-empty', '正在加载…'));
      return;
    }
    if (store.error) {
      recent.appendChild(el('div', 'console-empty', '数据加载失败：' + store.error));
      return;
    }
    if (!store.all.length) {
      recent.appendChild(el('div', 'console-empty', '暂无收录游戏'));
      return;
    }
    var latest = store.all.slice(-5).reverse();
    latest.forEach(function (g) {
      var row = el('div', 'console-recent-item');
      row.appendChild(thumbImg(g));
      var info = el('div', 'console-recent-info');
      info.appendChild(el('div', 'console-recent-name', g.name));
      info.appendChild(el('div', 'console-recent-sub', g.author + ' · ' + g.desc));
      row.appendChild(info);
      if (isHot(g.name)) row.appendChild(el('span', 'console-tag console-tag-accent', '热门'));
      recent.appendChild(row);
    });
  }

  function renderSettings() {
    var cfg = window.SITE_CONFIG || {};
    setText('#cfgTitle', cfg.mainTitle || '–');
    setText('#cfgSubtitle', cfg.mainSubtitle || '–');
    setText('#cfgHotData', cfg.hotDataUrl || 'data/hot.json');
    setText('#cfgAllData', cfg.allDataUrl || 'data/all.json');
    setText('#cfgVersion', cfg.version ? ('V' + cfg.version) : '–');
  }

  /* ============================================================
   * 游戏管理
   * ============================================================ */
  var gamesState = { query: '', filter: 'all', page: 1, pageSize: 8 };
  var selected = {};

  function selectedNames() {
    return Object.keys(selected).filter(function (n) { return selected[n]; });
  }
  function filteredGames() {
    var q = gamesState.query.trim().toLowerCase();
    return store.all.filter(function (g) {
      var hot = isHot(g.name);
      if (gamesState.filter === 'hot' && !hot) return false;
      if (gamesState.filter === 'cool' && hot) return false;
      if (!q) return true;
      return (g.name + ' ' + g.author + ' ' + g.desc).toLowerCase().indexOf(q) > -1;
    });
  }

  function buildGameRow(g) {
    var hot = isHot(g.name);
    var tr = document.createElement('tr');

    var tdCheck = el('td');
    var chk = document.createElement('input');
    chk.type = 'checkbox';
    chk.className = 'console-check';
    chk.checked = !!selected[g.name];
    chk.setAttribute('data-select', g.name);
    chk.setAttribute('aria-label', '选择 ' + g.name);
    tdCheck.appendChild(chk);
    tr.appendChild(tdCheck);

    var tdImg = el('td');
    tdImg.appendChild(thumbImg(g));
    tr.appendChild(tdImg);

    var tdName = el('td');
    tdName.appendChild(el('div', 'console-cell-title', g.name));
    tdName.appendChild(el('div', 'console-cell-sub', hot ? '热门推荐' : '普通收录'));
    tr.appendChild(tdName);

    tr.appendChild(el('td', '', g.author));

    var tdDesc = el('td');
    var desc = el('div', 'console-cell-desc', g.desc);
    desc.title = g.desc;
    tdDesc.appendChild(desc);
    tr.appendChild(tdDesc);

    var tdHot = el('td');
    var sw = document.createElement('button');
    sw.type = 'button';
    sw.className = 'console-switch' + (hot ? ' is-on' : '');
    sw.setAttribute('role', 'switch');
    sw.setAttribute('aria-checked', hot ? 'true' : 'false');
    sw.setAttribute('aria-label', (hot ? '取消热门：' : '设为热门：') + g.name);
    sw.setAttribute('data-hot', g.name);
    tdHot.appendChild(sw);
    tr.appendChild(tdHot);

    var tdAct = el('td');
    var acts = el('div', 'console-row-actions');
    var edit = el('button', 'console-link-btn', '编辑');
    edit.type = 'button';
    edit.setAttribute('data-edit', g.name);
    var del = el('button', 'console-link-btn console-link-danger', '删除');
    del.type = 'button';
    del.setAttribute('data-del', g.name);
    acts.appendChild(edit);
    acts.appendChild(del);
    tdAct.appendChild(acts);
    tr.appendChild(tdAct);

    return tr;
  }

  function renderGames() {
    var tbody = $('#gamesTableBody');
    if (!tbody) return;

    // 清理已不存在的选中项
    var existing = {};
    store.all.forEach(function (g) { existing[g.name] = true; });
    Object.keys(selected).forEach(function (n) { if (!existing[n]) delete selected[n]; });

    var list = filteredGames();
    var total = list.length;
    var pages = Math.max(1, Math.ceil(total / gamesState.pageSize));
    if (gamesState.page > pages) gamesState.page = pages;
    if (gamesState.page < 1) gamesState.page = 1;
    var start = (gamesState.page - 1) * gamesState.pageSize;
    var pageList = list.slice(start, start + gamesState.pageSize);

    setText('#gamesCount', '共 ' + store.all.length + ' 个游戏 · 热门 ' + store.hot.length + ' 个');

    tbody.textContent = '';
    if (!store.loaded) {
      appendEmptyRow(tbody, '正在加载…');
    } else if (store.error) {
      appendEmptyRow(tbody, '数据加载失败：' + store.error);
    } else if (!pageList.length) {
      appendEmptyRow(tbody, (gamesState.query || gamesState.filter !== 'all')
        ? '没有符合条件的游戏' : '暂无游戏，点击「新增游戏」开始收录');
    } else {
      pageList.forEach(function (g) { tbody.appendChild(buildGameRow(g)); });
    }

    var allChk = $('#gamesSelectAll');
    if (allChk) {
      var selOnPage = pageList.filter(function (g) { return selected[g.name]; }).length;
      allChk.checked = pageList.length > 0 && selOnPage === pageList.length;
      allChk.indeterminate = selOnPage > 0 && selOnPage < pageList.length;
      allChk.disabled = pageList.length === 0;
    }

    setText('#gamesPageInfo', '第 ' + gamesState.page + ' / ' + pages + ' 页 · 共 ' + total + ' 条'
      + (store.usingDraft ? ' · 当前为本地草稿' : ''));
    var prev = $('#gamesPrev'), next = $('#gamesNext');
    if (prev) prev.disabled = gamesState.page <= 1;
    if (next) next.disabled = gamesState.page >= pages;

    var names = selectedNames();
    var batch = $('#gamesBatch');
    if (batch) batch.hidden = names.length === 0;
    setText('#gamesBatchCount', String(names.length));
  }

  function appendEmptyRow(tbody, text) {
    var tr = document.createElement('tr');
    var td = document.createElement('td');
    td.colSpan = 7;
    td.appendChild(el('div', 'console-empty', text));
    tr.appendChild(td);
    tbody.appendChild(tr);
  }

  function refreshAll() {
    renderDashboard();
    renderGames();
    renderHot();
  }

  function initGamesEvents() {
    var search = $('#gamesSearch');
    if (search) {
      search.addEventListener('input', function () {
        gamesState.query = search.value || '';
        gamesState.page = 1;
        renderGames();
      });
    }

    $all('.console-chip[data-filter]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        gamesState.filter = chip.getAttribute('data-filter');
        gamesState.page = 1;
        $all('.console-chip[data-filter]').forEach(function (c) {
          c.classList.toggle('is-active', c === chip);
        });
        renderGames();
      });
    });

    var addBtn = $('#gamesAddBtn');
    if (addBtn) addBtn.addEventListener('click', function () { openGameModal(null); });

    var exportBtn = $('#gamesExportBtn');
    if (exportBtn) exportBtn.addEventListener('click', openExport);

    var resetBtn = $('#gamesResetBtn');
    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        askConfirm('重置演示数据', '将清除浏览器中的本地草稿（localStorage），恢复为 data/*.json 的初始内容。已选择项也会清空，确定继续吗？', function () {
          selected = {};
          resetStore();
          gamesState.page = 1;
          refreshAll();
          toast('已恢复为初始数据');
        });
      });
    }

    var selectAll = $('#gamesSelectAll');
    if (selectAll) {
      selectAll.addEventListener('change', function () {
        var list = filteredGames();
        var pages = Math.max(1, Math.ceil(list.length / gamesState.pageSize));
        if (gamesState.page > pages) gamesState.page = pages;
        var start = (gamesState.page - 1) * gamesState.pageSize;
        var pageList = list.slice(start, start + gamesState.pageSize);
        pageList.forEach(function (g) {
          if (selectAll.checked) selected[g.name] = true;
          else delete selected[g.name];
        });
        renderGames();
      });
    }

    var tbody = $('#gamesTableBody');
    if (tbody) {
      tbody.addEventListener('click', function (e) {
        var t = (e.target && e.target.closest) ? e.target.closest('[data-hot],[data-edit],[data-del]') : null;
        if (!t) return;
        if (t.hasAttribute('data-hot')) {
          var name = t.getAttribute('data-hot');
          if (isHot(name)) {
            setHotBatch([name], false);
            toast('已取消热门：' + name);
          } else {
            setHotBatch([name], true);
            toast('已设为热门：' + name);
          }
          refreshAll();
        } else if (t.hasAttribute('data-edit')) {
          openGameModal(t.getAttribute('data-edit'));
        } else if (t.hasAttribute('data-del')) {
          var delName = t.getAttribute('data-del');
          askConfirm('删除游戏', '确定删除「' + delName + '」吗？删除后若其在热门列表中也会一并移除（仅影响本地演示草稿）。', function () {
            removeGames([delName]);
            delete selected[delName];
            refreshAll();
            toast('已删除：' + delName);
          });
        }
      });
      tbody.addEventListener('change', function (e) {
        var target = e.target;
        if (!target || !target.matches || !target.matches('[data-select]')) return;
        var n = target.getAttribute('data-select');
        if (target.checked) selected[n] = true;
        else delete selected[n];
        renderGames();
      });
    }

    var batchHot = $('#batchHot');
    if (batchHot) {
      batchHot.addEventListener('click', function () {
        var names = selectedNames();
        if (!names.length) return;
        if (setHotBatch(names, true)) toast('已将 ' + names.length + ' 个游戏设为热门');
        else toast('所选游戏已全部为热门');
        refreshAll();
      });
    }
    var batchCool = $('#batchCool');
    if (batchCool) {
      batchCool.addEventListener('click', function () {
        var names = selectedNames();
        if (!names.length) return;
        if (setHotBatch(names, false)) toast('已取消 ' + names.length + ' 个游戏的热门');
        else toast('所选游戏均不是热门');
        refreshAll();
      });
    }
    var batchDelete = $('#batchDelete');
    if (batchDelete) {
      batchDelete.addEventListener('click', function () {
        var names = selectedNames();
        if (!names.length) return;
        askConfirm('批量删除', '确定删除选中的 ' + names.length + ' 个游戏吗？此操作仅影响本地演示草稿。', function () {
          removeGames(names);
          names.forEach(function (n) { delete selected[n]; });
          refreshAll();
          toast('已删除 ' + names.length + ' 个游戏');
        });
      });
    }

    var prev = $('#gamesPrev');
    if (prev) {
      prev.addEventListener('click', function () {
        if (gamesState.page > 1) { gamesState.page -= 1; renderGames(); }
      });
    }
    var next = $('#gamesNext');
    if (next) {
      next.addEventListener('click', function () {
        var pages = Math.max(1, Math.ceil(filteredGames().length / gamesState.pageSize));
        if (gamesState.page < pages) { gamesState.page += 1; renderGames(); }
      });
    }
  }

  /* ---------- 游戏新增 / 编辑弹窗 ---------- */
  var editingName = null;
  function updateImgPreview() {
    var input = $('#gameImg'), img = $('#gameImgPreview');
    if (!input || !img) return;
    img.src = resolveImg(input.value.trim() || 'assets/img/placeholder.svg');
  }
  function openGameModal(name) {
    var modal = $('#gameModal');
    if (!modal) return;
    editingName = name || null;
    var g = editingName ? findGame(editingName) : null;
    setText('#gameModalTitle', editingName ? '编辑游戏' : '新增游戏');
    setVal('#gameName', g ? g.name : '');
    setVal('#gameAuthor', g ? g.author : '');
    setVal('#gameImg', g ? g.img : '');
    setVal('#gameDesc', g ? g.desc : '');
    setVal('#gameLink', g ? g.link : '');
    var msg = $('#gameFormMsg');
    if (msg) { msg.hidden = true; msg.textContent = ''; }
    updateImgPreview();
    openModalEl(modal);
    var f = $('#gameName');
    if (f) f.focus();
  }
  function showFormMsg(text) {
    var msg = $('#gameFormMsg');
    if (!msg) return;
    msg.textContent = text;
    msg.hidden = false;
  }
  function initGameForm() {
    var form = $('#gameForm');
    if (!form) return;
    $all('[data-close-game]').forEach(function (n) {
      n.addEventListener('click', function () { closeModalEl($('#gameModal')); });
    });
    var imgInput = $('#gameImg');
    if (imgInput) imgInput.addEventListener('input', updateImgPreview);

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var name = $('#gameName').value.trim();
      var author = $('#gameAuthor').value.trim();
      var imgVal = $('#gameImg').value.trim();
      var desc = $('#gameDesc').value.trim();
      var link = $('#gameLink').value.trim();

      if (!name) { showFormMsg('请填写游戏名称'); return; }
      var dup = store.all.some(function (g) { return g.name === name && g.name !== editingName; });
      if (dup) { showFormMsg('游戏名称已存在，请更换名称'); return; }
      if (!author) { showFormMsg('请填写作者'); return; }
      if (!desc) { showFormMsg('请填写简介'); return; }
      if (!link) { showFormMsg('请填写跳转链接'); return; }
      if (!/^(https?:\/\/|\/)/i.test(link)) { showFormMsg('跳转链接需以 http(s):// 或 / 开头'); return; }

      var game = {
        name: name,
        img: imgVal || 'assets/img/placeholder.svg',
        author: author,
        desc: desc,
        link: link
      };

      if (editingName) {
        var renamed = editingName !== name;
        updateGame(editingName, game);
        if (renamed && selected[editingName]) {
          delete selected[editingName];
          selected[name] = true;
        }
        toast('已保存修改：' + name);
      } else {
        addGame(game);
        toast('已新增游戏：' + name);
      }
      closeModalEl($('#gameModal'));
      refreshAll();
    });
  }

  /* ============================================================
   * 热门推荐
   * ============================================================ */
  function renderHot() {
    var wrap = $('#hotList');
    if (!wrap) return;
    wrap.textContent = '';
    setText('#hotCount', '共 ' + store.hot.length + ' 个 · 顺序即首页展示顺序');

    if (!store.loaded) {
      wrap.appendChild(el('div', 'console-empty', '正在加载…'));
      return;
    }
    if (store.error) {
      wrap.appendChild(el('div', 'console-empty', '数据加载失败：' + store.error));
      return;
    }
    if (!store.hot.length) {
      wrap.appendChild(el('div', 'console-empty', '暂无热门游戏，请到「游戏管理」中开启热门开关'));
      return;
    }

    store.hot.forEach(function (g, idx) {
      var item = el('div', 'console-hot-item');
      item.appendChild(el('span', 'console-hot-index', String(idx + 1)));
      item.appendChild(thumbImg(g));
      var info = el('div', 'console-hot-info');
      info.appendChild(el('div', 'console-hot-name', g.name));
      info.appendChild(el('div', 'console-hot-sub', g.author));
      item.appendChild(info);

      var acts = el('div', 'console-hot-actions');
      var up = el('button', 'console-icon-btn', '↑');
      up.type = 'button';
      up.setAttribute('data-hot-up', g.name);
      up.setAttribute('aria-label', '上移：' + g.name);
      up.disabled = idx === 0;
      var down = el('button', 'console-icon-btn', '↓');
      down.type = 'button';
      down.setAttribute('data-hot-down', g.name);
      down.setAttribute('aria-label', '下移：' + g.name);
      down.disabled = idx === store.hot.length - 1;
      var rm = el('button', 'console-link-btn console-link-danger', '移除');
      rm.type = 'button';
      rm.setAttribute('data-hot-rm', g.name);
      acts.appendChild(up);
      acts.appendChild(down);
      acts.appendChild(rm);
      item.appendChild(acts);
      wrap.appendChild(item);
    });
  }

  function initHotEvents() {
    var wrap = $('#hotList');
    if (!wrap) return;
    wrap.addEventListener('click', function (e) {
      var t = (e.target && e.target.closest) ? e.target.closest('[data-hot-up],[data-hot-down],[data-hot-rm]') : null;
      if (!t) return;
      if (t.hasAttribute('data-hot-up')) {
        if (moveHot(t.getAttribute('data-hot-up'), -1)) { renderHot(); renderDashboard(); }
      } else if (t.hasAttribute('data-hot-down')) {
        if (moveHot(t.getAttribute('data-hot-down'), 1)) { renderHot(); renderDashboard(); }
      } else if (t.hasAttribute('data-hot-rm')) {
        var name = t.getAttribute('data-hot-rm');
        askConfirm('移除热门', '确定将「' + name + '」移出热门推荐吗？', function () {
          setHotBatch([name], false);
          refreshAll();
          toast('已移除热门：' + name);
        });
      }
    });
  }

  /* ============================================================
   * 用户管理（/api/admin/users.php、/api/admin/user.php）
   * ============================================================ */
  var usersState = {
    query: '',
    filter: 'all',
    page: 1,
    pageSize: 10,
    loaded: false,
    loading: false,
    error: '',
    items: [],
    total: 0,
    pages: 1,
    currentUserId: null
  };

  function isAdminRole(role) {
    return role === 'super_admin' || role === 'admin';
  }

  function roleText(role) {
    if (role === 'super_admin') return '超级管理员';
    if (role === 'admin') return '管理员';
    return '普通用户';
  }

  function initialOf(text) {
    var s = String(text || '?').trim();
    return s ? s.charAt(0).toUpperCase() : '?';
  }

  function shortTime(str) {
    if (!str) return '—';
    var s = String(str);
    return s.length >= 16 ? s.slice(0, 16) : s;
  }

  function findUserById(id) {
    for (var i = 0; i < usersState.items.length; i++) {
      if (String(usersState.items[i].id) === String(id)) return usersState.items[i];
    }
    return null;
  }

  function buildUserRow(u) {
    var tr = document.createElement('tr');
    tr.setAttribute('data-user-row', String(u.id));

    var tdUser = el('td');
    var cell = el('div', 'console-user-cell');
    var av = el('span', 'console-user-avatar', initialOf(u.displayName || u.username));
    av.setAttribute('aria-hidden', 'true');
    cell.appendChild(av);
    var meta = el('div', 'console-user-meta');
    meta.appendChild(el('div', 'console-cell-title', u.displayName || u.username || '用户'));
    meta.appendChild(el('div', 'console-cell-sub', '@' + (u.username || '')));
    cell.appendChild(meta);
    tdUser.appendChild(cell);
    tr.appendChild(tdUser);

    var tdMail = el('td');
    tdMail.appendChild(el('div', 'console-cell-sub', u.email || '未绑定'));
    var uuid = el('div', 'console-cell-sub console-cell-truncate', u.uuid || '—');
    uuid.title = u.uuid || '';
    tdMail.appendChild(uuid);
    tr.appendChild(tdMail);

    var tdRole = el('td');
    tdRole.appendChild(el('span', 'console-tag' + (isAdminRole(u.role) ? ' console-tag-accent' : ''), roleText(u.role)));
    tr.appendChild(tdRole);

    var active = u.status === 'active';
    var tdStatus = el('td');
    tdStatus.appendChild(el('span', 'console-tag ' + (active ? 'console-tag-ok' : 'console-tag-danger'), active ? '正常' : '已禁用'));
    tr.appendChild(tdStatus);

    var tdCreated = el('td', '', shortTime(u.createdAt));
    tdCreated.title = u.createdAt || '';
    tr.appendChild(tdCreated);

    var tdLogin = el('td', '', shortTime(u.lastLoginAt));
    tdLogin.title = u.lastLoginAt || '';
    tr.appendChild(tdLogin);

    var tdAct = el('td');
    var acts = el('div', 'console-user-actions');
    var isSelf = usersState.currentUserId != null && String(usersState.currentUserId) === String(u.id);
    if (isSelf) {
      var selfTag = el('span', 'console-cell-sub', '当前账号');
      selfTag.title = '不能禁用或降级当前登录账号';
      acts.appendChild(selfTag);
    } else {
      var roleBtn = el('button', 'console-link-btn', isAdminRole(u.role) ? '取消管理员' : '设为管理员');
      roleBtn.type = 'button';
      roleBtn.setAttribute('data-user-role-set', isAdminRole(u.role) ? 'user' : 'super_admin');
      roleBtn.setAttribute('data-user-id', String(u.id));
      acts.appendChild(roleBtn);
      var statusBtn = el('button', 'console-link-btn' + (active ? ' console-link-danger' : ''), active ? '禁用' : '启用');
      statusBtn.type = 'button';
      statusBtn.setAttribute('data-user-status-set', active ? 'disabled' : 'active');
      statusBtn.setAttribute('data-user-id', String(u.id));
      acts.appendChild(statusBtn);
    }
    tdAct.appendChild(acts);
    tr.appendChild(tdAct);

    return tr;
  }

  function appendUsersEmpty(text) {
    var tbody = $('#usersTableBody');
    if (!tbody) return;
    var tr = document.createElement('tr');
    var td = document.createElement('td');
    td.colSpan = 7;
    td.appendChild(el('div', 'console-empty', text));
    tr.appendChild(td);
    tbody.appendChild(tr);
  }

  function renderUsers() {
    var tbody = $('#usersTableBody');
    if (!tbody) return;
    tbody.textContent = '';

    if (usersState.loading && !usersState.loaded) {
      appendUsersEmpty('正在加载…');
    } else if (usersState.error) {
      appendUsersEmpty('加载失败：' + usersState.error);
    } else if (!usersState.items.length) {
      appendUsersEmpty((usersState.query || usersState.filter !== 'all') ? '没有符合条件的用户' : '暂无注册用户');
    } else {
      usersState.items.forEach(function (u) { tbody.appendChild(buildUserRow(u)); });
    }

    setText('#usersCount', '共 ' + usersState.total + ' 位用户');
    setText('#usersPageInfo', '第 ' + usersState.page + ' / ' + usersState.pages + ' 页 · 共 ' + usersState.total + ' 条'
      + (usersState.loading ? ' · 加载中…' : ''));
    var prev = $('#usersPrev'), next = $('#usersNext');
    if (prev) prev.disabled = usersState.page <= 1;
    if (next) next.disabled = usersState.page >= usersState.pages;
  }

  function loadUsers() {
    if (usersState.loading) return Promise.resolve();
    usersState.loading = true;
    usersState.error = '';
    var cached = (window.Auth && window.Auth.get) ? window.Auth.get() : null;
    if (cached && cached.id != null) usersState.currentUserId = cached.id;
    renderUsers();

    var params = new URLSearchParams();
    if (usersState.query.trim()) params.set('q', usersState.query.trim());
    if (usersState.filter === 'admin' || usersState.filter === 'user') params.set('role', usersState.filter);
    if (usersState.filter === 'disabled') params.set('status', 'disabled');
    params.set('page', String(usersState.page));
    params.set('pageSize', String(usersState.pageSize));

    return adminApi('/api/admin/users.php?' + params.toString()).then(function (data) {
      usersState.loading = false;
      usersState.loaded = true;
      usersState.items = Array.isArray(data.items) ? data.items : [];
      usersState.total = Number(data.total) || 0;
      usersState.page = Number(data.page) || 1;
      usersState.pages = Number(data.pages) || 1;
      renderUsers();
      if (usersState.currentUserId == null && window.Auth && window.Auth.ready) {
        window.Auth.ready().then(function (user) {
          if (user && user.id != null) {
            usersState.currentUserId = user.id;
            renderUsers();
          }
        });
      }
    }).catch(function (err) {
      usersState.loading = false;
      usersState.loaded = true;
      usersState.error = (err && err.message) ? err.message : '加载失败';
      usersState.items = [];
      usersState.total = 0;
      usersState.pages = 1;
      if (!handleAdminError(err, '用户列表加载失败')) {
        renderUsers();
      }
    });
  }

  function updateUser(id, payload) {
    var body = { id: Number(id) };
    if (payload && payload.role) body.role = payload.role;
    if (payload && payload.status) body.status = payload.status;
    return adminApi('/api/admin/user.php', { method: 'POST', body: body }).then(function (data) {
      var updated = data.user;
      if (updated) {
        for (var i = 0; i < usersState.items.length; i++) {
          if (String(usersState.items[i].id) === String(updated.id)) {
            usersState.items[i] = updated;
            break;
          }
        }
      }
      renderUsers();
      toast('用户信息已更新');
      loadStats();
      // 重新拉取当前筛选结果（例如在「管理员 / 已禁用」筛选下移出被修改的用户）
      loadUsers();
    }).catch(function (err) {
      if (!handleAdminError(err, '操作失败')) {
        toast((err && err.message) ? err.message : '操作失败');
      }
    });
  }

  function initUsersEvents() {
    var search = $('#usersSearch');
    var timer = null;
    if (search) {
      search.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          usersState.query = search.value || '';
          usersState.page = 1;
          loadUsers();
        }, 250);
      });
    }

    $all('.console-chip[data-user-filter]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        usersState.filter = chip.getAttribute('data-user-filter') || 'all';
        usersState.page = 1;
        $all('.console-chip[data-user-filter]').forEach(function (c) {
          c.classList.toggle('is-active', c === chip);
        });
        loadUsers();
      });
    });

    var refresh = $('#usersRefreshBtn');
    if (refresh) {
      refresh.addEventListener('click', function () {
        loadUsers().then(function () { loadStats(); });
      });
    }

    var prev = $('#usersPrev');
    if (prev) {
      prev.addEventListener('click', function () {
        if (usersState.page > 1) { usersState.page -= 1; loadUsers(); }
      });
    }
    var next = $('#usersNext');
    if (next) {
      next.addEventListener('click', function () {
        if (usersState.page < usersState.pages) { usersState.page += 1; loadUsers(); }
      });
    }

    var tbody = $('#usersTableBody');
    if (tbody) {
      tbody.addEventListener('click', function (e) {
        var btn = (e.target && e.target.closest) ? e.target.closest('[data-user-role-set],[data-user-status-set]') : null;
        if (!btn) return;
        var id = btn.getAttribute('data-user-id');
        var user = findUserById(id);
        if (!user) return;
        var label = user.displayName ? (user.displayName + ' (@' + user.username + ')') : ('@' + user.username);
        if (btn.hasAttribute('data-user-role-set')) {
          var newRole = btn.getAttribute('data-user-role-set');
          var roleMsg = newRole === 'super_admin'
            ? '确定将 ' + label + ' 设为超级管理员吗？'
            : '确定取消 ' + label + ' 的管理员权限吗？';
          askConfirm(newRole === 'super_admin' ? '设为管理员' : '取消管理员', roleMsg, function () {
            updateUser(user.id, { role: newRole });
          });
        } else {
          var newStatus = btn.getAttribute('data-user-status-set');
          var statusMsg = newStatus === 'disabled'
            ? '确定禁用 ' + label + ' 吗？禁用后该用户将无法登录本站，其现有会话也会在下次请求时失效。'
            : '确定启用 ' + label + ' 吗？启用后该用户可重新登录。';
          askConfirm(newStatus === 'disabled' ? '禁用用户' : '启用用户', statusMsg, function () {
            updateUser(user.id, { status: newStatus });
          });
        }
      });
    }
  }

  /* ============================================================
   * 全局按键
   * ============================================================ */
  function initKeys() {
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        var ids = ['confirmModal', 'exportModal', 'gameModal'];
        for (var i = 0; i < ids.length; i++) {
          var m = document.getElementById(ids[i]);
          if (m && !m.hidden) { closeModalEl(m); return; }
        }
        closeDrawer();
        return;
      }
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
        var gm = $('#gameModal');
        if (gm && !gm.hidden) {
          e.preventDefault();
          var btn = gm.querySelector('button[type="submit"]');
          if (btn) btn.click();
        }
      }
    });
  }

  /* ============================================================
   * 启动
   * ============================================================ */
  function boot() {
    layout = $('.console-layout');
    initAdminInfo();
    initTheme();
    initDrawer();
    initLogout();
    initViews();
    initKeys();
    initConfirm();
    initExport();
    initGamesEvents();
    initGameForm();
    initHotEvents();
    initUsersEvents();
    renderSettings();
    loadStats();

    loadStore().then(function () {
      refreshAll();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
