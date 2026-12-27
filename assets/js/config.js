/**
 * 站点配置（唯一配置入口）
 * 修改站点标题、简介、背景轮换图、数据地址等都在这里。
 */
window.SITE_CONFIG = {
  // 站点标题 —— 对应需求中的 {main_title}
  mainTitle: '雾港·纸月',
  mainSubtitle: '一座由雾、纸和光构成的城市，收留所有「进入别人故事」的人。',

  // 主板块背景：每次刷新随机轮换。
  //   - 留空数组 => 使用内置渐变色（离线可用）
  //   - 填入图片 URL => 每次刷新随机选用一张
  //   例：['assets/img/bg1.jpg', 'assets/img/bg2.jpg']
  heroBackgrounds: [],

  // 数据地址
  hotDataUrl: 'data/hot.json',
  allDataUrl: 'data/all.json',

  // 站内搜索：留空（默认）使用本地搜索 data/all.json；
  // 后端搜索就绪后填写接口地址（如 '/api/search.php'），
  // 将请求 GET {searchEndpoint}?q=关键词，返回数组或 { ok, items: [...], total? }。
  searchEndpoint: '',

  // 自适应断点（与 CSS 保持一致）
  navBreakpoint: 768,

  // 菜单：向下滚动超过该像素后收起；向上回滚一定距离后滑出
  scrollCollapseThreshold: 80,
  scrollRevealThreshold: 40,

  // 版本号（三段式 MAJOR.MINOR.PATCH，需与根目录 VERSION 文件一致）
  version: '0.2.0'
};
