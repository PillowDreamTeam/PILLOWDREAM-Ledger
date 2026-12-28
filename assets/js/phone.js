/* 枕梦记账 · 手机 App 交互 */
(function () {
    'use strict';

    var PHONE = window.PHONE || {};
    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

    /* 禁止双指缩放与双击放大（配合 viewport / touch-action） */
    document.addEventListener('gesturestart', function (e) { e.preventDefault(); }, { passive: false });
    document.addEventListener('gesturechange', function (e) { e.preventDefault(); }, { passive: false });
    document.addEventListener('dblclick', function (e) { e.preventDefault(); }, { passive: false });
    document.addEventListener('touchmove', function (e) {
        if (e.touches && e.touches.length > 1) e.preventDefault();
    }, { passive: false });

    /* ---------- 轻提示 ---------- */
    function toast(message, isError) {
        var stack = $('#ph-flash-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'ph-flash-stack';
            stack.className = 'ph-flash-stack';
            document.body.appendChild(stack);
        }
        var item = document.createElement('div');
        item.className = 'ph-flash ' + (isError ? 'is-error' : 'is-ok');
        item.textContent = message || '操作完成';
        stack.appendChild(item);
        window.setTimeout(function () {
            item.style.opacity = '0';
            item.style.transform = 'translateY(-4px)';
            item.style.transition = 'opacity .2s, transform .2s';
            window.setTimeout(function () { item.remove(); }, 240);
        }, 3600);
    }

    var existingFlash = $('#ph-flash-stack');
    if (existingFlash) {
        window.setTimeout(function () {
            existingFlash.style.opacity = '0';
            existingFlash.style.transition = 'opacity .25s';
            window.setTimeout(function () { existingFlash.remove(); }, 300);
        }, 4200);
    }

    /* ---------- 进度遮罩 ---------- */
    var progress = $('#ph-progress');
    var progressTitle = $('#ph-progress-title');
    var progressStep = $('#ph-progress-step');
    var progressBar = $('#ph-progress-bar');
    var progressPercent = $('#ph-progress-percent');

    function showProgress(title, step) {
        if (!progress) return;
        progress.classList.add('is-open');
        progress.setAttribute('aria-hidden', 'false');
        if (progressTitle) progressTitle.textContent = title || '正在保存';
        if (progressStep) progressStep.textContent = step || '请稍候…';
        if (progressBar) progressBar.style.width = '0%';
        if (progressPercent) progressPercent.textContent = '0%';
    }
    function setProgress(percent, step) {
        var p = Math.max(0, Math.min(100, Math.round(percent)));
        if (progressBar) progressBar.style.width = p + '%';
        if (progressPercent) progressPercent.textContent = p + '%';
        if (step && progressStep) progressStep.textContent = step;
    }
    function hideProgress() {
        if (!progress) return;
        progress.classList.remove('is-open');
        progress.setAttribute('aria-hidden', 'true');
    }

    /* ---------- 底部筛选面板 ---------- */
    function closeSheets() {
        $$('.ph-sheet-wrap.is-open').forEach(function (sheet) { sheet.classList.remove('is-open'); });
        document.body.style.overflow = '';
    }
    document.addEventListener('click', function (e) {
        var open = e.target.closest('[data-sheet-open]');
        if (open) {
            e.preventDefault();
            var sheet = document.getElementById(open.getAttribute('data-sheet-open'));
            if (sheet) {
                sheet.classList.add('is-open');
                document.body.style.overflow = 'hidden';
            }
            return;
        }
        if (e.target.closest('[data-sheet-close]')) {
            closeSheets();
        }
    });
    $$('.ph-sheet-wrap').forEach(function (sheet) {
        sheet.addEventListener('click', function (e) {
            if (e.target === sheet) closeSheets();
        });
    });

    /* ---------- 记账类型切换 ---------- */
    function updateTypePanels(scope) {
        var checked = $('input[name="type"]:checked', scope);
        var type = checked ? checked.value : 'expense';
        $$('[data-type-panel]', scope).forEach(function (panel) {
            var panelType = panel.getAttribute('data-type-panel');
            panel.hidden = panelType === 'transfer' ? type !== 'transfer' : type === 'transfer';
        });
        var hint = $('#ph-amount-hint', scope);
        if (hint) {
            hint.textContent = (type === 'transfer' ? '转账' : (type === 'income' ? '收入' : '支出')) + '金额，最多两位小数';
        }
        var accountLabel = $('#ph-account-label', scope);
        if (accountLabel) accountLabel.textContent = type === 'transfer' ? '转出账户' : '账户';
        var cat = $('select[name="category_id"]', scope);
        if (cat) {
            var hasVisible = false;
            $$('option[data-cat-type]', cat).forEach(function (opt) {
                var show = opt.getAttribute('data-cat-type') === type;
                opt.hidden = !show;
                opt.disabled = !show;
                if (show) hasVisible = true;
            });
            if (cat.selectedOptions.length && cat.selectedOptions[0].disabled) {
                cat.value = '0';
            }
            if (!hasVisible) cat.value = '0';
        }
        $$('.ph-type-switch, .ph-segmented', scope).forEach(function (group) {
            $$('label', group).forEach(function (label) {
                var input = $('input[type="radio"]', label);
                if (input) label.classList.toggle('is-active', input.checked);
            });
        });
    }

    $$('form').forEach(function (form) {
        var radios = $$('input[type="radio"]', form);
        if (!radios.length) return;
        radios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                // 同一组单选按钮的标签高亮
                radios.forEach(function (peer) {
                    if (peer.name !== radio.name) return;
                    var label = peer.closest('label');
                    if (label) label.classList.toggle('is-active', peer.checked);
                });
                if (radio.name === 'type') updateTypePanels(form);
            });
        });
        if ($('input[type="radio"][name="type"]', form)) updateTypePanels(form);
    });

    /* 账户与转入账户不能相同 */
    var accountSelect = $('#ph-account-select');
    var toAccountSelect = $('#ph-to-account-select');
    function guardAccounts() {
        if (!accountSelect || !toAccountSelect) return;
        var from = accountSelect.value;
        $$('option', toAccountSelect).forEach(function (opt) {
            if (opt.value && opt.value === from) {
                opt.disabled = true;
                if (toAccountSelect.value === from) toAccountSelect.value = '0';
            } else {
                opt.disabled = false;
            }
        });
    }
    if (accountSelect) accountSelect.addEventListener('change', guardAccounts);
    if (toAccountSelect) guardAccounts();

    /* ---------- 附件选择 ---------- */
    var fileInput = $('#ph-tx-files');
    var fileLabel = $('#ph-file-label');
    var pickedBox = $('#ph-picked-files');
    var MAX_FILES = 5;
    var MAX_BYTES = 10 * 1024 * 1024;

    function renderFiles() {
        if (!fileInput || !pickedBox) return;
        pickedBox.innerHTML = '';
        var files = Array.prototype.slice.call(fileInput.files || []);
        if (fileLabel) {
            fileLabel.textContent = files.length ? '已选择 ' + files.length + ' 份文件' : '选择文件';
        }
        files.forEach(function (file) {
            var row = document.createElement('div');
            row.className = 'ph-file-chip';
            row.textContent = file.name + ' · ' + Math.max(1, Math.round(file.size / 1024)) + ' KB';
            pickedBox.appendChild(row);
        });
    }

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            var files = Array.prototype.slice.call(fileInput.files || []);
            if (files.length > MAX_FILES) {
                toast('每笔最多上传 ' + MAX_FILES + ' 份凭据', true);
                fileInput.value = '';
                renderFiles();
                return;
            }
            for (var i = 0; i < files.length; i++) {
                var f = files[i];
                var ext = (f.name.split('.').pop() || '').toLowerCase();
                if (['pdf', 'png', 'jpg', 'jpeg'].indexOf(ext) === -1) {
                    toast('只支持 PDF / PNG / JPG 文件', true);
                    fileInput.value = '';
                    renderFiles();
                    return;
                }
                if (f.size > MAX_BYTES) {
                    toast('单个文件不能超过 10MB', true);
                    fileInput.value = '';
                    renderFiles();
                    return;
                }
            }
            renderFiles();
        });
    }

    function uploadFiles(form, files, onDone, onFail) {
        var xhr = new XMLHttpRequest();
        var fd = new FormData();
        fd.append('_csrf', PHONE.csrf || '');
        var idInput = $('input[name="id"]', form);
        if (idInput) fd.append('transaction_id', idInput.value || '0');
        for (var i = 0; i < files.length; i++) {
            fd.append('attachments[]', files[i], files[i].name);
        }
        xhr.open('POST', (PHONE.root || '/') + 'index.php?r=attachment_upload', true);
        xhr.upload.onprogress = function (e) {
            if (!e.lengthComputable) return;
            var pct = Math.max(4, Math.min(88, Math.round(e.loaded / e.total * 88)));
            setProgress(pct, '正在上传凭据 ' + Math.round(e.loaded / e.total * 100) + '%');
        };
        xhr.onload = function () {
            var data = null;
            try { data = JSON.parse(xhr.responseText || '{}'); } catch (err) { data = null; }
            if (xhr.status >= 200 && xhr.status < 300 && data && data.ok && data.token) {
                var token = $('input[name="upload_token"]', form);
                if (token) token.value = data.token;
                setProgress(96, '凭据已上传，正在写入账目…');
                onDone();
            } else {
                onFail((data && data.error) ? data.error : '凭据上传失败，请重试');
            }
        };
        xhr.onerror = function () { onFail('网络中断，凭据上传失败'); };
        xhr.send(fd);
    }

    /* ---------- 记账表单：先上传凭据，再提交 ---------- */
    $$('[data-phone-tx-form]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.phSubmitting === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.phSubmitting = '1';
            var files = fileInput ? Array.prototype.slice.call(fileInput.files || []) : [];
            var tokenInput = $('input[name="upload_token"]', form);
            var hasToken = tokenInput && tokenInput.value !== '';

            if (files.length && !hasToken) {
                e.preventDefault();
                showProgress('正在上传凭据', '准备上传…');
                uploadFiles(form, files, function () {
                    // 凭据已经通过 XHR 上传；禁用文件输入，避免表单再次携带大文件。
                    if (fileInput) fileInput.disabled = true;
                    setProgress(100, '正在写入账目…');
                    window.setTimeout(function () {
                        HTMLFormElement.prototype.submit.call(form);
                    }, 220);
                }, function (message) {
                    hideProgress();
                    form.dataset.phSubmitting = '';
                    toast(message, true);
                });
                return;
            }

            // 无附件或已上传：显示“正在写入”，然后正常提交
            e.preventDefault();
            showProgress('正在保存', files.length ? '凭据已就绪，正在写入账目…' : '正在写入这一笔…');
            setProgress(72, '正在写入账目…');
            window.setTimeout(function () {
                setProgress(100, '完成，正在返回…');
                HTMLFormElement.prototype.submit.call(form);
            }, 180);
        });
    });

    /* ---------- 普通表单防重复 ---------- */
    $$('form[data-once]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = $('button[type="submit"]', form);
            if (btn) {
                window.setTimeout(function () {
                    btn.disabled = true;
                    btn.style.opacity = '.55';
                }, 30);
            }
        });
    });

    /* ---------- 二次确认 ---------- */
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.hasAttribute || !form.hasAttribute('data-confirm')) return;
        var message = form.getAttribute('data-confirm') || '确定继续吗？';
        if (!window.confirm(message)) {
            e.preventDefault();
            e.stopPropagation();
        }
    }, true);

    /* ---------- 凭据预览 ---------- */
    var preview = $('#ph-preview');
    var previewImg = $('#ph-preview-img');
    var previewFrame = $('#ph-preview-frame');
    var previewTitle = $('#ph-preview-title');
    var previewDownload = $('#ph-preview-download');

    function closePreview() {
        if (!preview) return;
        try { if (preview.open) preview.close(); } catch (err) {}
        if (previewFrame) previewFrame.src = 'about:blank';
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-preview]');
        if (trigger) {
            e.preventDefault();
            var src = trigger.getAttribute('data-src') || '';
            var kind = trigger.getAttribute('data-kind') || 'image';
            var name = trigger.getAttribute('data-name') || '凭据预览';
            if (previewTitle) previewTitle.textContent = name;
            if (previewDownload) previewDownload.href = trigger.getAttribute('data-download') || src;
            if (kind === 'image') {
                if (previewFrame) { previewFrame.hidden = true; previewFrame.src = 'about:blank'; }
                if (previewImg) { previewImg.hidden = false; previewImg.src = src; }
            } else {
                if (previewImg) { previewImg.hidden = true; previewImg.src = ''; }
                if (previewFrame) { previewFrame.hidden = false; previewFrame.src = src + (src.indexOf('#') >= 0 ? '' : '#toolbar=0&navpanes=0'); }
            }
            if (preview) {
                if (typeof preview.showModal === 'function') preview.showModal(); else preview.setAttribute('open', 'open');
            }
            return;
        }
        if (e.target.closest('[data-preview-close]')) closePreview();
        if (preview && e.target === preview) closePreview();
    });

    /* ---------- AI 助手 ---------- */
    var aiForm = $('#ph-ai-form');
    var aiInput = $('#ph-ai-input');
    var aiChat = $('#ph-chat');
    var aiTyping = $('#ph-chat-typing');
    var aiSuggest = $('#ph-ai-suggest');

    function scrollChat() {
        window.scrollTo(0, Math.max(document.body.scrollHeight, document.documentElement.scrollHeight));
    }
    function appendBubble(role, text) {
        if (!aiChat) return;
        var wrap = document.createElement('div');
        wrap.className = 'ph-bubble ' + (role === 'user' ? 'is-user' : 'is-ai');
        if (role !== 'user') {
            var mark = document.createElement('span');
            mark.className = 'ph-bubble-mark';
            mark.textContent = '枕';
            wrap.appendChild(mark);
        }
        var body = document.createElement('div');
        body.className = 'ph-bubble-body';
        var p = document.createElement('p');
        p.textContent = text;
        body.appendChild(p);
        wrap.appendChild(body);
        aiChat.appendChild(wrap);
        scrollChat();
    }
    function sendAi(message) {
        if (!aiForm || !message) return;
        appendBubble('user', message);
        if (aiInput) { aiInput.value = ''; aiInput.style.height = '44px'; }
        if (aiSuggest) aiSuggest.style.display = 'none';
        if (aiTyping) aiTyping.hidden = false;
        var submit = $('button[type="submit"]', aiForm);
        if (submit) submit.disabled = true;
        scrollChat();
        fetch((PHONE.root || '/') + 'index.php?r=api&action=ai', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ _csrf: PHONE.csrf || '', message: message })
        }).then(function (res) {
            return res.json().catch(function () { return { ok: false, error: '服务返回异常' }; });
        }).then(function (data) {
            if (aiTyping) aiTyping.hidden = true;
            if (submit) submit.disabled = false;
            if (data && data.ok) {
                appendBubble('ai', data.reply || '');
                if (data.reload) toast('账目已更新，页面数据会在刷新后同步');
            } else {
                appendBubble('ai', (data && data.error) ? data.error : 'AI 暂时没有回应，请稍后再试。');
            }
        }).catch(function () {
            if (aiTyping) aiTyping.hidden = true;
            if (submit) submit.disabled = false;
            appendBubble('ai', '网络连接失败，请检查网络后再试。');
        });
    }
    if (aiForm) {
        aiForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var message = (aiInput && aiInput.value || '').trim();
            if (!message) return;
            sendAi(message);
        });
        if (aiInput) {
            aiInput.addEventListener('input', function () {
                aiInput.style.height = '44px';
                aiInput.style.height = Math.min(112, Math.max(44, aiInput.scrollHeight)) + 'px';
            });
            aiInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                    e.preventDefault();
                    aiForm.requestSubmit();
                }
            });
        }
    }
    if (aiSuggest) {
        $$('[data-ai-suggestion]', aiSuggest).forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (aiInput) aiInput.value = btn.getAttribute('data-ai-suggestion') || '';
                if (aiForm) aiForm.requestSubmit();
            });
        });
    }

    /* ---------- 键盘 Esc 关闭弹层 ---------- */
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeSheets();
            closePreview();
        }
    });
})();
