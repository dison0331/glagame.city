/**
 * 全部游戏列表（/hot 页面专用）
 * - 数据加载与搜索由 window.SiteSearch 提供：
 *   当前为本地搜索（data/all.json）；config.searchEndpoint 配置后自动切后端搜索
 * - 搜索：名称 / 作者 / 简介，?q= 回填与 URL 同步
 * - 卡片点击 / Enter / Space 放大弹窗；ESC / 遮罩 / × 关闭；焦点由 window.A11y 管理
 */
window.GameList = (function () {
  'use strict';

  var PLACEHOLDER = '/assets/img/placeholder.svg';
  var grid, modal, searchInput, countEl;
  var gridData = [];
  var renderedList = [];
  var searchSeq = 0;
  var inputTimer = null;

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }

  function rootUrl(path) {
    if (!path) return PLACEHOLDER;
    if (/^(https?:)?\/\//i.test(path) || /^data:/i.test(path)) return path;
    return '/' + path.replace(/^\.?\//, '');
  }

  function safeLink(url) {
    if (!url) return '';
    if (/^https?:\/\//i.test(url)) return url;
    if (/^\/(?!\/)/.test(url)) return url;
    return '';
  }

  function initial(name) {
    var s = (name || '?').trim();
    return s ? s.charAt(0).toUpperCase() : '?';
  }

  function createCard(game, index) {
    var card = el('article', 'game-card');
    card.tabIndex = 0;
    card.setAttribute('role', 'button');
    card.dataset.index = String(index);
    card.setAttribute('aria-label', (game.name || '游戏') + '，点击查看详情');

    var media = el('div', 'game-card-media');
    var img = document.createElement('img');
    img.src = rootUrl(game.img);
    img.alt = game.name ? game.name + ' 封面' : '游戏封面';
    img.loading = 'lazy';
    img.addEventListener('error', function () { this.classList.add('is-broken'); });

    media.appendChild(img);
    media.appendChild(el('span', 'game-card-fallback', initial(game.name)));

    var body = el('div', 'game-card-body');
    body.appendChild(el('h3', 'game-card-name', game.name || '未命名'));
    body.appendChild(el('p', 'game-card-author', game.author ? '作者：' + game.author : '作者：未知'));

    card.appendChild(media);
    card.appendChild(body);
    return card;
  }

  function openModal(game, trigger) {
    if (!modal || !game) return;

    var imgEl = document.getElementById('modalImg');
    if (imgEl) {
      imgEl.onerror = function () {
        this.onerror = null;
        this.src = PLACEHOLDER;
      };
      imgEl.src = rootUrl(game.img);
      imgEl.alt = game.name ? game.name + ' 封面' : '游戏封面';
    }

    var titleEl = document.getElementById('modalTitle');
    if (titleEl) titleEl.textContent = game.name || '未命名';
    var authorEl = document.getElementById('modalAuthor');
    if (authorEl) authorEl.textContent = game.author ? '作者：' + game.author : '作者：未知';
    var descEl = document.getElementById('modalDesc');
    if (descEl) descEl.textContent = game.desc || '暂无简介';

    var linkEl = document.getElementById('modalLink');
    if (linkEl) {
      var href = safeLink(game.link);
      if (href) {
        linkEl.href = href;
        linkEl.hidden = false;
      } else {
        linkEl.hidden = true;
        linkEl.removeAttribute('href');
      }
    }

    modal.setAttribute('aria-hidden', 'false');
    if (window.A11y) {
      window.A11y.open(modal, '.modal-close', trigger || document.activeElement);
    } else {
      modal.hidden = false;
      var closeBtn = modal.querySelector('.modal-close');
      if (closeBtn) closeBtn.focus();
    }
    document.body.classList.add('modal-open');
  }

  function closeModal() {
    if (!modal || modal.hidden) return;
    modal.setAttribute('aria-hidden', 'true');
    if (window.A11y) window.A11y.close(modal);
    else modal.hidden = true;
    document.body.classList.remove('modal-open');
  }

  function readQuery() {
    try {
      return (new URLSearchParams(window.location.search).get('q') || '').trim();
    } catch (e) {
      return '';
    }
  }

  function syncUrl(q) {
    try {
      var url = new URL(window.location.href);
      if (q) url.searchParams.set('q', q);
      else url.searchParams.delete('q');
      window.history.replaceState(null, '', url.toString());
    } catch (e) { /* 忽略 */ }
  }

  function showError(message) {
    grid.textContent = '';
    renderedList = [];
    if (countEl) countEl.textContent = '';
    grid.appendChild(el('p', 'game-empty', message));
  }

  function render(list, query, total) {
    grid.textContent = '';
    renderedList = list;

    if (countEl) {
      if (query) {
        countEl.textContent = '找到 ' + list.length + ' 款匹配「' + query + '」的游戏';
      } else {
        countEl.textContent = '共 ' + (typeof total === 'number' ? total : list.length) + ' 款游戏';
      }
    }

    if (!list.length) {
      grid.appendChild(el('p', 'game-empty',
        query ? '没有找到匹配「' + query + '」的游戏，请换个关键词试试。' : '暂无游戏数据。'));
      return;
    }

    list.forEach(function (g, i) { grid.appendChild(createCard(g, i)); });
  }

  function runSearch(query) {
    var q = (query || '').trim();
    if (!window.SiteSearch) {
      showError('搜索模块未加载，请刷新页面重试。');
      return;
    }
    var seq = ++searchSeq;
    window.SiteSearch.search(q, gridData).then(function (res) {
      if (seq !== searchSeq) return; // 丢弃过期的异步结果（后端搜索时防抖/竞态）
      render(res.items || [], q, res.total);
      syncUrl(q);
    }).catch(function (err) {
      if (seq !== searchSeq) return;
      showError('搜索失败：' + (err && err.message ? err.message : '请稍后重试') + '（请通过 HTTP 服务器访问）');
    });
  }

  function bindEvents() {
    grid.addEventListener('click', function (e) {
      var card = e.target.closest('.game-card');
      if (card && renderedList[Number(card.dataset.index)]) {
        openModal(renderedList[Number(card.dataset.index)], card);
      }
    });

    grid.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      var card = e.target.closest('.game-card');
      if (!card) return;
      e.preventDefault();
      openModal(renderedList[Number(card.dataset.index)], card);
    });

    if (searchInput) {
      searchInput.addEventListener('input', function () {
        var val = searchInput.value;
        if (window.SiteSearch && window.SiteSearch.isRemote()) {
          clearTimeout(inputTimer);
          inputTimer = setTimeout(function () { runSearch(val); }, 250);
        } else {
          runSearch(val);
        }
      });
    }

    if (modal) {
      modal.addEventListener('click', function (e) {
        if (e.target.hasAttribute('data-close')) closeModal();
      });
    }
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && modal && !modal.hidden) closeModal();
    });
  }

  function init() {
    grid = document.getElementById('allGamesGrid');
    modal = document.getElementById('gameModal');
    searchInput = document.getElementById('allGamesSearch');
    countEl = document.getElementById('allGamesCount');
    if (!grid) return;

    bindEvents();

    var initialQ = readQuery();
    if (searchInput) searchInput.value = initialQ;
    var navInput = document.querySelector('.nav-search input');
    if (navInput && initialQ) navInput.value = initialQ;

    if (!window.SiteSearch) {
      showError('搜索模块未加载，请刷新页面重试。');
      return;
    }

    // 后端搜索模式：无需加载全量数据，直接按关键词查询
    if (window.SiteSearch.isRemote()) {
      runSearch(initialQ);
      return;
    }

    // 本地搜索模式：一次加载 data/all.json，后续输入在内存中过滤
    window.SiteSearch.loadAll().then(function (data) {
      gridData = data.items || [];
      runSearch(initialQ);
    }).catch(function (err) {
      showError('加载游戏列表失败：' + err.message + '（请通过 HTTP 服务器访问，勿直接双击打开 HTML 文件）');
    });
  }

  return { init: init };
})();
