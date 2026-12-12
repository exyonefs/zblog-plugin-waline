(function () {
    'use strict';

    var DEFAULT_CLIENT_URL = 'https://unpkg.com/@waline/client@3.16.3/dist/waline.js';

    function readConfig() {
        var node = document.getElementById('exyone-waline-config');
        if (!node) {
            return {};
        }
        try {
            return JSON.parse(node.textContent || '{}');
        } catch (error) {
            return {};
        }
    }

    function hideNativeCommentArea(comment) {
        Array.prototype.forEach.call(comment.children, function (child) {
            if (child.id === 'exyone-waline-app') {
                return;
            }
            var tag = child.tagName ? child.tagName.toLowerCase() : '';
            if (tag === 'h1' || tag === 'h2' || tag === 'h3' || (child.classList && child.classList.contains('comment-title'))) {
                return;
            }
            child.style.display = 'none';
        });
    }

    function ensureContainer() {
        var container = document.getElementById('exyone-waline-app');
        if (container) {
            return container;
        }

        var comment = document.querySelector('.comment');
        if (!comment) {
            return null;
        }

        hideNativeCommentArea(comment);
        container = document.createElement('div');
        container.id = 'exyone-waline-app';
        container.className = 'exyone-waline-official';
        comment.appendChild(container);

        return container;
    }

    function showError(container, message) {
        container.textContent = '';
        var paragraph = document.createElement('p');
        paragraph.className = 'exyone-waline-error';
        paragraph.textContent = message;
        container.appendChild(paragraph);
    }

    function boot() {
        var config = readConfig();
        var container = ensureContainer();
        if (!container) {
            return;
        }
        if (container.getAttribute('data-exyone-waline-ready') === '1') {
            return;
        }

        var serverURL = config.serverURL || container.getAttribute('data-server-url') || '';
        var path = config.path || container.getAttribute('data-path') || window.location.pathname;
        if (!serverURL) {
            showError(container, 'Waline serverURL 未配置，请在插件设置中填写。');
            return;
        }

        var clientURL = config.clientURL || DEFAULT_CLIENT_URL;
        container.setAttribute('data-exyone-waline-ready', '1');

        import(clientURL).then(function (module) {
            var init = module && typeof module.init === 'function' ? module.init : null;
            if (!init) {
                throw new Error('Waline 客户端未导出 init');
            }
            window.ExyoneWalineOfficial = init({
                el: container,
                serverURL: serverURL,
                path: path,
                lang: config.lang || 'zh-CN'
            });
        }).catch(function (error) {
            container.removeAttribute('data-exyone-waline-ready');
            showError(container, 'Waline 客户端加载失败：'
                + (error && error.message ? error.message : '未知错误'));
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
