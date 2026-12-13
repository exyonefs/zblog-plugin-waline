<?php
/**
 * Waline 评论桥接插件：后台设置页
 */

require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_base.php';
require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_admin.php';

$action = 'root';
$zbp->Load();

if (!$zbp->CheckRights($action)) {
    $zbp->ShowError(6);
    die();
}
if (!$zbp->CheckPlugin('exyone_waline')) {
    $zbp->ShowError(48);
    die();
}

function exyone_waline_admin_esc($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$settingsUrl = exyone_waline_plugin_url('main.php');
$notice = '';

if (isset($_POST['save'])) {
    if (function_exists('CheckIsRefererValid')) {
        CheckIsRefererValid();
    }

    $posted = isset($_POST['exyone_waline']) && is_array($_POST['exyone_waline']) ? $_POST['exyone_waline'] : array();

    exyone_waline_cfg_set('enabled', isset($posted['enabled']) ? 1 : 0);

    $renderMode = isset($posted['render_mode']) ? (string) $posted['render_mode'] : 'zbp';
    if (!in_array($renderMode, array('zbp', 'waline'), true)) {
        $renderMode = 'zbp';
    }
    exyone_waline_cfg_set('render_mode', $renderMode);

    $cdnProvider = isset($posted['cdn_provider']) ? (string) $posted['cdn_provider'] : 'unpkg';
    if (!in_array($cdnProvider, array('jsdelivr', 'unpkg'), true)) {
        $cdnProvider = 'unpkg';
    }
    exyone_waline_cfg_set('cdn_provider', $cdnProvider);

    exyone_waline_cfg_set('proxy_posts', isset($posted['proxy_posts']) ? 1 : 0);
    exyone_waline_cfg_set('verify_ssl', isset($posted['verify_ssl']) ? 1 : 0);
    exyone_waline_cfg_set('debug', isset($posted['debug']) ? 1 : 0);

    $serverUrl = isset($posted['server_url']) ? trim((string) $posted['server_url']) : '';
    if ($serverUrl !== '' && !preg_match('#^https?://#i', $serverUrl)) {
        $serverUrl = 'https://' . $serverUrl;
    }
    exyone_waline_cfg_set('server_url', $serverUrl);

    $siteUrl = isset($posted['site_url']) ? trim((string) $posted['site_url']) : '';
    if ($siteUrl !== '' && !preg_match('#^https?://#i', $siteUrl)) {
        $siteUrl = 'https://' . $siteUrl;
    }
    exyone_waline_cfg_set('site_url', $siteUrl);

    $pathTemplate = isset($posted['path_template']) ? trim((string) $posted['path_template']) : '{path}';
    exyone_waline_cfg_set('path_template', $pathTemplate === '' ? '{path}' : $pathTemplate);

    $sortBy = isset($posted['sort_by']) ? (string) $posted['sort_by'] : 'insertedAt_desc';
    if (!in_array($sortBy, array('insertedAt_desc', 'insertedAt_asc', 'like_desc'), true)) {
        $sortBy = 'insertedAt_desc';
    }
    exyone_waline_cfg_set('sort_by', $sortBy);

    $pageSize = isset($posted['page_size']) ? (int) $posted['page_size'] : 0;
    exyone_waline_cfg_set('page_size', max(0, min(200, $pageSize)));

    $cacheTtl = isset($posted['cache_ttl']) ? (int) $posted['cache_ttl'] : 300;
    exyone_waline_cfg_set('cache_ttl', max(0, min(86400, $cacheTtl)));

    exyone_waline_cfg_save();
    exyone_waline_cache_flush();
    if (method_exists($zbp, 'SetHint')) {
        $zbp->SetHint('设置已保存');
    }
    Redirect($settingsUrl);
}

$blogtitle = 'Waline 评论桥接设置';
require $blogpath . 'zb_system/admin/admin_header.php';
require $blogpath . 'zb_system/admin/admin_top.php';

$values = array(
    'enabled'       => exyone_waline_cfg_bool(exyone_waline_cfg_get('enabled', 1)),
    'render_mode'   => (string) exyone_waline_cfg_get('render_mode', 'zbp'),
    'cdn_provider'  => (string) exyone_waline_cfg_get('cdn_provider', 'unpkg'),
    'server_url'    => (string) exyone_waline_cfg_get('server_url', ''),
    'site_url'      => (string) exyone_waline_cfg_get('site_url', ''),
    'path_template' => (string) exyone_waline_cfg_get('path_template', '{path}'),
    'sort_by'       => (string) exyone_waline_cfg_get('sort_by', 'insertedAt_desc'),
    'page_size'     => (int) exyone_waline_cfg_get('page_size', 0),
    'cache_ttl'     => (int) exyone_waline_cfg_get('cache_ttl', 300),
    'proxy_posts'   => exyone_waline_cfg_bool(exyone_waline_cfg_get('proxy_posts', 1)),
    'verify_ssl'    => exyone_waline_cfg_bool(exyone_waline_cfg_get('verify_ssl', 1)),
    'debug'         => exyone_waline_cfg_bool(exyone_waline_cfg_get('debug', 0)),
);
?>
<div id="divMain">
  <div class="divHeader">Waline 评论桥接设置</div>
  <div class="SubMenu"></div>
  <div id="divMain2">
    <p>插件提供两种评论显示方案：<strong>Z-BlogPHP 原生模板适配</strong>会保留主题评论样式，但依赖主题的评论模板与评论对象结构；<strong>官方 Waline 前台</strong>直接加载官方客户端并覆盖 Z-BlogPHP 评论区，界面与交互完全由 Waline 提供，稳定性最高，但不继承 Z-BlogPHP 评论样式。评论数据始终保存在 Waline 中，Z-BlogPHP 后台评论管理不会显示这些评论。</p>
    <?php if ($values['server_url'] === '') { ?>
    <p style="color:#c00;">请先填写 Waline serverURL（例如 <code>https://waline.example.com</code>）。未配置时，前台将自动使用 Z-BlogPHP 原生评论。</p>
    <?php } ?>
    <form method="post" action="<?php echo exyone_waline_admin_esc($settingsUrl); ?>">
      <input type="hidden" name="csrfToken" value="<?php echo exyone_waline_admin_esc(method_exists($zbp, 'GetCSRFToken') ? $zbp->GetCSRFToken() : ''); ?>" />
      <table class="tableFull tableBorder">
        <tr>
          <th class="td20">配置项</th>
          <th>设置</th>
        </tr>
        <tr>
          <td>启用评论桥接</td>
          <td><label><input type="checkbox" name="exyone_waline[enabled]" value="1" <?php echo $values['enabled'] ? 'checked="checked"' : ''; ?> /> 启用后，前台评论区将由 Waline 接管</label></td>
        </tr>
        <tr>
          <td>评论显示方案</td>
          <td>
            <select name="exyone_waline[render_mode]">
              <option value="zbp" <?php echo $values['render_mode'] === 'zbp' ? 'selected="selected"' : ''; ?>>Z-BlogPHP 原生模板适配（保留主题评论样式）</option>
              <option value="waline" <?php echo $values['render_mode'] === 'waline' ? 'selected="selected"' : ''; ?>>官方 Waline 前台（覆盖 Z-BlogPHP 评论区，推荐用于问题排查）</option>
            </select>
            <br /><small>Z-BlogPHP 模式会读取 Waline 数据并套用主题评论模板；官方模式直接注入 Waline 官方前台，不依赖主题评论模板。排序、每页条数与缓存仅适用于 Z-BlogPHP 模式。</small>
          </td>
        </tr>
        <tr>
          <td>官方客户端 CDN</td>
          <td>
            <select name="exyone_waline[cdn_provider]">
              <option value="unpkg" <?php echo $values['cdn_provider'] === 'unpkg' ? 'selected="selected"' : ''; ?>>unpkg（默认）</option>
              <option value="jsdelivr" <?php echo $values['cdn_provider'] === 'jsdelivr' ? 'selected="selected"' : ''; ?>>jsDelivr（备用）</option>
            </select>
            <br /><small>仅官方 Waline 模式使用，将从所选 CDN 加载 <code>@waline/client@<?php echo exyone_waline_admin_esc(EXYONE_WALINE_CLIENT_VERSION); ?></code>。若某个 CDN 访问不畅，可切换至另一个。</small>
          </td>
        </tr>
        <tr>
          <td>Waline serverURL</td>
          <td><input type="text" name="exyone_waline[server_url]" value="<?php echo exyone_waline_admin_esc($values['server_url']); ?>" size="60" placeholder="https://waline.example.com" /><br /><small>可填写服务根地址，或填写已包含 <code>/api</code> 的地址。</small></td>
        </tr>
        <tr>
          <td>站点 SITE_URL（Referer）</td>
          <td><input type="text" name="exyone_waline[site_url]" value="<?php echo exyone_waline_admin_esc($values['site_url']); ?>" size="60" placeholder="<?php echo exyone_waline_admin_esc(isset($zbp->host) ? $zbp->host : 'https://blog.example.com'); ?>" /><br /><small>留空时自动使用 Z-BlogPHP 站点地址。若 Waline 服务端配置了 <code>SITE_URL</code> 并校验来源，请填写与之一致的域名，否则 API 将返回 403 Forbidden。</small></td>
        </tr>
        <tr>
          <td>文章 path 模板</td>
          <td><input type="text" name="exyone_waline[path_template]" value="<?php echo exyone_waline_admin_esc($values['path_template']); ?>" size="60" /><br /><small>默认值为 <code>{path}</code>，与 Waline 客户端默认的 <code>window.location.pathname</code> 一致。可用占位符：<code>{id}</code>、<code>{alias}</code>、<code>{path}</code>、<code>{url}</code>、<code>{host}</code>、<code>{category}</code>。</small></td>
        </tr>
        <tr>
          <td>评论排序</td>
          <td>
            <select name="exyone_waline[sort_by]">
              <option value="insertedAt_desc" <?php echo $values['sort_by'] === 'insertedAt_desc' ? 'selected="selected"' : ''; ?>>时间倒序（insertedAt_desc）</option>
              <option value="insertedAt_asc" <?php echo $values['sort_by'] === 'insertedAt_asc' ? 'selected="selected"' : ''; ?>>时间正序（insertedAt_asc）</option>
              <option value="like_desc" <?php echo $values['sort_by'] === 'like_desc' ? 'selected="selected"' : ''; ?>>热度倒序（like_desc）</option>
            </select>
          </td>
        </tr>
        <tr>
          <td>每页条数</td>
          <td><input type="number" name="exyone_waline[page_size]" value="<?php echo exyone_waline_admin_esc($values['page_size']); ?>" min="0" max="200" /><br /><small>设为 0 时，使用 Z-BlogPHP 后台的“每页显示评论数”。</small></td>
        </tr>
        <tr>
          <td>缓存时间（秒）</td>
          <td><input type="number" name="exyone_waline[cache_ttl]" value="<?php echo exyone_waline_admin_esc($values['cache_ttl']); ?>" min="0" max="86400" /><br /><small>0 表示禁用缓存；发表评论成功后会自动清空缓存。</small></td>
        </tr>
        <tr>
          <td>前台评论表单代理到 Waline</td>
          <td><label><input type="checkbox" name="exyone_waline[proxy_posts]" value="1" <?php echo $values['proxy_posts'] ? 'checked="checked"' : ''; ?> /> 仅在 Z-BlogPHP 模式下生效：保留 Z-BlogPHP 原生评论框，提交时调用 Waline 发布接口</label><br /><small>官方 Waline 模式使用 Waline 自带评论框，无需启用此选项。</small></td>
        </tr>
        <tr>
          <td>校验 SSL 证书</td>
          <td><label><input type="checkbox" name="exyone_waline[verify_ssl]" value="1" <?php echo $values['verify_ssl'] ? 'checked="checked"' : ''; ?> /> 建议保持开启；仅在自签名证书环境中可关闭</label></td>
        </tr>
        <tr>
          <td>调试日志</td>
          <td><label><input type="checkbox" name="exyone_waline[debug]" value="1" <?php echo $values['debug'] ? 'checked="checked"' : ''; ?> /> 将 API 错误写入 PHP error_log</label></td>
        </tr>
        <tr>
          <td colspan="2"><input type="submit" name="save" value="保存设置" class="button" /></td>
        </tr>
      </table>
    </form>
    <p class="postbottom">插件版本：<?php echo exyone_waline_admin_esc(EXYONE_WALINE_VERSION); ?>　|　API：GET /api/comment、POST /api/comment</p>
  </div>
</div>

<?php
require $blogpath . 'zb_system/admin/admin_footer.php';
RunTime();