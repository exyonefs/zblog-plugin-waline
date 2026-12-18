<?php
/**
 * 前台钩子：把 Waline 评论注入 Z-BlogPHP 模板变量
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

function exyone_waline_debug_log($message)
{
    if (exyone_waline_cfg_get('debug', 0)) {
        error_log('[ExyoneWaline] ' . (string) $message);
    }
}

/**
 * Z-BlogPHP 核心不会给 $zbp->header / $zbp->footer 赋初值，默认是 null；
 * 直接 isset() 判断会得到 false，导致资源永远注入不出去。
 */
function exyone_waline_prepare_asset_slots()
{
    global $zbp;

    if (!isset($zbp) || !is_object($zbp)) {
        return false;
    }
    if (!isset($zbp->header) || $zbp->header === null) {
        $zbp->header = '';
    }
    if (!isset($zbp->footer) || $zbp->footer === null) {
        $zbp->footer = '';
    }

    return true;
}

function exyone_waline_view_post_template(&$template)
{
    exyone_waline_apply_template($template, false);
}

function exyone_waline_view_comments_template(&$template)
{
    exyone_waline_apply_template($template, true);
}

function exyone_waline_apply_template(&$template, $isAjax)
{
    global $zbp;

    if (!exyone_waline_cfg_get('enabled', 1)) {
        return;
    }

    if (exyone_waline_cfg_get('render_mode', 'zbp') === 'waline') {
        if (!$isAjax) {
            exyone_waline_apply_official_mode($template);
        }
        return;
    }

    if (exyone_waline_api_base() === '') {
        return;
    }

    $article = $template->GetTags('article');
    if (!is_object($article) || empty($article->ID)) {
        return;
    }

    $page = 1;
    if ($isAjax) {
        $page = (int) $template->GetTags('commentspage');
    } else {
        $page = (int) GetVars('cmt_page', 'GET');
    }
    $page = max(1, $page);

    $pageSize = (int) exyone_waline_cfg_get('page_size', 0);
    if ($pageSize <= 0) {
        $pageSize = isset($zbp->commentdisplaycount) ? (int) $zbp->commentdisplaycount : 20;
    }
    if ($pageSize <= 0) {
        $pageSize = 20;
    }

    $path = exyone_waline_post_path($article);
    $sortBy = (string) exyone_waline_cfg_get('sort_by', 'insertedAt_desc');
    $cacheKey = exyone_waline_cache_key($path, $page, $pageSize, $sortBy);
    $data = exyone_waline_cache_get($cacheKey);

    if (!is_array($data)) {
        list($data, $error) = exyone_waline_api_get_comments($path, $page, $pageSize);
        if ($error !== null || !is_array($data)) {
            exyone_waline_debug_log('读取评论失败：' . $error . '，path=' . $path);
            return;
        }
        exyone_waline_cache_set($cacheKey, $data);
    }

    $totalPages = isset($data['totalPages']) ? (int) $data['totalPages'] : 1;
    if ($totalPages > 0 && $page > $totalPages) {
        $page = $totalPages;
        $cacheKey = exyone_waline_cache_key($path, $page, $pageSize, $sortBy);
        $data = exyone_waline_cache_get($cacheKey);
        if (!is_array($data)) {
            list($data, $error) = exyone_waline_api_get_comments($path, $page, $pageSize);
            if ($error !== null || !is_array($data)) {
                exyone_waline_debug_log('读取评论末页失败：' . $error . '，path=' . $path);
                return;
            }
            exyone_waline_cache_set($cacheKey, $data);
        }
    }

    $floorCounter = 0;
    $comments = exyone_waline_convert_roots(isset($data['data']) ? $data['data'] : array(), $article, $floorCounter);
    $pagebar = exyone_waline_make_pagebar($article->ID, $page, $pageSize, $data);

    $article->CommNums = isset($data['count']) ? (int) $data['count'] : count($comments);

    $template->SetTags('article', $article);
    $template->SetTags('comments', $comments);
    $template->SetTags('pagebar', $pagebar);
    $template->SetTags('commentspagebar', $pagebar);
    $template->SetTags('commentspage', $page);
}

