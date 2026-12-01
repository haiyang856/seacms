<?php
/**
 * SSO 前台按钮与模板标签替换
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(dirname(__FILE__) . '/config.php');

/**
 * 渠道图标
 */
function sso_provider_icon($provider)
{
    switch ($provider) {
        case 'wechat':
            return '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M9.2 4C5.8 4 3 6.4 3 9.4c0 1.7.9 3.2 2.4 4.2l-.6 2.1 2.4-1.2c.6.2 1.3.3 2 .3.4 0 .8 0 1.2-.1-.2-.6-.3-1.2-.3-1.8 0-3 2.8-5.4 6.2-5.4.3 0 .6 0 .9.1C16.3 5.6 13.1 4 9.2 4zm-2.3 3.4c.5 0 .9.4.9.9s-.4.9-.9.9-.9-.4-.9-.9.4-.9.9-.9zm4.6 0c.5 0 .9.4.9.9s-.4.9-.9.9-.9-.4-.9-.9.4-.9.9-.9z"/><path d="M21 12.6c0-2.6-2.5-4.7-5.6-4.7s-5.6 2.1-5.6 4.7 2.5 4.7 5.6 4.7c.6 0 1.2-.1 1.7-.2l2 1-.5-1.7c1.4-.9 2.4-2.2 2.4-3.8zm-7.4-1.3c.4 0 .7.3.7.7s-.3.7-.7.7-.7-.3-.7-.7.3-.7.7-.7zm3.9 0c.4 0 .7.3.7.7s-.3.7-.7.7-.7-.3-.7-.7.3-.7.7-.7z"/></svg>';
        case 'douyin':
            return '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.5 3c.3 1.9 1.5 3.3 3.5 3.6v2.6c-1.3.1-2.5-.3-3.6-1v5.9c0 3.6-2.4 5.9-5.6 5.9-2.9 0-5.3-2.1-5.3-5.2 0-3 2.4-5.3 5.3-5.3.3 0 .6 0 .9.1v2.8c-.3-.1-.6-.2-.9-.2-1.5 0-2.6 1.1-2.6 2.6 0 1.6 1.1 2.7 2.6 2.7 1.7 0 2.8-1.2 2.8-3.1V3h2.9z"/></svg>';
        case 'apple':
            return '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.4 12.8c0-2.2 1.8-3.3 1.9-3.4-1-1.5-2.6-1.7-3.2-1.7-1.4-.1-2.6.8-3.3.8-.7 0-1.7-.8-2.8-.8-1.4 0-2.8.8-3.5 2.1-1.5 2.6-.4 6.5 1.1 8.6.7 1 1.5 2.2 2.6 2.1 1.1 0 1.5-.7 2.8-.7s1.7.7 2.8.7c1.2 0 1.9-1.1 2.6-2.1.8-1.2 1.2-2.4 1.2-2.5-.1 0-2.2-.9-2.2-3.1zM14.3 5.9c.6-.7 1-1.7.9-2.7-.9 0-2 .6-2.6 1.3-.6.6-1.1 1.7-.9 2.6 1 .1 2-.6 2.6-1.2z"/></svg>';
        case 'qq':
            return '<span class="sso-glyph">QQ</span>';
        case 'weibo':
            return '<span class="sso-glyph">微</span>';
        case 'alipay':
            return '<span class="sso-glyph">支</span>';
        case 'google':
            return '<span class="sso-glyph">G</span>';
    }
    return '<span class="sso-glyph">S</span>';
}

/**
 * 单个渠道按钮
 */
function sso_provider_button($provider)
{
    $map = sso_provider_map();
    if (!isset($map[$provider]) || !sso_provider_ready($provider)) {
        return '';
    }
    $name = $map[$provider]['name'];
    return '<a class="sso-btn sso-' . sso_html($provider) . '" href="' . sso_html(sso_entry_url($provider)) . '" rel="nofollow" title="' . sso_html($name . '登录') . '">'
        . '<span class="sso-btn-ico">' . sso_provider_icon($provider) . '</span>'
        . '<span class="sso-btn-txt">' . sso_html($name) . '登录</span>'
        . '</a>';
}

/**
 * 全部已启用渠道按钮
 */
function sso_buttons_html()
{
    $html = '';
    foreach (sso_enabled_providers() as $provider => $meta) {
        $html .= sso_provider_button($provider);
    }
    return $html;
}

/**
 * 替换登录页 / 注册页的 SSO 标签
 */
function sso_replace_tags($html)
{
    $providers = sso_provider_map();
    $enabled = sso_enabled_providers();
    $count = count($enabled);
    $buttons = sso_buttons_html();

    $search = array(
        '{login:ssocount}',
        '{login:sso}',
        '{register:ssocount}',
        '{register:sso}',
    );
    $replace = array(
        (string)$count,
        $buttons,
        (string)$count,
        $buttons,
    );
    foreach (array_keys($providers) as $provider) {
        $search[] = '{login:sso:' . $provider . '}';
        $replace[] = sso_provider_button($provider);
        $search[] = '{register:sso:' . $provider . '}';
        $replace[] = sso_provider_button($provider);
    }
    return str_replace($search, $replace, $html);
}
