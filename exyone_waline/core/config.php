<?php
/**
 * 配置与路径映射
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

if (!defined('EXYONE_WALINE_CLIENT_VERSION')) {
    define('EXYONE_WALINE_CLIENT_VERSION', '3.16.3');
}

if (!defined('EXYONE_WALINE_VERSION')) {
    define('EXYONE_WALINE_VERSION', '1.0.8');
}

function exyone_waline_cfg_defaults()
{
    return array(
        'enabled'        => 1,
        'render_mode'    => 'zbp',
        'cdn_provider'   => 'unpkg',
        'client_version' => '',
        'cdn_load_mode'  => 'remote',
        'server_url'     => '',
        'site_url'       => '',
        'path_template'  => '{path}',
        'sort_by'        => 'insertedAt_desc',
        'page_size'      => 0,
        'cache_ttl'      => 300,
        'proxy_posts'    => 1,
        'success_message'=> '评论发表成功，感谢参与！',
        'verify_ssl'     => 1,
        'debug'          => 0,
    );
}

function exyone_waline_cfg_get($key, $default = null)
{
    global $zbp;

    $defaults = exyone_waline_cfg_defaults();
    if ($default === null && array_key_exists($key, $defaults)) {
        $default = $defaults[$key];
    }
    if (!isset($zbp) || !is_object($zbp) || !method_exists($zbp, 'Config')) {
        return $default;
    }

    $cfg = $zbp->Config('exyone_waline');
    if (is_object($cfg) && isset($cfg->{$key})) {
        return $cfg->{$key};
    }

    return $default;
}

function exyone_waline_cfg_set($key, $value)
{
    global $zbp;

    if (!isset($zbp) || !is_object($zbp)) {
        return;
    }
    $cfg = $zbp->Config('exyone_waline');
    $cfg->{$key} = $value;
}

function exyone_waline_cfg_save()
{
    global $zbp;

    if (isset($zbp) && is_object($zbp)) {
        $zbp->SaveConfig('exyone_waline');
    }
}

function exyone_waline_cfg_bool($value)
{
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }
    if (is_string($value)) {
        return in_array(strtolower(trim($value)), array('1', 'true', 'yes', 'on', 'checked'), true) ? 1 : 0;
    }

    return (int) $value === 1 ? 1 : 0;
}

function exyone_waline_plugin_url($file = '')
{
    global $zbp;

    $host = isset($zbp) && isset($zbp->host) ? rtrim((string) $zbp->host, '/') : '';

    return $host . '/zb_users/plugin/exyone_waline/' . ltrim((string) $file, '/');
}

/**
 * 将用户填写的 serverURL 规范为 Waline API 前缀。
 * 支持 https://waline.example.com、https://waline.example.com/ 与 https://waline.example.com/api/。
 */
function exyone_waline_api_base()
{
    $server = trim((string) exyone_waline_cfg_get('server_url', ''));
    if ($server === '') {
        return '';
    }
    $server = rtrim($server, '/');
    if (preg_match('#/api$#i', $server)) {
        return $server . '/';
    }

    return $server . '/api/';
}

/**
 * 返回官方客户端 init() 使用的 serverURL（不带 /api）。
 */
function exyone_waline_server_url()
{
    $server = trim((string) exyone_waline_cfg_get('server_url', ''));
    if ($server === '') {
        return '';
    }
    $server = rtrim($server, '/');
    $server = preg_replace('#/api$#i', '', $server);

    return rtrim($server, '/');
}

function exyone_waline_cdn_provider()
{
    $provider = (string) exyone_waline_cfg_get('cdn_provider', 'unpkg');

    return in_array($provider, array('jsdelivr', 'unpkg'), true) ? $provider : 'unpkg';
}

// Active client version; empty config falls back to the built-in version.
function exyone_waline_client_version()
{
    $version = trim((string) exyone_waline_cfg_get('client_version', ''));
    if ($version === '' || !preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
        return EXYONE_WALINE_CLIENT_VERSION;
    }

    return $version;
}

function exyone_waline_cdn_base($version = null)
{
    if ($version === null) {
        $version = exyone_waline_client_version();
    }
    $package = '@waline/client@' . $version . '/dist/';
    if (exyone_waline_cdn_provider() === 'unpkg') {
        return 'https://unpkg.com/' . $package;
    }

    return 'https://cdn.jsdelivr.net/npm/' . $package;
}

// Local asset paths; fall back to zb_users/cache when the plugin directory is read-only.
function exyone_waline_local_cdn_fallback_dir()
{
    global $zbp;

    $usersDir = isset($zbp) && isset($zbp->usersdir) ? rtrim((string) $zbp->usersdir, '/') : '';

    return $usersDir === '' ? '' : $usersDir . '/cache/exyone_waline/assets';
}

