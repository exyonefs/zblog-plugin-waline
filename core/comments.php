<?php
/**
 * Waline 评论对象 -> Z-BlogPHP 评论模板兼容对象
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

if (!class_exists('ExyoneWalineAuthor')) {
    class ExyoneWalineAuthor
    {
        public $ID = 0;
        public $Name = '';
        public $Alias = '';
        public $StaticName = '';
        public $HomePage = '';
        public $Url = '';
        public $Email = '';
        public $Avatar = '';
        public $Level = 0;
    }
}

if (!class_exists('ExyoneWalineComment')) {
    class ExyoneWalineComment
    {
        public $ID = '';
        public $WalineId = '';
        public $FloorID = 0;
        public $Level = 0;
        public $ParentID = 0;
        public $RootID = 0;
        public $LogID = 0;
        public $Name = '';
        public $Email = '';
        public $HomePage = '';
        public $Content = '';
        public $IP = '';
        public $Agent = '';
        public $PostTime = 0;
        public $IsChecking = false;
        public $Author = null;
        public $Comments = array();
        public $Post = null;

        public function Time($format = 'Y-m-d H:i:s')
        {
            return date($format, (int) $this->PostTime);
        }
    }
}

function exyone_waline_plain_id($value)
{
    $value = str_replace('_', '%5F', rawurlencode((string) $value));
    if ($value === '') {
        $value = 'x';
    }

    return $value;
}

/**
 * ID 同时编码 objectId 与根评论 objectId，便于回复时还原 Waline 的 pid/rid。
 * 传入的 objectId 必须已经过 exyone_waline_plain_id() 处理，避免重复编码。
 */
function exyone_waline_comment_id($objectId, $rootObjectId = 0)
{
    $objectId = (string) $objectId;
    $rootObjectId = (string) $rootObjectId;
    if ($objectId === '') {
        $objectId = 'x';
    }
    if ($rootObjectId === '') {
        $rootObjectId = '0';
    }

    return 'w_' . $objectId . '__' . $rootObjectId;
}

function exyone_waline_reply_parts($encodedId)
{
    $encodedId = trim((string) $encodedId);
    if ($encodedId === '' || $encodedId === '0') {
        return array('0', '0');
    }
    if (strpos($encodedId, 'w_') !== 0) {
        return array($encodedId, $encodedId);
    }
    $body = substr($encodedId, 2);
    $separator = strrpos($body, '__');
    if ($separator === false) {
        $pid = rawurldecode($body);

        return array($pid, $pid);
    }
    $pid = rawurldecode(substr($body, 0, $separator));
    $rid = rawurldecode(substr($body, $separator + 2));
    if ($pid === '') {
        return array('0', '0');
    }
    if ($rid === '' || $rid === '0') {
        $rid = $pid;
    }

    return array($pid, $rid);
}

/**
 * Waline 的 objectId 可能是数字也可能是字符串；数字必须按数字提交，
 * 否则服务端按 objectId 查询父评论时可能匹配不到（评论会退化成一级评论）。
 */
function exyone_waline_reply_id_value($id)
{
    $id = trim((string) $id);
    if ($id !== '' && preg_match('/^(?:0|[1-9][0-9]{0,14})$/', $id)) {
        return (int) $id;
    }

    return $id;
}

function exyone_waline_item_time($item)
{
    $keys = array('time', 'insertedAt', 'createdAt', 'created_at', 'inserted_at');
    foreach ($keys as $key) {
        if (!isset($item[$key])) {
            continue;
        }
        $value = $item[$key];
        if (is_numeric($value)) {
            $number = (float) $value;
            if ($number > 100000000000) {
                $number = $number / 1000;
            }

            return (int) $number;
        }
        $timestamp = strtotime((string) $value);
        if ($timestamp !== false) {
            return $timestamp;
        }
    }

    return time();
}

function exyone_waline_item_content($item)
{
    foreach (array('comment', 'content', 'orig') as $key) {
        if (isset($item[$key]) && is_string($item[$key])) {
            return $item[$key];
        }
    }

    return '';
}

