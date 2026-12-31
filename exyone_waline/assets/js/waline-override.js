(function () {
    'use strict';

    const DEFAULT_CLIENT_URL = 'https://unpkg.com/@waline/client@3.16.3/dist/waline.js';
    const HOST_SELECTORS = [
        '.comment', '.comments', '#comments', '.comments-area', '.comment-area',
        '.comment-box', '.post-comment', '.cmts'
    ].join(',');
    const NATIVE_SELECTORS = [
        '#divCommentPost', '.commentlist', '.comment-list', '.commentpost',
        '.comment-form', '.comment-respond'
    ].join(',');
    const NATIVE_LIST_SELECTORS = ['.msg', '.msghead', '.commentpagebar', '.pagebar'].join(',');

    const CONFIG_ID = 'exyone-waline-config';
    const APP_ID = 'exyone-waline-app';
    const APP_SELECTOR = '#exyone-waline-app';
    const OFFICIAL_CLASS = 'exyone-waline-official';
    const ERROR_CLASS = 'exyone-waline-error';
    const READY_ATTR = 'data-exyone-waline-ready';
    const DATA_SERVER_URL_ATTR = 'data-server-url';
    const DATA_CLIENT_URL_ATTR = 'data-client-url';
    const DATA_LANG_ATTR = 'data-lang';
    const DATA_PATH_ATTR = 'data-path';

    let instance = null;
    let activeContainer = null;
    let lastBootUrl = null;

    function readConfig() {
        const node = document.getElementById(CONFIG_ID);
        if (!node) return {};
        try {
            return JSON.parse(node.textContent || '{}');
        } catch (_) {
            return {};
        }
    }

    function matches(node, selector) {
        const fn = node.matches || node.msMatchesSelector || node.webkitMatchesSelector;
        return typeof fn === 'function' ? fn.call(node, selector) : false;
    }

    function findHost(anchor) {
        let node = anchor;
        while (node && node !== document.body && node.nodeType === 1) {
            if (matches(node, HOST_SELECTORS)) return node;
            node = node.parentNode;
        }
        return anchor.parentNode || document.body;
    }

    function isCommentContainer(node) {
        return matches(node, HOST_SELECTORS);
    }

    function hideNativeParts(host) {
        Array.from(host.querySelectorAll(`${NATIVE_SELECTORS},${NATIVE_LIST_SELECTORS}`)).forEach((node) => {
            if (node.id !== APP_ID) node.style.display = 'none';
        });

        if (!isCommentContainer(host)) return;

        Array.from(host.children).forEach((child) => {
            if (child.id === APP_ID) return;
            const tag = child.tagName?.toLowerCase() ?? '';
            if (['h1', 'h2', 'h3', 'h4'].includes(tag)) return;
            if (child.classList?.contains('comment-title') || child.classList?.contains(OFFICIAL_CLASS)) return;
            if (child.querySelector?.(APP_SELECTOR)) return;
            child.style.display = 'none';
        });
    }

    function createContainer(parent) {
        const container = document.createElement('div');
        container.id = APP_ID;
        container.className = OFFICIAL_CLASS;
        parent?.appendChild(container);
        return container;
    }

    // Reuse server-rendered container, or mount in native comments and hide native UI.
    function ensureContainer() {
        const existing = document.getElementById(APP_ID);
        if (existing) return existing;

        const anchor = document.getElementById('divCommentPost') || document.getElementById('frmSumbit');
        if (!anchor) return null;

        const host = findHost(anchor);
        hideNativeParts(host);
        return createContainer(host);
    }

    function showError(container, message) {
        const p = document.createElement('p');
        p.className = ERROR_CLASS;
        p.textContent = message;
        container.textContent = '';
        container.appendChild(p);
    }

    function destroyInstance() {
        if (typeof instance?.destroy === 'function') {
            try { instance.destroy(); } catch (_) {} // Ignore destroy errors.
        }
        instance = null;
    }

    function resolvePath(config, container) {
        const path = container.getAttribute(DATA_PATH_ATTR);
        if (path) return path;
        // After PJAX, config path belongs to previous page; use current URL.
        // lastBootUrl records the URL of the last boot to detect PJAX navigation.
        if (lastBootUrl && lastBootUrl !== window.location.href) return window.location.pathname;
        return config.path || window.location.pathname;
    }

    function boot() {
        if (activeContainer && !document.body.contains(activeContainer)) {
            destroyInstance();
            activeContainer = null;
        }

        const config = readConfig();
        const container = ensureContainer();
        if (!container) return;

        if (activeContainer && activeContainer !== container) destroyInstance();
        activeContainer = container;

        if (container.getAttribute(READY_ATTR) === '1') return;

        const serverURL = container.getAttribute(DATA_SERVER_URL_ATTR) || config.serverURL || '';
        if (!serverURL) {
            showError(container, 'Waline serverURL 未配置，请在插件设置中填写。');
            return;
        }

        const path = resolvePath(config, container);
        const clientURL = container.getAttribute(DATA_CLIENT_URL_ATTR) || config.clientURL || DEFAULT_CLIENT_URL;
        const lang = container.getAttribute(DATA_LANG_ATTR) || config.lang || 'zh-CN';
        lastBootUrl = window.location.href;
        container.setAttribute(READY_ATTR, '1');

        import(clientURL).then((module) => {
            const init = module?.init;
            if (typeof init !== 'function') throw new Error('Waline 客户端未导出 init');
            instance = init({ el: container, serverURL, path, lang });
        }).catch((error) => {
            container.removeAttribute(READY_ATTR);
            showError(container, `Waline 客户端加载失败：${error?.message ?? '未知错误'}`);
        });
    }

    function scheduleBoot() {
        window.setTimeout(boot, 0);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    ['terminal:refresh', 'pjax:end', 'pjax:complete', 'pjax:success'].forEach((name) => {
        document.addEventListener(name, scheduleBoot);
    });
    window.addEventListener('popstate', scheduleBoot);
})();