function exyone_waline_local_cdn_dir()
{
    $pluginDir = dirname(dirname(__FILE__)) . '/assets/waline-client';
    // Prefer downloaded files so a later writable plugin dir cannot hide cached assets.
    if (is_file($pluginDir . '/waline.js')) {
        return $pluginDir;
    }
    $fallback = exyone_waline_local_cdn_fallback_dir();
    if ($fallback !== '' && is_file($fallback . '/waline.js')) {
        return $fallback;
    }
    if (is_writable(dirname($pluginDir))) {
        return $pluginDir;
    }

    return $fallback === '' ? $pluginDir : $fallback;
}

function exyone_waline_local_cdn_url($file = '')
{
    global $zbp;

    $file = ltrim((string) $file, '/');
    $dir = exyone_waline_local_cdn_dir();
    $usersDir = isset($zbp) && isset($zbp->usersdir) ? rtrim((string) $zbp->usersdir, '/') : '';
    if ($usersDir !== '' && strpos($dir, $usersDir . '/') === 0) {
        $relative = ltrim(substr($dir, strlen($usersDir)), '/');
        $host = isset($zbp->host) ? rtrim((string) $zbp->host, '/') : '';

        return $host . '/zb_users/' . ($relative === '' ? '' : $relative . '/') . $file;
    }

    return exyone_waline_plugin_url('assets/waline-client/' . $file);
}

function exyone_waline_local_cdn_files()
{
    $dir = exyone_waline_local_cdn_dir();

    return array(
        'script' => is_file($dir . '/waline.js'),
        'style'  => is_file($dir . '/waline.css'),
    );
}

function exyone_waline_local_cdn_version()
{
    $dir = exyone_waline_local_cdn_dir();
    $file = $dir . '/version.txt';
    if (is_readable($file)) {
        $version = trim((string) file_get_contents($file));
        if ($version !== '') {
            return $version;
        }
    }

    return exyone_waline_client_version();
}

function exyone_waline_use_local_cdn()
{
    if (exyone_waline_cfg_get('cdn_load_mode', 'remote') !== 'local') {
        return false;
    }
    $files = exyone_waline_local_cdn_files();

    return $files['script'] && $files['style'];
}

function exyone_waline_cdn_script_url()
{
    if (exyone_waline_use_local_cdn()) {
        return exyone_waline_local_cdn_url('waline.js') . '?v=' . rawurlencode(exyone_waline_local_cdn_version());
    }

    return exyone_waline_cdn_base() . 'waline.js';
}

function exyone_waline_cdn_style_url()
{
    if (exyone_waline_use_local_cdn()) {
        return exyone_waline_local_cdn_url('waline.css') . '?v=' . rawurlencode(exyone_waline_local_cdn_version());
    }

    return exyone_waline_cdn_base() . 'waline.css';
}

/**
 * 生成 Waline path。默认取文章 URL 的 path 部分，与 Waline 官方客户端
 * 默认 window.location.pathname 保持一致。
 */
function exyone_waline_post_path($post)
{
    global $zbp;

    $template = trim((string) exyone_waline_cfg_get('path_template', '{path}'));
    if ($template === '') {
        $template = '{path}';
    }

    $url = isset($post->Url) ? (string) $post->Url : '';
    $parts = parse_url($url);
    $path = isset($parts['path']) ? (string) $parts['path'] : '';
    if ($path === '') {
        $path = '/post/' . (isset($post->ID) ? (string) $post->ID : '0');
    }
    $host = isset($parts['host']) ? (string) $parts['host'] : '';
    if ($host === '' && isset($zbp) && isset($zbp->host)) {
        $host = (string) parse_url((string) $zbp->host, PHP_URL_HOST);
    }

    $alias = isset($post->Alias) ? (string) $post->Alias : '';
    if ($alias === '') {
        $alias = isset($post->ID) ? (string) $post->ID : '';
    }
    $category = '';
    if (isset($post->Category) && is_object($post->Category)) {
        $category = (string) $post->Category->Alias;
        if ($category === '') {
            $category = (string) $post->Category->Name;
        }
    }

    $replacements = array(
        '{id}'       => isset($post->ID) ? (string) $post->ID : '',
        '{alias}'    => rawurlencode($alias),
        '{url}'      => $url,
        '{path}'     => $path,
        '{host}'     => $host,
        '{category}' => rawurlencode($category),
    );
    $result = strtr($template, $replacements);

    if (preg_match('#^https?://#i', $result)) {
        $resultParts = parse_url($result);
        $result = isset($resultParts['path']) ? (string) $resultParts['path'] : '/';
    }
    if ($result === '') {
        $result = '/';
    }
    if (substr($result, 0, 1) !== '/') {
        $result = '/' . $result;
    }

    return $result;
}
