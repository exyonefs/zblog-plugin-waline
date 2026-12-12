(function () {
    'use strict';

    var config = window.ExyoneWaline || {};
    if (!config.endpoint) {
        return;
    }

    var bound = false;
    var posting = false;

    // 回复目标以插件自身状态为准，并同步到 ZBP 的隐藏域 #inpRevID。
    var replyId = '0';
    var formHome = null;
    var movedForm = null;
    var pendingCommentId = '';
    var styleInjected = false;

    function getForm() {
        return document.getElementById('frmSumbit');
    }

    function getWrapper() {
        return document.getElementById('divCommentPost') || getForm();
    }

    function readField(data, name) {
        var value = data.get(name);

        return value === null || typeof value === 'undefined' ? '' : String(value);
    }

    function normalizeId(value) {
        value = (value === null || typeof value === 'undefined') ? '' : String(value).replace(/^\s+|\s+$/g, '');

        return value === '' || value === '0' ? '0' : value;
    }

    function ensureStyle() {
        if (styleInjected || document.getElementById('exyone-waline-bridge-style')) {
            return;
        }
        styleInjected = true;
        if (!document.createElement) {
            return;
        }
        var style = document.createElement('style');
        style.id = 'exyone-waline-bridge-style';
        style.type = 'text/css';
        style.appendChild(document.createTextNode(
            '.exyone-waline-reply-form{margin:16px 0;}'
            + '.exyone-waline-highlight{animation:exyone-waline-flash 1.2s ease-out;}'
            + '@keyframes exyone-waline-flash{0%{background:rgba(255,204,64,.32);}100%{background:transparent;}}'
        ));
        (document.head || document.documentElement).appendChild(style);
    }

    function setCancelVisible(visible) {
        var cancel = document.getElementById('cancel-reply');
        if (cancel) {
            cancel.style.display = visible ? '' : 'none';
        }
    }

    function setReplyState(id) {
        replyId = normalizeId(id);
        var input = document.getElementById('inpRevID');
        if (input) {
            input.value = replyId;
        }
        // 主题 / 其他脚本可能会改写 #inpRevID，插件自己也留一份回复目标。
        var form = getForm();
        if (form) {
            if (replyId === '0') {
                if (form.removeAttribute) {
                    form.removeAttribute('data-exyone-reply-id');
                }
            } else if (form.setAttribute) {
                form.setAttribute('data-exyone-reply-id', replyId);
            }
        }
        setCancelVisible(replyId !== '0');
    }

    function isAttached(node) {
        if (!node) {
            return false;
        }
        if (document.documentElement && typeof document.documentElement.contains === 'function') {
            return document.documentElement.contains(node);
        }

        return true;
    }

    function restoreForm() {
        if (movedForm && !isAttached(movedForm)) {
            // PJAX 等场景下旧节点已被整体替换。
            formHome = null;
            movedForm = null;
            return;
        }
        if (!formHome || !formHome.parentNode || !movedForm) {
            formHome = null;
            movedForm = null;
            return;
        }
        formHome.parentNode.insertBefore(movedForm, formHome);
        formHome.parentNode.removeChild(formHome);
        if (movedForm.className) {
            movedForm.className = movedForm.className.replace(/\s*exyone-waline-reply-form/g, '');
        }
        formHome = null;
        movedForm = null;
    }

    function cancelReply() {
        restoreForm();
        setReplyState('0');
    }

    function scrollToNode(node) {
        if (!node) {
            return;
        }
        try {
            if (node.scrollIntoView) {
                node.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
        } catch (error) {
            /* 旧浏览器不支持带参 scrollIntoView */
        }
        try {
            node.scrollIntoView();
        } catch (error2) {
            /* ignore */
        }
    }

    function focusEditor() {
        var textarea = document.getElementById('txaArticle');
        if (!textarea) {
            return;
        }
        try {
            textarea.focus({ preventScroll: true });
        } catch (error) {
            try {
                textarea.focus();
            } catch (error2) {
                /* ignore */
            }
        }
    }

    function isMovedNear(id) {
        var wrapper = getWrapper();
        if (!wrapper) {
            return false;
        }
        var form = getForm();
        var label = document.getElementById('AjaxComment' + id);
        if (label && label.parentNode) {
            if (label.previousElementSibling === wrapper) {
                return true;
            }
            // 主题可能只移动了 <form>，没有移动外层容器。
            if (form && label.parentNode.contains && label.parentNode.contains(form)) {
                return true;
            }
        }
        var item = document.getElementById('cmt' + id);
        if (item) {
            if (wrapper.nextElementSibling === item) {
                return true;
            }
            if (form && item.contains && item.contains(form)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 找到被回复评论下的落点：优先使用 ZBP 约定的 #AjaxComment<ID> 锚点。
     */
    function moveReplyForm(id) {
        var wrapper = getWrapper();
        if (!wrapper) {
            return false;
        }
        var label = document.getElementById('AjaxComment' + id);
        var item = label ? null : document.getElementById('cmt' + id);
        var anchor = label || item;
        if (!anchor || !anchor.parentNode) {
            return false;
        }
        if (!formHome) {
            if (!wrapper.parentNode) {
                return false;
            }
            formHome = document.createComment('exyone-waline-form-home');
            wrapper.parentNode.insertBefore(formHome, wrapper);
        }
        movedForm = wrapper;
        if (label) {
            wrapper.parentNode && wrapper.parentNode.removeChild(wrapper);
            label.parentNode.insertBefore(wrapper, label);
        } else {
            wrapper.parentNode && wrapper.parentNode.removeChild(wrapper);
            item.parentNode.insertBefore(wrapper, item.nextSibling);
        }
        if (wrapper.className.indexOf('exyone-waline-reply-form') < 0) {
            wrapper.className += ' exyone-waline-reply-form';
        }

        return true;
    }

    function startReply(id) {
        id = normalizeId(id);
        ensureStyle();
        setReplyState(id);
        if (id === '0') {
            return;
        }
        // 先让主题/其他插件处理，再判断是否需要由插件移动评论框。
        window.setTimeout(function () {
            if (replyId !== id) {
                return;
            }
            stripCommentHash();
            if (!isMovedNear(id)) {
                moveReplyForm(id);
            }
            scrollToNode(getForm() || movedForm || getWrapper());
            focusEditor();
        }, 0);
    }

    /**
     * 某些主题/旧版 ZBP 会主动把地址栏改成 #comment，这里把它抹掉，避免页面跳到评论区顶部。
     */
    function stripCommentHash() {
        try {
            if (window.location.hash !== '#comment') {
                return;
            }
            if (window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState(null, '', window.location.pathname + window.location.search);
            }
        } catch (error) {
            /* ignore */
        }
    }

    function plainId(value) {
        var text = (value === null || typeof value === 'undefined') ? '' : String(value);
        var encoded;
        try {
            encoded = encodeURIComponent(text);
        } catch (error) {
            encoded = text;
        }
        encoded = encoded.replace(/_/g, '%5F');

        return encoded === '' ? 'x' : encoded;
    }

    /**
     * 新评论提交成功后，记录它所属的根评论，列表刷新后滚动过去。
     */
    function rememberRevealTarget(data) {
        pendingCommentId = '';
        if (!data || typeof data !== 'object') {
            return;
        }
        var root = data.rid;
        if (root === null || typeof root === 'undefined' || root === '' || root === '0') {
            root = data.objectId;
        }
        if (root === null || typeof root === 'undefined' || root === '') {
            return;
        }
        pendingCommentId = 'w_' + plainId(root) + '__0';
    }

    function revealPendingComment() {
        var id = pendingCommentId;
        pendingCommentId = '';
        if (!id) {
            return;
        }
        var node = document.getElementById('cmt' + id);
        if (!node) {
            return;
        }
        ensureStyle();
        if (node.className.indexOf('exyone-waline-highlight') < 0) {
            node.className += ' exyone-waline-highlight';
        }
        scrollToNode(node);
        window.setTimeout(function () {
            node.className = node.className.replace(/\s*exyone-waline-highlight/g, '');
        }, 1400);
    }

    /**
     * 把 w_<objectId>__<rootObjectId> 拆成 Waline 需要的 pid / rid。
     */
    function replyParts(id) {
        id = normalizeId(id);
        if (id === '0') {
            return { pid: '', rid: '' };
        }
        var body = id.indexOf('w_') === 0 ? id.slice(2) : id;
        var separator = body.lastIndexOf('__');
        var pid = body;
        var rid = '';
        if (separator >= 0) {
            pid = body.slice(0, separator);
            rid = body.slice(separator + 2);
        }
        try {
            pid = decodeURIComponent(pid);
        } catch (error) {
            /* 保持原值 */
        }
        try {
            rid = decodeURIComponent(rid);
        } catch (error2) {
            /* 保持原值 */
        }
        if (pid === '') {
            return { pid: '', rid: '' };
        }
        if (rid === '' || rid === '0') {
            rid = pid;
        }

        return { pid: pid, rid: rid };
    }

    /**
     * 兜底：评论框被移动到某条评论下时，从 DOM 位置反推回复目标。
     */
    function domReplyId(form) {
        var box = document.getElementById('divCommentPost') || form;
        var node = box ? box.parentNode : null;
        while (node && node !== document.body) {
            if (node.id && node.id.indexOf('cmt') === 0 && node.id.length > 3) {
                return node.id.slice(3);
            }
            node = node.parentNode;
        }

        return '0';
    }

    function buildPayload(form) {
        var data;
        try {
            data = new FormData(form);
        } catch (error) {
            return null;
        }

        var action = form.getAttribute('action') || '';
        var keyMatch = action.match(/[?&](?:key|cmtkey)=([^&]*)/);
        var rid = normalizeId(readField(data, 'inpRevID'));
        if (rid === '0' && form.getAttribute) {
            rid = normalizeId(form.getAttribute('data-exyone-reply-id'));
        }
        if (rid === '0') {
            rid = replyId;
        }
        if (rid === '0') {
            rid = domReplyId(form);
        }
        var parts = replyParts(rid);

        return {
            postid: readField(data, 'inpId').trim(),
            nick: readField(data, 'inpName').trim(),
            mail: readField(data, 'inpEmail').trim(),
            link: readField(data, 'inpHomePage').trim(),
            content: readField(data, 'txaArticle').trim(),
            replyid: rid,
            // 直接带上父评论 / 根评论 ID，服务端不再只能依赖 replyid 的字符串解析。
            pid: parts.pid,
            rid: parts.rid,
            verify: readField(data, 'inpVerify'),
            cmtkey: keyMatch ? decodeURIComponent(keyMatch[1]) : ''
        };
    }

    function refreshComments(postId) {
        // 评论列表刷新会替换整个 #AjaxCommentBegin ~ #AjaxCommentEnd 区块，
        // 其中可能包含被移动的评论框，必须先还原到原位。
        cancelReply();
        var begin = document.getElementById('AjaxCommentBegin');
        if (begin && window.zbp && typeof zbp.comment.get === 'function') {
            zbp.comment.get(postId, 1);
            return;
        }
        window.location.reload();
    }

    function resetForm(form) {
        var textarea = form.querySelector('#txaArticle');
        if (textarea) {
            textarea.value = '';
        }
        cancelReply();
    }

    function postToWaline(form) {
        var payload = buildPayload(form);
        if (!payload) {
            return true;
        }
        if (!payload.postid) {
            window.alert('评论提交失败：缺少文章 ID');
            return false;
        }
        if (!payload.content) {
            window.alert('请填写评论内容');
            return false;
        }
        if (typeof window.fetch !== 'function') {
            return true;
        }

        posting = true;

        var request;
        try {
            request = fetch(config.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json; charset=utf-8',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            });
        } catch (error) {
            posting = false;
            window.alert('评论提交失败：' + (error && error.message ? error.message : '网络错误'));

            return false;
        }

        request.then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (result) {
                if (!result) {
                    throw new Error('HTTP ' + response.status);
                }
                if (result.errno) {
                    var failure = new Error(result.errmsg || '评论提交失败');
                    failure.errno = result.errno;
                    throw failure;
                }

                return result;
            });
        }).then(function (result) {
            rememberRevealTarget(result && result.data);
            resetForm(form);
            refreshComments(payload.postid);
        }).catch(function (error) {
            if (error && error.errno === 504) {
                // 服务端写入超时但很可能已经落库：提示并刷新，不诱导用户重复提交。
                window.alert(error.message || '评论可能已经提交，请刷新页面确认');
                refreshComments(payload.postid);
                return;
            }
            window.alert('评论提交失败：' + (error && error.message ? error.message : '网络错误'));
        }).then(function () {
            posting = false;
        });

        return false;
    }

    function bindReplyEvents() {
        if (zbp.plugin) {
            // ZBP 默认回复行为只会写 #inpRevID 并把 URL 跳到 #comment，
            // 不会把评论框移到被回复的评论下，也会让页面锚点乱跳。
            if (typeof zbp.plugin.unbind === 'function') {
                // ZBP 1.7 默认回复监听注册在 "system-default" 下，"system" 是兼容旧版的名字。
                zbp.plugin.unbind('comment.reply.start', 'system-default');
                zbp.plugin.unbind('comment.reply.start', 'system');
            }
            if (typeof zbp.plugin.on === 'function') {
                zbp.plugin.on('comment.reply.start', 'exyone_waline', function (id) {
                    startReply(id);
                });
                zbp.plugin.on('comment.reply.cancel', 'exyone_waline', function () {
                    cancelReply();
                });
                zbp.plugin.on('comment.get', 'exyone_waline', function () {
                    cancelReply();
                });
                zbp.plugin.on('comment.got', 'exyone_waline', function () {
                    revealPendingComment();
                });
            }
        }

        document.addEventListener('click', function (event) {
            var target = event.target;
            if (!target || !target.closest) {
                return;
            }

            var cancel = target.closest('#cancel-reply');
            if (cancel) {
                // 取消回复：阻止 href="#divCommentPost" 带来的跳转，由插件滚回评论框。
                event.preventDefault();
                cancelReply();
                stripCommentHash();
                scrollToNode(getWrapper());
                return;
            }

            var link = target.closest('a');
            if (!link) {
                return;
            }
            var href = link.getAttribute('href') || '';
            var onclick = link.getAttribute('onclick') || '';
            var idMatch = onclick.match(/(?:comment\.reply|RevertComment)\(\s*(['"])([^'"]+)\1\s*\)/i);
            var looksLikeReply = !!idMatch
                || /comment-reply|(^|\s)reply(\s|$)/i.test(link.className || link.getAttribute('class') || '');
            if (!looksLikeReply) {
                return;
            }
            if (idMatch) {
                // 提前记录回复目标，避免主题没有把 ID 写进 #inpRevID。
                startReply(idMatch[2]);
            }
            if (href === '#comment' || href === '#divCommentPost' || href === '#') {
                // 回复时不要再给地址栏追加 #comment / #，否则页面会跳到评论区顶部。
                event.preventDefault();
            }
        }, true);

        // PJAX 会整体替换 .content，旧节点引用需要丢弃。
        document.addEventListener('terminal:refresh', function () {
            formHome = null;
            movedForm = null;
            replyId = '0';
            pendingCommentId = '';
        });
    }

    function bind() {
        if (!window.zbp || !zbp.comment) {
            window.setTimeout(bind, 50);
            return;
        }
        if (bound) {
            return;
        }
        bound = true;

        bindReplyEvents();

        var originalPost = typeof zbp.comment.post === 'function' ? zbp.comment.post : null;

        zbp.comment.post = function () {
            var form = getForm();
            if (!form) {
                return originalPost ? originalPost.apply(this, arguments) : false;
            }
            // 主题或 ZBP 已通过 submit 事件触发，避免重复提交。
            if (posting) {
                return false;
            }

            var takeover = postToWaline(form);
            if (takeover === true && originalPost) {
                return originalPost.apply(this, arguments);
            }

            return false;
        };

        // 兜底：回车键等隐式提交不经过按钮 onclick，直接拦截 form 的 submit 事件。
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || form.id !== 'frmSumbit') {
                return;
            }
            if (posting) {
                event.preventDefault();
                return;
            }
            if (postToWaline(form) === false) {
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }
})();
