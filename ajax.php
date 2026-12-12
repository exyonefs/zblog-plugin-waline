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

list($pid, $rid) = exyone_waline_reply_parts(isset($payload['replyid']) ? $payload['replyid'] : '0');
$pid = trim((string) $pid);
$rid = trim((string) $rid);
if ($pid === '' || $pid === '0') {
    $pid = '';
    $rid = '';
} elseif ($rid === '' || $rid === '0') {
    // Waline 客户端回复时总会同时提交 pid 与 rid，缺一不可。
    $rid = $pid;
}

$comment = array(
    'nick'    => $nick,
    'mail'    => $mail,
    'link'    => $link,
    'comment' => $content,
    'url'     => exyone_waline_post_path($post),
    'ua'      => function_exists('GetGuestAgent') ? GetGuestAgent() : (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''),
);
if ($pid !== '') {
    $comment['pid'] = exyone_waline_reply_id_value($pid);
    $comment['rid'] = exyone_waline_reply_id_value($rid);
}

list($json, $error) = exyone_waline_api_add_comment($comment);
if ($error !== null) {
    exyone_waline_ajax_out(502, $error);
}
if (!empty($json['errno'])) {
    exyone_waline_ajax_out(502, isset($json['errmsg']) ? (string) $json['errmsg'] : 'Waline 发布失败');
}

exyone_waline_cache_flush();
exyone_waline_ajax_out(0, 'ok', isset($json['data']) ? $json['data'] : null);
