<?php
/**
 * Waline REST API 封装
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

/**
 * @param int $timeout 总超时秒数。部分存储方案写评论可能远超读取耗时，必须单独放宽。
 * @return array [json|null, error|null, curlErrno]
 */
function exyone_waline_request_json($url, $payload = null, $timeout = 10, $extraHeaders = array())
{
    global $zbp;

    if (!function_exists('curl_init')) {
        return array(null, 'PHP cURL 扩展未启用', 0);
    }
    if ($url === '') {
        return array(null, 'Waline serverURL 未配置', 0);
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
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => max(1, (int) $timeout),
        CURLOPT_NOSIGNAL       => true,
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
            return array(null, '评论数据 JSON 编码失败', 0);
        }
        $headers[] = 'Content-Type: application/json; charset=utf-8';
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    if (is_array($extraHeaders)) {
        foreach ($extraHeaders as $header) {
            if (is_string($header) && $header !== '') {
                $headers[] = $header;
            }
        }
    }
    $options[CURLOPT_HTTPHEADER] = $headers;

    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $errno = (int) curl_errno($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return array(null, $error ? $error : 'Waline 请求失败', $errno);
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        return array(null, 'Waline HTTP ' . $httpCode, 0);
    }
    $json = json_decode((string) $response, true);
    if (!is_array($json)) {
        return array(null, 'Waline 返回内容不是合法 JSON', 0);
    }

    return array($json, null, 0);
}

/**
 * cURL 超时（CURLE_OPERATION_TIMEDOUT）代表请求已发出但没等到响应。
 * 对于“响应前落盘”的 Waline 存储，这通常意味着评论其实已经写入。
 */
function exyone_waline_is_timeout_error($error, $errno = 0)
{
    if ((int) $errno === 28) {
        return true;
    }

    return stripos((string) $error, 'timed out') !== false;
}

/**
 * 判断一次失败是否“可能是响应丢了但评论已写入”，需要回查确认。
 * 4xx（参数、权限、内容重复）属于明确失败，不必浪费时间回查。
 */
function exyone_waline_error_maybe_saved($error, $errno = 0)
{
    if ((int) $errno !== 0) {
        return true;
    }
    if (stripos((string) $error, 'JSON') !== false) {
        return true;
    }
    if (preg_match('/HTTP\s*5\d\d/i', (string) $error)) {
        return true;
    }

    return exyone_waline_is_timeout_error($error, $errno);
}