function exyone_waline_build_comment($item, $post, $parentObjectId, $rootObjectId, $level, &$floorCounter, $prebuiltChildren = null, $parentCommentId = 0)
{
    global $zbp;

    if (!is_array($item)) {
        return null;
    }
    $objectId = '';
    foreach (array('objectId', 'id', '_id') as $key) {
        if (isset($item[$key]) && (string) $item[$key] !== '') {
            $objectId = exyone_waline_plain_id($item[$key]);
            break;
        }
    }
    if ($objectId === '') {
        return null;
    }

    $rootObjectId = trim((string) $rootObjectId);
    if ($rootObjectId === '') {
        $rootObjectId = '0';
    }
    $childRoot = ($rootObjectId !== '0') ? $rootObjectId : $objectId;

    $comment = new ExyoneWalineComment();
    $comment->WalineId = $objectId;
    $comment->ID = exyone_waline_comment_id($objectId, $rootObjectId);
    $comment->LogID = isset($post->ID) ? $post->ID : 0;
    $comment->Post = $post;
    $comment->PostTime = exyone_waline_item_time($item);
    // 必须使用父评论自身的 ID，不能用“父 objectId + 当前根”拼装，
    // 否则一级回复的 ParentID 会变成 w_<root>__<root>，与根评论 ID w_<root>__0 不一致。
    $comment->ParentID = ($parentCommentId !== 0 && $parentCommentId !== '0' && $parentCommentId !== '') ? $parentCommentId : 0;
    $comment->RootID = ($rootObjectId !== '' && $rootObjectId !== '0') ? exyone_waline_comment_id($rootObjectId, 0) : 0;
    $comment->Level = (int) $level;
    $comment->FloorID = ((int) $level === 0) ? ++$floorCounter : 0;

    $nick = '';
    foreach (array('nick', 'name', 'author') as $key) {
        if (isset($item[$key]) && (string) $item[$key] !== '') {
            $nick = (string) $item[$key];
            break;
        }
    }
    if ($nick === '') {
        $nick = '匿名访客';
    }
    $link = isset($item['link']) ? trim((string) $item['link']) : '';
    if ($link !== '' && function_exists('ReplaceExternalLink')) {
        $link = ReplaceExternalLink($link);
    }
    $avatar = isset($item['avatar']) ? trim((string) $item['avatar']) : '';
    if ($avatar === '' && isset($zbp) && isset($zbp->host)) {
        $avatar = rtrim((string) $zbp->host, '/') . '/zb_users/avatar/0.png';
    }

    $author = new ExyoneWalineAuthor();
    $author->Name = $nick;
    $author->Alias = $nick;
    $author->StaticName = $nick;
    $author->HomePage = $link;
    $author->Url = $link;
    $author->Email = isset($item['mail']) ? (string) $item['mail'] : '';
    $author->Avatar = $avatar;
    $comment->Author = $author;
    $comment->Name = $nick;
    $comment->HomePage = $link;
    $comment->Email = $author->Email;

    $content = exyone_waline_item_content($item);
    if (
        isset($zbp->autofill_template_htmltags) && $zbp->autofill_template_htmltags
        && isset($zbp->template->templates['comment'])
        && strpos((string) $zbp->template->templates['comment'], 'id="AjaxComment') === false
    ) {
        $content .= '<label id="AjaxComment' . $comment->ID . '"></label>';
    }
    $comment->Content = $content;

    if (isset($item['ip'])) {
        $comment->IP = (string) $item['ip'];
    }
    $agent = array();
    foreach (array('browser', 'os') as $key) {
        if (isset($item[$key]) && (string) $item[$key] !== '') {
            $agent[] = (string) $item[$key];
        }
    }
    if (!$agent && isset($item['ua'])) {
        $agent[] = (string) $item['ua'];
    }
    $comment->Agent = implode(' / ', $agent);

    if (is_array($prebuiltChildren)) {
        $comment->Comments = $prebuiltChildren;
    } else {
        $comment->Comments = exyone_waline_children_of($item, $post, $objectId, $childRoot, (int) $level + 1, $floorCounter, $comment->ID);
    }

    return $comment;
}

