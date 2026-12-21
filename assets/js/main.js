/**
 * 入口脚本
 * - 注入站点标题 / 副标题（对应 {main_title}）
 * - 主板块背景每次刷新随机轮换
 * - 初始化菜单与热门游戏模块
 */
(function () {
  'use strict';

  function cfg() { return window.SITE_CONFIG || {}; }

  // 内置渐变兜底（heroBackgrounds 为空时使用，保证离线可见）
  var FALLBACK_BG = [
    'radial-gradient(circle at 30% 20%, #24314f 0%, #0b1020 60%)',
    'radial-gradient(circle at 70% 30%, #3a2b4d 0%, #0b1020 65%)',
    'radial-gradient(circle at 50% 80%, #1d3b3f 0%, #0b1020 60%)',
    'radial-gradient(circle at 20% 70%, #2b2547 0%, #0b1020 62%)'
  ];

  function applySiteMeta() {
    var c = cfg();
    if (c.mainTitle) {
      var t = document.getElementById('mainTitle');
      if (t) t.textContent = c.mainTitle;
      document.title = c.mainTitle + ' — Galgame 收录展示';
    }
    if (c.mainSubtitle) {
      var s = document.getElementById('mainSubtitle');
      if (s) s.textContent = c.mainSubtitle;
    }
    // 页脚/关于处的版本展示（若存在）
    var v = document.getElementById('siteVersion');
    if (v && c.version) v.textContent = 'V' + c.version;
  }

  function applyHeroBackground() {
    var hero = document.getElementById('hero');
    if (!hero) return;

    // 亮色主题：hero 交给 CSS 变量（纯米黄），清除内联深色背景，避免「亮色和暗色一样」
    if (document.documentElement.getAttribute('data-theme') === 'light') {
      hero.style.backgroundImage = '';
      return;
    }

    var list = (cfg().heroBackgrounds && cfg().heroBackgrounds.length)
      ? cfg().heroBackgrounds
      : FALLBACK_BG;

    var pick = list[Math.floor(Math.random() * list.length)];

    if (pick.indexOf('gradient') !== -1 || pick.indexOf('url(') !== -1 || pick.charAt(0) === '#') {
      hero.style.backgroundImage = pick;
    } else {
      // 图片背景：叠加一层暗色蒙版保证文字可读
      hero.style.backgroundImage =
        'linear-gradient(rgba(11,16,32,.55), rgba(11,16,32,.78)), url("' + pick + '")';
    }
  }

  function boot() {
    applySiteMeta();
    applyHeroBackground();
    if (window.NavMenu && typeof window.NavMenu.init === 'function') window.NavMenu.init();
    if (window.HotGames && typeof window.HotGames.init === 'function') window.HotGames.init();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  // 主题切换时重新应用 hero 背景（亮色清空内联，暗色随机深色）
  if (window.MutationObserver) {
    new MutationObserver(applyHeroBackground).observe(document.documentElement, {
      attributes: true,
      attributeFilter: ['data-theme']
    });
  }
})();
