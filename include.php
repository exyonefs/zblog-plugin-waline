<?php
/**
 * Waline 评论桥接 —— 插件注册入口
 *
 * 读取 Waline 实例数据替换 ZBP 原生评论数据源，前台仍使用主题自带的
 * comments / comment / commentpost 模板与样式。
 */

if (!defined('ZBP_PATH')) {
    exit('Access denied');
}

require_once dirname(__FILE__) . '/core/config.php';
require_once dirname(__FILE__) . '/core/client-assets.php';
require_once dirname(__FILE__) . '/core/cache.php';
require_once dirname(__FILE__) . '/core/api.php';
require_once dirname(__FILE__) . '/core/comments.php';
require_once dirname(__FILE__) . '/core/hooks.php';

RegisterPlugin('exyone_waline', 'ActivePlugin_exyone_waline');

function ActivePlugin_exyone_waline()
{
    Add_Filter_Plugin('Filter_Plugin_ViewPost_Template', 'exyone_waline_view_post_template');
    Add_Filter_Plugin('Filter_Plugin_ViewComments_Template', 'exyone_waline_view_comments_template');
    Add_Filter_Plugin('Filter_Plugin_Zbp_MakeTemplatetags', 'exyone_waline_inject_frontend_assets');
}

function InstallPlugin_exyone_waline()
{
    global $zbp;

    $cfg = $zbp->Config('exyone_waline');
    foreach (exyone_waline_cfg_defaults() as $key => $value) {
        if (!isset($cfg->{$key})) {
            $cfg->{$key} = $value;
        }
    }
    $zbp->SaveConfig('exyone_waline');
    exyone_waline_cache_flush();
}

function UninstallPlugin_exyone_waline()
{
    global $zbp;

    exyone_waline_cache_flush();
    if ($zbp->HasConfig('exyone_waline')) {
        $zbp->DelConfig('exyone_waline');
    }
}

function UpdatePlugin_exyone_waline()
{
    global $zbp;

    $cfg = $zbp->Config('exyone_waline');
    foreach (exyone_waline_cfg_defaults() as $key => $value) {
        if (!isset($cfg->{$key})) {
            $cfg->{$key} = $value;
        }
    }
    $zbp->SaveConfig('exyone_waline');
}
