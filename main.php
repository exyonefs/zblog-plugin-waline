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

// Admin actions: check/apply the latest version and download CDN assets via cURL.
if (isset($_POST['exyone_action'])) {
    if (function_exists('CheckIsRefererValid')) {
        CheckIsRefererValid();
    }
    header('Content-Type: application/json; charset=utf-8');
    $adminAction = (string) $_POST['exyone_action'];

    if ($adminAction === 'check_version' || $adminAction === 'apply_version') {
        list($latest, $versionError) = exyone_waline_fetch_latest_client_version();
        if ($versionError !== null || $latest === null) {
            echo json_encode(array('errno' => 1, 'errmsg' => $versionError === null ? '未获取到最新版本' : $versionError), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($adminAction === 'apply_version') {
            exyone_waline_cfg_set('client_version', $latest);
            exyone_waline_cfg_save();
            echo json_encode(array('errno' => 0, 'data' => array('version' => $latest)), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array(
            'errno' => 0,
            'data'  => array(
                'version' => $latest,
                'current' => exyone_waline_client_version(),
                'changed' => $latest !== exyone_waline_client_version() ? 1 : 0,
            ),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($adminAction === 'download_local') {
        list($ok, $message, $downloadedVersion) = exyone_waline_cdn_download_client();
        echo json_encode(array(
            'errno' => $ok ? 0 : 1,
            'errmsg' => $message,
            'data'  => array('version' => $downloadedVersion),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(array('errno' => 1, 'errmsg' => '未知操作'), JSON_UNESCAPED_UNICODE);
    exit;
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

    $clientVersion = isset($posted['client_version']) ? trim((string) $posted['client_version']) : '';
    if ($clientVersion !== '' && !preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $clientVersion)) {
        $clientVersion = '';
    }
    exyone_waline_cfg_set('client_version', $clientVersion);

    $loadMode = isset($posted['cdn_load_mode']) ? (string) $posted['cdn_load_mode'] : 'remote';
    if (!in_array($loadMode, array('remote', 'local'), true)) {
        $loadMode = 'remote';
    }
    exyone_waline_cfg_set('cdn_load_mode', $loadMode);

    $successMessage = isset($posted['success_message']) ? trim((string) $posted['success_message']) : '';
    exyone_waline_cfg_set('success_message', $successMessage === '' ? '评论发表成功，感谢参与！' : $successMessage);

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
    'enabled'         => exyone_waline_cfg_bool(exyone_waline_cfg_get('enabled', 1)),
    'render_mode'     => (string) exyone_waline_cfg_get('render_mode', 'zbp'),
    'cdn_provider'    => (string) exyone_waline_cfg_get('cdn_provider', 'unpkg'),
    'client_version'  => (string) exyone_waline_cfg_get('client_version', ''),
    'cdn_load_mode'   => (string) exyone_waline_cfg_get('cdn_load_mode', 'remote'),
    'server_url'      => (string) exyone_waline_cfg_get('server_url', ''),
    'site_url'        => (string) exyone_waline_cfg_get('site_url', ''),
    'path_template'   => (string) exyone_waline_cfg_get('path_template', '{path}'),
    'sort_by'         => (string) exyone_waline_cfg_get('sort_by', 'insertedAt_desc'),
    'page_size'       => (int) exyone_waline_cfg_get('page_size', 0),
    'cache_ttl'       => (int) exyone_waline_cfg_get('cache_ttl', 300),
    'proxy_posts'     => exyone_waline_cfg_bool(exyone_waline_cfg_get('proxy_posts', 1)),
    'success_message' => (string) exyone_waline_cfg_get('success_message', '评论发表成功，感谢参与！'),
    'verify_ssl'      => exyone_waline_cfg_bool(exyone_waline_cfg_get('verify_ssl', 1)),
    'debug'           => exyone_waline_cfg_bool(exyone_waline_cfg_get('debug', 0)),
);
$localFiles = exyone_waline_local_cdn_files();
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
            <br /><small>仅官方 Waline 模式使用；版本检索与本地下载都从所选 CDN 获取。若某个 CDN 访问不畅，可切换至另一个。</small>
          </td>
        </tr>
        <tr>
          <td>客户端版本</td>
          <td>
            <input type="text" name="exyone_waline[client_version]" value="<?php echo exyone_waline_admin_esc($values['client_version']); ?>" size="16" placeholder="留空用内置版本" />
            <button type="button" class="button" id="exyone-check-version">检测最新版本</button>
            <button type="button" class="button" id="exyone-apply-version">应用最新版本</button>
            <br /><small>当前生效：<code>@waline/client@<?php echo exyone_waline_admin_esc(exyone_waline_client_version()); ?></code>。可手动填写版本号后保存；“应用最新版本”会检索并写入最新版本号。</small>
          </td>
        </tr>
        <tr>
          <td>CDN 加载方式</td>
          <td>
            <select name="exyone_waline[cdn_load_mode]">
              <option value="remote" <?php echo $values['cdn_load_mode'] === 'remote' ? 'selected="selected"' : ''; ?>>CDN 在线加载</option>
              <option value="local" <?php echo $values['cdn_load_mode'] === 'local' ? 'selected="selected"' : ''; ?>>本地加载（cURL 下载到插件目录）</option>
            </select>
            <button type="button" class="button" id="exyone-download-local">下载 CDN 到本地</button>
            <br /><small>本地资源：<?php echo ($localFiles['script'] && $localFiles['style']) ? '已就绪（版本 ' . exyone_waline_admin_esc(exyone_waline_local_cdn_version()) . '）' : '尚未下载完整'; ?>。下载使用已保存的 CDN 与客户端版本（修改后请先保存设置）；插件目录不可写时自动改用 <code>zb_users/cache/exyone_waline/assets/</code>；选“本地加载”但文件不完整时会自动回退到在线 CDN。</small>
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
          <td>评论成功提示文字</td>
          <td><input type="text" name="exyone_waline[success_message]" value="<?php echo exyone_waline_admin_esc($values['success_message']); ?>" size="50" /><br /><small>仅 Z-BlogPHP 原生模式使用，评论发表成功后以浏览器弹窗显示（与报错提示一致）。</small></td>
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
    <p id="exyone-cdn-status" style="min-height:1.5em;"></p>
    <script type="text/javascript">
    (function () {
        var status = document.getElementById('exyone-cdn-status');
        var checkButton = document.getElementById('exyone-check-version');
        var form = checkButton ? checkButton.form : null;
        var tokenNode = form ? form.querySelector('input[name="csrfToken"]') : null;
        var token = tokenNode ? tokenNode.value : '';
        var versionInput = form ? form.querySelector('input[name="exyone_waline[client_version]"]') : null;

        function say(message, ok) {
            if (!status) return;
            status.textContent = message;
            status.style.color = ok ? '#008000' : '#c00';
        }

        function post(action, done) {
            if (typeof window.fetch !== 'function') {
                say('当前浏览器不支持 fetch，请使用现代浏览器', false);
                return;
            }
            var body = new FormData();
            body.append('exyone_action', action);
            body.append('csrfToken', token);
            fetch(window.location.href, {
                method: 'POST',
                credentials: 'same-origin',
                body: body,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (response) {
                return response.json();
            }).then(function (result) {
                if (!result || result.errno) {
                    say(result && result.errmsg ? result.errmsg : '操作失败', false);
                    return;
                }
                done(result.data || {});
            }).catch(function (error) {
                say('请求失败：' + (error && error.message ? error.message : '网络错误'), false);
            });
        }

        function bind(id, action, done) {
            var button = document.getElementById(id);
            if (!button) return;
            button.addEventListener('click', function () {
                say('正在处理，请稍候…', true);
                post(action, done);
            });
        }

        bind('exyone-check-version', 'check_version', function (data) {
            say('最新版本 ' + data.version + '，当前 ' + data.current + (data.changed ? '，可点击“应用最新版本”更新。' : '，已是最新。'), true);
        });
        bind('exyone-apply-version', 'apply_version', function (data) {
            if (versionInput) versionInput.value = data.version;
            say('已更新为 ' + data.version + '（配置已保存）。', true);
        });
        bind('exyone-download-local', 'download_local', function (data) {
            say('下载完成（版本 ' + data.version + '）。如需本地加载，请选择“本地加载”并保存设置。', true);
        });
    })();
    </script>
    <p class="postbottom">插件版本：<?php echo exyone_waline_admin_esc(EXYONE_WALINE_VERSION); ?>　|　API：GET /api/comment、POST /api/comment</p>
  </div>
</div>

<?php
require $blogpath . 'zb_system/admin/admin_footer.php';
RunTime();