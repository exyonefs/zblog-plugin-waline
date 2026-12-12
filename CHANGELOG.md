# 变更记录

## 1.0.4 — 2026-12-12

- 默认 Waline 官方客户端 CDN 从 jsDelivr 改为 unpkg，与 Waline 官方文档示例保持一致。
- 后台 CDN 选项调整为“unpkg（官方默认）”“jsDelivr（备用）”。
- 前端官方客户端加载器的兜底地址同步改为 unpkg。
- README 与版本说明同步更新。
- 保留 jsDelivr 作为可切换的备用 CDN。

## 1.0.3 — 2026-12-12

- 移除插件内置的 `assets/waline/` 官方客户端资源。
- 新增 `cdn_provider` 配置，支持 jsDelivr 与 unpkg 两种 CDN。
- 官方模式的 CSS 与 JS 改为按配置从 CDN 加载。
- 官方客户端加载器改为动态 `import()` 所选 CDN 模块。
- 后台设置页增加 CDN 选择项。

## 1.0.2 — 2026-12-12

- 新增“官方 Waline 前台”模式，两种评论方案并存：
  - ZBP 原生模板适配：保留主题评论模板与样式。
  - 官方 Waline 前台：覆盖 ZBP 评论区，使用 Waline 官方界面。
- 官方模式通过 `socialcomment` 注入评论区容器；主题不支持时由前端脚本隐藏原生评论块并挂载。
- 增加 `render_mode` 配置和后台切换入口。
- 官方模式使用 Waline 自带评论框、分页、表情和登录交互。
- 当时使用插件内置的官方客户端资源，后续版本改为 CDN。

## 1.0.1 — 2026-12-12

- 修复 Waline 配置 `SITE_URL` 后 API 返回 `403 Forbidden` 导致读不到评论的问题。
- 服务端请求自动添加 `Referer` 与 `Origin`。
- 新增“站点 SITE_URL（Referer）”配置，支持站点多域名或域名与 Waline SITE_URL 不一致的场景。

## 1.0.0 — 2026-12-12

- 首个版本。
- 通过 `Filter_Plugin_ViewPost_Template` 和 `Filter_Plugin_ViewComments_Template` 读取 Waline 评论。
- 将 Waline 评论树转换为 Z-BlogPHP 评论模板对象，支持楼中楼。
- 覆盖 `comments`、评论分页和 `article.CommNums`。
- 前台原生评论表单代理到 Waline `POST /api/comment`。
- 支持文章 path 模板映射、排序、每页条数、缓存。
- API 失败时回退到 Z-BlogPHP 原生评论。
