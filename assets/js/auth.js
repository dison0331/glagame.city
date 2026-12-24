/**
 * 登录态与页面守卫（静态前端演示）
 * - 真实登录态应由主站统一登录（PHP 7.4 会话）决定；后端接入前，
 *   先用 localStorage['site-auth'] 作为演示登录标记。
 * - 后端接入后：只需把 get()/isLoggedIn() 改为读取服务端登录态（或由模板注入），
 *   页面守卫、登录跳转与退出逻辑无需改动。
 */
(function () {
  'use strict';

  var KEY = 'site-auth';

  function get() {
    try {
      var raw = localStorage.getItem(KEY);
      if (!raw) return null;
      var data = JSON.parse(raw);
      return (data && data.loggedIn === true) ? data : null;
    } catch (e) {
      return null;
    }
  }

  function isLoggedIn() {
    return !!get();
  }

  function login(user) {
    var data = {
      loggedIn: true,
      username: (user && user.username) || '',
      email: (user && user.email) || '',
      role: (user && user.role) || 'user',
      displayName: (user && user.displayName) || (user && user.username) || '',
      loginAt: Date.now()
    };
    try { localStorage.setItem(KEY, JSON.stringify(data)); } catch (e) { /* 忽略 */ }
    return data;
  }

  function isAdmin() {
    var data = get();
    return !!(data && data.role === 'super_admin');
  }

  function logout() {
    try { localStorage.removeItem(KEY); } catch (e) { /* 忽略 */ }
  }

  /**
   * 生成登录地址：携带当前地址作为 redirect，登录后跳回。
   */
  function loginUrl() {
    var back = window.location.pathname + window.location.search;
    return '/login?redirect=' + encodeURIComponent(back);
  }

  /**
   * 页面守卫：未登录时整页跳转 /login，返回 false；已登录返回 true。
   * 用法：在受保护页面的 <head> 中同步调用 Auth.requireLogin()。
   */
  function requireLogin() {
    if (isLoggedIn()) return true;
    window.location.replace(loginUrl());
    return false;
  }

  /**
   * 管理后台守卫：未登录 → /login；已登录但非超级管理员 → 回 /uc/。
   * 用法：在 /console 页面 <head> 同步调用 Auth.requireAdmin()。
   * 注意：仅前端提示，正式环境必须由服务端会话与角色鉴权。
   */
  function requireAdmin() {
    if (!isLoggedIn()) {
      window.location.replace(loginUrl());
      return false;
    }
    if (!isAdmin()) {
      window.location.replace('/uc/?view=profile&tab=detail');
      return false;
    }
    return true;
  }

  /**
   * 读取 ?redirect= 并返回安全的站内跳转目标（拒绝 //host 等外链），否则用 fallback。
   */
  function safeRedirect(fallback) {
    var fb = fallback || '/uc/';
    try {
      var r = new URLSearchParams(window.location.search).get('redirect');
      if (r && r.charAt(0) === '/' && r.charAt(1) !== '/' && r.charAt(1) !== '\\') return r;
    } catch (e) { /* 忽略 */ }
    return fb;
  }

  window.Auth = {
    KEY: KEY,
    get: get,
    isLoggedIn: isLoggedIn,
    isAdmin: isAdmin,
    login: login,
    logout: logout,
    loginUrl: loginUrl,
    requireLogin: requireLogin,
    requireAdmin: requireAdmin,
    safeRedirect: safeRedirect
  };
})();
