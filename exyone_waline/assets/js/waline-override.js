(function () {
    'use strict';

    var DEFAULT_CLIENT_URL = 'https://unpkg.com/@waline/client@3.16.3/dist/waline.js';
    var HOST_SELECTORS = [
        '.comment', '.comments', '#comments', '.comments-area', '.comment-area',
        '.comment-box', '.post-comment', '.cmts'
    ].join(',');
    var NATIVE_SELECTORS = [
        '#divCommentPost', '.commentlist', '.comment-list', '.commentpost',
        '.comment-form', '.comment-respond'
    ].join(',');
    var NATIVE_LIST_SELECTORS = ['.msg', '.msghead', '.commentpagebar', '.pagebar'].join(',');

    var instance = null;
    var activeContainer = null;
    var lastBootUrl = null;

    function readConfig() {
        var node = document.getElementById('exyone-waline-config');
        if (!node) return {};
        try {
            return JSON.parse(node.textContent || '{}');
        } catch (_) {
            return {};
        }
    }

    function matches(node, selector) {
        var fn = node.matches || node.msMatchesSelector || node.webkitMatchesSelector;
        return typeof fn === 'function' ? fn.call(node, selector) : false;
    }

    function findHost(anchor) {
        var node = anchor;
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
        Array.from(host.querySelectorAll(NATIVE_SELECTORS + ',' + NATIVE_LIST_SELECTORS)).forEach(function (node) {
            if (node.id !== 'exyone-waline-app') node.style.display = 'none';
        });

        if (!isCommentContainer(host)) return;

        Array.from(host.children).forEach(function (child) {
            if (child.id === 'exyone-waline-app') return;
            var tag = child.tagName?.toLowerCase() ?? '';
            if (['h1', 'h2', 'h3', 'h4'].includes(tag)) return;
            if (child.classList?.contains('comment-title') || child.classList?.contains('exyone-waline-official')) return;
            if (child.querySelector?.('#exyone-waline-app')) return;
            child.style.display = 'none';
        });
    }

    function createContainer(parent) {
        var container = document.createElement('div');
        container.id = 'exyone-waline-app';
        container.className = 'exyone-waline-official';
        parent?.appendChild(container);
        return container;
    }

    // Reuse server-rendered container, or mount in native comments and hide native UI.
    function ensureContainer() {
        var existing = document.getElementById('exyone-waline-app');
        if (existing) return existing;

        var anchor = document.getElementById('divCommentPost') || document.getElementById('frmSumbit');
        if (!anchor) return null;

        var host = findHost(anchor);
        hideNativeParts(host);
        return createContainer(host);
    }

    function showError(container, message) {
        var p = document.createElement('p');
        p.className = 'exyone-waline-error';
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
        var path = container.getAttribute('data-path');
        if (path) return path;
        // After PJAX, config path belongs to previous page; use current URL.
        if (lastBootUrl && lastBootUrl !== window.location.href) return window.location.pathname;
        return config.path || window.location.pathname;
    }

    function boot() {
        if (activeContainer && !document.body.contains(activeContainer)) {
            destroyInstance();
            activeContainer = null;
        }

        var config = readConfig();
        var container = ensureContainer();
        if (!container) return;

        if (activeContainer && activeContainer !== container) destroyInstance();
        activeContainer = container;

        if (container.getAttribute('data-exyone-waline-ready') === '1') return;

        var serverURL = container.getAttribute('data-server-url') || config.serverURL || '';
        if (!serverURL) {
            showError(container, 'Waline serverURL 未配置，请在插件设置中填写。');
            return;
        }

        var path = resolvePath(config, container);
        var clientURL = container.getAttribute('data-client-url') || config.clientURL || DEFAULT_CLIENT_URL;
        var lang = container.getAttribute('data-lang') || config.lang || 'zh-CN';
        lastBootUrl = window.location.href;
        container.setAttribute('data-exyone-waline-ready', '1');

        import(clientURL).then(function (module) {
            var init = module?.init;
            if (typeof init !== 'function') throw new Error('Waline 客户端未导出 init');
            instance = init({ el: container, serverURL, path, lang });
        }).catch(function (error) {
            container.removeAttribute('data-exyone-waline-ready');
            showError(container, 'Waline 客户端加载失败：' + (error?.message ?? '未知错误'));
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

    ['terminal:refresh', 'pjax:end', 'pjax:complete', 'pjax:success'].forEach(function (name) {
        document.addEventListener(name, scheduleBoot);
    });
    window.addEventListener('popstate', scheduleBoot);
})();