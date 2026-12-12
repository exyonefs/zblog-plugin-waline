(function () {
    'use strict';

    var config = window.ExyoneWaline || {};
    if (!config.endpoint) {
        return;
    }

    var bound = false;
    var posting = false;

    function getForm() {
        return document.getElementById('frmSumbit');
    }

    function readField(data, name) {
        var value = data.get(name);

        return value === null || typeof value === 'undefined' ? '' : String(value);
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

        return {
            postid: readField(data, 'inpId').trim(),
            nick: readField(data, 'inpName').trim(),
            mail: readField(data, 'inpEmail').trim(),
            link: readField(data, 'inpHomePage').trim(),
            content: readField(data, 'txaArticle').trim(),
            replyid: readField(data, 'inpRevID').trim() || '0',
            verify: readField(data, 'inpVerify'),
            cmtkey: keyMatch ? decodeURIComponent(keyMatch[1]) : ''
        };
    }

    function refreshComments(postId) {
        var begin = document.getElementById('AjaxCommentBegin');
        if (begin && window.zbp && typeof zbp.comment.get === 'function') {
            zbp.comment.get(postId, 1);
            return;
        }
        window.location.reload();
    }

    function resetForm(form) {
        var textarea = form.querySelector('#txaArticle');
        var replyInput = form.querySelector('#inpRevID');
        var cancelReply = document.getElementById('cancel-reply');
        if (textarea) {
            textarea.value = '';
        }
        if (replyInput) {
            replyInput.value = '0';
        }
        if (cancelReply) {
            cancelReply.style.display = 'none';
        }
    }

    /**
     * 将原生评论表单的提交转发到 Waline。
     * 返回 false 表示已接管（无论成功与否），返回 true 表示应回退到 ZBP 原生提交。
     */
    function submitToWaline(form) {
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
                    throw new Error(result.errmsg || '评论提交失败');
                }

                return result;
            });
        }).then(function () {
            resetForm(form);
            refreshComments(payload.postid);
        }).catch(function (error) {
            window.alert('评论提交失败：' + (error && error.message ? error.message : '网络错误'));
        }).then(function () {
            posting = false;
        });

        return false;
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

            var takeover = submitToWaline(form);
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
            if (submitToWaline(form) === false) {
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
