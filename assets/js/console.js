/**
 * 管理后台 /console —— 交互脚本（仅 console 页使用）
 * 原生 JS，零依赖：
 *  - 视图路由（/console/?view=dashboard|games|hot|comments|users|settings）
 *  - 总览统计、最近收录
 *  - 游戏管理（通过 /api/admin/games.php 读取与持久化 data/all.json + data/hot.json，
 *    搜索 / 筛选 / 分页 / 选择批量 / 新增 / 编辑 / 删除 / 热门开关 / 导出 JSON / 刷新）
 *  - 热门推荐（通过 /api/admin/hot.php 持久化排序上移下移、移除热门）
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
      document.body.appendChild(node);
    }
    node.setAttribute('role', 'status');
    node.setAttribute('aria-live', 'polite');
    node.setAttribute('aria-atomic', 'true');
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
   * 数据层：/api/admin/games.php + /api/admin/hot.php
   * 游戏与热门直接持久化到 data/all.json、data/hot.json
   * ============================================================ */
  var store = {
    loaded: false,
    error: '',
    all: [],
    hot: [],
    saving: false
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
  function applyStoreData(data) {
    if (!data) return;
    if (Array.isArray(data.games)) store.all = normalizeList(data.games);
    if (Array.isArray(data.hot)) store.hot = normalizeList(data.hot);
    store.loaded = true;
    store.error = '';
    normalizeHot();
  }
  function loadStore() {
    store.error = '';
    return adminApi('/api/admin/games.php').then(function (data) {
      applyStoreData(data);
      // 清理旧版演示阶段遗留的浏览器草稿
      try { localStorage.removeItem(STORAGE_KEY); } catch (e) { /* 忽略 */ }
      return store;
    }).catch(function (err) {
      store.loaded = true;
      store.error = (err && err.message) ? err.message : '加载失败';
      store.all = [];
      store.hot = [];
      if (!handleAdminError(err, '游戏数据加载失败')) {
        // 错误已写入 store.error，由视图空态展示
      }
      return store;
    });
  }
  function reloadStore() {
    store.loaded = false;
    store.error = '';
    refreshAll();
    return loadStore().then(function () {
      refreshAll();
      return store;
    });
  }
  function gameMutation(path, method, body, fallback) {
    if (store.saving) {
      toast('正在保存，请稍候…');
      return Promise.resolve(null);
    }
    store.saving = true;
    return adminApi(path, { method: method, body: body }).then(function (data) {
      store.saving = false;
      applyStoreData(data);
      refreshAll();
      return data;
    }).catch(function (err) {
      store.saving = false;
      if (!handleAdminError(err, fallback || '保存失败')) {
        toast((err && err.message) ? err.message : (fallback || '保存失败'));
      }
      return null;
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
  function hotNames() {
    return store.hot.map(function (h) { return h.name; });
  }
  function addGame(game) {
    return gameMutation('/api/admin/games.php', 'POST', copyGame(game), '新增游戏失败').then(function (data) {
      if (data) toast('已新增游戏：' + game.name);
      return !!data;
    });
  }
  function updateGame(originalName, game) {
    var body = copyGame(game);
    body.originalName = originalName;
    return gameMutation('/api/admin/games.php', 'PUT', body, '保存游戏失败').then(function (data) {
      if (data) toast('已保存修改：' + game.name);
      return !!data;
    });
  }
  function removeGames(names, fallback) {
    return gameMutation('/api/admin/games.php', 'DELETE', { names: names }, fallback || '删除游戏失败').then(function (data) {
      if (data) {
        var count = (data.removed && data.removed.length) ? data.removed.length : names.length;
        toast('已删除 ' + count + ' 个游戏');
      }
      return !!data;
    });
  }
  function saveHotOrder(names, fallback) {
    // 成功返回响应对象（含 games / hot），失败或并发保护返回 null
    return gameMutation('/api/admin/hot.php', 'PUT', { names: names }, fallback || '保存热门列表失败');
  }
  function setHotBatch(names, on) {
    var order = hotNames();
    var changed = false;
    names.forEach(function (name) {
      if (!findGame(name)) return;
      var idx = order.indexOf(name);
      if (on) {
        if (idx === -1) { order.push(name); changed = true; }
      } else if (idx !== -1) {
        order.splice(idx, 1);
        changed = true;
      }
    });
    if (!changed) return Promise.resolve(false);
    return saveHotOrder(order);
  }
  function moveHot(name, dir) {
    var idx = -1;
    for (var i = 0; i < store.hot.length; i++) {
      if (store.hot[i].name === name) { idx = i; break; }
    }
    var target = idx + dir;
    if (idx < 0 || target < 0 || target >= store.hot.length) return Promise.resolve(false);
    var order = hotNames();
    var tmp = order[idx];
    order[idx] = order[target];
    order[target] = tmp;
    return saveHotOrder(order, '调整热门顺序失败');
  }

  /* ============================================================
   * 视图路由
   * ============================================================ */
  var VIEWS = ['dashboard', 'games', 'hot', 'comments', 'users', 'risk', 'settings'];
  var VIEW_TITLES = {
    dashboard: '总览',
    games: '游戏管理',
    hot: '热门推荐',
    comments: '评论审核',
    users: '用户管理',
    risk: '风控',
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
    else if (view === 'risk') loadRisk();
    else if (view === 'settings') loadAdminSettings();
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
  var MODAL_FOCUS = {
    gameModal: '#gameName',
    userModal: '#userCreateUsername',
    confirmModal: '#confirmOk',
    exportModal: '#exportAll'
  };
  function openModalEl(modal) {
    if (!modal) return;
    if (window.A11y) window.A11y.open(modal, MODAL_FOCUS[modal.id] || '');
    else modal.hidden = false;
    document.body.classList.add('modal-open');
  }
  var confirmCb = null;
  function closeModalEl(modal) {
    if (!modal) return;
    if (modal.id === 'confirmModal') confirmCb = null;
    if (window.A11y) window.A11y.close(modal);
    else modal.hidden = true;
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
      + (store.saving ? ' · 保存中…' : ''));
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

    var refreshBtn = $('#gamesRefreshBtn');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        selected = {};
        gamesState.page = 1;
        reloadStore().then(function () {
          if (!store.error) toast('已刷新服务器数据');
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
          var willHot = !isHot(name);
          setHotBatch([name], willHot).then(function (res) {
            if (res) toast(willHot ? ('已设为热门：' + name) : ('已取消热门：' + name));
          });
        } else if (t.hasAttribute('data-edit')) {
          openGameModal(t.getAttribute('data-edit'));
        } else if (t.hasAttribute('data-del')) {
          var delName = t.getAttribute('data-del');
          askConfirm('删除游戏', '确定删除「' + delName + '」吗？删除后若其在热门列表中也会一并移除，数据将直接写入服务器 data/*.json。', function () {
            removeGames([delName]).then(function (ok) {
              if (ok) delete selected[delName];
            });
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
        setHotBatch(names, true).then(function (res) {
          if (res === false) toast('所选游戏已全部为热门');
          else if (res) toast('已将 ' + names.length + ' 个游戏设为热门');
        });
      });
    }
    var batchCool = $('#batchCool');
    if (batchCool) {
      batchCool.addEventListener('click', function () {
        var names = selectedNames();
        if (!names.length) return;
        setHotBatch(names, false).then(function (res) {
          if (res === false) toast('所选游戏均不是热门');
          else if (res) toast('已取消 ' + names.length + ' 个游戏的热门');
        });
      });
    }
    var batchDelete = $('#batchDelete');
    if (batchDelete) {
      batchDelete.addEventListener('click', function () {
        var names = selectedNames();
        if (!names.length) return;
        askConfirm('批量删除', '确定删除选中的 ' + names.length + ' 个游戏吗？数据将直接写入服务器 data/*.json。', function () {
          removeGames(names).then(function (ok) {
            if (!ok) return;
            names.forEach(function (n) { delete selected[n]; });
            refreshAll();
          });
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
        updateGame(editingName, game).then(function (ok) {
          if (!ok) return;
          if (renamed && selected[editingName]) {
            delete selected[editingName];
            selected[name] = true;
          }
          closeModalEl($('#gameModal'));
          refreshAll();
        });
      } else {
        addGame(game).then(function (ok) {
          if (!ok) return;
          closeModalEl($('#gameModal'));
          refreshAll();
        });
      }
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
        moveHot(t.getAttribute('data-hot-up'), -1);
      } else if (t.hasAttribute('data-hot-down')) {
        moveHot(t.getAttribute('data-hot-down'), 1);
      } else if (t.hasAttribute('data-hot-rm')) {
        var name = t.getAttribute('data-hot-rm');
        askConfirm('移除热门', '确定将「' + name + '」移出热门推荐吗？', function () {
          setHotBatch([name], false).then(function (res) {
            if (res) toast('已移除热门：' + name);
          });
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
   * 管理员创建用户（不受邮箱后缀白名单限制）
   * ============================================================ */
  function showUserCreateFormMsg(text) {
    var m = $('#userCreateMsg');
    if (!m) return;
    if (!text) { m.hidden = true; m.textContent = ''; return; }
    m.textContent = text;
    m.hidden = false;
  }

  function openUserCreateModal() {
    var modal = $('#userModal');
    if (!modal) return;
    setVal('#userCreateUsername', '');
    setVal('#userCreateNickname', '');
    setVal('#userCreateEmail', '');
    setVal('#userCreatePassword', '');
    var role = $('#userCreateRole');
    if (role) role.value = 'user';
    showUserCreateFormMsg('');
    openModalEl(modal);
    var f = $('#userCreateUsername');
    if (f) f.focus();
  }

  function initUserCreate() {
    var modal = $('#userModal');
    if (!modal) return;
    $all('[data-close-user]').forEach(function (n) {
      n.addEventListener('click', function () { closeModalEl(modal); });
    });
    var addBtn = $('#usersAddBtn');
    if (addBtn) addBtn.addEventListener('click', openUserCreateModal);

    var form = $('#userCreateForm');
    if (!form) return;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      showUserCreateFormMsg('');
      var username = $('#userCreateUsername') ? $('#userCreateUsername').value.trim() : '';
      var nickname = $('#userCreateNickname') ? $('#userCreateNickname').value.trim() : '';
      var email = $('#userCreateEmail') ? $('#userCreateEmail').value.trim() : '';
      var password = $('#userCreatePassword') ? $('#userCreatePassword').value : '';
      var roleEl = $('#userCreateRole');
      var role = roleEl ? roleEl.value : 'user';

      if (!username || !/^[A-Za-z0-9_-]{3,32}$/.test(username)) {
        showUserCreateFormMsg('用户名需为 3–32 位，仅支持字母、数字、下划线和连字符'); return;
      }
      if (nickname.length > 50) { showUserCreateFormMsg('昵称不能超过 50 个字符'); return; }
      if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showUserCreateFormMsg('请输入正确的邮箱地址'); return;
      }
      if (!password || password.length < 5 || password.length > 257) {
        showUserCreateFormMsg('密码长度需为 5–257 位'); return;
      }
      if (!/^[A-Za-z0-9!@#$%^&*.?]+$/.test(password)) {
        showUserCreateFormMsg('密码仅支持字母、数字和 !@#$%^&*.? 字符'); return;
      }

      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;
      adminApi('/api/admin/user_create.php', {
        method: 'POST',
        body: { username: username, nickname: nickname, email: email, password: password, role: role }
      }).then(function (data) {
        if (submitBtn) submitBtn.disabled = false;
        closeModalEl(modal);
        toast('用户已创建：@' + ((data.user && data.user.username) || username));
        loadUsers();
        loadStats();
      }).catch(function (err) {
        if (submitBtn) submitBtn.disabled = false;
        if (handleAdminError(err, '创建用户失败')) return;
        showUserCreateFormMsg(err && err.message ? err.message : '创建用户失败');
      });
    });
  }

  /* ============================================================
   * 站点设置（TOML：邮箱后缀 / SMTP / 验证与风控策略）
   * ============================================================ */
  var adminSettingsState = { loaded: false, loading: false, data: null, suffixes: [] };

  function showSettingsMsg(sel, msg) {
    var el = $(sel);
    if (!el) return;
    if (!msg) { el.hidden = true; el.textContent = ''; return; }
    el.textContent = msg;
    el.hidden = false;
  }

  function renderSuffixList() {
    var wrap = $('#suffixList');
    if (!wrap) return;
    wrap.textContent = '';
    var list = adminSettingsState.suffixes || [];
    setText('#suffixCount', list.length + ' 个');
    if (!list.length) {
      wrap.appendChild(el('span', 'console-cell-sub', '当前未配置邮箱后缀（至少添加一个；开放全部请填 *）'));
      return;
    }
    list.forEach(function (s) {
      var chip = el('span', 'console-suffix-chip');
      chip.appendChild(el('span', '', s === '*' ? '*（全部开放）' : s));
      var btn = el('button', '', '×');
      btn.type = 'button';
      btn.setAttribute('data-suffix-remove', s);
      btn.setAttribute('aria-label', '移除后缀 ' + s);
      chip.appendChild(btn);
      wrap.appendChild(chip);
    });
  }

  function fillSettingsForm() {
    var s = adminSettingsState.data || {};
    var reg = s.registration || {};
    var smtp = s.smtp || {};
    var ev = s.email_verify || {};
    var tf = s.two_factor || {};
    var risk = s.risk || {};

    setVal('#smtpHost', smtp.host || '');
    setVal('#smtpPort', String(smtp.port || 465));
    var secure = $('#smtpSecure');
    if (secure) secure.value = smtp.secure || 'ssl';
    setVal('#smtpUser', smtp.username || '');
    setVal('#smtpPass', '');
    setVal('#smtpFromEmail', smtp.from_email || '');
    setVal('#smtpFromName', smtp.from_name || '雾港·纸月');
    setVal('#smtpTimeout', String(smtp.timeout || 15));

    var tag = $('#smtpStatusTag');
    if (tag) {
      var configured = !!(smtp.host && smtp.from_email);
      tag.textContent = configured ? '已配置' : '未配置';
      tag.classList.toggle('console-tag-accent', configured);
    }
    var passHint = $('#smtpPasswordHint');
    if (passHint) {
      passHint.textContent = smtp.hasPassword
        ? '已保存 SMTP 密码（不回显）；留空则保持原密码。配置后注册页才会启用邮箱验证码。'
        : '尚未设置 SMTP 密码。配置主机、发件邮箱且密码正确后，注册页才会启用邮箱验证码。';
    }

    var chk = $('#setRequireEmailVerify');
    if (chk) chk.checked = !!reg.require_email_verification;
    setVal('#setMaxRequests', String(ev.max_requests || 10));
    setVal('#setWindowMinutes', String(ev.window_minutes || 10));
    setVal('#setBlockMinutes', String(ev.block_minutes || 30));
    setVal('#setCodeTtl', String(ev.code_ttl_minutes || 10));
    setVal('#setMaxAttempts', String(ev.max_attempts || 5));

    var allowTotp = $('#setAllowTotp');
    if (allowTotp) allowTotp.checked = tf.allow_totp !== false;
    var allowEmail = $('#setAllowEmail');
    if (allowEmail) allowEmail.checked = tf.allow_email !== false;
    setVal('#setTwoFactorTtl', String(tf.code_ttl_minutes || 10));
    setVal('#setTotpIssuer', tf.totp_issuer || '雾港·纸月');

    var riskEnabled = $('#setRiskEnabled');
    if (riskEnabled) riskEnabled.checked = risk.enabled !== false;
    var trustProxy = $('#setTrustProxy');
    if (trustProxy) trustProxy.checked = !!risk.trust_proxy;
  }

  function applySettingsResponse(data) {
    var s = (data && data.settings) ? data.settings : null;
    if (!s) return;
    adminSettingsState.data = s;
    adminSettingsState.suffixes = ((s.registration && s.registration.allowed_email_suffixes) || []).slice();
    renderSuffixList();
    fillSettingsForm();
  }

  function loadAdminSettings() {
    if (adminSettingsState.loading) return Promise.resolve();
    adminSettingsState.loading = true;
    return adminApi('/api/admin/settings.php').then(function (data) {
      adminSettingsState.loading = false;
      adminSettingsState.loaded = true;
      applySettingsResponse(data);
    }).catch(function (err) {
      adminSettingsState.loading = false;
      if (!handleAdminError(err, '设置加载失败')) {
        showSettingsMsg('#smtpMsg', err && err.message ? err.message : '设置加载失败');
      }
    });
  }

  function saveSuffixes(next) {
    showSettingsMsg('#suffixMsg', '');
    if (!next || !next.length) {
      showSettingsMsg('#suffixMsg', '邮箱后缀白名单不能为空；如需放开全部请填写 *（全部开放）');
      return Promise.resolve();
    }
    return adminApi('/api/admin/settings.php', {
      method: 'POST',
      body: { registration: { allowed_email_suffixes: next } }
    }).then(function (data) {
      applySettingsResponse(data);
      toast('邮箱后缀白名单已更新');
    }).catch(function (err) {
      if (handleAdminError(err, '保存后缀失败')) return;
      showSettingsMsg('#suffixMsg', err && err.message ? err.message : '保存后缀失败');
    });
  }

  function initSettings() {
    var suffixAdd = $('#suffixAddBtn');
    if (suffixAdd) {
      suffixAdd.addEventListener('click', function () {
        showSettingsMsg('#suffixMsg', '');
        var input = $('#suffixInput');
        var raw = input ? (input.value || '').trim().toLowerCase() : '';
        raw = raw.replace(/^@+/, '').replace(/^\.+/, '');
        if (!raw) {
          showSettingsMsg('#suffixMsg', '请输入邮箱后缀');
          if (input) input.focus();
          return;
        }
        if (raw === '*') {
          if (adminSettingsState.suffixes.length === 1 && adminSettingsState.suffixes[0] === '*') {
            showSettingsMsg('#suffixMsg', '当前已设置为全部开放（*）');
            return;
          }
          saveSuffixes(['*']).then(function () {
            if (input) input.value = '';
          });
          return;
        }
        if (!/^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/.test(raw)) {
          showSettingsMsg('#suffixMsg', '邮箱后缀格式不正确，例如 qq.com；全部开放请填 *');
          if (input) input.focus();
          return;
        }
        var next;
        if (adminSettingsState.suffixes.indexOf('*') > -1) {
          // 当前为全部开放：添加具体后缀时替换为受限白名单
          next = [raw];
        } else {
          if (adminSettingsState.suffixes.indexOf(raw) > -1) {
            showSettingsMsg('#suffixMsg', '该后缀已在白名单中');
            return;
          }
          next = adminSettingsState.suffixes.slice();
          next.push(raw);
        }
        saveSuffixes(next).then(function () {
          if (input) input.value = '';
        });
      });
    }

    var suffixInput = $('#suffixInput');
    if (suffixInput) {
      suffixInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          if (suffixAdd) suffixAdd.click();
        }
      });
    }

    var suffixList = $('#suffixList');
    if (suffixList) {
      suffixList.addEventListener('click', function (e) {
        var btn = (e.target && e.target.closest) ? e.target.closest('[data-suffix-remove]') : null;
        if (!btn) return;
        var s = btn.getAttribute('data-suffix-remove');
        var next = adminSettingsState.suffixes.filter(function (x) { return x !== s; });
        if (!next.length) {
          showSettingsMsg('#suffixMsg', '邮箱后缀白名单不能为空；如需放开全部请填写 *（全部开放）');
          return;
        }
        saveSuffixes(next);
      });
    }

    var smtpForm = $('#smtpForm');
    if (smtpForm) {
      smtpForm.addEventListener('submit', function (e) {
        e.preventDefault();
        showSettingsMsg('#smtpMsg', '');
        var host = $('#smtpHost') ? $('#smtpHost').value.trim() : '';
        var port = parseInt($('#smtpPort') ? $('#smtpPort').value : '465', 10);
        var secure = $('#smtpSecure') ? $('#smtpSecure').value : 'ssl';
        var username = $('#smtpUser') ? $('#smtpUser').value.trim() : '';
        var password = $('#smtpPass') ? $('#smtpPass').value : '';
        var fromEmail = $('#smtpFromEmail') ? $('#smtpFromEmail').value.trim() : '';
        var fromName = $('#smtpFromName') ? $('#smtpFromName').value.trim() : '';
        var timeout = parseInt($('#smtpTimeout') ? $('#smtpTimeout').value : '15', 10);
        if (isNaN(port) || port < 1 || port > 65535) {
          showSettingsMsg('#smtpMsg', 'SMTP 端口需为 1–65535'); return;
        }
        if (fromEmail && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fromEmail)) {
          showSettingsMsg('#smtpMsg', '发件邮箱格式不正确'); return;
        }
        if (isNaN(timeout)) timeout = 15;
        var submitBtn = smtpForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        adminApi('/api/admin/settings.php', {
          method: 'POST',
          body: {
            smtp: {
              host: host,
              port: port,
              secure: secure,
              username: username,
              password: password,
              from_email: fromEmail,
              from_name: fromName,
              timeout: timeout
            }
          }
        }).then(function (data) {
          if (submitBtn) submitBtn.disabled = false;
          applySettingsResponse(data);
          toast('SMTP 设置已保存');
        }).catch(function (err) {
          if (submitBtn) submitBtn.disabled = false;
          if (handleAdminError(err, 'SMTP 设置保存失败')) return;
          showSettingsMsg('#smtpMsg', err && err.message ? err.message : 'SMTP 设置保存失败');
        });
      });
    }

    var smtpTestBtn = $('#smtpTestBtn');
    if (smtpTestBtn) {
      smtpTestBtn.addEventListener('click', function () {
        showSettingsMsg('#smtpMsg', '');
        var to = $('#smtpTestTo') ? $('#smtpTestTo').value.trim() : '';
        if (!to || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(to)) {
          showSettingsMsg('#smtpMsg', '请输入正确的测试收件邮箱'); return;
        }
        smtpTestBtn.disabled = true;
        var oldText = smtpTestBtn.textContent;
        smtpTestBtn.textContent = '发送中…';
        adminApi('/api/admin/smtp_test.php', { method: 'POST', body: { to: to } }).then(function () {
          smtpTestBtn.disabled = false;
          smtpTestBtn.textContent = oldText;
          toast('测试邮件已发送，请检查收件箱');
        }).catch(function (err) {
          smtpTestBtn.disabled = false;
          smtpTestBtn.textContent = oldText;
          if (handleAdminError(err, '测试邮件发送失败')) return;
          showSettingsMsg('#smtpMsg', err && err.message ? err.message : '测试邮件发送失败');
        });
      });
    }

    var securityForm = $('#securityForm');
    if (securityForm) {
      securityForm.addEventListener('submit', function (e) {
        e.preventDefault();
        showSettingsMsg('#securityFormMsg', '');
        function num(sel, fallback) {
          var n = $(sel);
          var v = n ? parseInt(n.value, 10) : NaN;
          return isNaN(v) ? fallback : v;
        }
        var body = {
          registration: {
            require_email_verification: !!($('#setRequireEmailVerify') && $('#setRequireEmailVerify').checked)
          },
          email_verify: {
            max_requests: num('#setMaxRequests', 10),
            window_minutes: num('#setWindowMinutes', 10),
            block_minutes: num('#setBlockMinutes', 30),
            code_ttl_minutes: num('#setCodeTtl', 10),
            max_attempts: num('#setMaxAttempts', 5)
          },
          two_factor: {
            allow_totp: !!($('#setAllowTotp') && $('#setAllowTotp').checked),
            allow_email: !!($('#setAllowEmail') && $('#setAllowEmail').checked),
            code_ttl_minutes: num('#setTwoFactorTtl', 10),
            totp_issuer: ($('#setTotpIssuer') ? $('#setTotpIssuer').value.trim() : '') || '雾港·纸月'
          },
          risk: {
            enabled: !!($('#setRiskEnabled') && $('#setRiskEnabled').checked),
            trust_proxy: !!($('#setTrustProxy') && $('#setTrustProxy').checked)
          }
        };
        var submitBtn = securityForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        adminApi('/api/admin/settings.php', { method: 'POST', body: body }).then(function (data) {
          if (submitBtn) submitBtn.disabled = false;
          applySettingsResponse(data);
          toast('验证与风控设置已保存');
        }).catch(function (err) {
          if (submitBtn) submitBtn.disabled = false;
          if (handleAdminError(err, '保存失败')) return;
          showSettingsMsg('#securityFormMsg', err && err.message ? err.message : '保存失败');
        });
      });
    }
  }

  /* ============================================================
   * 风控（IP 封禁 + 风控日志）
   * ============================================================ */
  var riskState = { loading: false, loaded: false, blocks: [], logs: [], policy: null };
  var RISK_EVENT_LABELS = {
    ip_blocked_access: '封禁 IP 访问被拦截',
    email_code_request: '申请邮箱验证码',
    email_code_rate_limit: '验证码申请超限（自动临时封禁）',
    email_code_send_failed: '验证码邮件发送失败',
    email_code_failed: '验证码校验失败',
    ip_block_added: '添加 IP 封禁',
    ip_block_removed: '移除 IP 封禁',
    login_failed: '登录失败',
    two_factor_failed: '二次验证失败',
    two_factor_changed: '二级验证设置变更',
    device_removed: '移除登录设备',
    admin_user_created: '管理员创建用户',
    admin_settings_updated: '管理员更新设置',
    admin_game_created: '管理员新增游戏',
    admin_game_updated: '管理员编辑游戏',
    admin_game_deleted: '管理员删除游戏',
    admin_hot_updated: '管理员更新热门',
    smtp_test_sent: 'SMTP 测试成功',
    smtp_test_failed: 'SMTP 测试失败'
  };

  function riskEventLabel(code) {
    return RISK_EVENT_LABELS[code] || code;
  }

  function appendRiskEmpty(tbody, cols, text) {
    var tr = document.createElement('tr');
    var td = el('td');
    td.colSpan = cols;
    td.appendChild(el('div', 'console-empty', text));
    tr.appendChild(td);
    tbody.appendChild(tr);
  }

  function renderRiskBlocks() {
    var tbody = $('#riskBlocksBody');
    if (!tbody) return;
    tbody.textContent = '';
    var blocks = riskState.blocks || [];
    var activeCount = blocks.filter(function (b) { return b.active; }).length;
    setText('#riskBlockCount', '共 ' + blocks.length + ' 条封禁 · 生效 ' + activeCount + ' 条');
    if (!riskState.loaded && riskState.loading) {
      appendRiskEmpty(tbody, 7, '正在加载…');
      return;
    }
    if (!blocks.length) {
      appendRiskEmpty(tbody, 7, '暂无 IP 封禁记录');
      return;
    }
    blocks.forEach(function (b) {
      var tr = document.createElement('tr');
      var tdIp = el('td');
      tdIp.appendChild(el('code', 'console-cell-strong', b.ip));
      tr.appendChild(tdIp);

      var tdType = el('td');
      tdType.appendChild(el('span', 'console-tag' + (b.type === 'blacklist' ? ' console-tag-danger' : ' console-tag-accent'), b.type === 'blacklist' ? '永久黑名单' : '临时黑名单'));
      tr.appendChild(tdType);

      var tdStatus = el('td');
      tdStatus.appendChild(el('span', 'console-tag' + (b.active ? ' console-tag-ok' : ''), b.active ? '生效中' : '已过期'));
      tr.appendChild(tdStatus);

      tr.appendChild(el('td', '', b.type === 'blacklist' ? '永久' : (b.expiresAt || '—')));
      var tdReason = el('td');
      tdReason.appendChild(el('div', 'console-log-detail', b.reason || '—'));
      tr.appendChild(tdReason);
      tr.appendChild(el('td', '', b.createdAt || '—'));

      var tdAct = el('td');
      var acts = el('div', 'console-row-actions');
      var rm = el('button', 'console-link-btn console-link-danger', '移除');
      rm.type = 'button';
      rm.setAttribute('data-risk-remove', b.ip);
      acts.appendChild(rm);
      tdAct.appendChild(acts);
      tr.appendChild(tdAct);
      tbody.appendChild(tr);
    });
  }

  function renderRiskLogs() {
    var tbody = $('#riskLogsBody');
    if (!tbody) return;
    tbody.textContent = '';
    var logs = riskState.logs || [];
    if (!riskState.loaded && riskState.loading) {
      appendRiskEmpty(tbody, 4, '正在加载…');
      return;
    }
    if (!logs.length) {
      appendRiskEmpty(tbody, 4, '暂无风控日志');
      return;
    }
    logs.forEach(function (log) {
      var tr = document.createElement('tr');
      tr.appendChild(el('td', '', log.createdAt || '—'));
      tr.appendChild(el('td', '', log.ip || '—'));
      var tdEvent = el('td');
      var evt = el('span', 'console-log-event', riskEventLabel(log.event));
      evt.title = log.event;
      tdEvent.appendChild(evt);
      tr.appendChild(tdEvent);
      var tdDetail = el('td');
      tdDetail.appendChild(el('div', 'console-log-detail', log.detail || '—'));
      tr.appendChild(tdDetail);
      tbody.appendChild(tr);
    });
  }

  function renderRiskPolicy() {
    var wrap = $('#riskPolicyInfo');
    if (!wrap) return;
    wrap.textContent = '';
    var p = riskState.policy;
    if (!p) {
      wrap.appendChild(el('p', 'console-cell-sub', '正在加载策略…'));
      return;
    }
    var ev = p.email_verify || {};
    var risk = p.risk || {};
    var ul = el('ul', 'console-policy-list');
    function li(parts) {
      var line = el('li');
      parts.forEach(function (part) {
        if (part && typeof part === 'object') {
          line.appendChild(el('strong', '', part.strong));
        } else {
          line.appendChild(document.createTextNode(part));
        }
      });
      ul.appendChild(line);
    }
    li(['验证码申请：每 ', { strong: (ev.window_minutes || 10) + ' 分钟' }, ' 最多 ', { strong: (ev.max_requests || 10) + ' 次' }, '，超限自动临时封禁 IP ', { strong: (ev.block_minutes || 30) + ' 分钟' }]);
    li(['邮箱验证码有效期：', { strong: (ev.code_ttl_minutes || 10) + ' 分钟' }, '；最多尝试 ', { strong: (ev.max_attempts || 5) + ' 次' }]);
    li(['自动风控：', { strong: risk.enabled !== false ? '已启用' : '已关闭' }, '；信任反向代理头：', { strong: risk.trust_proxy ? '是' : '否' }]);
    li(['当前访问 IP：', { strong: p.client_ip || '未知' }]);
    wrap.appendChild(ul);
  }

  function renderRisk() {
    renderRiskBlocks();
    renderRiskLogs();
    renderRiskPolicy();
  }

  function loadRisk() {
    if (riskState.loading) return Promise.resolve();
    riskState.loading = true;
    renderRisk();
    return adminApi('/api/admin/risk.php').then(function (data) {
      riskState.loading = false;
      riskState.loaded = true;
      riskState.blocks = data.blocks || [];
      riskState.logs = data.logs || [];
      riskState.policy = data.policy || null;
      renderRisk();
    }).catch(function (err) {
      riskState.loading = false;
      riskState.loaded = true;
      if (!handleAdminError(err, '风控数据加载失败')) {
        toast(err && err.message ? err.message : '风控数据加载失败');
        renderRisk();
      }
    });
  }

  function initRisk() {
    var refresh = $('#riskRefreshBtn');
    if (refresh) refresh.addEventListener('click', loadRisk);
    var addBtn = $('#riskAddBtn');
    if (addBtn) {
      addBtn.addEventListener('click', function () {
        var ip = $('#riskIpInput') ? $('#riskIpInput').value.trim() : '';
        var type = $('#riskTypeSelect') ? $('#riskTypeSelect').value : 'temp';
        var minutes = $('#riskMinutesInput') ? parseInt($('#riskMinutesInput').value, 10) : 30;
        var reason = $('#riskReasonInput') ? $('#riskReasonInput').value.trim() : '';
        if (!ip) {
          toast('请输入 IP 地址');
          var input = $('#riskIpInput');
          if (input) input.focus();
          return;
        }
        var body = {
          action: type === 'blacklist' ? 'add_blacklist' : 'add_temp',
          ip: ip,
          reason: reason
        };
        if (type === 'temp') {
          if (isNaN(minutes) || minutes < 1) minutes = 30;
          body.minutes = minutes;
        }
        addBtn.disabled = true;
        adminApi('/api/admin/risk.php', { method: 'POST', body: body }).then(function (data) {
          addBtn.disabled = false;
          toast((data && data.message) || '已添加');
          setVal('#riskIpInput', '');
          setVal('#riskReasonInput', '');
          loadRisk();
        }).catch(function (err) {
          addBtn.disabled = false;
          if (handleAdminError(err, '添加封禁失败')) return;
          toast(err && err.message ? err.message : '添加封禁失败');
        });
      });
    }
    var blocksBody = $('#riskBlocksBody');
    if (blocksBody) {
      blocksBody.addEventListener('click', function (e) {
        var btn = (e.target && e.target.closest) ? e.target.closest('[data-risk-remove]') : null;
        if (!btn) return;
        var ip = btn.getAttribute('data-risk-remove');
        askConfirm('移除封禁', '确定移除 IP ' + ip + ' 的封禁吗？移除后该 IP 可重新访问认证接口。', function () {
          adminApi('/api/admin/risk.php', { method: 'POST', body: { action: 'remove', ip: ip } }).then(function (data) {
            toast((data && data.message) || '已移除');
            loadRisk();
          }).catch(function (err) {
            if (!handleAdminError(err, '移除失败')) {
              toast(err && err.message ? err.message : '移除失败');
            }
          });
        });
      });
    }
  }

  /* ============================================================
   * 全局按键
   * ============================================================ */
  function initKeys() {
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        var ids = ['confirmModal', 'exportModal', 'gameModal', 'userModal'];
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
    initKeys();
    initConfirm();
    initExport();
    initGamesEvents();
    initGameForm();
    initHotEvents();
    initUsersEvents();
    initUserCreate();
    initSettings();
    initRisk();
    initViews();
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
