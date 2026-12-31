(function () {
    'use strict';

    const config = window.ExyoneWaline || {};
    if (!config.endpoint) return;

    const ROOT_ID = '0';
    const FORM_ID = 'frmSumbit';
    const WRAPPER_ID = 'divCommentPost';
    const REPLY_INPUT_ID = 'inpRevID';
    const EDITOR_ID = 'txaArticle';
    const EDITOR_SELECTOR = '#txaArticle';
    const CANCEL_REPLY_ID = 'cancel-reply';
    const CANCEL_REPLY_SELECTOR = '#cancel-reply';
    const COMMENT_LIST_ID = 'AjaxCommentBegin';
    const STYLE_ID = 'exyone-waline-bridge-style';
    const REPLY_FORM_CLASS = 'exyone-waline-reply-form';
    const HIGHLIGHT_CLASS = 'exyone-waline-highlight';
    const REPLY_ID_ATTR = 'data-exyone-reply-id';
    const ORIG_VALUE_ATTR = 'data-exyone-orig-value';
    const ORIG_VALUE_KEY = 'exyoneOrigValue';
    const SUBMIT_LOCKED_TEXT = '提交中…';
    const LOADING_CLASS = 'loading';
    const PLUGIN_KEY = 'exyone_waline';

    const EVENT_REPLY_START = 'comment.reply.start';
    const EVENT_REPLY_CANCEL = 'comment.reply.cancel';
    const EVENT_COMMENT_GET = 'comment.get';
    const EVENT_COMMENT_GOT = 'comment.got';
    const EVENT_POST_START = 'comment.post.start';
    const EVENT_POST_DONE = 'comment.post.done';
    const EVENT_TERMINAL_REFRESH = 'terminal:refresh';

    let bound = false;
    let posting = false;

    // Reply target controlled by this plugin; mirrored to ZBP's #inpRevID.
    let replyId = ROOT_ID;
    let formHome = null;
    let movedForm = null;
    let pendingCommentId = '';
    let styleInjected = false;

    function getForm() {
        return document.getElementById(FORM_ID);
    }

    function getWrapper() {
        return document.getElementById(WRAPPER_ID) || getForm();
    }

    function readField(data, name) {
        return String(data.get(name) ?? '');
    }

    function normalizeId(value) {
        const text = String(value ?? '').trim();
        return text === '' || text === ROOT_ID ? ROOT_ID : text;
    }

    function ensureStyle() {
        if (styleInjected || document.getElementById(STYLE_ID)) return;
        styleInjected = true;
        if (!document.createElement) return;
        const style = document.createElement('style');
        style.id = STYLE_ID;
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
        const form = getForm();
        if (!form) return;

        if (window.jQuery) {
            const $submit = window.jQuery(form).find(':submit');
            if ($submit.length) {
                if (locked) {
                    if (typeof $submit.data(ORIG_VALUE_KEY) === 'undefined') {
                        $submit.data(ORIG_VALUE_KEY, $submit.val());
                    }
                    $submit.val(SUBMIT_LOCKED_TEXT).prop('disabled', true).addClass(LOADING_CLASS);
                } else {
                    $submit.prop('disabled', false).removeClass(LOADING_CLASS);
                    const original = $submit.data(ORIG_VALUE_KEY);
                    if (typeof original !== 'undefined') {
                        $submit.val(original);
                        $submit.removeData(ORIG_VALUE_KEY);
                    }
                }
                return;
            }
        }

        // Fallback to the :submit equivalent when jQuery is unavailable.
        const nodes = Array.from(form.querySelectorAll('input[type="submit"], button'));
        for (const node of nodes) {
            if (locked) {
                if (!node.hasAttribute(ORIG_VALUE_ATTR)) {
                    node.setAttribute(ORIG_VALUE_ATTR, 'value' in node ? node.value : '');
                }
                if ('value' in node) node.value = SUBMIT_LOCKED_TEXT;
                node.disabled = true;
            } else {
                node.disabled = false;
                if (node.hasAttribute(ORIG_VALUE_ATTR)) {
                    if ('value' in node) node.value = node.getAttribute(ORIG_VALUE_ATTR);
                    node.removeAttribute(ORIG_VALUE_ATTR);
                }
            }
        }
    }

    function finishPost() {
        posting = false;
        setSubmitLocked(false);
        // Let ZBP and themes run their own cleanup via comment.post.done.
        const zbp = window.zbp;
        if (zbp?.plugin && typeof zbp.plugin.emit === 'function') {
            zbp.plugin.emit(EVENT_POST_DONE, null);
        }
    }

    function setCancelVisible(visible) {
        const cancel = document.getElementById(CANCEL_REPLY_ID);
        if (cancel) cancel.style.display = visible ? '' : 'none';
    }

    function setReplyState(id) {
        replyId = normalizeId(id);
        const input = document.getElementById(REPLY_INPUT_ID);
        if (input) input.value = replyId;

        // Themes may overwrite #inpRevID; keep a private copy on the form.
        const form = getForm();
        if (form) {
            if (replyId === ROOT_ID) form.removeAttribute?.(REPLY_ID_ATTR);
            else form.setAttribute?.(REPLY_ID_ATTR, replyId);
        }
        setCancelVisible(replyId !== ROOT_ID);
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
        setReplyState(ROOT_ID);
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
        const textarea = document.getElementById(EDITOR_ID);
        if (!textarea) return;
        try {
            textarea.focus({ preventScroll: true });
        } catch (error) {
            try { textarea.focus(); } catch (error2) { /* ignore */ }
        }
    }

    function isMovedNear(id) {
        const wrapper = getWrapper();
        if (!wrapper) return false;
        const form = getForm();
        const label = document.getElementById(`AjaxComment${id}`);
        if (label?.parentNode) {
            if (label.previousElementSibling === wrapper) return true;
            // Theme may move only the <form>, not the wrapper.
            if (form && label.parentNode.contains?.(form)) return true;
        }
        const item = document.getElementById(`cmt${id}`);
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
        const wrapper = getWrapper();
        if (!wrapper) return false;
        const label = document.getElementById(`AjaxComment${id}`);
        const item = label ? null : document.getElementById(`cmt${id}`);
        const anchor = label || item;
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
        if (!wrapper.className.includes(REPLY_FORM_CLASS)) {
            wrapper.className += ` ${REPLY_FORM_CLASS}`;
        }
        return true;
    }

    function startReply(rawId) {
        const id = normalizeId(rawId);
        ensureStyle();
        setReplyState(id);
        if (id === ROOT_ID) return;
        // Let the theme/other plugins run first; then move the form if needed.
        // setTimeout 0 keeps this in a macrotask after theme handlers.
        window.setTimeout(() => {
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
        const text = String(value ?? '');
        let encoded;
        try {
            encoded = encodeURIComponent(text);
        } catch (error) {
            encoded = text;
        }
        // '_' must not appear inside generated IDs; '%5F' restores the literal underscore.
        return encoded.replace(/_/g, '%5F') || 'x';
    }

    /**
     * Remember the root comment of a newly posted comment so we can scroll to it after refresh.
     */
    function rememberRevealTarget(data) {
        pendingCommentId = '';
        if (!data || typeof data !== 'object') return;
        let root = data.rid;
        if (root == null || root === '' || root === ROOT_ID) root = data.objectId;
        if (root == null || root === '') return;
        pendingCommentId = `w_${plainId(root)}__0`;
    }

    function revealPendingComment() {
        const id = pendingCommentId;
        pendingCommentId = '';
        if (!id) return;
        const node = document.getElementById(`cmt${id}`);
        if (!node) return;
        ensureStyle();
        if (!node.className.includes(HIGHLIGHT_CLASS)) {
            node.className += ` ${HIGHLIGHT_CLASS}`;
        }
        scrollToNode(node);
        window.setTimeout(() => {
            node.className = node.className.replace(/\s*exyone-waline-highlight/g, '');
        }, 1400);
    }

    /**
     * Split w_<objectId>__<rootObjectId> into Waline's pid / rid.
     */
    function replyParts(id) {
        id = normalizeId(id);
        if (id === ROOT_ID) return { pid: '', rid: '' };
        const body = id.startsWith('w_') ? id.slice(2) : id;
        const separator = body.lastIndexOf('__');
        let pid = body;
        let rid = '';
        if (separator >= 0) {
            pid = body.slice(0, separator);
            rid = body.slice(separator + 2);
        }
        try { pid = decodeURIComponent(pid); } catch (error) { /* keep */ }
        try { rid = decodeURIComponent(rid); } catch (error2) { /* keep */ }
        if (pid === '') return { pid: '', rid: '' };
        if (rid === '' || rid === ROOT_ID) rid = pid;
        return { pid, rid };
    }

    /**
     * Fallback: infer the reply target from DOM position when the form is moved under a comment.
     */
    function domReplyId(form) {
        const box = document.getElementById('divCommentPost') || form;
        let node = box?.parentNode;
        while (node && node !== document.body) {
            if (node.id?.startsWith('cmt') && node.id.length > 3) return node.id.slice(3);
            node = node.parentNode;
        }
        return ROOT_ID;
    }

    function buildPayload(form) {
        let data;
        try {
            data = new FormData(form);
        } catch (error) {
            return null;
        }

        const action = form.getAttribute('action') || '';
        const keyMatch = action.match(/[?&](?:key|cmtkey)=([^&]*)/);
        let rid = normalizeId(readField(data, REPLY_INPUT_ID));
        if (rid === ROOT_ID) rid = normalizeId(form.getAttribute?.(REPLY_ID_ATTR));
        if (rid === ROOT_ID) rid = replyId;
        if (rid === ROOT_ID) rid = domReplyId(form);
        const parts = replyParts(rid);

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
        if (document.getElementById(COMMENT_LIST_ID) && typeof window.zbp?.comment?.get === 'function') {
            window.zbp.comment.get(postId, 1);
            return false;
        }
        window.location.reload();
        return true;
    }

    function resetForm(form) {
        const textarea = form.querySelector(EDITOR_SELECTOR);
        if (textarea) textarea.value = '';
        cancelReply();
    }

    function postToWaline(form) {
        // Lock before any validation so the control stays unresponsive until a popup appears.
        posting = true;
        setSubmitLocked(true);

        const payload = buildPayload(form);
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

        let request;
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
            window.alert(`评论提交失败：${error?.message || '网络错误'}`);
            finishPost();
            return false;
        }

        const parseResponse = async (response) => {
            const result = await response.json().catch(() => null);
            if (!result) throw new Error(`HTTP ${response.status}`);
            if (result.errno) {
                const failure = new Error(result.errmsg || '评论提交失败');
                failure.errno = result.errno;
                throw failure;
            }
            return result;
        };

        const handleSuccess = (result) => {
            rememberRevealTarget(result?.data);
            resetForm(form);
            window.alert(config.successMessage || '评论发表成功，感谢参与！');
            refreshComments(payload.postid);
        };

        const handleError = (error) => {
            if (error?.errno === 504) {
                // Server write timed out but likely persisted; refresh instead of re-submitting.
                window.alert(error.message || '评论可能已经提交，请刷新页面确认');
                refreshComments(payload.postid);
                return;
            }
            window.alert(`评论提交失败：${error?.message || '网络错误'}`);
        };

        request.then(parseResponse).then(handleSuccess).catch(handleError).then(() => {
            // The alert above blocks until dismissed; unlock only after that.
            finishPost();
        }, () => {
            // Never leave the button locked if an unexpected error occurs.
            finishPost();
        });

        return false;
    }

    function bindReplyEvents() {
        const zbp = window.zbp;
        if (zbp.plugin) {
            // ZBP's default reply only sets #inpRevID and jumps to #comment
            // without moving the form; replace it with our handler.
            if (typeof zbp.plugin.unbind === 'function') {
                zbp.plugin.unbind(EVENT_REPLY_START, 'system-default');
                zbp.plugin.unbind(EVENT_REPLY_START, 'system');
            }
            if (typeof zbp.plugin.on === 'function') {
                zbp.plugin.on(EVENT_REPLY_START, PLUGIN_KEY, startReply);
                zbp.plugin.on(EVENT_REPLY_CANCEL, PLUGIN_KEY, cancelReply);
                zbp.plugin.on(EVENT_COMMENT_GET, PLUGIN_KEY, cancelReply);
                zbp.plugin.on(EVENT_COMMENT_GOT, PLUGIN_KEY, revealPendingComment);
            }
        }

        document.addEventListener('click', (event) => {
            const target = event.target;
            if (!target?.closest) return;

            if (target.closest(CANCEL_REPLY_SELECTOR)) {
                // Prevent the href="#divCommentPost" jump; scroll back ourselves.
                event.preventDefault();
                cancelReply();
                stripCommentHash();
                scrollToNode(getWrapper());
                return;
            }

            const link = target.closest('a');
            if (!link) return;
            const href = link.getAttribute('href') || '';
            const onclick = link.getAttribute('onclick') || '';
            const idMatch = onclick.match(/(?:comment\.reply|RevertComment)\(\s*(['"])([^'"]+)\1\s*\)/i);
            const looksLikeReply = !!idMatch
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
        document.addEventListener(EVENT_TERMINAL_REFRESH, () => {
            formHome = null;
            movedForm = null;
            replyId = ROOT_ID;
            pendingCommentId = '';
        });
    }

    function bind() {
        if (!window.zbp || !window.zbp.comment) {
            window.setTimeout(bind, 50);
            return;
        }
        if (bound) return;
        bound = true;

        bindReplyEvents();

        const originalPost = typeof window.zbp.comment.post === 'function' ? window.zbp.comment.post : null;

        window.zbp.comment.post = function () {
            const form = getForm();
            if (!form) return originalPost ? originalPost.apply(this, arguments) : false;
            // Avoid duplicate submits triggered by theme or ZBP itself.
            if (posting) return false;

            const takeover = postToWaline(form);
            if (takeover === true && originalPost) return originalPost.apply(this, arguments);
            return false;
        };

        // Catch implicit submits (e.g. Enter key) that bypass the button onclick.
        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (!form || form.id !== FORM_ID) return;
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
        if (window.zbp.plugin && typeof window.zbp.plugin.on === 'function') {
            window.zbp.plugin.on(EVENT_POST_START, PLUGIN_KEY, () => {
                setSubmitLocked(true);
            });
            window.zbp.plugin.on(EVENT_POST_DONE, PLUGIN_KEY, () => {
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
