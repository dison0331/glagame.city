/**
 * 自适应菜单
 * - 页面宽度 < 768px：右侧按钮折叠为伸缩菜单按钮
 * - 向下滚动收起、向上回滚一定距离后滑出
 */
window.NavMenu = (function () {
  'use strict';

  var navbar, toggle, menu;
  var lastY = 0;
  var ticking = false;

  function cfg() { return window.SITE_CONFIG || {}; }
  function breakpoint() { return cfg().navBreakpoint || 768; }
  function collapseAt() { return cfg().scrollCollapseThreshold || 80; }
  function revealAt() { return cfg().scrollRevealThreshold || 40; }
  function isMobile() { return window.innerWidth < breakpoint(); }

  function setOpen(open) {
    menu.classList.toggle('is-open', open);
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? '收起菜单' : '展开菜单');
  }

  function toggleMenu() {
    setOpen(!menu.classList.contains('is-open'));
  }

  function currentY() {
    return window.pageYOffset || document.documentElement.scrollTop || 0;
  }

  function onScroll() {
    var y = currentY();
    var menuOpenOnMobile = isMobile() && menu.classList.contains('is-open');

    if (!menuOpenOnMobile) {
      if (y > lastY + collapseAt() && y > 120) {
        // 向下滚动：收起
        navbar.classList.add('is-hidden');
      } else if (y < lastY - revealAt()) {
        // 向上滚回一定距离：滑出
        navbar.classList.remove('is-hidden');
      }
    }
    lastY = y;
    ticking = false;
  }

  function onResize() {
    if (!isMobile()) {
      setOpen(false);
      navbar.classList.remove('is-hidden');
    }
  }

  function onDocumentClick(e) {
    if (isMobile() && menu.classList.contains('is-open') && !navbar.contains(e.target)) {
      setOpen(false);
    }
  }

  function init() {
    navbar = document.getElementById('navbar');
    toggle = document.getElementById('navToggle');
    menu = document.getElementById('navMenu');
    if (!navbar || !toggle || !menu) return;

    lastY = currentY();

    toggle.addEventListener('click', toggleMenu);

    // 移动端点击导航项后自动收起
    menu.addEventListener('click', function (e) {
      if (e.target.closest('a') && isMobile()) setOpen(false);
    });

    window.addEventListener('scroll', function () {
      if (!ticking) {
        window.requestAnimationFrame(onScroll);
        ticking = true;
      }
    }, { passive: true });

    window.addEventListener('resize', onResize);
    document.addEventListener('click', onDocumentClick);
  }

  return { init: init };
})();
