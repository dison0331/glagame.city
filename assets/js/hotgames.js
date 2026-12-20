/**
 * 热门游戏板块
 * - 读取 data/hot.json
 * - 渲染窗格（封面/名称/作者）
 * - 点击卡片放大，展示简介与跳转按钮，右上角 X 关闭
 */
window.HotGames = (function () {
  'use strict';

  var PLACEHOLDER = 'assets/img/placeholder.svg';
  var grid, modal;
  var gridData = [];

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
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
    img.src = game.img || PLACEHOLDER;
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

  function openModal(game) {
    if (!modal || !game) return;
    var imgEl = document.getElementById('modalImg');
    imgEl.src = game.img || PLACEHOLDER;
    imgEl.alt = game.name ? game.name + ' 封面' : '游戏封面';
    imgEl.onerror = function () { this.src = PLACEHOLDER; };

    document.getElementById('modalTitle').textContent = game.name || '未命名';
    document.getElementById('modalAuthor').textContent = game.author ? '作者：' + game.author : '作者：未知';
    document.getElementById('modalDesc').textContent = game.desc || '暂无简介';

    var link = document.getElementById('modalLink');
    if (game.link) {
      link.href = game.link;
      link.style.display = '';
    } else {
      link.style.display = 'none';
    }

    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
  }

  function closeModal() {
    if (!modal) return;
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('modal-open');
  }

  function render(list) {
    grid.innerHTML = '';
    if (!list || !list.length) {
      grid.appendChild(el('p', 'game-empty', '暂无热门游戏数据。'));
      return;
    }
    list.forEach(function (g, i) { grid.appendChild(createCard(g, i)); });
  }

  function bindEvents() {
    grid.addEventListener('click', function (e) {
      var card = e.target.closest('.game-card');
      if (card && gridData[Number(card.dataset.index)]) {
        openModal(gridData[Number(card.dataset.index)]);
      }
    });

    grid.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      var card = e.target.closest('.game-card');
      if (card) {
        e.preventDefault();
        openModal(gridData[Number(card.dataset.index)]);
      }
    });

    if (modal) {
      modal.addEventListener('click', function (e) {
        if (e.target.hasAttribute('data-close')) closeModal();
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) closeModal();
      });
    }
  }

  function init() {
    grid = document.getElementById('hotGamesGrid');
    modal = document.getElementById('gameModal');
    if (!grid) return;

    bindEvents();

    var url = (window.SITE_CONFIG && window.SITE_CONFIG.hotDataUrl) || 'data/hot.json';

    fetch(url, { cache: 'no-cache' })
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      })
      .then(function (data) {
        gridData = Array.isArray(data) ? data : (data.games || []);
        render(gridData);
      })
      .catch(function (err) {
        grid.innerHTML = '';
        grid.appendChild(el('p', 'game-empty',
          '加载热门游戏失败：' + err.message + '（请通过 HTTP 服务器访问，勿直接双击打开 HTML 文件）'));
      });
  }

  return { init: init };
})();