/**
 * 官方 Waline 前台模式：用 socialcomment 覆盖 ZBP 评论区。
 * 若主题不读取 socialcomment，waline-override.js 会隐藏原生评论块并挂载。
 */
function exyone_waline_apply_official_mode(&$template)
{
    global $zbp;

    $article = $template->GetTags('article');
    if (!is_object($article) || empty($article->ID)) {
        return;
    }

    $serverUrl = exyone_waline_server_url();
    $path = exyone_waline_post_path($article);
    $clientUrl = exyone_waline_cdn_script_url();

    $html = '<div id="exyone-waline-app" class="exyone-waline-official"'
        . ' data-server-url="' . htmlspecialchars($serverUrl, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-path="' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-client-url="' . htmlspecialchars($clientUrl, ENT_QUOTES, 'UTF-8') . '"'
        . ' data-lang="zh-CN"></div>';

    $zbp->socialcomment = $html;
    $template->SetTags('socialcomment', $html);
    $template->SetTags('comments', array());
    $template->SetTags('pagebar', null);
    $template->SetTags('commentspagebar', null);
    $template->SetTags('commentspage', 1);

    $config = array(
        'serverURL' => $serverUrl,
        'path'      => $path,
        'lang'      => 'zh-CN',
        'clientURL' => $clientUrl,
    );
    $json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($json === false || !exyone_waline_prepare_asset_slots()) {
        return;
    }
    if (strpos((string) $zbp->footer, 'id="exyone-waline-config"') === false) {
        // 配置必须排在官方客户端加载器之前，确保模块脚本执行时已能读到。
        $zbp->footer = '<script type="application/json" id="exyone-waline-config">' . $json . '</script>' . "\r\n" . $zbp->footer;
    }
}

function exyone_waline_inject_frontend_assets()
{
    global $zbp;

    if (!exyone_waline_cfg_get('enabled', 1)) {
        return;
    }
    if (!exyone_waline_prepare_asset_slots()) {
        return;
    }

    if (exyone_waline_cfg_get('render_mode', 'zbp') === 'waline') {
        if (strpos((string) $zbp->header, 'id="exyone-waline-official-css"') === false) {
            $css = exyone_waline_cdn_style_url();
            $zbp->header .= '<link rel="stylesheet" id="exyone-waline-official-css" href="'
                . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . '" type="text/css" />' . "\r\n";
        }
        if (strpos((string) $zbp->footer, 'id="exyone-waline-official-js"') === false) {
            $version = (string) @filemtime(dirname(__FILE__) . '/../assets/js/waline-override.js');
            if ($version === '') {
                $version = '1.0.0';
            }
            $js = exyone_waline_plugin_url('assets/js/waline-override.js') . '?v=' . $version;
            $zbp->footer .= '<script type="module" id="exyone-waline-official-js" src="'
                . htmlspecialchars($js, ENT_QUOTES, 'UTF-8') . '"></script>' . "\r\n";
        }
        return;
    }

    if (!exyone_waline_cfg_get('proxy_posts', 1)) {
        return;
    }

    $config = array(
        'endpoint'      => exyone_waline_plugin_url('ajax.php'),
        'successMessage'=> (string) exyone_waline_cfg_get('success_message', '评论发表成功，感谢参与！'),
    );
    $json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($json === false) {
        return;
    }

    $version = (string) @filemtime(dirname(__FILE__) . '/../assets/js/waline-bridge.js');
    if ($version === '') {
        $version = '1.0.0';
    }
    $src = exyone_waline_plugin_url('assets/js/waline-bridge.js') . '?v=' . $version;

    $inline = '<script type="text/javascript">window.ExyoneWaline=' . $json . ';</script>';
    $external = '<script type="text/javascript" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"></script>';

    if (strpos((string) $zbp->footer, 'ExyoneWaline') === false) {
        $zbp->footer .= $inline . "\r\n" . $external . "\r\n";
    }
}