function exyone_waline_api_get_comments($path, $page = 1, $pageSize = 20, $sortBy = null)
{
    $base = exyone_waline_api_base();
    if ($base === '') {
        return array(null, 'Waline serverURL 未配置');
    }

    if ($sortBy === null) {
        $sortBy = (string) exyone_waline_cfg_get('sort_by', 'insertedAt_desc');
    }
    $query = array(
        'path'     => (string) $path,
        'page'     => (int) $page,
        'pageSize' => (int) $pageSize,
        'sortBy'   => (string) $sortBy,
        'lang'     => 'zh-CN',
    );
    $url = $base . 'comment?' . http_build_query($query);
    list($json, $error) = exyone_waline_request_json($url, null, 15);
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

/**
 * 评论者的真实客户端 IP（遵循 ZBP 的 CDN 来源 IP 配置）。
 */
function exyone_waline_client_ip()
{
    if (function_exists('GetGuestIP')) {
        $ip = GetGuestIP();
    } elseif (isset($_SERVER['REMOTE_ADDR'])) {
        $ip = (string) $_SERVER['REMOTE_ADDR'];
    } else {
        $ip = '';
    }
    $ip = trim((string) $ip);

    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function exyone_waline_api_add_comment($comment)
{
    $base = exyone_waline_api_base();
    if ($base === '') {
        return array(null, 'Waline serverURL 未配置', 0);
    }

    $url = $base . 'comment?lang=zh-CN';

    // 服务端 cURL 转发会让 Waline 把连接来源识别为 ZBP 服务器 IP；
    // Waline 开启了 proxy 信任并优先读取 X-Forwarded-For，这里透传真实评论者 IP。
    $extraHeaders = array();
    $clientIp = exyone_waline_client_ip();
    if ($clientIp !== '') {
        $extraHeaders[] = 'X-Forwarded-For: ' . $clientIp;
        $extraHeaders[] = 'X-Real-IP: ' . $clientIp;
    }

    // Waline 若使用 GitHub CSV 等“响应前落盘”的存储，写评论会显著慢于读取。
    return exyone_waline_request_json($url, $comment, 25, $extraHeaders);
}

/**
 * 在文章评论树中按 objectId 查找一条评论（含楼中楼）。
 * 用于回复前确认父评论存在，并取回服务端真实的 objectId 类型与 rid。
 */
function exyone_waline_api_find_comment($path, $objectId)
{
    $objectId = trim((string) $objectId);
    if ($objectId === '' || $objectId === '0') {
        return null;
    }
    list($data, $error) = exyone_waline_api_get_comments($path, 1, 100, 'insertedAt_desc');
    if ($error !== null || !is_array($data) || empty($data['data']) || !is_array($data['data'])) {
        return null;
    }
    foreach ($data['data'] as $root) {
        if (!is_array($root)) {
            continue;
        }
        if (isset($root['objectId']) && (string) $root['objectId'] === $objectId) {
            return $root;
        }
        if (empty($root['children']) || !is_array($root['children'])) {
            continue;
        }
        foreach ($root['children'] as $child) {
            if (is_array($child) && isset($child['objectId']) && (string) $child['objectId'] === $objectId) {
                return $child;
            }
        }
    }

    return null;
}

function exyone_waline_text_fingerprint($text)
{
    $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');
    // 去掉常见 Markdown 标记后再比较，避免渲染前后的写法差异导致确认失败。
    $text = preg_replace('/[*_`>#~\[\]\(\)]+/u', '', $text);
    $text = preg_replace('/\s+/u', '', (string) $text);
    if (!is_string($text)) {
        $text = '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, 24, 'UTF-8');
    }

    return substr($text, 0, 24);
}

/**
 * POST 超时后确认评论是否其实已经写入 Waline。
 */
function exyone_waline_comment_was_saved($path, $comment, $since)
{
    $nick = isset($comment['nick']) ? (string) $comment['nick'] : '';
    $fingerprint = exyone_waline_text_fingerprint(isset($comment['comment']) ? $comment['comment'] : '');
    if ($nick === '' || $fingerprint === '') {
        return false;
    }

    list($data, $error) = exyone_waline_api_get_comments($path, 1, 50, 'insertedAt_desc');
    if ($error !== null || !is_array($data) || empty($data['data']) || !is_array($data['data'])) {
        return false;
    }

    foreach ($data['data'] as $root) {
        if (!is_array($root)) {
            continue;
        }
        $items = array($root);
        if (!empty($root['children']) && is_array($root['children'])) {
            foreach ($root['children'] as $child) {
                $items[] = $child;
            }
        }
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!isset($item['nick']) || (string) $item['nick'] !== $nick) {
                continue;
            }
            // Waline 的 time 是毫秒时间戳；留 5 分钟时钟偏差余量。
            if (isset($item['time'])) {
                $timestamp = (float) $item['time'];
                if ($timestamp > 100000000000) {
                    $timestamp = $timestamp / 1000;
                }
                if ($timestamp > 0 && $timestamp < $since - 300) {
                    continue;
                }
            }
            $itemFingerprint = exyone_waline_text_fingerprint(isset($item['comment']) ? $item['comment'] : '');
            if ($itemFingerprint !== '' && strpos($itemFingerprint, $fingerprint) === 0) {
                return true;
            }
        }
    }

    return false;
}
