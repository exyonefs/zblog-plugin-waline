# 变更记录

## 1.0.7 — 2026-12-12

- 修复“评论已经写入 Waline 却提示 `Operation timed out ... 0 bytes received`”的误报。
  - Waline 使用 GitHub CSV 等“响应前落盘”存储时，写评论会明显慢于读取；POST 超时从 10 秒放宽到 25 秒。
  - POST 超时后不再直接报错：先拉取评论列表复核是否已经落库，确认成功则按成功返回。
  - 任何超时 / 不确定失败都会清空评论缓存，避免页面继续显示旧列表。
  - 仍无法确认时返回 504 并提示“可能已提交，请刷新确认”，前端随后自动刷新评论列表。
- 回复改为同时提交 `pid` 与 `rid`，并增加三层兜底，避免回复被写成一级评论。
  - 前端直接从 `w_<objectId>__<rootObjectId>` 拆出 `pid`/`rid` 一并提交，不再只依赖 `replyid`。
  - 前端在 `#inpRevID` 丢失时，可从评论框所在的评论节点反推回复目标。
  - 服务端回复前先按 `objectId` 查找父评论，用 Waline 返回的真实类型（数字/字符串）和真实 `rid` 提交；只带 `pid` 不带 `rid` 时自动补 `rid`。
  - 增加 `debug` 日志：记录提交的 `replyid`/`pid`/`rid` 与 Waline 返回的 `pid`/`rid`。
- 发布请求的连接超时调整为 10 秒，并禁止 cURL 信号中断，避免长请求被中断。

## 1.0.6 — 2026-12-12

- 修复 ZBP 原生模板适配模式下“点击回复却发表成一级评论”的问题。
  - `pid` / `rid` 为纯数字时按数字提交，避免 Waline 按 objectId 查找父评论时类型不一致。
  - 回复 ID 解析统一处理 `w_<objectId>__<rootObjectId>` 与裸 objectId，缺失 `rid` 时自动补齐。
- 重写回复交互：接管 ZBP 默认的 `comment.reply` 行为，不再向地址栏追加 `#comment`，也不再跳到评论区顶部。
  - 点击回复后把评论表单移动到被回复评论的 `#AjaxComment<ID>` 位置并平滑滚动、聚焦输入框。
  - 取消回复时把表单还原到原来的位置，并清空 `#inpRevID`。
  - 评论列表刷新（分页、发表成功）前自动还原表单，避免表单被 AJAX 列表替换掉。
- 发表成功后自动滚动并高亮新评论所属的根评论。
- 修正评论对象 `ParentID`：一级回复不再出现 `w_<root>__<root>` 这种与根评论 ID 不一致的父 ID。
- 修正评论 ID 的重复 URL 编码问题（objectId 含 `_` 等字符时回复 ID 会解错）。

## 1.0.5 — 2026-12-12

- 修复 `$zbp->header` / `$zbp->footer` 默认是 `null` 时被 `isset()` 误判，导致桥接脚本、官方客户端资源和配置完全不注入的问题。
  - ZBP 原生模板适配模式：评论表单恢复转发到 Waline `POST /api/comment`，不再落入 ZBP 原生评论。
  - 官方 Waline 前台模式：官方客户端 CSS/JS 与配置正常输出，Waline 界面可以覆盖 ZBP 评论区。
- 官方模式容器增加 `data-client-url` / `data-lang` 属性，配置脚本前置到客户端加载器之前。
- 官方模式前端脚本站点适配增强：自动定位评论容器、隐藏原生评论列表与表单，并在 PJAX 跳转后重新初始化。
- ZBP 模式桥接脚本增加 form `submit` 事件兜底（回车提交同样转发 Waline）、服务端错误信息透传和评论刷新兜底。
- 设置页版本号改为读取插件版本常量。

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
