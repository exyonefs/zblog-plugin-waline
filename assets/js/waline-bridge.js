(function () {
    'use strict';

    var config = window.ExyoneWaline || {};
    if (!config.endpoint) {
        return;
    }

    function bind() {
        if (!window.zbp || !zbp.comment) {
            window.setTimeout(bind, 50);
            return;
        }

        var originalPost = zbp.comment.post;

        zbp.comment.post = function () {
            var form = document.getElementById('frmSumbit');
            if (!form || typeof window.fetch !== 'function') {
                return originalPost.apply(this, arguments);
            }

            var data = new FormData(form);
            var postId = String(data.get('inpId') || '');
            var nick = String(data.get('inpName') || '').trim();
            var mail = String(data.get('inpEmail') || '').trim();
            var link = String(data.get('inpHomePage') || '').trim();
            var content = String(data.get('txaArticle') || '').trim();
            var replyId = String(data.get('inpRevID') || '0');
            var verify = String(data.get('inpVerify') || '');
            var action = form.getAttribute('action') || '';
            var keyMatch = action.match(/[?&](?:key|cmtkey)=([^&]*)/);
            var cmtKey = keyMatch ? decodeURIComponent(keyMatch[1]) : '';

            if (!postId) {
                window.alert('评论提交失败：缺少文章 ID');
                return false;
            }
            if (!nick) {
                window.alert('请填写名称');
                return false;
            }
            if (!content) {
                window.alert('请填写评论内容');
                return false;
            }

            var payload = {
                postid: postId,
                nick: nick,
                mail: mail,
                link: link,
                content: content,
                replyid: replyId,
                verify: verify,
                cmtkey: cmtKey
            };

            fetch(config.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json; charset=utf-8',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            }).then(function (result) {
                if (result && result.errno) {
                    window.alert(result.errmsg || '评论提交失败');
                    return;
                }

                var textarea = document.getElementById('txaArticle');
                var replyInput = document.getElementById('inpRevID');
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

                if (typeof zbp.comment.get === 'function') {
                    zbp.comment.get(postId, 1);
                } else {
                    window.location.reload();
                }
            }).catch(function (error) {
                window.alert('评论提交失败：' + (error && error.message ? error.message : '网络错误'));
            });

            return false;
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }
})();
