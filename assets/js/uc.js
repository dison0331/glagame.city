/**
 * 用户后台 /uc —— 交互脚本（仅 uc 页使用）
 * 原生 JS，零依赖：
 *  - 侧边栏视图切换（我的 = /uc/?view=profile&tab=…，消息 = /uc/?view=notifications）
 *  - 标签页切换（详情 / 通知配置 / 身份认证 / 登录设备），URL ?tab= 持久化
 *  - 消息中心（空数据；未读/已读切换、选择、删除、标记已读）
 *  - 底部用户菜单展开/收起、「编辑」下拉（修改资料 / 修改密码）与三个弹窗
 *    （编辑资料 / 密码修改 / 修改电子邮箱）
 *  - 密码显隐切换、验证码倒计时、Ctrl+Enter 提交、Esc 关闭、弹窗层级管理
 *  - 移动端侧边栏抽屉（< 768px：汉堡按钮 + 遮罩）
 *  - 主题切换（读写 site-theme；当前为独立实现，后续统一改为调用 window.Theme）
 *  - 真实用户资料（Auth.ready）、资料修改 / 改密接口、异步退出登录
 */
(function () {
  'use strict';

  var THEME_KEY = 'site-theme';
  var layout;
  var codeTimer = null;

  function $(s, r) { return (r || document).querySelector(s); }
  function $all(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  /* ---------- 当前用户信息 ---------- */
  function roleLabel(role) {
    if (role === 'super_admin') return '超级管理员';
    if (role === 'admin') return '管理员';
    return '普通用户';
  }

  function initialOf(text) {
    var s = String(text || '?').trim();
    return s ? s.charAt(0).toUpperCase() : '?';
  }

  function applyUser(user) {
    if (!user) return;
    var displayName = user.displayName || user.username || '用户';
    var username = user.username || '';
    var email = user.email || '';
    var desc = user.description || '';

    $all('[data-user-name]').forEach(function (el) { el.textContent = displayName; });
    $all('[data-user-username]').forEach(function (el) { el.textContent = username; });
    $all('[data-user-handle]').forEach(function (el) { el.textContent = '@' + username; });
    $all('[data-user-email]').forEach(function (el) { el.textContent = email || '未绑定'; });
    $all('[data-user-uuid]').forEach(function (el) { el.textContent = user.uuid || '—'; });
    $all('[data-user-role]').forEach(function (el) { el.textContent = roleLabel(user.role); });
    $all('[data-user-avatar]').forEach(function (el) { el.textContent = initialOf(displayName); });
    $all('[data-user-created]').forEach(function (el) { el.textContent = user.createdAt || '—'; });
    $all('[data-email-verified]').forEach(function (el) { el.hidden = !user.emailVerified; });

    var handle = $('#ucHandle');
    if (handle) handle.textContent = '@' + username;

    var descEl = $('#ucInfoDesc');
    if (descEl) {
      descEl.textContent = desc || '无';
      descEl.classList.toggle('uc-muted', !desc);
    }

    // 仅管理员显示「管理中心」入口（普通用户不再看到会被守卫弹回的入口）
    var isAdmin = !!(window.Auth && window.Auth.isAdminUser && window.Auth.isAdminUser(user));
    $all('[data-admin-only]').forEach(function (el) { el.hidden = !isAdmin; });
  }

  function initUser() {
    if (!window.Auth || !window.Auth.ready) return;
    window.Auth.ready().then(function (user) {
      if (user) applyUser(user);
    });
  }

  /* ---------- 轻提示 ---------- */
  var toastTimer;
  function toast(msg) {
    var el = $('#ucToast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'ucToast';
      el.className = 'uc-toast';
      document.body.appendChild(el);
    }
    el.setAttribute('role', 'status');
    el.setAttribute('aria-live', 'polite');
    el.setAttribute('aria-atomic', 'true');
    el.textContent = msg;
    el.classList.add('is-show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('is-show'); }, 1800);
  }

  /* ---------- 标签页 ---------- */
  var TAB_IDS = ['detail', 'notify', 'identity', 'devices'];
  var currentTab = 'detail';

  function readTabFromUrl() {
    try {
      var t = new URLSearchParams(window.location.search).get('tab');
      return (t && TAB_IDS.indexOf(t) >= 0) ? t : 'detail';
    } catch (e) { return 'detail'; }
  }

  function activateTab(name, opts) {
    if (TAB_IDS.indexOf(name) < 0) name = 'detail';
    currentTab = name;
    $all('.uc-tab').forEach(function (t) {
      var on = t.getAttribute('data-tab') === name;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    $all('.uc-panel').forEach(function (p) {
      p.classList.toggle('is-active', p.getAttribute('data-panel') === name);
    });
    if (name === 'identity') loadTwoFactor();
    else if (name === 'devices') loadDevices();
    closeDrawer();
    // 规范 URL：/uc/?view=profile&tab={tab}
    if (!(opts && opts.silent)) {
      try {
        var url = new URL(window.location.href);
        url.searchParams.set('view', 'profile');
        url.searchParams.set('tab', name);
        window.history.pushState({ view: 'profile', tab: name }, '', url.toString());
      } catch (e) { /* 忽略 */ }
    }
  }

  function initTabs() {
    $all('.uc-tab').forEach(function (t) {
      t.addEventListener('click', function () { activateTab(t.getAttribute('data-tab')); });
    });
    activateTab(readTabFromUrl(), { silent: true });
    window.addEventListener('popstate', function () {
      if (viewFromUrl() === 'notifications') {
        showView('messages', { silent: true });
      } else {
        showView('profile', { silent: true });
        activateTab(readTabFromUrl(), { silent: true });
      }
    });
  }

  /* ---------- 侧边栏视图切换（我的 / 消息） ---------- */
  // URL 规范：我的 = /uc/?view=profile&tab={tab}；消息 = /uc/?view=notifications
  function viewFromUrl() {
    try {
      return new URLSearchParams(window.location.search).get('view') === 'notifications' ? 'notifications' : 'profile';
    } catch (e) { return 'profile'; }
  }

  function showView(view, opts) {
    var isMsg = view === 'messages' || view === 'notifications';
    var topbar = $('#ucTop');
    var content = $('.uc-content');
    var msgView = $('#ucMessagesView');
    if (topbar) topbar.hidden = isMsg;
    if (content) content.hidden = isMsg;
    if (msgView) msgView.hidden = !isMsg;
    $all('.uc-nav-item[data-view]').forEach(function (a) {
      a.classList.toggle('is-active', a.getAttribute('data-view') === (isMsg ? 'messages' : 'profile'));
    });
    closeDrawer();
    if (!(opts && opts.silent)) {
      try {
        var url = new URL(window.location.href);
        if (isMsg) {
          url.searchParams.set('view', 'notifications');
          url.searchParams.delete('tab');
        } else {
          url.searchParams.set('view', 'profile');
          url.searchParams.set('tab', currentTab || 'detail');
        }
        window.history.pushState({ view: isMsg ? 'notifications' : 'profile' }, '', url.toString());
      } catch (e) { /* 忽略 */ }
    }
  }

  // 启动时把地址栏规范化为标准形式（直接访问 /uc/ 也会补全 view 与 tab）
  function normalizeViewUrl() {
    try {
      var url = new URL(window.location.href);
      // 路径归一：/uc、/uc/index.html 都规范为 /uc/
      if (/\/uc\/index\.html$/i.test(url.pathname) || /\/uc$/i.test(url.pathname)) url.pathname = '/uc/';
      var isMsg = viewFromUrl() === 'notifications';
      if (isMsg) {
        url.searchParams.set('view', 'notifications');
        url.searchParams.delete('tab');
      } else {
        url.searchParams.set('view', 'profile');
        url.searchParams.set('tab', currentTab || 'detail');
      }
      if ((window.location.pathname + window.location.search) !== (url.pathname + url.search)) {
        window.history.replaceState({ view: isMsg ? 'notifications' : 'profile' }, '', url.toString());
      }
    } catch (e) { /* 忽略 */ }
  }

  function initViewNav() {
    $all('.uc-nav-item[data-view]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        showView(a.getAttribute('data-view'));
      });
    });
    showView(viewFromUrl() === 'notifications' ? 'messages' : 'profile', { silent: true });
    normalizeViewUrl();
  }

  /* ---------- 消息中心 ---------- */
  // 仅提供消息中心交互能力，不预置任何示例通知；后续由后端接口填充。
  // 单条消息结构：{ id, read, time, subject, sender, listTitle, excerpt, headline, lines: [], link }
  var MSG_DATA = [];

  var msgState = { tab: 'unread', selectedId: null };

  function msgEl(tag, cls, text) {
    var el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text !== undefined) el.textContent = text;
    return el;
  }

  function msgById(id) {
    for (var i = 0; i < MSG_DATA.length; i++) {
      if (MSG_DATA[i].id === id) return MSG_DATA[i];
    }
    return null;
  }

  function deleteMessage(id) {
    for (var i = 0; i < MSG_DATA.length; i++) {
      if (MSG_DATA[i].id === id) { MSG_DATA.splice(i, 1); break; }
    }
    if (msgState.selectedId === id) msgState.selectedId = null;
    renderMessages();
    toast('消息已删除');
  }

  function msgListEmptyText() {
    if (!MSG_DATA.length) return '暂无消息';
    return msgState.tab === 'unread' ? '暂无未读消息' : '暂无已读消息';
  }

  function renderMsgList(list) {
    var wrap = $('#ucMsgList');
    if (!wrap) return;
    wrap.textContent = '';
    if (!list.length) {
      wrap.appendChild(msgEl('div', 'uc-msg-empty', msgListEmptyText()));
      return;
    }
    list.forEach(function (m) {
      var item = msgEl('div', 'uc-msg-item' + (m.id === msgState.selectedId ? ' is-selected' : ''));
      item.setAttribute('role', 'button');
      item.setAttribute('tabindex', '0');
      item.setAttribute('data-msg-id', m.id);
      item.appendChild(msgEl('span', 'uc-msg-item-title', m.listTitle));
      item.appendChild(msgEl('span', 'uc-msg-item-excerpt', m.excerpt));
      var foot = msgEl('span', 'uc-msg-item-foot');
      foot.appendChild(msgEl('span', 'uc-msg-item-time', m.time));
      var del = msgEl('button', 'uc-msg-item-del', '删除');
      del.type = 'button';
      del.setAttribute('data-msg-del', m.id);
      del.setAttribute('aria-label', '删除消息');
      foot.appendChild(del);
      item.appendChild(foot);

      item.addEventListener('click', function (e) {
        if (e.target && e.target.getAttribute && e.target.getAttribute('data-msg-del')) return;
        msgState.selectedId = m.id;
        renderMessages();
      });
      item.addEventListener('keydown', function (e) {
        if (e.target !== item) return;
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          msgState.selectedId = m.id;
          renderMessages();
        }
      });
      del.addEventListener('click', function (e) {
        e.stopPropagation();
        deleteMessage(m.id);
      });
      wrap.appendChild(item);
    });
  }

  function renderMsgDetail(msg) {
    var wrap = $('#ucMsgDetail');
    if (!wrap) return;
    wrap.textContent = '';
    if (!msg) {
      wrap.appendChild(msgEl('div', 'uc-msg-empty', MSG_DATA.length ? '选择一条消息查看内容' : '暂无消息'));
      return;
    }
    wrap.appendChild(msgEl('p', 'uc-msg-detail-subject', msg.subject));
    wrap.appendChild(msgEl('p', 'uc-msg-detail-sender', msg.sender));
    wrap.appendChild(msgEl('h2', 'uc-msg-detail-headline', msg.headline));
    msg.lines.forEach(function (line) {
      wrap.appendChild(msgEl('p', 'uc-msg-detail-line', line));
    });
    if (msg.link) {
      var a = msgEl('a', 'uc-msg-detail-link', msg.link);
      a.href = msg.link;
      a.target = '_blank';
      a.rel = 'noopener noreferrer';
      wrap.appendChild(a);
    }
  }

  function renderMessages() {
    var unread = MSG_DATA.filter(function (m) { return !m.read; });
    var read = MSG_DATA.filter(function (m) { return m.read; });
    var uc = $('#ucUnreadCount'), rc = $('#ucReadCount');
    if (uc) uc.textContent = String(unread.length);
    if (rc) rc.textContent = String(read.length);

    $all('.uc-msg-tab').forEach(function (t) {
      var on = t.getAttribute('data-msg-tab') === msgState.tab;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });

    var list = msgState.tab === 'unread' ? unread : read;
    var exists = list.some(function (m) { return m.id === msgState.selectedId; });
    if (!exists) msgState.selectedId = list.length ? list[0].id : null;

    renderMsgList(list);
    renderMsgDetail(msgState.selectedId ? msgById(msgState.selectedId) : null);
  }

  function initMessages() {
    $all('.uc-msg-tab').forEach(function (t) {
      t.addEventListener('click', function () {
        msgState.tab = t.getAttribute('data-msg-tab');
        msgState.selectedId = null;
        renderMessages();
      });
    });

    var readBtn = $('#ucMsgReadBtn');
    if (readBtn) {
      readBtn.addEventListener('click', function () {
        var m = msgById(msgState.selectedId);
        if (!m) { toast('请先选择一条消息'); return; }
        if (m.read) { toast('该消息已是已读状态'); return; }
        m.read = true;
        toast('已标记为已读');
        renderMessages();
      });
    }

    var allBtn = $('#ucMsgReadAllBtn');
    if (allBtn) {
      allBtn.addEventListener('click', function () {
        var count = 0;
        MSG_DATA.forEach(function (m) { if (!m.read) { m.read = true; count++; } });
        if (!count) { toast('没有未读消息'); return; }
        toast('已全部标为已读');
        renderMessages();
      });
    }

    var delBtn = $('#ucMsgDeleteBtn');
    if (delBtn) {
      delBtn.addEventListener('click', function () {
        if (!msgState.selectedId) { toast('请先选择一条消息'); return; }
        deleteMessage(msgState.selectedId);
      });
    }

    renderMessages();
  }

  /* ---------- 身份认证（二级验证 2FA） ---------- */
  var twoFactorState = {
    loaded: false,
    method: 'none',
    totpAvailable: true,
    emailAvailable: false,
    emailMasked: '',
    issuer: '雾港·纸月',
    setupSecret: '',
    setupUri: ''
  };

  function set2faMsg(msg, ok) {
    var el = $('#uc2faMsg');
    if (!el) return;
    if (!msg) {
      el.hidden = true;
      el.textContent = '';
      el.classList.remove('uc-saved');
      return;
    }
    el.textContent = msg;
    el.hidden = false;
    el.classList.toggle('uc-saved', !!ok);
  }

  function renderTwoFactor() {
    var tag = $('#uc2faStatusTag');
    var text = $('#uc2faStatusText');
    var totpBtn = $('#uc2faTotpBtn');
    var emailBtn = $('#uc2faEmailBtn');
    var emailDesc = $('#uc2faEmailDesc');
    var disableWrap = $('#uc2faDisableWrap');
    var method = twoFactorState.method || 'none';
    var label = method === 'totp' ? '2FA 随机码' : (method === 'email' ? '邮箱验证码' : '未启用');
    if (tag) {
      tag.textContent = label;
      tag.classList.toggle('is-on', method !== 'none');
    }
    if (text) {
      if (method === 'totp') text.textContent = '当前已启用 2FA 随机码（TOTP）。';
      else if (method === 'email') text.textContent = '当前已启用邮箱验证码：登录时发送至 ' + (twoFactorState.emailMasked || '绑定邮箱') + '。';
      else text.textContent = '当前未启用二级验证。建议开启以保护账号安全。';
    }
    if (totpBtn) {
      totpBtn.disabled = !twoFactorState.totpAvailable || method === 'totp';
      totpBtn.textContent = method === 'totp' ? '已启用' : (method === 'none' ? '启用' : '切换为随机码');
    }
    if (emailBtn) {
      var emailAvail = !!twoFactorState.emailAvailable;
      emailBtn.disabled = !emailAvail || method === 'email';
      emailBtn.textContent = method === 'email' ? '已启用' : (method === 'none' ? '启用' : '切换为邮箱验证码');
    }
    if (emailDesc) {
      if (twoFactorState.emailMasked) {
        emailDesc.textContent = '登录时向绑定邮箱 ' + twoFactorState.emailMasked + ' 发送 6 位验证码。';
      }
      if (!twoFactorState.emailAvailable) {
        emailDesc.textContent = '邮箱验证码暂不可用（未配置 SMTP 或管理员已关闭该方式）。';
      }
    }
    if (disableWrap) disableWrap.hidden = method === 'none';
  }

  function loadTwoFactor() {
    if (!window.Auth || !window.Auth.getTwoFactor) return;
    window.Auth.getTwoFactor().then(function (tf) {
      twoFactorState.loaded = true;
      twoFactorState.method = tf.method || 'none';
      twoFactorState.totpAvailable = tf.totp_available !== false;
      twoFactorState.emailAvailable = !!tf.email_available;
      twoFactorState.emailMasked = tf.email_masked || '';
      twoFactorState.issuer = tf.totp_issuer || '雾港·纸月';
      renderTwoFactor();
    }).catch(function (err) {
      if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
      set2faMsg(err && err.message ? err.message : '加载二级验证配置失败', false);
    });
  }

  function initIdentity() {
    var pwdInput = $('#uc2faPassword');
    function takePassword() {
      var pwd = pwdInput ? pwdInput.value : '';
      if (!pwd) {
        set2faMsg('请输入当前登录密码', false);
        if (pwdInput) pwdInput.focus();
        return '';
      }
      return pwd;
    }
    function clearPassword() {
      if (pwdInput) pwdInput.value = '';
    }

    var totpBtn = $('#uc2faTotpBtn');
    if (totpBtn) {
      totpBtn.addEventListener('click', function () {
        set2faMsg('');
        if (!window.Auth || !window.Auth.setupTotp) return;
        var pwd = takePassword();
        if (!pwd) return;
        totpBtn.disabled = true;
        window.Auth.setupTotp(pwd).then(function (data) {
          totpBtn.disabled = false;
          clearPassword();
          twoFactorState.setupSecret = data.secret || '';
          twoFactorState.setupUri = data.otpauth_uri || '';
          var secretEl = $('#ucTotpSecret');
          if (secretEl) secretEl.textContent = twoFactorState.setupSecret;
          var uriLink = $('#ucTotpUriLink');
          if (uriLink) {
            uriLink.href = twoFactorState.setupUri || '#';
            uriLink.textContent = twoFactorState.setupUri || 'otpauth 链接';
          }
          var setup = $('#ucTotpSetup');
          if (setup) setup.hidden = false;
          var code = $('#ucTotpCode');
          if (code) { code.value = ''; code.focus(); }
        }).catch(function (err) {
          totpBtn.disabled = false;
          if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
          set2faMsg(err && err.message ? err.message : '生成 2FA 密钥失败', false);
        });
      });
    }

    var confirmBtn = $('#ucTotpConfirmBtn');
    if (confirmBtn) {
      confirmBtn.addEventListener('click', function () {
        set2faMsg('');
        var codeEl = $('#ucTotpCode');
        var code = codeEl ? (codeEl.value || '').trim() : '';
        if (!/^\d{6}$/.test(code)) {
          set2faMsg('请输入 6 位数字验证码', false);
          if (codeEl) codeEl.focus();
          return;
        }
        if (!window.Auth || !window.Auth.confirmTotp) return;
        confirmBtn.disabled = true;
        window.Auth.confirmTotp(code).then(function () {
          confirmBtn.disabled = false;
          twoFactorState.setupSecret = '';
          twoFactorState.setupUri = '';
          var setup = $('#ucTotpSetup');
          if (setup) setup.hidden = true;
          clearPassword();
          loadTwoFactor();
          toast('已开启 2FA 随机码');
        }).catch(function (err) {
          confirmBtn.disabled = false;
          if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
          if (err && (err.code === 'totp_not_setup' || err.code === 'totp_disabled')) {
            var setupEl = $('#ucTotpSetup');
            if (setupEl) setupEl.hidden = true;
            twoFactorState.setupSecret = '';
            twoFactorState.setupUri = '';
          }
          set2faMsg(err && err.message ? err.message : '验证失败', false);
        });
      });
    }

    var cancelBtn = $('#ucTotpCancelBtn');
    if (cancelBtn) {
      cancelBtn.addEventListener('click', function () {
        var setup = $('#ucTotpSetup');
        if (setup) setup.hidden = true;
        var codeEl = $('#ucTotpCode');
        if (codeEl) codeEl.value = '';
        twoFactorState.setupSecret = '';
        twoFactorState.setupUri = '';
        clearPassword();
        set2faMsg('');
        // 通知后端清理会话中的待确认密钥（失败也不影响：会话密钥会过期失效）
        if (window.Auth && window.Auth.cancelTotpSetup) {
          window.Auth.cancelTotpSetup().catch(function () { /* 忽略 */ });
        }
      });
    }

    var copyBtn = $('#ucTotpCopyBtn');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var secret = twoFactorState.setupSecret || '';
        if (!secret) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(secret).then(function () { toast('密钥已复制'); }, function () { toast('复制失败，请手动复制'); });
        } else {
          toast('请手动复制密钥');
        }
      });
    }

    var emailBtn = $('#uc2faEmailBtn');
    if (emailBtn) {
      emailBtn.addEventListener('click', function () {
        set2faMsg('');
        if (!window.Auth || !window.Auth.enableEmailTwoFactor) return;
        var pwd = takePassword();
        if (!pwd) return;
        emailBtn.disabled = true;
        window.Auth.enableEmailTwoFactor(pwd).then(function () {
          emailBtn.disabled = false;
          clearPassword();
          loadTwoFactor();
          toast('已开启邮箱验证码二次验证');
        }).catch(function (err) {
          emailBtn.disabled = false;
          if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
          set2faMsg(err && err.message ? err.message : '启用失败', false);
        });
      });
    }

    var disableBtn = $('#uc2faDisableBtn');
    if (disableBtn) {
      disableBtn.addEventListener('click', function () {
        if (!window.Auth || !window.Auth.disableTwoFactor) return;
        var pwd = takePassword();
        if (!pwd) return;
        if (!window.confirm('确定关闭二级验证吗？关闭后新设备登录将不再需要二次验证。')) return;
        set2faMsg('');
        disableBtn.disabled = true;
        window.Auth.disableTwoFactor(pwd).then(function () {
          disableBtn.disabled = false;
          clearPassword();
          loadTwoFactor();
          toast('已关闭二级验证');
        }).catch(function (err) {
          disableBtn.disabled = false;
          if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
          set2faMsg(err && err.message ? err.message : '关闭失败', false);
        });
      });
    }
  }

  /* ---------- 登录设备 ---------- */
  function renderDevices(data) {
    var wrap = $('#ucDevicesList');
    if (!wrap) return;
    wrap.textContent = '';
    var list = (data && data.devices) || [];
    if (!list.length) {
      wrap.appendChild(msgEl('p', 'uc-device-empty', '暂无登录设备记录'));
      return;
    }
    list.forEach(function (d) {
      var item = msgEl('div', 'uc-device-item');
      var icon = msgEl('span', 'uc-device-icon', '🖥');
      icon.setAttribute('aria-hidden', 'true');
      item.appendChild(icon);

      var info = msgEl('div', 'uc-device-info');
      var name = msgEl('div', 'uc-device-name');
      name.appendChild(msgEl('span', '', d.name || '未知设备'));
      if (d.current) name.appendChild(msgEl('span', 'uc-device-badge uc-device-badge-current', '当前设备'));
      if (d.active) name.appendChild(msgEl('span', 'uc-device-badge uc-device-badge-active', '在线'));
      else name.appendChild(msgEl('span', 'uc-device-badge', '历史设备'));
      if (d.trusted) name.appendChild(msgEl('span', 'uc-device-badge uc-device-badge-trusted', '已通过二次验证'));
      info.appendChild(name);

      var metaParts = [];
      if (d.ip) metaParts.push('IP：' + d.ip);
      metaParts.push('最近活动：' + (d.lastSeenAt || '—'));
      if (d.createdAt) metaParts.push('首次登录：' + d.createdAt);
      if (d.lastLoginAt) metaParts.push('最近登录：' + d.lastLoginAt);
      info.appendChild(msgEl('div', 'uc-device-meta', metaParts.join(' · ')));
      if (d.userAgent) {
        var ua = msgEl('div', 'uc-device-meta', d.userAgent);
        ua.title = d.userAgent;
        info.appendChild(ua);
      }
      item.appendChild(info);

      var actions = msgEl('div', 'uc-device-actions');
      var rm = msgEl('button', 'uc-btn uc-btn-ghost uc-btn-sm' + (d.current ? ' uc-btn-danger' : ''), d.current ? '移除并退出' : '移除');
      rm.type = 'button';
      rm.setAttribute('data-device-remove', String(d.id));
      actions.appendChild(rm);
      item.appendChild(actions);
      wrap.appendChild(item);
    });
  }

  function loadDevices() {
    if (!window.Auth || !window.Auth.getDevices) return;
    var wrap = $('#ucDevicesList');
    if (wrap) {
      wrap.textContent = '';
      wrap.appendChild(msgEl('p', 'uc-device-empty', '正在加载登录设备…'));
    }
    window.Auth.getDevices().then(function (data) {
      renderDevices(data);
    }).catch(function (err) {
      if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
      if (wrap) {
        wrap.textContent = '';
        wrap.appendChild(msgEl('p', 'uc-device-empty', err && err.message ? err.message : '加载登录设备失败'));
      }
    });
  }

  function initDevices() {
    var refresh = $('#ucDevicesRefreshBtn');
    if (refresh) refresh.addEventListener('click', loadDevices);
    var list = $('#ucDevicesList');
    if (list) {
      list.addEventListener('click', function (e) {
        var btn = (e.target && e.target.closest) ? e.target.closest('[data-device-remove]') : null;
        if (!btn) return;
        var id = btn.getAttribute('data-device-remove');
        var isCurrent = (btn.textContent || '').indexOf('退出') >= 0;
        var msg = isCurrent
          ? '移除当前设备将退出登录，确定继续吗？'
          : '确定移除该设备吗？移除后该设备需重新登录并进行二次验证。';
        if (!window.confirm(msg)) return;
        if (!window.Auth || !window.Auth.removeDevice) return;
        btn.disabled = true;
        window.Auth.removeDevice(id).then(function (data) {
          if (data && data.wasCurrent) {
            window.location.href = '/login';
            return;
          }
          toast('设备已移除');
          loadDevices();
        }).catch(function (err) {
          btn.disabled = false;
          if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
          toast(err && err.message ? err.message : '移除设备失败');
        });
      });
    }
  }

  /* ---------- 退出登录 ---------- */
  function initLogout() {
    var btn = $('#ucLogout');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
      e.preventDefault();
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

  /* ---------- 占位入口 ---------- */
  function initPlaceholders() {
    $all('[data-placeholder]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        if (el.tagName === 'A') e.preventDefault();
        var name = el.getAttribute('data-placeholder');
        if (name === '主题设置') toast('可在「外观」中切换亮色 / 暗色 / 跟随系统');
        else toast('「' + name + '」暂未开放');
      });
    });
  }

  /* ---------- 底部用户菜单 ---------- */
  function initUserMenu() {
    var bar = $('#ucUserBar');
    var menu = $('#ucUserMenu');
    if (!bar || !menu) return;

    // 桌面端默认展开（对齐参考图）；窄屏默认收起
    if (window.innerWidth < 768) {
      menu.hidden = true;
      bar.setAttribute('aria-expanded', 'false');
    }

    bar.addEventListener('click', function () {
      var open = bar.getAttribute('aria-expanded') === 'true';
      bar.setAttribute('aria-expanded', open ? 'false' : 'true');
      menu.hidden = open;
    });
  }

  /* ---------- 抽屉 ---------- */
  function openDrawer() {
    if (!layout) return;
    layout.classList.add('is-open');
    var sc = $('#ucScrim'); if (sc) sc.hidden = false;
    var b = $('#ucMenuBtn'); if (b) b.setAttribute('aria-expanded', 'true');
  }
  function closeDrawer() {
    if (!layout) return;
    layout.classList.remove('is-open');
    var sc = $('#ucScrim'); if (sc) sc.hidden = true;
    var b = $('#ucMenuBtn'); if (b) b.setAttribute('aria-expanded', 'false');
  }
  function initDrawer() {
    layout = $('.uc-layout');
    var btn = $('#ucMenuBtn'), sc = $('#ucScrim');
    if (btn) {
      btn.addEventListener('click', function () {
        if (layout && layout.classList.contains('is-open')) closeDrawer();
        else openDrawer();
      });
    }
    if (sc) sc.addEventListener('click', closeDrawer);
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
    $all('.uc-theme-btn').forEach(function (b) {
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
    $all('.uc-theme-btn').forEach(function (b) {
      b.addEventListener('click', function () { applyTheme(b.getAttribute('data-set-theme')); });
    });
    syncThemeBtns();

    // 选中「跟随系统」时，系统在浅色/深色间切换要实时跟随
    var mql = window.matchMedia('(prefers-color-scheme: dark)');
    var onSysChange = function () {
      if (currentChoice() === 'system') applyTheme('system');
    };
    if (mql.addEventListener) mql.addEventListener('change', onSysChange);
    else if (mql.addListener) mql.addListener(onSysChange);
  }

  /* ---------- 弹窗管理 ---------- */
  var MODAL_IDS = {
    profile: 'ucProfileModal',
    password: 'ucPasswordModal',
    email: 'ucEmailModal'
  };
  var MODAL_FOCUS = {
    profile: '#ucName',
    password: '#ucOldPwd',
    email: '#ucNewMail'
  };
  var MODAL_STACK = ['ucEmailModal', 'ucPasswordModal', 'ucProfileModal'];

  function topModal() {
    for (var i = 0; i < MODAL_STACK.length; i++) {
      var el = document.getElementById(MODAL_STACK[i]);
      if (el && !el.hidden) return el;
    }
    return null;
  }

  function resetEyeButtons(scope) {
    if (!scope) return;
    $all('.uc-eye', scope).forEach(function (b) {
      b.classList.remove('is-on');
      b.setAttribute('aria-pressed', 'false');
      b.setAttribute('aria-label', '显示密码');
      var input = document.getElementById(b.getAttribute('data-toggle-pwd'));
      if (input) input.type = 'password';
    });
  }

  // 对齐 Halo：每次打开编辑资料弹窗，都从当前最新用户信息回填（相当于重新挂载弹窗）
  function syncProfileModal() {
    var nameEl = $('[data-user-name]');
    var userEl = $('[data-user-username]');
    var mailEl = $('[data-user-email]');
    var descEl = $('#ucInfoDesc');
    var descVal = '';
    if (descEl) {
      descVal = (descEl.classList.contains('uc-muted') && descEl.textContent.trim() === '无') ? '' : descEl.textContent;
    }
    var m = $('#ucName'), u = $('#ucUser'), e = $('#ucMail'), d = $('#ucDesc'), msg = $('#ucProfileMsg');
    var mailVal = mailEl ? mailEl.textContent.trim() : '';
    if (mailVal === '未绑定') mailVal = '';
    if (m) m.value = nameEl ? nameEl.textContent.trim() : '';
    if (u) u.value = userEl ? userEl.textContent.trim() : '';
    if (e) e.value = mailVal;
    if (d) d.value = descVal;
    if (msg) msg.hidden = true;
  }

  // 对齐 Halo：每次打开密码弹窗都是空白表单
  function resetPasswordModal() {
    ['ucOldPwd', 'ucNewPwd', 'ucNewPwd2'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.value = '';
    });
    var msg = $('#ucPwdMsg');
    if (msg) msg.hidden = true;
    resetEyeButtons($('#ucPasswordModal'));
  }

  function openModal(name, returnFocus) {
    var el = document.getElementById(MODAL_IDS[name]);
    if (!el) return;
    var trigger = returnFocus || document.activeElement;
    closeEditMenu();
    if (name === 'profile') syncProfileModal();
    if (name === 'password') resetPasswordModal();
    document.body.classList.add('modal-open');
    if (window.A11y) {
      window.A11y.open(el, MODAL_FOCUS[name] || '', trigger);
    } else {
      el.hidden = false;
      var f = $(MODAL_FOCUS[name] || '');
      if (f) f.focus();
    }
  }

  function resetCodeBtn() {
    if (codeTimer) { clearInterval(codeTimer); codeTimer = null; }
    var btn = $('#ucSendCodeBtn');
    if (btn) {
      btn.disabled = false;
      btn.textContent = '发送验证码';
    }
  }

  function closeModal(el) {
    if (!el) return;
    if (window.A11y) window.A11y.close(el);
    else el.hidden = true;
    if (el.id === 'ucEmailModal') resetCodeBtn();
    if (!topModal()) document.body.classList.remove('modal-open');
  }

  /* ---------- 编辑下拉菜单 ---------- */
  function editMenuItems() {
    var menu = $('#ucEditMenu');
    return menu ? Array.prototype.slice.call(menu.querySelectorAll('.uc-edit-menu-item')) : [];
  }

  function openEditMenu(focusIndex) {
    var btn = $('#ucEditBtn'), menu = $('#ucEditMenu');
    if (!menu) return;
    menu.hidden = false;
    if (btn) btn.setAttribute('aria-expanded', 'true');
    if (typeof focusIndex === 'number') {
      var items = editMenuItems();
      if (items.length) {
        if (focusIndex < 0) focusIndex = items.length - 1;
        focusIndex = Math.max(0, Math.min(focusIndex, items.length - 1));
        items[focusIndex].focus();
      }
    }
  }

  function closeEditMenu(restoreFocus) {
    var btn = $('#ucEditBtn'), menu = $('#ucEditMenu');
    if (menu) menu.hidden = true;
    if (btn) {
      btn.setAttribute('aria-expanded', 'false');
      if (restoreFocus) btn.focus();
    }
  }

  function initEditMenu() {
    var wrap = $('#ucEditWrap'), btn = $('#ucEditBtn'), menu = $('#ucEditMenu');
    if (!wrap || !btn || !menu) return;

    btn.addEventListener('click', function (e) {
      if (menu.hidden) {
        // 键盘触发的 click（Enter / Space）detail 为 0，展开后聚焦第一项
        openEditMenu(e.detail === 0 ? 0 : undefined);
      } else {
        closeEditMenu();
      }
    });

    btn.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        openEditMenu(0);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        openEditMenu(-1);
      }
    });

    menu.addEventListener('keydown', function (e) {
      var items = editMenuItems();
      var idx = items.indexOf(document.activeElement);
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (items.length) items[(idx + 1) % items.length].focus();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (items.length) items[(idx - 1 + items.length) % items.length].focus();
      } else if (e.key === 'Home') {
        e.preventDefault();
        if (items.length) items[0].focus();
      } else if (e.key === 'End') {
        e.preventDefault();
        if (items.length) items[items.length - 1].focus();
      } else if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        closeEditMenu(true);
      } else if (e.key === 'Tab') {
        closeEditMenu();
      }
    });

    document.addEventListener('click', function (e) {
      if (!menu.hidden && !wrap.contains(e.target)) closeEditMenu();
    });

    $all('[data-open-modal]', menu).forEach(function (item) {
      item.addEventListener('click', function () {
        openModal(item.getAttribute('data-open-modal'), btn);
      });
    });
  }

  /* ---------- 全局按键：Esc / Ctrl+Enter ---------- */
  function initKeys() {
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        var m = topModal();
        if (m) { closeModal(m); return; }
        var menu = $('#ucEditMenu');
        if (menu && !menu.hidden) { closeEditMenu(true); return; }
        closeDrawer();
        return;
      }
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
        var modal = topModal();
        if (!modal) return;
        var form = modal.querySelector('form');
        var submitBtn = form && form.querySelector('button[type="submit"]');
        if (submitBtn) {
          e.preventDefault();
          submitBtn.click();
        }
      }
    });
  }

  /* ---------- 密码显隐 ---------- */
  function initPwdToggles() {
    $all('[data-toggle-pwd]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = document.getElementById(btn.getAttribute('data-toggle-pwd'));
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.classList.toggle('is-on', show);
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', show ? '隐藏密码' : '显示密码');
      });
    });
  }

  /* ---------- 表单 ---------- */
  function showMsg(el, msg, ok) {
    if (!el) return;
    el.textContent = msg;
    el.hidden = false;
    el.classList.toggle('uc-saved', !!ok);
  }


  function startCodeCountdown() {
    var btn = $('#ucSendCodeBtn');
    if (!btn || btn.disabled) return;
    var left = 60;
    btn.disabled = true;
    btn.textContent = '重新发送 (' + left + 's)';
    codeTimer = setInterval(function () {
      left -= 1;
      if (left <= 0) {
        clearInterval(codeTimer);
        codeTimer = null;
        btn.disabled = false;
        btn.textContent = '发送验证码';
      } else {
        btn.textContent = '重新发送 (' + left + 's)';
      }
    }, 1000);
  }

  function initForms() {
    // 关闭按钮 / 遮罩
    $all('[data-close-modal]').forEach(function (el) {
      el.addEventListener('click', function () {
        closeModal(el.closest('.uc-modal'));
      });
    });

    // 编辑资料弹窗
    var pf = $('#ucProfileForm');
    if (pf) {
      pf.addEventListener('submit', function (e) {
        e.preventDefault();
        var pm = $('#ucProfileMsg');
        var name = $('#ucName'), user = $('#ucUser'), mail = $('#ucMail'), desc = $('#ucDesc');
        var nameVal = name ? name.value.trim() : '';
        var userVal = user ? user.value.trim() : '';
        var mailVal = mail ? mail.value.trim() : '';
        var descVal = desc ? desc.value : '';
        if (!nameVal) { showMsg(pm, '请填写显示名称'); return; }
        if (nameVal.length > 50) { showMsg(pm, '显示名称不能超过 50 个字符'); return; }
        if (mailVal && (mailVal.length > 100 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mailVal))) {
          showMsg(pm, '邮箱格式不正确'); return;
        }
        if (descVal.length > 2048) { showMsg(pm, '描述不能超过 2048 个字符'); return; }
        if (!window.Auth || !window.Auth.updateProfile) {
          showMsg(pm, '认证模块不可用，请刷新页面后重试'); return;
        }
        var pSubmit = pf.querySelector('button[type="submit"]');
        if (pSubmit) pSubmit.disabled = true;
        window.Auth.updateProfile({ displayName: nameVal, description: descVal }).then(function (user) {
          if (pSubmit) pSubmit.disabled = false;
          applyUser(user);
          closeModal($('#ucProfileModal'));
          toast('保存成功');
        }).catch(function (err) {
          if (pSubmit) pSubmit.disabled = false;
          if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
          showMsg(pm, err && err.message ? err.message : '保存失败，请稍后重试');
        });
      });
    }

    // 修改电子邮箱入口
    var changeBtn = $('#ucChangeEmailBtn');
    if (changeBtn) {
      changeBtn.addEventListener('click', function () {
        var newMail = $('#ucNewMail');
        var code = $('#ucCode');
        var vpwd = $('#ucVerifyPwd');
        var msg = $('#ucEmailMsg');
        if (newMail) newMail.value = '';
        if (code) code.value = '';
        if (vpwd) vpwd.value = '';
        if (msg) msg.hidden = true;
        resetEyeButtons($('#ucEmailModal'));
        openModal('email');
      });
    }

    // 发送验证码
    var sendBtn = $('#ucSendCodeBtn');
    if (sendBtn) {
      sendBtn.addEventListener('click', function () {
        var newMail = $('#ucNewMail');
        var val = newMail ? newMail.value.trim() : '';
        if (!val) {
          toast('请先输入新电子邮箱');
          if (newMail) newMail.focus();
          return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
          toast('电子邮箱格式不正确');
          if (newMail) newMail.focus();
          return;
        }
        toast('邮件验证码服务尚未接入，暂不可用');
      });
    }

    // 修改电子邮箱
    var ef = $('#ucEmailForm');
    if (ef) {
      ef.addEventListener('submit', function (e) {
        e.preventDefault();
        var em = $('#ucEmailMsg');
        var newMail = $('#ucNewMail'), code = $('#ucCode'), vpwd = $('#ucVerifyPwd');
        var mailVal = newMail ? newMail.value.trim() : '';
        var codeVal = code ? code.value.trim() : '';
        if (!mailVal || mailVal.length > 100 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mailVal)) {
          showMsg(em, '请输入正确的新电子邮箱'); return;
        }
        if (!codeVal) { showMsg(em, '请输入验证码'); return; }
        if (!/^\d+$/.test(codeVal)) { showMsg(em, '验证码需为数字'); return; }
        if (!vpwd || !vpwd.value.trim()) { showMsg(em, '请输入当前账号的登录密码'); return; }
        // 修改邮箱需要邮件验证码服务，后端尚未接入，禁止前端假修改
        showMsg(em, '修改电子邮箱需接入邮件验证码服务，暂未开放');
      });
    }

    // 修改密码
    var qf = $('#ucPwdForm');
    if (qf) {
      qf.addEventListener('submit', function (e) {
        e.preventDefault();
        var qm = $('#ucPwdMsg');
        var a = $('#ucOldPwd'), b = $('#ucNewPwd'), c = $('#ucNewPwd2');
        if (!a.value.trim()) { showMsg(qm, '请输入旧密码'); return; }
        var pwd = b.value;
        if (!pwd) { showMsg(qm, '请输入新密码'); return; }
        // 与 Halo 一致：5–257 位，仅允许字母、数字与 !@#$%^&*.?
        if (pwd.length < 5 || pwd.length > 257) { showMsg(qm, '新密码长度需为 5–257 位'); return; }
        if (!/^[A-Za-z0-9!@#$%^&*.?]+$/.test(pwd)) {
          showMsg(qm, '新密码仅支持字母、数字和 !@#$%^&*.? 字符'); return;
        }
        if (!c.value) { showMsg(qm, '请再次输入新密码'); return; }
        if (pwd !== c.value) { showMsg(qm, '两次输入的新密码不一致'); return; }
        if (!window.Auth || !window.Auth.changePassword) {
          showMsg(qm, '认证模块不可用，请刷新页面后重试'); return;
        }
        var qSubmit = qf.querySelector('button[type="submit"]');
        if (qSubmit) qSubmit.disabled = true;
        window.Auth.changePassword({
          oldPassword: a.value,
          newPassword: pwd,
          newPassword2: c.value
        }).then(function () {
          if (qSubmit) qSubmit.disabled = false;
          closeModal($('#ucPasswordModal'));
          toast('密码修改成功');
        }).catch(function (err) {
          if (qSubmit) qSubmit.disabled = false;
          if (window.Auth && window.Auth.handleUnauthorized && window.Auth.handleUnauthorized(err)) return;
          showMsg(qm, err && err.message ? err.message : '密码修改失败，请稍后重试');
        });
      });
    }
  }

  function boot() {
    initDrawer();
    initUser();
    initIdentity();
    initDevices();
    initTabs();
    initViewNav();
    initMessages();
    initPlaceholders();
    initLogout();
    initUserMenu();
    initTheme();
    initEditMenu();
    initPwdToggles();
    initForms();
    initKeys();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