/**
 * Waline 的 children 既可能是嵌套数组，也可能是按 pid 关联的平铺数组。
 */
function exyone_waline_children_of($item, $post, $parentObjectId, $rootObjectId, $level, &$floorCounter, $parentCommentId = 0)
{
    $list = (isset($item['children']) && is_array($item['children'])) ? $item['children'] : array();
    if (!$list) {
        return array();
    }

    $ids = array();
    foreach ($list as $child) {
        if (is_array($child) && isset($child['objectId'])) {
            $ids[exyone_waline_plain_id($child['objectId'])] = true;
        }
    }

    $hasPidLinks = false;
    foreach ($list as $child) {
        if (!is_array($child) || !isset($child['pid'])) {
            continue;
        }
        $pid = exyone_waline_plain_id($child['pid']);
        if ($pid !== '' && isset($ids[$pid]) && $pid !== exyone_waline_plain_id(isset($child['objectId']) ? $child['objectId'] : '')) {
            $hasPidLinks = true;
            break;
        }
    }

    if ($hasPidLinks) {
        $groups = array();
        foreach ($list as $child) {
            $pid = isset($child['pid']) ? exyone_waline_plain_id($child['pid']) : $parentObjectId;
            if ($pid === '' || !isset($ids[$pid])) {
                $pid = $parentObjectId;
            }
            if (!isset($groups[$pid])) {
                $groups[$pid] = array();
            }
            $groups[$pid][] = $child;
        }

        return exyone_waline_convert_group($groups, $parentObjectId, $post, $rootObjectId, $level, $floorCounter, $parentCommentId);
    }

    $result = array();
    foreach ($list as $child) {
        $converted = exyone_waline_build_comment($child, $post, $parentObjectId, $rootObjectId, $level, $floorCounter, null, $parentCommentId);
        if ($converted !== null) {
            $result[] = $converted;
        }
    }

    return $result;
}

function exyone_waline_convert_group(&$groups, $parentObjectId, $post, $rootObjectId, $level, &$floorCounter, $parentCommentId = 0)
{
    $result = array();
    if (empty($groups[$parentObjectId])) {
        return $result;
    }
    foreach ($groups[$parentObjectId] as $child) {
        if (!is_array($child) || !isset($child['objectId'])) {
            continue;
        }
        $childObjectId = exyone_waline_plain_id($child['objectId']);
        $childCommentId = exyone_waline_comment_id($childObjectId, $rootObjectId);
        $children = exyone_waline_convert_group($groups, $childObjectId, $post, $rootObjectId, (int) $level + 1, $floorCounter, $childCommentId);
        $converted = exyone_waline_build_comment($child, $post, $parentObjectId, $rootObjectId, $level, $floorCounter, $children, $parentCommentId);
        if ($converted !== null) {
            $result[] = $converted;
        }
    }

    return $result;
}

function exyone_waline_convert_roots($items, $post, &$floorCounter)
{
    $result = array();
    if (!is_array($items)) {
        return $result;
    }
    foreach ($items as $item) {
        $converted = exyone_waline_build_comment($item, $post, 0, 0, 0, $floorCounter);
        if ($converted !== null) {
            $result[] = $converted;
        }
    }

    return $result;
}

function exyone_waline_make_pagebar($postId, $page, $pageSize, $data)
{
    global $zbp;

    $totalPages = isset($data['totalPages']) ? (int) $data['totalPages'] : 0;
    if ($totalPages <= 0) {
        $count = isset($data['count']) ? (int) $data['count'] : 0;
        $totalPages = $pageSize > 0 ? (int) ceil($count / $pageSize) : 1;
    }
    if ($totalPages <= 1) {
        return null;
    }

    $pagebar = new Pagebar('javascript:zbp.comment.get(' . $postId . ',{%page%});', false, false, true);
    $pagebar->PageCount = (int) $pageSize;
    $pagebar->PageNow = max(1, (int) $page);
    $pagebar->PageBarCount = isset($zbp->pagebarcount) ? (int) $zbp->pagebarcount : 10;
    $pagebar->Count = $totalPages * (int) $pageSize;
    $pagebar->Make();

    return $pagebar;
}
