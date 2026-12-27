/**
 * 无障碍辅助模块（window.A11y）
 * - 弹窗焦点管理：打开聚焦首选元素、Tab 焦点循环（focus trap）、关闭后焦点回到触发元素
 * - 兼容无本模块的页面（调用处保留 show/hidden 兜底）
 */
window.A11y = (function () {
  'use strict';

  var FOCUSABLE = [
    'a[href]',
    'area[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    'iframe',
    'summary',
    '[contenteditable="true"]',
    '[tabindex]:not([tabindex="-1"])'
  ].join(',');

  function isVisible(el) {
    if (!el) return false;
    if (el.hidden) return false;
    if (el.getAttribute && el.getAttribute('aria-hidden') === 'true') return false;
    return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
  }

  function focusables(container) {
    if (!container) return [];
    var nodes = Array.prototype.slice.call(container.querySelectorAll(FOCUSABLE));
    return nodes.filter(function (el) {
      if (el.disabled) return false;
      return isVisible(el);
    });
  }

  function focusPreferred(modal, preferredSelector) {
    var target = preferredSelector ? modal.querySelector(preferredSelector) : null;
    if (!target || !isVisible(target)) {
      var list = focusables(modal);
      target = list[0] || modal;
    }
    if (target === modal && !modal.hasAttribute('tabindex')) modal.setAttribute('tabindex', '-1');
    if (target && typeof target.focus === 'function') {
      try { target.focus(); } catch (e) { /* 忽略 */ }
    }
  }

  function bindTrap(modal) {
    if (modal.__a11yTrapBound) return;
    modal.__a11yTrapBound = true;
    modal.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab') return;
      var list = focusables(modal);
      if (!list.length) { e.preventDefault(); return; }
      var first = list[0];
      var last = list[list.length - 1];
      var active = document.activeElement;
      if (!modal.contains(active)) {
        e.preventDefault();
        (e.shiftKey ? last : first).focus();
        return;
      }
      if (e.shiftKey && active === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && active === last) {
        e.preventDefault();
        first.focus();
      }
    });
  }

  /**
   * 打开弹窗并管理焦点
   * @param {HTMLElement} modal 弹窗容器（打开时取消 hidden）
   * @param {string} [preferredSelector] 打开后优先聚焦的选择器
   * @param {HTMLElement} [returnFocus] 关闭后要回到的元素（默认记录当前 activeElement）
   */
  function open(modal, preferredSelector, returnFocus) {
    if (!modal) return;
    modal.__a11yLastFocus = returnFocus || document.activeElement;
    modal.hidden = false;
    bindTrap(modal);
    focusPreferred(modal, preferredSelector);
  }

  /** 关闭弹窗并把焦点还给触发元素 */
  function close(modal) {
    if (!modal) return;
    modal.hidden = true;
    var back = modal.__a11yLastFocus;
    modal.__a11yLastFocus = null;
    if (back && typeof back.focus === 'function' && document.documentElement.contains(back)) {
      try { back.focus(); } catch (e) { /* 忽略 */ }
    }
  }

  return {
    focusables: focusables,
    open: open,
    close: close
  };
})();
