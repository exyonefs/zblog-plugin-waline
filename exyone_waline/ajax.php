<?php
/**
 * ZBP 原生评论表单 -> Waline 发布接口代理
 */

require_once dirname(__FILE__) . '/../../../zb_system/function/c_system_base.php';

require_once dirname(__FILE__) . '/core/config.php';
require_once dirname(__FILE__) . '/core/cache.php';
require_once dirname(__FILE__) . '/core/api.php';
require_once dirname(__FILE__) . '/core/comments.php';

$zbp->Load();

// Waline 的“响应前落盘”存储写入较慢，发布评论 + 超时复核可能超过 PHP 默认执行时间。
@set_time_limit(120);

header('Content-Type: application/json; charset=utf-8');

function exyone_waline_ajax_out($errno, $errmsg, $data = null)
{
    $result = array(
        'errno' => (int) $errno,
        'errmsg' => (string) $errmsg,
    );
    if ($data !== null) {
        $result['data'] = $data;
    }
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exyone_waline_ajax_out(405, '仅支持 POST 请求');
}
if (!$zbp->CheckPlugin('exyone_waline')) {
    exyone_waline_ajax_out(403, '插件尚未启用');
}
if (!exyone_waline_cfg_get('enabled', 1) || !exyone_waline_cfg_get('proxy_posts', 1)) {
    exyone_waline_ajax_out(403, '评论代理未启用');
}
if (exyone_waline_api_base() === '') {
    exyone_waline_ajax_out(500, 'Waline serverURL 未配置');
}
if (!empty($zbp->option['ZC_COMMENT_TURNOFF'])) {
    exyone_waline_ajax_out(403, '本站已关闭评论');
}

$raw = file_get_contents('php://input');
$payload = json_decode((string) $raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$postId = isset($payload['postid']) ? (int) $payload['postid'] : 0;
$post = $postId > 0 ? $zbp->GetPostByID($postId) : null;
if (!is_object($post) || empty($post->ID)) {
    exyone_waline_ajax_out(404, '文章不存在');
}

if (!empty($zbp->option['ZC_COMMENT_VALIDCMTKEY_ENABLE'])) {
    $cmtKey = isset($payload['cmtkey']) ? (string) $payload['cmtkey'] : '';
    if ($cmtKey === '' && isset($_GET['key'])) {
        $cmtKey = (string) $_GET['key'];
    }
    if (!$zbp->ValidCmtKey($postId, $cmtKey)) {
        exyone_waline_ajax_out(403, '评论密钥无效');
    }
}

$content = isset($payload['content']) ? trim((string) $payload['content']) : '';
if ($content === '') {
    exyone_waline_ajax_out(400, '评论内容不能为空');
}

$nick = isset($payload['nick']) ? trim((string) $payload['nick']) : '';
if ($nick === '' && isset($zbp->user) && $zbp->user->ID > 0) {
    $nick = (string) $zbp->user->Name;
}
if ($nick === '') {
    exyone_waline_ajax_out(400, '名称不能为空');
}

$mail = isset($payload['mail']) ? trim((string) $payload['mail']) : '';
if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
    exyone_waline_ajax_out(400, '邮箱格式不正确');
}
$link = isset($payload['link']) ? trim((string) $payload['link']) : '';
if ($link !== '' && !preg_match('#^https?://#i', $link)) {
    $link = 'http://' . $link;
}

if (!empty($zbp->option['ZC_COMMENT_VERIFY_ENABLE'])) {
    $isGuest = !isset($zbp->user) || $zbp->user->ID <= 0;
    $needVerify = $isGuest && (!method_exists($zbp, 'CheckRights') || !$zbp->CheckRights('NoValidCode'));
    if ($needVerify) {
        $verify = isset($payload['verify']) ? (string) $payload['verify'] : '';
        if (!$zbp->CheckValidCode($verify, 'cmt')) {
            exyone_waline_ajax_out(400, '验证码错误');
        }
    }
}

