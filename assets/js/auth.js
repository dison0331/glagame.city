/**
 * 登录态与页面守卫（PHP 会话 + localStorage 缓存）
 * - 真实登录态由服务端会话决定（/api/auth/*.php）；localStorage['site-auth']
 *   仅用于首屏快速渲染与状态同步，不作为鉴权依据。
 * - 接口约定：{ ok: true, user: {...} } / { ok: false, message: '...' }
 * - 页面守卫为异步：调用后先给 <html> 加 .auth-pending 隐藏页面，校验完成再决定。
 */
(function () {
  'use strict';

  var KEY = 'site-auth';
  var mePromise = null;

  function apiBase() {
    var c = window.SITE_CONFIG;
    if (c && c.apiBase) return String(c.apiBase).replace(/\/$/, '');
    return '/api';
  }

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

  function emit(user) {
    try {
      var ev;
      if (typeof window.CustomEvent === 'function') {
        ev = new CustomEvent('auth:change', { detail: user });
      } else {
        ev = document.createEvent('CustomEvent');
        ev.initCustomEvent('auth:change', false, false, user);
      }
      window.dispatchEvent(ev);
    } catch (e) { /* 忽略 */ }
  }

  function setUser(user) {
    if (!user) {
      clearCache();
      return null;
    }
    var data = {
      loggedIn: true,
      id: user.id || null,
      uuid: user.uuid || '',
      username: user.username || '',
      email: user.email || '',
      role: user.role || 'user',
      displayName: user.displayName || user.username || '',
      description: user.description || '',
      status: user.status || 'active',
      emailVerified: !!user.emailVerified,
      createdAt: user.createdAt || '',
      updatedAt: user.updatedAt || '',
      lastLoginAt: user.lastLoginAt || null,
      loginAt: Date.now()
    };
    try { localStorage.setItem(KEY, JSON.stringify(data)); } catch (e) { /* 忽略 */ }
    emit(data);
    return data;
  }

  function clearCache() {
    try { localStorage.removeItem(KEY); } catch (e) { /* 忽略 */ }
    emit(null);
  }

  function isLoggedIn() {
    return !!get();
  }

  function isAdminUser(user) {
    return !!(user && (user.role === 'super_admin' || user.role === 'admin'));
  }

  function isAdmin() {
    return isAdminUser(get());
  }

  /* ---------- 接口请求 ---------- */

  function parseResponse(res) {
    return res.text().then(function (text) {
      var data = null;
      try { data = text ? JSON.parse(text) : {}; } catch (e) { data = null; }
      if (!res.ok || !data || data.ok === false) {
        var msg = (data && data.message) ? data.message : ('请求失败（HTTP ' + res.status + '）');
        var err = new Error(msg);
        err.status = res.status;
        err.code = data && data.code;
        throw err;
      }
      return data;
    });
  }

  function request(path, opts) {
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
    return fetch(apiBase() + path, init).catch(function (err) {
      var e = new Error('无法连接认证服务，请确认已通过 PHP 运行本站在线/本地环境');
      e.cause = err;
      throw e;
    }).then(parseResponse);
  }

  function fetchMe() {
    // optional=1：未登录返回 200 + user:null（避免公共页面控制台出现 401 噪音）
    return request('/auth/me.php?optional=1').then(function (data) {
      if (!data.user) {
        clearCache();
        return null;
      }
      return setUser(data.user);
    }).catch(function (err) {
      if (err && err.status === 401) {
        clearCache();
        return null;
      }
      throw err;
    });
  }

  /**
   * 获取当前用户（同一页面只请求一次；失败视作未登录）
   */
  function ensureMe(force) {
    if (!force && mePromise) return mePromise;
    mePromise = fetchMe().catch(function (err) {
      if (window.console && console.warn) console.warn('[Auth] 获取登录态失败：', err && err.message);
      return null;
    });
    return mePromise;
  }

  function ready() {
    return ensureMe();
  }

  function login(account, password) {
    return request('/auth/login.php', {
      method: 'POST',
      body: { account: account, password: password }
    }).then(function (data) {
      if (data.requires2fa) {
        return {
          requires2fa: true,
          method: data.method || '',
          email: data.email || '',
          message: data.message || ''
        };
      }
      mePromise = Promise.resolve(data.user);
      return setUser(data.user);
    });
  }

  function verifyTwoFactor(code) {
    return request('/auth/two_factor_login.php', {
      method: 'POST',
      body: { action: 'verify', code: code }
    }).then(function (data) {
      mePromise = Promise.resolve(data.user);
      return setUser(data.user);
    });
  }

  function sendTwoFactorEmail() {
    return request('/auth/two_factor_login.php', {
      method: 'POST',
      body: { action: 'send_email' }
    });
  }

  function register(payload) {
    return request('/auth/register.php', {
      method: 'POST',
      body: payload || {}
    }).then(function (data) {
      mePromise = Promise.resolve(data.user);
      return setUser(data.user);
    });
  }

  function logout() {
    // 先在服务端销毁会话，成功（或会话本已失效 401）才清缓存；
    // 其他失败保留登录态并返回 false，由调用方提示，避免「假退出」。
    return request('/auth/logout.php', { method: 'POST', body: {} })
      .then(function () {
        clearCache();
        mePromise = Promise.resolve(null);
        return true;
      })
      .catch(function (err) {
        if (err && Number(err.status) === 401) {
          clearCache();
          mePromise = Promise.resolve(null);
          return true;
        }
        return false;
      });
  }

  function updateProfile(payload) {
    return request('/auth/profile.php', {
      method: 'POST',
      body: payload || {}
    }).then(function (data) {
      mePromise = Promise.resolve(data.user);
      return setUser(data.user);
    });
  }

  function changePassword(payload) {
    return request('/auth/password.php', {
      method: 'POST',
      body: payload || {}
    });
  }

  function providers() {
    return request('/auth/providers.php');
  }

  function publicConfig() {
    return request('/auth/public-config.php');
  }

  function sendEmailCode(email, purpose) {
    return request('/auth/email_code.php', {
      method: 'POST',
      body: { email: email, purpose: purpose || 'register' }
    });
  }

  function getTwoFactor() {
    return request('/auth/two_factor.php').then(function (data) {
      return data.two_factor || {};
    });
  }

  function setupTotp(password) {
    return request('/auth/two_factor.php', {
      method: 'POST',
      body: { action: 'setup_totp', password: password || '' }
    });
  }

  function confirmTotp(code) {
    return request('/auth/two_factor.php', {
      method: 'POST',
      body: { action: 'confirm_totp', code: code }
    }).then(function (data) {
      mePromise = Promise.resolve(data.user);
      return setUser(data.user);
    });
  }

  function cancelTotpSetup() {
    return request('/auth/two_factor.php', {
      method: 'POST',
      body: { action: 'cancel_totp' }
    });
  }

  function enableEmailTwoFactor(password) {
    return request('/auth/two_factor.php', {
      method: 'POST',
      body: { action: 'enable_email', password: password || '' }
    }).then(function (data) {
      mePromise = Promise.resolve(data.user);
      return setUser(data.user);
    });
  }

  function disableTwoFactor(password) {
    return request('/auth/two_factor.php', {
      method: 'POST',
      body: { action: 'disable', password: password || '' }
    }).then(function (data) {
      mePromise = Promise.resolve(data.user);
      return setUser(data.user);
    });
  }

  function getDevices() {
    return request('/auth/devices.php');
  }

  function removeDevice(id) {
    return request('/auth/devices.php', {
      method: 'POST',
      body: { action: 'remove', id: id }
    });
  }

  /* ---------- 跳转与守卫 ---------- */

  /**
   * 生成登录地址：携带当前地址作为 redirect，登录后跳回。
   */
  function loginUrl() {
    var back = window.location.pathname + window.location.search;
    return '/login?redirect=' + encodeURIComponent(back);
  }

  /**
   * 角色默认落点：管理员 → /console/，普通用户 → /uc/。
   */
  function homeFor(user) {
    return isAdminUser(user) ? '/console/' : '/uc/';
  }

  /**
   * 登录 / 已登录跳转目标：优先 ?redirect=（经 safeRedirect 白名单校验），
   * 否则用 fallback；若 redirect 指向登录 / 注册页本身则回退 fallback，防止循环跳转。
   */
  function redirectTarget(fallback) {
    var fb = (fallback === undefined) ? '/uc/' : fallback;
    var target = safeRedirect(fb);
    try {
      var u = new URL(target, window.location.origin);
      if (u.origin === window.location.origin && /^\/(login|register)\/?$/i.test(u.pathname)) {
        return fb;
      }
    } catch (e) { /* 忽略 */ }
    return target;
  }

  /**
   * 统一处理接口 401（会话过期 / 已失效）：清缓存并跳登录页（带当前地址）。
   * 返回 true 表示已处理（调用方不必再显示行内错误）。
   */
  function handleUnauthorized(err) {
    if (!err || Number(err.status) !== 401) return false;
    clearCache();
    mePromise = Promise.resolve(null);
    window.location.replace(loginUrl());
    return true;
  }

  function setPending(on) {
    var root = document.documentElement;
    if (!root) return;
    if (on) root.classList.add('auth-pending');
    else root.classList.remove('auth-pending');
  }

  /**
   * 页面守卫：异步校验服务端会话；未登录整页跳转 /login。
   * 用法：在受保护页面 <head> 中同步调用 Auth.requireLogin()（返回 Promise）。
   */
  function requireLogin() {
    setPending(true);
    return ensureMe().then(function (user) {
      setPending(false);
      if (!user) {
        window.location.replace(loginUrl());
        return null;
      }
      return user;
    });
  }

  /**
   * 管理后台守卫：未登录 → /login；已登录但非管理员 → 回 /uc/。
   * 注意：前端守卫仅改善体验，敏感操作仍须由服务端会话与角色鉴权。
   */
  function requireAdmin() {
    setPending(true);
    return ensureMe().then(function (user) {
      setPending(false);
      if (!user) {
        window.location.replace(loginUrl());
        return null;
      }
      if (!isAdminUser(user)) {
        window.location.replace('/uc/?view=profile&tab=detail');
        return null;
      }
      return user;
    });
  }

  /**
   * 读取 ?redirect= 并返回安全的站内跳转目标（拒绝 //host 等外链），否则用 fallback。
   */
  function safeRedirect(fallback) {
    var fb = (fallback === undefined) ? '/uc/' : fallback;
    try {
      var r = new URLSearchParams(window.location.search).get('redirect');
      if (r && r.charAt(0) === '/' && r.charAt(1) !== '/' && r.charAt(1) !== '\\' && r.indexOf('\\') === -1) {
        return r;
      }
    } catch (e) { /* 忽略 */ }
    return fb;
  }

  /* ---------- 导航栏账户区 ---------- */

  function initialOf(text) {
    var s = String(text || '?').trim();
    return s ? s.charAt(0).toUpperCase() : '?';
  }

  function renderAccount(user) {
    var box = document.getElementById('account');
    if (!box) return;
    box.textContent = '';
    if (user && user.loggedIn !== false) {
      var a = document.createElement('a');
      a.className = 'account-user';
      a.href = '/uc/';
      a.title = (user.displayName || user.username || '') + ' · 进入个人中心';

      var av = document.createElement('span');
      av.className = 'account-avatar';
      av.setAttribute('aria-hidden', 'true');
      av.textContent = initialOf(user.displayName || user.username);

      var name = document.createElement('span');
      name.className = 'nav-username';
      name.textContent = user.displayName || user.username || '用户';

      a.appendChild(av);
      a.appendChild(name);
      box.appendChild(a);
    } else {
      var link = document.createElement('a');
      link.className = 'login-link';
      link.href = '/login';
      link.textContent = '登陆';
      box.appendChild(link);
    }
  }

  function initAccount() {
    if (!document.getElementById('account')) return;
    renderAccount(get());
    window.addEventListener('auth:change', function (e) {
      renderAccount(e && 'detail' in e ? e.detail : get());
    });
    ensureMe().then(function (user) { renderAccount(user); });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAccount);
  } else {
    initAccount();
  }

  window.Auth = {
    KEY: KEY,
    get: get,
    setUser: setUser,
    clearCache: clearCache,
    isLoggedIn: isLoggedIn,
    isAdmin: isAdmin,
    isAdminUser: isAdminUser,
    ready: ready,
    refresh: function () { return ensureMe(true); },
    fetchMe: fetchMe,
    login: login,
    verifyTwoFactor: verifyTwoFactor,
    sendTwoFactorEmail: sendTwoFactorEmail,
    register: register,
    logout: logout,
    updateProfile: updateProfile,
    changePassword: changePassword,
    providers: providers,
    publicConfig: publicConfig,
    sendEmailCode: sendEmailCode,
    getTwoFactor: getTwoFactor,
    setupTotp: setupTotp,
    confirmTotp: confirmTotp,
    cancelTotpSetup: cancelTotpSetup,
    enableEmailTwoFactor: enableEmailTwoFactor,
    disableTwoFactor: disableTwoFactor,
    getDevices: getDevices,
    removeDevice: removeDevice,
    loginUrl: loginUrl,
    homeFor: homeFor,
    redirectTarget: redirectTarget,
    handleUnauthorized: handleUnauthorized,
    requireLogin: requireLogin,
    requireAdmin: requireAdmin,
    safeRedirect: safeRedirect
  };
})();
