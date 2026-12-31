(function () {
    'use strict';

    var config = window.ExyoneWaline || {};
    if (!config.endpoint) return;

    var bound = false;
    var posting = false;

    // Reply target controlled by this plugin; mirrored to ZBP's #inpRevID.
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
        return String(data.get(name) ?? '');
    }

    function normalizeId(value) {
        value = String(value ?? '').trim();
        return value === '' || value === '0' ? '0' : value;
    }

    function ensureStyle() {
        if (styleInjected || document.getElementById('exyone-waline-bridge-style')) return;
        styleInjected = true;
        if (!document.createElement) return;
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

    // Mirror ZBP's :submit lock so themes hooking comment.post.done can unlock too.
    function setSubmitLocked(locked) {
        var form = getForm();
        if (!form) return;

        if (window.jQuery) {
            var $submit = window.jQuery(form).find(':submit');
            if ($submit.length) {
                if (locked) {
                    if (typeof $submit.data('exyoneOrigValue') === 'undefined') {
                        $submit.data('exyoneOrigValue', $submit.val());
                    }
                    $submit.val('提交中…').prop('disabled', true).addClass('loading');
                } else {
                    $submit.prop('disabled', false).removeClass('loading');
                    var original = $submit.data('exyoneOrigValue');
                    if (typeof original !== 'undefined') {
                        $submit.val(original);
                        $submit.removeData('exyoneOrigValue');
                    }
                }
                return;
            }
        }

        // Fallback to the :submit equivalent when jQuery is unavailable.
        var nodes = Array.prototype.slice.call(form.querySelectorAll('input[type="submit"], button'));
        nodes.forEach(function (node) {
            if (locked) {
                if (!node.hasAttribute('data-exyone-orig-value')) {
                    node.setAttribute('data-exyone-orig-value', 'value' in node ? node.value : '');
                }
                if ('value' in node) node.value = '提交中…';
                node.disabled = true;
            } else {
                node.disabled = false;
                if (node.hasAttribute('data-exyone-orig-value')) {
                    if ('value' in node) node.value = node.getAttribute('data-exyone-orig-value');
                    node.removeAttribute('data-exyone-orig-value');
                }
            }
        });
    }

    function finishPost() {
        posting = false;
        setSubmitLocked(false);
        // Let ZBP and themes run their own cleanup via comment.post.done.
        if (window.zbp && zbp.plugin && typeof zbp.plugin.emit === 'function') {
            zbp.plugin.emit('comment.post.done', null);
        }
    }

    function setCancelVisible(visible) {
        var cancel = document.getElementById('cancel-reply');
        if (cancel) cancel.style.display = visible ? '' : 'none';
    }

    function setReplyState(id) {
        replyId = normalizeId(id);
        var input = document.getElementById('inpRevID');
        if (input) input.value = replyId;

        // Themes may overwrite #inpRevID; keep a private copy on the form.
        var form = getForm();
        if (form) {
            if (replyId === '0') form.removeAttribute?.('data-exyone-reply-id');
            else form.setAttribute?.('data-exyone-reply-id', replyId);
        }
        setCancelVisible(replyId !== '0');
    }

    function isAttached(node) {
        if (!node) return false;
        return document.documentElement?.contains?.(node) ?? true;
    }

    function restoreForm() {
        if (movedForm && !isAttached(movedForm)) {
            // PJAX replaced the subtree; drop stale references.
            formHome = null;
            movedForm = null;
            return;
        }
        if (!formHome?.parentNode || !movedForm) {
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
        if (!node) return;
        try {
            node.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
            return;
        } catch (error) { /* old browser */ }
        try {
            node.scrollIntoView?.();
        } catch (error2) { /* ignore */ }
    }

    function focusEditor() {
        var textarea = document.getElementById('txaArticle');
        if (!textarea) return;
        try {
            textarea.focus({ preventScroll: true });
        } catch (error) {
            try { textarea.focus(); } catch (error2) { /* ignore */ }
        }
    }

    function isMovedNear(id) {
        var wrapper = getWrapper();
        if (!wrapper) return false;
        var form = getForm();
        var label = document.getElementById('AjaxComment' + id);
        if (label?.parentNode) {
            if (label.previousElementSibling === wrapper) return true;
            // Theme may move only the <form>, not the wrapper.
            if (form && label.parentNode.contains?.(form)) return true;
        }
        var item = document.getElementById('cmt' + id);
        if (item) {
            if (wrapper.nextElementSibling === item) return true;
            if (form && item.contains?.(form)) return true;
        }
        return false;
    }

    /**
     * Move the comment box under the replied comment, preferring ZBP's #AjaxComment<ID> anchor.
     */
    function moveReplyForm(id) {
        var wrapper = getWrapper();
        if (!wrapper) return false;
        var label = document.getElementById('AjaxComment' + id);
        var item = label ? null : document.getElementById('cmt' + id);
        var anchor = label || item;
        if (!anchor?.parentNode) return false;
        if (!formHome) {
            if (!wrapper.parentNode) return false;
            formHome = document.createComment('exyone-waline-form-home');
            wrapper.parentNode.insertBefore(formHome, wrapper);
        }
        movedForm = wrapper;
        wrapper.parentNode?.removeChild(wrapper);
        if (label) label.parentNode.insertBefore(wrapper, label);
        else item.parentNode.insertBefore(wrapper, item.nextSibling);
        if (!wrapper.className.includes('exyone-waline-reply-form')) {
            wrapper.className += ' exyone-waline-reply-form';
        }
        return true;
    }

    function startReply(id) {
        id = normalizeId(id);
        ensureStyle();
        setReplyState(id);
        if (id === '0') return;
        // Let the theme/other plugins run first; then move the form if needed.
        window.setTimeout(function () {
            if (replyId !== id) return;
            stripCommentHash();
            if (!isMovedNear(id)) moveReplyForm(id);
            scrollToNode(getForm() || movedForm || getWrapper());
            focusEditor();
        }, 0);
    }

    /**
     * Some themes set location.hash to "#comment" on reply; strip it to avoid jumping.
     */
    function stripCommentHash() {
        try {
            if (window.location.hash !== '#comment') return;
            window.history?.replaceState?.(null, '', window.location.pathname + window.location.search);
        } catch (error) { /* ignore */ }
    }

    function plainId(value) {
        var text = String(value ?? '');
        var encoded;
        try {
            encoded = encodeURIComponent(text);
        } catch (error) {
            encoded = text;
        }
        return encoded.replace(/_/g, '%5F') || 'x';
    }

    /**
     * Remember the root comment of a newly posted comment so we can scroll to it after refresh.
     */
    function rememberRevealTarget(data) {
        pendingCommentId = '';
        if (!data || typeof data !== 'object') return;
        var root = data.rid;
        if (root == null || root === '' || root === '0') root = data.objectId;
        if (root == null || root === '') return;
        pendingCommentId = 'w_' + plainId(root) + '__0';
    }

    function revealPendingComment() {
        var id = pendingCommentId;
        pendingCommentId = '';
        if (!id) return;
        var node = document.getElementById('cmt' + id);
        if (!node) return;
        ensureStyle();
        if (!node.className.includes('exyone-waline-highlight')) {
            node.className += ' exyone-waline-highlight';
        }
        scrollToNode(node);
        window.setTimeout(function () {
            node.className = node.className.replace(/\s*exyone-waline-highlight/g, '');
        }, 1400);
    }

    /**
     * Split w_<objectId>__<rootObjectId> into Waline's pid / rid.
     */
    function replyParts(id) {
        id = normalizeId(id);
        if (id === '0') return { pid: '', rid: '' };
        var body = id.startsWith('w_') ? id.slice(2) : id;
        var separator = body.lastIndexOf('__');
        var pid = body;
        var rid = '';
        if (separator >= 0) {
            pid = body.slice(0, separator);
            rid = body.slice(separator + 2);
        }
        try { pid = decodeURIComponent(pid); } catch (error) { /* keep */ }
        try { rid = decodeURIComponent(rid); } catch (error2) { /* keep */ }
        if (pid === '') return { pid: '', rid: '' };
        if (rid === '' || rid === '0') rid = pid;
        return { pid: pid, rid: rid };
    }

    /**
     * Fallback: infer the reply target from DOM position when the form is moved under a comment.
     */
    function domReplyId(form) {
        var box = document.getElementById('divCommentPost') || form;
        var node = box?.parentNode;
        while (node && node !== document.body) {
            if (node.id?.startsWith('cmt') && node.id.length > 3) return node.id.slice(3);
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
        if (rid === '0') rid = normalizeId(form.getAttribute?.('data-exyone-reply-id'));
        if (rid === '0') rid = replyId;
        if (rid === '0') rid = domReplyId(form);
        var parts = replyParts(rid);

        return {
            postid: readField(data, 'inpId').trim(),
            nick: readField(data, 'inpName').trim(),
            mail: readField(data, 'inpEmail').trim(),
            link: readField(data, 'inpHomePage').trim(),
            content: readField(data, 'txaArticle').trim(),
            replyid: rid,
            // Send parent/root IDs explicitly so the server needn't parse replyid.
            pid: parts.pid,
            rid: parts.rid,
            verify: readField(data, 'inpVerify'),
            cmtkey: keyMatch ? decodeURIComponent(keyMatch[1]) : ''
        };
    }

    function refreshComments(postId) {
        // The comment list replaces the whole #AjaxCommentBegin block,
        // so restore the moved form to its original spot first.
        cancelReply();
        if (document.getElementById('AjaxCommentBegin') && typeof window.zbp?.comment?.get === 'function') {
            window.zbp.comment.get(postId, 1);
            return false;
        }
        window.location.reload();
        return true;
    }

    function resetForm(form) {
        var textarea = form.querySelector('#txaArticle');
        if (textarea) textarea.value = '';
        cancelReply();
    }

    function postToWaline(form) {
        // Lock before any validation so the control stays unresponsive until a popup appears.
        posting = true;
        setSubmitLocked(true);

        var payload = buildPayload(form);
        if (!payload) {
            finishPost();
            return true;
        }
        if (!payload.postid) {
            window.alert('评论提交失败：缺少文章 ID');
            finishPost();
            return false;
        }
        if (!payload.content) {
            window.alert('请填写评论内容');
            finishPost();
            return false;
        }
        if (typeof window.fetch !== 'function') {
            finishPost();
            return true;
        }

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
            window.alert('评论提交失败：' + (error?.message || '网络错误'));
            finishPost();
            return false;
        }

        request.then(async function (response) {
            var result = await response.json().catch(function () { return null; });
            if (!result) throw new Error('HTTP ' + response.status);
            if (result.errno) {
                var failure = new Error(result.errmsg || '评论提交失败');
                failure.errno = result.errno;
                throw failure;
            }
            return result;
        }).then(function (result) {
            rememberRevealTarget(result?.data);
            resetForm(form);
            window.alert(config.successMessage || '评论发表成功，感谢参与！');
            refreshComments(payload.postid);
        }).catch(function (error) {
            if (error?.errno === 504) {
                // Server write timed out but likely persisted; refresh instead of re-submitting.
                window.alert(error.message || '评论可能已经提交，请刷新页面确认');
                refreshComments(payload.postid);
                return;
            }
            window.alert('评论提交失败：' + (error?.message || '网络错误'));
        }).then(function () {
            // The alert above blocks until dismissed; unlock only after that.
            finishPost();
        }, function () {
            // Never leave the button locked if an unexpected error occurs.
            finishPost();
        });

        return false;
    }

    function bindReplyEvents() {
        if (zbp.plugin) {
            // ZBP's default reply only sets #inpRevID and jumps to #comment
            // without moving the form; replace it with our handler.
            if (typeof zbp.plugin.unbind === 'function') {
                zbp.plugin.unbind('comment.reply.start', 'system-default');
                zbp.plugin.unbind('comment.reply.start', 'system');
            }
            if (typeof zbp.plugin.on === 'function') {
                zbp.plugin.on('comment.reply.start', 'exyone_waline', startReply);
                zbp.plugin.on('comment.reply.cancel', 'exyone_waline', cancelReply);
                zbp.plugin.on('comment.get', 'exyone_waline', cancelReply);
                zbp.plugin.on('comment.got', 'exyone_waline', revealPendingComment);
            }
        }

        document.addEventListener('click', function (event) {
            var target = event.target;
            if (!target?.closest) return;

            if (target.closest('#cancel-reply')) {
                // Prevent the href="#divCommentPost" jump; scroll back ourselves.
                event.preventDefault();
                cancelReply();
                stripCommentHash();
                scrollToNode(getWrapper());
                return;
            }

            var link = target.closest('a');
            if (!link) return;
            var href = link.getAttribute('href') || '';
            var onclick = link.getAttribute('onclick') || '';
            var idMatch = onclick.match(/(?:comment\.reply|RevertComment)\(\s*(['"])([^'"]+)\1\s*\)/i);
            var looksLikeReply = !!idMatch
                || /comment-reply|(^|\s)reply(\s|$)/i.test(link.className || link.getAttribute('class') || '');
            if (!looksLikeReply) return;
            // Record the target early in case the theme doesn't write #inpRevID.
            if (idMatch) startReply(idMatch[2]);
            if (href === '#comment' || href === '#divCommentPost' || href === '#') {
                // Don't let the browser append #comment / # to the URL on reply.
                event.preventDefault();
            }
        }, true);

        // PJAX replaces .content wholesale; drop stale node references.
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
        if (bound) return;
        bound = true;

        bindReplyEvents();

        var originalPost = typeof zbp.comment.post === 'function' ? zbp.comment.post : null;

        zbp.comment.post = function () {
            var form = getForm();
            if (!form) return originalPost ? originalPost.apply(this, arguments) : false;
            // Avoid duplicate submits triggered by theme or ZBP itself.
            if (posting) return false;

            var takeover = postToWaline(form);
            if (takeover === true && originalPost) return originalPost.apply(this, arguments);
            return false;
        };

        // Catch implicit submits (e.g. Enter key) that bypass the button onclick.
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || form.id !== 'frmSumbit') return;
            if (posting) {
                event.preventDefault();
                event.stopPropagation();
                return;
            }
            if (postToWaline(form) === false) {
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);

        // Listen to ZBP events only; emitting comment.post.start would POST to ZBP itself.
        if (zbp.plugin && typeof zbp.plugin.on === 'function') {
            zbp.plugin.on('comment.post.start', 'exyone_waline', function () {
                setSubmitLocked(true);
            });
            zbp.plugin.on('comment.post.done', 'exyone_waline', function () {
                setSubmitLocked(false);
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }
})();