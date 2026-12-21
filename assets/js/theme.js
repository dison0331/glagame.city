/**
 * 主题切换（亮 / 暗 / 系统）
 * - 立即应用，避免刷新闪烁（本脚本在 <head> 中同步加载）
 * - 选择记忆在 localStorage；"系统"跟随 prefers-color-scheme
 */
(function () {
  'use strict';

  var KEY = 'site-theme';
  var mql = window.matchMedia('(prefers-color-scheme: dark)');

  function getChoice() {
    try {
      var v = localStorage.getItem(KEY);
      return (v === 'light' || v === 'dark' || v === 'system') ? v : 'system';
    } catch (e) {
      return 'system';
    }
  }

  function effective(choice) {
    return choice === 'system' ? (mql.matches ? 'dark' : 'light') : choice;
  }

  function apply(choice) {
    document.documentElement.setAttribute('data-theme', effective(choice));
    document.documentElement.setAttribute('data-theme-choice', choice);
  }

  // 支持 ?theme=light|dark|system 预览/调试（会写入记忆）
  try {
    var qp = new URLSearchParams(window.location.search).get('theme');
    if (qp === 'light' || qp === 'dark' || qp === 'system') {
      localStorage.setItem(KEY, qp);
    }
  } catch (e) { /* 忽略 */ }

  // 立即应用（此时 body 尚未渲染，避免配色闪烁）
  apply(getChoice());

  function init() {
    var toggle = document.getElementById('themeToggle');
    var menu = document.getElementById('themeMenu');
    if (!toggle || !menu) return;

    var items = Array.prototype.slice.call(menu.querySelectorAll('.theme-item'));

    function syncActive() {
      var c = getChoice();
      items.forEach(function (it) {
        it.classList.toggle('is-active', it.getAttribute('data-theme') === c);
      });
      toggle.setAttribute('aria-expanded', String(!menu.hidden));
    }

    function close() {
      menu.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
    }

    function setChoice(c) {
      try { localStorage.setItem(KEY, c); } catch (e) { /* 忽略 */ }
      apply(c);
      syncActive();
    }

    toggle.addEventListener('click', function (e) {
      e.stopPropagation();
      menu.hidden = !menu.hidden;
      toggle.setAttribute('aria-expanded', String(!menu.hidden));
    });

    items.forEach(function (it) {
      it.addEventListener('click', function () {
        setChoice(it.getAttribute('data-theme'));
        close();
      });
    });

    document.addEventListener('click', function (e) {
      if (!menu.hidden && !e.target.closest('.theme-switch')) close();
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !menu.hidden) close();
    });

    // 系统主题变化时，若处于"系统"模式则同步
    var onSysChange = function () {
      if (getChoice() === 'system') apply('system');
    };
    if (mql.addEventListener) mql.addEventListener('change', onSysChange);
    else if (mql.addListener) mql.addListener(onSysChange);

    syncActive();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
