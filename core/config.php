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
    define('EXYONE_WALINE_VERSION', '1.0.6');
}

function exyone_waline_cfg_defaults()
{
    return array(
        'enabled'      => 1,
        'render_mode'  => 'zbp',
        'cdn_provider' => 'unpkg',
        'server_url'   => '',
        'site_url'     => '',
        'path_template'=> '{path}',
        'sort_by'      => 'insertedAt_desc',
        'page_size'    => 0,
        'cache_ttl'    => 300,
        'proxy_posts'  => 1,
        'verify_ssl'   => 1,
        'debug'        => 0,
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

function exyone_waline_cdn_base()
{
    $package = '@waline/client@' . EXYONE_WALINE_CLIENT_VERSION . '/dist/';
    if (exyone_waline_cdn_provider() === 'unpkg') {
        return 'https://unpkg.com/' . $package;
    }

    return 'https://cdn.jsdelivr.net/npm/' . $package;
}

function exyone_waline_cdn_script_url()
{
    return exyone_waline_cdn_base() . 'waline.js';
}

function exyone_waline_cdn_style_url()
{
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