$rawReplyId = (isset($payload['replyid']) && is_scalar($payload['replyid'])) ? (string) $payload['replyid'] : '0';
list($pid, $rid) = exyone_waline_reply_parts($rawReplyId);
// 前端会额外直接提交 pid/rid；优先采用，避免 replyid 解析差异导致回复丢失父级。
if (isset($payload['pid']) && is_scalar($payload['pid']) && trim((string) $payload['pid']) !== '' && trim((string) $payload['pid']) !== '0') {
    $pid = trim((string) $payload['pid']);
}
if (isset($payload['rid']) && is_scalar($payload['rid']) && trim((string) $payload['rid']) !== '' && trim((string) $payload['rid']) !== '0') {
    $rid = trim((string) $payload['rid']);
}
$pid = trim((string) $pid);
$rid = trim((string) $rid);
if ($pid === '' || $pid === '0') {
    $pid = '';
    $rid = '';
} elseif ($rid === '' || $rid === '0') {
    // Waline 建树用的是 rid，只带 pid 不带 rid 的评论会被当成一级评论。
    $rid = $pid;
}

$postPath = exyone_waline_post_path($post);

$comment = array(
    'nick'    => $nick,
    'mail'    => $mail,
    'link'    => $link,
    'comment' => $content,
    'url'     => $postPath,
    'ua'      => function_exists('GetGuestAgent') ? GetGuestAgent() : (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''),
);
if ($pid !== '') {
    $parent = exyone_waline_api_find_comment($postPath, $pid);
    if (is_array($parent) && isset($parent['objectId'])) {
        // 使用 Waline 返回的原始类型（数字/字符串），并取父评论真正的 rid。
        $pid = $parent['objectId'];
        $rid = (!empty($parent['rid']) && (string) $parent['rid'] !== '0') ? $parent['rid'] : $pid;
    } else {
        $pid = exyone_waline_reply_id_value($pid);
        $rid = exyone_waline_reply_id_value($rid);
    }
    $comment['pid'] = $pid;
    $comment['rid'] = $rid;
}

if (exyone_waline_cfg_get('debug', 0)) {
    error_log('[ExyoneWaline] reply: replyid=' . json_encode($rawReplyId)
        . ' pid=' . (isset($comment['pid']) ? json_encode($comment['pid']) : 'null')
        . ' rid=' . (isset($comment['rid']) ? json_encode($comment['rid']) : 'null'));
}

$startedAt = time();
list($json, $error, $curlErrno) = exyone_waline_api_add_comment($comment);
if ($error !== null) {
    // 响应丢失不等于发表失败（GitHub CSV 等存储在响应前落盘），先回查确认一次。
    if (exyone_waline_error_maybe_saved($error, $curlErrno)) {
        sleep(2);
        if (exyone_waline_comment_was_saved($postPath, $comment, $startedAt)) {
            exyone_waline_cache_flush();
            exyone_waline_ajax_out(0, 'ok', null);
        }
    }
    // 任何不确定的失败都清一次缓存，避免页面继续显示旧评论列表。
    exyone_waline_cache_flush();
    if (exyone_waline_is_timeout_error($error, $curlErrno)) {
        exyone_waline_ajax_out(504, 'Waline 响应超时，评论可能已经提交，请刷新页面确认');
    }
    exyone_waline_ajax_out(502, $error);
}
if (!empty($json['errno'])) {
    exyone_waline_ajax_out(502, isset($json['errmsg']) ? (string) $json['errmsg'] : 'Waline 发布失败');
}

if (exyone_waline_cfg_get('debug', 0) && isset($json['data']) && is_array($json['data'])) {
    error_log('[ExyoneWaline] saved: pid=' . json_encode(isset($json['data']['pid']) ? $json['data']['pid'] : null)
        . ' rid=' . json_encode(isset($json['data']['rid']) ? $json['data']['rid'] : null));
}

exyone_waline_cache_flush();
exyone_waline_ajax_out(0, 'ok', isset($json['data']) ? $json['data'] : null);
