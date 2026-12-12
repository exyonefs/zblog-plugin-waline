<?php
/**
 * 评论列表文件缓存：避免每次前台请求都访问 Waline API。
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

function exyone_waline_cache_dir()
{
    global $zbp;

    $usersdir = isset($zbp) && isset($zbp->usersdir) ? rtrim((string) $zbp->usersdir, '/') : '';
    if ($usersdir === '') {
        return '';
    }

    return $usersdir . '/cache/exyone_waline';
}

function exyone_waline_cache_key($path, $page, $pageSize, $sortBy)
{
    return md5($path . '|' . (int) $page . '|' . (int) $pageSize . '|' . (string) $sortBy);
}

function exyone_waline_cache_get($key)
{
    $ttl = (int) exyone_waline_cfg_get('cache_ttl', 300);
    if ($ttl <= 0) {
        return null;
    }
    $dir = exyone_waline_cache_dir();
    if ($dir === '') {
        return null;
    }
    $file = $dir . '/' . preg_replace('/[^a-z0-9]/i', '', (string) $key) . '.json';
    if (!is_readable($file) || (time() - filemtime($file)) > $ttl) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);

    return is_array($data) ? $data : null;
}

function exyone_waline_cache_set($key, $data)
{
    $dir = exyone_waline_cache_dir();
    if ($dir === '') {
        return false;
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $file = $dir . '/' . preg_replace('/[^a-z0-9]/i', '', (string) $key) . '.json';
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }

    return @file_put_contents($file, $json, LOCK_EX) !== false;
}

function exyone_waline_cache_flush()
{
    $dir = exyone_waline_cache_dir();
    if ($dir === '' || !is_dir($dir)) {
        return;
    }
    $files = glob($dir . '/*.json');
    if (!is_array($files)) {
        return;
    }
    foreach ($files as $file) {
        @unlink($file);
    }
}
