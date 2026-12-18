<?php
/**
 * Waline 客户端资源：CDN 版本检索与本地下载
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

/**
 * 通用 cURL GET，返回 array(body|null, error|null, httpCode, curlErrno)。
 */
function exyone_waline_cdn_http_get($url, $timeout = 15)
{
    if (!function_exists('curl_init')) {
        return array(null, 'PHP cURL 扩展未启用', 0, 0);
    }
    $url = trim((string) $url);
    if ($url === '') {
        return array(null, '下载地址为空', 0, 0);
    }

    $ch = curl_init($url);
    $options = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => max(1, (int) $timeout),
        CURLOPT_NOSIGNAL       => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_USERAGENT      => 'ExyoneWaline/1.0 Z-BlogPHP',
        CURLOPT_HTTPHEADER     => array('Accept: */*'),
    );
    if (exyone_waline_cfg_get('verify_ssl', 1)) {
        $options[CURLOPT_SSL_VERIFYPEER] = true;
        $options[CURLOPT_SSL_VERIFYHOST] = 2;
    } else {
        $options[CURLOPT_SSL_VERIFYPEER] = false;
        $options[CURLOPT_SSL_VERIFYHOST] = 0;
    }
    curl_setopt_array($ch, $options);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $errno = (int) curl_errno($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        return array(null, $error ? $error : '请求失败', $httpCode, $errno);
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        return array(null, 'HTTP ' . $httpCode, $httpCode, 0);
    }

    return array($body, null, $httpCode, 0);
}

/**
 * 从当前所选 CDN 检索 @waline/client 最新版本，失败时回退到 npm registry。
 * 返回 array(version|null, error|null)。
 */
function exyone_waline_fetch_latest_client_version()
{
    if (exyone_waline_cdn_provider() === 'unpkg') {
        $cdnUrl = 'https://unpkg.com/@waline/client/package.json';
    } else {
        $cdnUrl = 'https://cdn.jsdelivr.net/npm/@waline/client/package.json';
    }
    $urls = array($cdnUrl, 'https://registry.npmjs.org/@waline/client/latest');
    $lastError = '';

    foreach ($urls as $url) {
        list($body, $error) = exyone_waline_cdn_http_get($url, 15);
        if ($error !== null) {
            $lastError = $error;
            continue;
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json) || empty($json['version'])) {
            $lastError = '返回内容中没有版本号';
            continue;
        }
        $version = trim((string) $json['version']);
        if (!preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
            $lastError = '版本号格式无法识别：' . $version;
            continue;
        }

        return array($version, null);
    }

    return array(null, $lastError === '' ? '未获取到最新版本' : $lastError);
}

/**
 * 用 cURL 把 waline.js / waline.css 下载到插件本地目录。
 * 返回 array(success, message, version)。
 */
function exyone_waline_cdn_download_client($version = null)
{
    if ($version === null || trim((string) $version) === '') {
        $version = exyone_waline_client_version();
    }
    $version = trim((string) $version);
    if (!preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
        return array(false, '版本号格式不合法：' . $version, $version);
    }

    $base = exyone_waline_cdn_base($version);
    $candidates = array(exyone_waline_local_cdn_dir());
    $fallback = exyone_waline_local_cdn_fallback_dir();
    if ($fallback !== '' && !in_array($fallback, $candidates, true)) {
        $candidates[] = $fallback;
    }

    $dir = '';
    $errors = array();
    foreach ($candidates as $candidate) {
        if (!is_dir($candidate)) {
            $parent = dirname($candidate);
            if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
                $last = error_get_last();
                $errors[] = '无法创建父目录 ' . $parent . '（' . (isset($last['message']) ? $last['message'] : '权限不足') . '）';
                continue;
            }
            if (!@mkdir($candidate, 0755)) {
                $last = error_get_last();
                $errors[] = '无法创建本地资源目录 ' . $candidate . '（' . (isset($last['message']) ? $last['message'] : '权限不足') . '）';
                continue;
            }
        }
        if (!is_writable($candidate)) {
            $errors[] = '本地资源目录不可写：' . $candidate;
            continue;
        }
        $dir = $candidate;
        break;
    }
    if ($dir === '') {
        return array(false, implode('；', $errors), $version);
    }

    foreach (array('waline.js', 'waline.css') as $name) {
        list($body, $error) = exyone_waline_cdn_http_get($base . $name, 30);
        if ($error !== null || !is_string($body) || $body === '') {
            return array(false, '下载 ' . $name . ' 失败：' . ($error === null ? '内容为空' : $error), $version);
        }

        $tmp = $dir . '/' . $name . '.tmp';
        $target = $dir . '/' . $name;
        if (@file_put_contents($tmp, $body) === false) {
            @unlink($tmp);
            return array(false, '写入 ' . $name . ' 失败，请检查目录权限：' . $dir, $version);
        }
        if (is_file($target)) {
            @unlink($target);
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            return array(false, '替换 ' . $name . ' 失败', $version);
        }
    }
    @file_put_contents($dir . '/version.txt', $version);

    return array(true, '已下载 @waline/client@' . $version . ' 到本地目录：' . $dir, $version);
}
