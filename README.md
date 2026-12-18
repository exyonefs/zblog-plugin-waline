# Waline 评论桥接（exyone_waline）

把 Z-BlogPHP 的评论数据源替换为 Waline 实例，提供两种可切换的前台方案：

1. **ZBP 原生模板适配**：读取 Waline 数据，转换成 ZBP 评论模板变量，保留主题评论样式。
2. **官方 Waline 前台**：直接注入官方 Waline 客户端与界面，覆盖 ZBP 评论区。界面和交互完全由 Waline 提供，不依赖主题评论模板，适合排障和追求稳定性的场景。

两种方案共用同一份 Waline 数据，评论始终保存在 Waline。

## 方案一：ZBP 原生模板适配

- `Filter_Plugin_ViewPost_Template`：文章/页面详情页渲染前，用 Waline 评论覆盖 `comments` 模板标签、评论分页和 `article.CommNums`。
- `Filter_Plugin_ViewComments_Template`：ZBP 原生 AJAX 评论分页同样改为读取 Waline。
- Waline 的 `children` 回复树会转换成 ZBP 评论模板可识别的子评论结构。
- 前台原生评论表单通过 `assets/js/waline-bridge.js` 提交到插件的 `ajax.php`，再由插件调用 Waline `POST /api/comment`。
- 评论发表成功后弹出与报错一致的浏览器提示框（文字可自定义，默认“评论发表成功，感谢参与！”）。提交期间评论按钮保持禁用，弹窗关闭后才恢复，避免重复提交。
- 回复评论时评论框会移动到被回复的评论下方，并按 Waline 的 `pid` / `rid` 规则写入楼中楼；取消回复后评论框回到原位。
- Waline API 不可用时自动回退到 ZBP 原生评论，不影响页面打开。

## 方案二：官方 Waline 前台

- 通过 `socialcomment` 标签覆盖 ZBP 评论区。
- 如果主题不读取 `socialcomment`，`assets/js/waline-override.js` 会隐藏原生评论块并挂载 Waline。
- 官方客户端与样式默认从 unpkg 加载，也可在设置页切换为 jsDelivr。
- 设置页提供“检测最新版本 / 应用最新版本”：手动向所选 CDN（失败时回退 npm registry）检索 `@waline/client` 最新版本并写入配置；也可手动填写版本号。
- 设置页提供“下载 CDN 到本地”：用 cURL 把 `waline.js`、`waline.css` 下载到 `assets/waline-client/`，并把“CDN 加载方式”切为“本地加载”即可从插件目录加载（带版本查询参数）；文件缺失时自动回退到在线 CDN。
- 使用 Waline 自带评论框、分页、表情、登录和回复交互，不继承 ZBP 评论样式。
- 排序、每页条数、缓存等 ZBP 适配参数在该模式下不生效。

## 安装

1. 将本目录放到 `zb_users/plugin/exyone_waline/`。
2. 在 Z-BlogPHP 后台启用插件。
3. 在后台插件管理界面进入本插件的设置页填写配置：
   - **评论显示方案**：选择“ZBP 原生模板适配”或“官方 Waline 前台”。
   - **官方客户端 CDN**：官方模式使用，默认 unpkg，可选 jsDelivr。
   - **客户端版本**：可手动填写，或点“检测最新版本 / 应用最新版本”自动更新；留空使用插件内置版本。
   - **CDN 加载方式**：默认在线加载；点“下载 CDN 到本地”后可选本地加载。
   - **Waline serverURL**：例如 `https://waline.example.com`，也可填 `https://waline.example.com/api/`。
   - **文章 path 模板**：默认 `{path}`，对应 Waline 官方客户端默认的 `window.location.pathname`。如果历史评论使用其他路径，可改为 `{id}`、`/post/{id}`、`{alias}` 等。
   - ZBP 模式下按需要设置排序、每页条数、缓存时间。
4. 清空 ZBP 缓存并刷新文章页。

## path 占位符

| 占位符 | 含义 |
| --- | --- |
| `{id}` | 文章/页面 ID |
| `{alias}` | 文章别名，为空时退化为 ID |
| `{path}` | 文章 URL 的 path 部分 |
| `{url}` | 文章完整 URL |
| `{host}` | 文章 URL 主机名 |
| `{category}` | 分类别名或名称 |

## 注意事项

- 评论数据实际保存在 Waline，Z-BlogPHP 后台的评论管理页面不会显示这些评论。
- ZBP 模式直接输出 Waline 返回的 `comment` 字段；官方模式由 Waline 客户端自行渲染。
- 缓存文件位于 `zb_users/cache/exyone_waline/`，仅用于 ZBP 模式。
- 插件会自动用 Z-BlogPHP 站点地址作为 Waline API 请求的 `Referer/Origin`。如果 Waline 服务端配置了 `SITE_URL` 且站点存在多个域名，请在设置页填写“站点 SITE_URL”，否则 API 会返回 `403 Forbidden`。
- 本插件需要 PHP cURL 扩展（ZBP 模式读取评论、官方模式版本检索与本地下载时使用）。
- 官方模式在线加载需要浏览器能访问所选 CDN；内置版本为 `@waline/client@3.16.3`，可在设置页检测最新版本并更新。某个 CDN 访问不畅时，可切换另一个或使用本地加载。
- 本地加载优先写入插件目录 `assets/waline-client/`；该目录不可写时自动改用 `zb_users/cache/exyone_waline/assets/`。下载完成后前台不再依赖外部 CDN。

## 版本

完整变更记录见 [CHANGELOG.md](CHANGELOG.md)。

1.0.8 — ZBP 原生模式新增评论成功提示（文字可配置）；官方模式支持手动检索并更新 `@waline/client` 版本，支持用 cURL 下载 CDN 资源到本地并切换为本地加载。

1.0.7 — 修复评论已写入却提示 cURL 超时的问题（POST 超时放宽到 25 秒，超时后回查确认）；回复改为同时提交 `pid`/`rid` 并在服务端解析父评论，避免回复被写成一级评论。

1.0.6 — 修复 ZBP 原生模式下点击回复仍发表一级评论、URL 被追加 `#comment` 并跳转的问题；回复时评论框会移动到被回复评论下方，取消回复可还原，`pid`/`rid` 改为按 Waline 的数据类型提交。

1.0.5 — 修复 `$zbp->header` / `$zbp->footer` 为 `null` 时资源不注入的问题（原生模式评论误提交到 ZBP、官方模式界面不显示）；官方模式增强容器定位与 PJAX 支持，原生模式桥接补充 submit 兜底。

1.0.4 — 默认 CDN 改为 unpkg，与 Waline 官方文档保持一致；jsDelivr 保留为备用。

1.0.3 — 移除内置 Waline 客户端资源，改为 jsDelivr / unpkg CDN 可选加载。

1.0.2 — 新增官方 Waline 前台模式，两种方案后台切换。

1.0.1 — 修复 Waline `SITE_URL` 校验 `Referer` 导致读不到评论的问题，新增“站点 SITE_URL”配置。

1.0.0 — 首个版本：Waline 评论读取、原生表单代理发布、分页与缓存。
