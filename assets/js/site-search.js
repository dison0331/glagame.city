/**
 * 站内搜索适配层（window.SiteSearch）
 *
 * 当前实现：本地搜索（读取 data/all.json 后按 name / author / desc 过滤）。
 * 后期切换后端搜索：在 assets/js/config.js 填写 searchEndpoint（如 '/api/search.php'），
 * 即可自动改为请求后端，前端页面与渲染逻辑无需改动。
 *
 * 后端接口约定（预留）：
 *   GET {searchEndpoint}?q=关键词
 *   → 顶层数组，或 { ok: true, items: [...], total?: number }
 *   返回项字段沿用游戏数据契约：name / img / author / desc / link
 */
window.SiteSearch = (function () {
  'use strict';

  var DEFAULT_DATA_URL = 'data/all.json';

  function cfg() { return window.SITE_CONFIG || {}; }

  function endpoint() {
    var v = cfg().searchEndpoint;
    if (typeof v !== 'string') return '';
    return v.trim();
  }

  function isRemote() {
    return !!endpoint();
  }

  function rootUrl(path) {
    if (!path) return DEFAULT_DATA_URL;
    if (/^(https?:)?\/\//i.test(path) || /^data:/i.test(path)) return path;
    return '/' + path.replace(/^\.?\//, '');
  }

  function normalizeItems(data) {
    if (Array.isArray(data)) return data;
    if (data && Array.isArray(data.items)) return data.items;
    if (data && Array.isArray(data.games)) return data.games;
    return [];
  }

  function normalizeTotal(data, fallback) {
    if (data && typeof data === 'object' && !Array.isArray(data)) {
      if (typeof data.total === 'number') return data.total;
      if (typeof data.count === 'number') return data.count;
    }
    return fallback;
  }

  /** 读取全量游戏（仅本地搜索模式调用） */
  function loadAll() {
    var url = rootUrl(cfg().allDataUrl || DEFAULT_DATA_URL);
    return fetch(url, { cache: 'no-cache' }).then(function (res) {
      if (!res.ok) throw new Error('HTTP ' + res.status);
      return res.json();
    }).then(function (data) {
      var items = normalizeItems(data);
      return { items: items, total: items.length, source: 'local' };
    });
  }

  function matchLocal(items, q) {
    var lower = q.trim().toLowerCase();
    if (!lower) return items;
    return items.filter(function (g) {
      var hay = [g.name || '', g.author || '', g.desc || ''].join('\n').toLowerCase();
      return hay.indexOf(lower) !== -1;
    });
  }

  /**
   * search(q, allItems) → Promise<{ items, total, source }>
   * - 本地模式：allItems 为 loadAll() 返回的数组（后续输入直接内存过滤）
   * - 后端模式：请求 {searchEndpoint}?q=...（allItems 可忽略）
   */
  function search(q, allItems) {
    var query = (q || '').trim();

    if (isRemote()) {
      var url = endpoint();
      var sep = url.indexOf('?') === -1 ? '?' : '&';
      var full = url + (query ? sep + 'q=' + encodeURIComponent(query) : '');
      return fetch(full, { cache: 'no-cache', credentials: 'same-origin' }).then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      }).then(function (data) {
        var items = normalizeItems(data);
        return { items: items, total: normalizeTotal(data, items.length), source: 'remote' };
      });
    }

    var list = allItems || [];
    var matched = matchLocal(list, query);
    return Promise.resolve({ items: matched, total: list.length, source: 'local' });
  }

  return {
    isRemote: isRemote,
    endpoint: endpoint,
    loadAll: loadAll,
    search: search
  };
})();
