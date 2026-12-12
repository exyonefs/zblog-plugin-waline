<?php
/**
 * Waline REST API 封装
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

function exyone_waline_request_json($url, $payload = null)
{
    global $zbp;

    if (!function_exists('curl_init')) {
        return array(null, 'PHP cURL 扩展未启用');
    }
    if ($url === '') {
        return array(null, 'Waline serverURL 未配置');
    }

    $ch = curl_init($url);
    $headers = array('Accept: application/json');

    // Waline 配置了 SITE_URL 时会校验 Referer；服务端请求必须显式带上站点地址。
    $siteUrl = trim((string) exyone_waline_cfg_get('site_url', ''));
    if ($siteUrl === '' && isset($zbp) && isset($zbp->host)) {
        $siteUrl = (string) $zbp->host;
    }
    if ($siteUrl !== '') {
        if (!preg_match('#^https?://#i', $siteUrl)) {
            $siteUrl = 'https://' . $siteUrl;
        }
        $headers[] = 'Referer: ' . $siteUrl;
        $siteParts = parse_url($siteUrl);
        if (isset($siteParts['scheme'], $siteParts['host'])) {
            $origin = $siteParts['scheme'] . '://' . $siteParts['host'];
            if (isset($siteParts['port'])) {
                $origin .= ':' . $siteParts['port'];
            }
            $headers[] = 'Origin: ' . $origin;
        }
    }
    $options = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_USERAGENT      => 'ExyoneWaline/1.0 Z-BlogPHP',
    );
    if (exyone_waline_cfg_get('verify_ssl', 1)) {
        $options[CURLOPT_SSL_VERIFYPEER] = true;
        $options[CURLOPT_SSL_VERIFYHOST] = 2;
    } else {
        $options[CURLOPT_SSL_VERIFYPEER] = false;
        $options[CURLOPT_SSL_VERIFYHOST] = 0;
    }
    if ($payload !== null) {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return array(null, '评论数据 JSON 编码失败');
        }
        $headers[] = 'Content-Type: application/json; charset=utf-8';
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    $options[CURLOPT_HTTPHEADER] = $headers;

    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return array(null, $error ? $error : 'Waline 请求失败');
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        return array(null, 'Waline HTTP ' . $httpCode);
    }
    $json = json_decode((string) $response, true);
    if (!is_array($json)) {
        return array(null, 'Waline 返回内容不是合法 JSON');
    }

    return array($json, null);
}

function exyone_waline_api_get_comments($path, $page = 1, $pageSize = 20)
{
    $base = exyone_waline_api_base();
    if ($base === '') {
        return array(null, 'Waline serverURL 未配置');
    }

    $query = array(
        'path'     => (string) $path,
        'page'     => (int) $page,
        'pageSize' => (int) $pageSize,
        'sortBy'   => (string) exyone_waline_cfg_get('sort_by', 'insertedAt_desc'),
        'lang'     => 'zh-CN',
    );
    $url = $base . 'comment?' . http_build_query($query);
    list($json, $error) = exyone_waline_request_json($url);
    if ($error !== null) {
        return array(null, $error);
    }
    if (!empty($json['errno'])) {
        return array(null, 'Waline errno ' . $json['errno'] . '：' . (isset($json['errmsg']) ? $json['errmsg'] : ''));
    }

    $data = (isset($json['data']) && is_array($json['data'])) ? $json['data'] : $json;
    if (!isset($data['data']) || !is_array($data['data'])) {
        return array(null, 'Waline 评论列表格式无法识别');
    }

    return array($data, null);
}

function exyone_waline_api_add_comment($comment)
{
    $base = exyone_waline_api_base();
    if ($base === '') {
        return array(null, 'Waline serverURL 未配置');
    }

    $url = $base . 'comment?lang=zh-CN';

    return exyone_waline_request_json($url, $comment);
}
