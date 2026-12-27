/* ============================================================
   枕梦记账 PILLOWDREAM Ledger · 交互脚本
   ========================================================== */
(function () {
    'use strict';

    const $ = (sel, root) => (root || document).querySelector(sel);
    const $$ = (sel, root) => Array.prototype.slice.call((root || document).querySelectorAll(sel));

    function toast(msg, type) {
        const wrap = $('#toastWrap');
        if (!wrap) return;
        const div = document.createElement('div');
        div.className = 'toast';
        if (type === 'err') div.style.background = '#8f1d16';
        div.textContent = msg;
        wrap.appendChild(div);
        setTimeout(() => {
            div.style.transition = 'opacity .3s, transform .3s';
            div.style.opacity = '0';
            div.style.transform = 'translateY(6px)';
            setTimeout(() => div.remove(), 320);
        }, 2600);
    }
    window.toast = toast;

    /* ---------------- 抽屉 ---------------- */
    const sidebar = $('#sidebar');
    const mask = $('.sidebar-mask');
    function openDrawer() {
        sidebar && sidebar.classList.add('is-open');
        mask && mask.classList.add('is-open');
    }
    function closeDrawer() {
        sidebar && sidebar.classList.remove('is-open');
        mask && mask.classList.remove('is-open');
    }
    $$('[data-open-drawer]').forEach(b => b.addEventListener('click', openDrawer));
    $$('[data-close-drawer]').forEach(b => b.addEventListener('click', closeDrawer));

    /* ---------------- 主题 ---------------- */
    const themeBtn = $('[data-theme-toggle]');
    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            const root = document.documentElement;
            const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
            root.dataset.theme = next;
            try { localStorage.setItem('ink_theme', next); } catch (e) {}
            fetch('index.php?r=api&action=theme', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'theme=' + encodeURIComponent(next) + '&_csrf=' + encodeURIComponent(window.INK.csrf)
            }).catch(function () {});
        });
    }

    /* ---------------- 通用弹窗 ---------------- */
    $$('[data-dialog]').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
            if (btn.tagName === 'A') ev.preventDefault();
            const dlg = document.getElementById(btn.dataset.dialog);
            if (dlg) dlg.showModal();
        });
    });
    $$('[data-close-sheet]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const dlg = btn.closest('dialog');
            dlg && dlg.close();
        });
    });
    $$('dialog.sheet').forEach(function (dlg) {
        dlg.addEventListener('click', function (ev) {
            if (ev.target === dlg) dlg.close();
        });
    });

    /* ---------------- 记一笔 ---------------- */
    const quick = $('#quickAdd');
    if (quick) {
        const form = quick.querySelector('form');
        const catSelect = quick.querySelector('[name="category_id"]');
        const catField = quick.querySelector('[data-category-field]');
        const toField = quick.querySelector('[data-to-account]');
        const feeField = quick.querySelector('[data-fee-field]');
        const catOptions = catSelect ? Array.prototype.slice.call(catSelect.options) : [];

        function syncType() {
            const checked = quick.querySelector('input[name="type"]:checked');
            const type = checked ? checked.value : 'expense';
            if (catSelect) {
                const prev = catSelect.value;
                catSelect.innerHTML = '';
                let has = false;
                catOptions.forEach(function (opt) {
                    if ((opt.dataset.type || type) === type) {
                        catSelect.appendChild(opt);
                        if (opt.value === prev) has = true;
                    }
                });
                if (!has && catSelect.options.length) catSelect.selectedIndex = 0;
                catField.hidden = type === 'transfer';
            }
            toField.hidden = type !== 'transfer';
            feeField.hidden = type !== 'transfer';
        }
        $$('input[name="type"]', quick).forEach(function (r) { r.addEventListener('change', syncType); });
        syncType();

        $$('[data-quick-add]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                form.reset();
                const now = new Date();
                const pad = n => String(n).padStart(2, '0');
                const dt = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate()) + 'T' + pad(now.getHours()) + ':' + pad(now.getMinutes());
                const dtInput = form.querySelector('[name="occurred_at"]');
                if (dtInput) dtInput.value = dt;
                syncType();
                quick.showModal();
                setTimeout(function () {
                    const amt = form.querySelector('[name="amount"]');
                    amt && amt.focus();
                }, 120);
            });
        });

        form.addEventListener('submit', function () {
            const btn = form.querySelector('button[type="submit"]');
            if (btn) { btn.disabled = true; btn.textContent = '保存中…'; }
        });
    }

    /* ---------------- 删除确认 ---------------- */
    $$('[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!window.confirm(form.dataset.confirm || '确定删除吗？此操作不可撤销。')) {
                ev.preventDefault();
            }
        });
    });

    /* ---------------- 表单防重复提交 ---------------- */
    $$('form[data-once]').forEach(function (form) {
        form.addEventListener('submit', function () {
            const btn = form.querySelector('[type="submit"]');
            if (btn) { setTimeout(function () { btn.disabled = true; }, 10); }
        });
    });

    /* ---------------- 仪表盘拖拽排序 ---------------- */
    const dash = $('.dash[data-sortable]');
    if (dash) {
        let dragEl = null;
        $$('.dash-card', dash).forEach(function (card) {
            card.setAttribute('draggable', 'true');
            card.addEventListener('dragstart', function (ev) {
                if (!document.body.classList.contains('is-editing')) { ev.preventDefault(); return; }
                dragEl = card;
                card.classList.add('is-dragging');
                ev.dataTransfer.effectAllowed = 'move';
            });
            card.addEventListener('dragend', function () {
                card.classList.remove('is-dragging');
                dragEl = null;
                saveLayout();
            });
            card.addEventListener('dragover', function (ev) {
                if (!dragEl || dragEl === card) return;
                ev.preventDefault();
                const rect = card.getBoundingClientRect();
                const after = (ev.clientY - rect.top) > rect.height / 2;
                dash.insertBefore(dragEl, after ? card.nextSibling : card);
            });
        });

        function saveLayout() {
            const order = $$('.dash-card', dash).map(function (c) { return c.dataset.card; });
            fetch('index.php?r=api&action=dashboard_order', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({order: order, _csrf: window.INK.csrf})
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res && res.ok) toast('布局已保存');
            }).catch(function () { toast('布局保存失败', 'err'); });
        }

        $$('[data-dash-edit]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.body.classList.toggle('is-editing');
                const on = document.body.classList.contains('is-editing');
                btn.textContent = on ? '完成' : '自定义';
                const touch = window.matchMedia && window.matchMedia('(hover: none)').matches;
                toast(on ? (touch ? '点「卡片」，用 ↑↓ 调整顺序' : '拖动卡片调整顺序，完成后点「完成」') : '布局已锁定');
            });
        });
    }

    /* ---------------- 仪表盘卡片配置 ---------------- */
    const dashCfgForm = $('#dashConfigForm');
    if (dashCfgForm) {
        dashCfgForm.addEventListener('click', function (ev) {
            const btn = ev.target.closest('[data-move]');
            if (!btn) return;
            const row = btn.closest('[data-card-row]');
            if (!row) return;
            if (btn.dataset.move === 'up' && row.previousElementSibling) {
                row.parentNode.insertBefore(row, row.previousElementSibling);
            } else if (btn.dataset.move === 'down' && row.nextElementSibling) {
                row.parentNode.insertBefore(row.nextElementSibling, row);
            }
        });

        dashCfgForm.addEventListener('submit', function (ev) {
            ev.preventDefault();
            const cards = $$('[data-card-row]', dashCfgForm).map(function (row) {
                return {
                    key: row.dataset.cardRow,
                    show: row.querySelector('input[type="checkbox"]').checked,
                    width: parseInt(row.querySelector('select').value, 10)
                };
            });
            fetch('index.php?r=api&action=dashboard_config', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({cards: cards, _csrf: window.INK.csrf})
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res && res.ok) {
                    toast('卡片设置已保存');
                    location.reload();
                } else {
                    toast((res && res.error) || '保存失败', 'err');
                }
            }).catch(function () { toast('保存失败', 'err'); });
        });
    }

    /* ---------------- AI 对话 ---------------- */
    const chat = $('#aiChat');
    if (chat) {
        const list = $('#aiMessages');
        const form = $('#aiForm');
        const input = $('#aiInput');
        const sendBtn = $('#aiSend');

        function scrollBottom() {
            list.scrollTop = list.scrollHeight;
        }
        scrollBottom();

        function escapeHtml(s) {
            return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        function renderLite(text) {
            const lines = String(text).split('\n');
            let html = '';
            let table = [];
            let inList = false;

            function flushTable() {
                if (!table.length) return;
                const rows = table.filter(function (line) {
                    const cells = line.replace(/^\||\|$/g, '').split('|').map(function (c) { return c.trim(); });
                    return !cells.every(function (c) { return /^:?-{2,}:?$/.test(c); });
                });
                html += '<table>';
                rows.forEach(function (line, idx) {
                    const cells = line.replace(/^\||\|$/g, '').split('|').map(function (c) { return c.trim(); });
                    html += '<tr>' + cells.map(function (c) {
                        const tag = idx === 0 ? 'th' : 'td';
                        return '<' + tag + '>' + inline(c) + '</' + tag + '>';
                    }).join('') + '</tr>';
                });
                html += '</table>';
                table = [];
            }
            function inline(s) {
                return escapeHtml(s)
                    .replace(/\[([^\]]+)\]\((index\.php[^)\s]*|https?:\/\/[^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>')
                    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
                    .replace(/`([^`]+)`/g, '<code>$1</code>');
            }

            lines.forEach(function (line) {
                const trimmed = line.trim();
                if (/^\|.*\|$/.test(trimmed)) {
                    if (inList) { html += '</ul>'; inList = false; }
                    table.push(trimmed);
                    return;
                }
                flushTable();
                if (/^[-•]\s+/.test(trimmed)) {
                    if (!inList) { html += '<ul>'; inList = true; }
                    html += '<li>' + inline(trimmed.replace(/^[-•]\s+/, '')) + '</li>';
                    return;
                }
                if (inList) { html += '</ul>'; inList = false; }
                if (trimmed === '') { html += '<br>'; return; }
                html += '<div>' + inline(trimmed) + '</div>';
            });
            flushTable();
            if (inList) html += '</ul>';
            return html;
        }

        function addMessage(role, text) {
            const wrap = document.createElement('div');
            wrap.className = 'ai-msg ' + role;
            const who = document.createElement('div');
            who.className = 'who';
            who.textContent = role === 'user' ? '我' : 'AI';
            const bubble = document.createElement('div');
            bubble.className = 'bubble';
            if (role === 'user') {
                bubble.textContent = text;
            } else {
                bubble.innerHTML = renderLite(text);
            }
            wrap.appendChild(who);
            wrap.appendChild(bubble);
            list.appendChild(wrap);
            scrollBottom();
            return bubble;
        }

        function typing() {
            const wrap = document.createElement('div');
            wrap.className = 'ai-msg assistant';
            wrap.id = 'aiTyping';
            wrap.innerHTML = '<div class="who">AI</div><div class="bubble"><span class="ai-typing"><i></i><i></i><i></i></span></div>';
            list.appendChild(wrap);
            scrollBottom();
        }

        function ask(text) {
            if (!text.trim()) return;
            addMessage('user', text);
            input.value = '';
            input.style.height = 'auto';
            sendBtn.disabled = true;
            typing();

            fetch('index.php?r=api&action=ai', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({message: text, _csrf: window.INK.csrf})
            }).then(function (r) { return r.json(); }).then(function (res) {
                const t = document.getElementById('aiTyping');
                t && t.remove();
                if (res && res.ok) {
                    addMessage('assistant', res.reply || '（没有返回内容）');
                    if (res.reload) {
                        toast('账目已更新，正在刷新…');
                        setTimeout(function () { location.reload(); }, 1400);
                    }
                } else {
                    addMessage('assistant', '⚠️ ' + (res && res.error ? res.error : 'AI 暂时无法响应，请稍后再试。'));
                }
            }).catch(function () {
                const t = document.getElementById('aiTyping');
                t && t.remove();
                addMessage('assistant', '⚠️ 网络异常，请检查服务器是否能访问 DeepSeek API。');
            }).finally(function () {
                sendBtn.disabled = false;
                input.focus();
            });
        }

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            ask(input.value);
        });
        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) {
                ev.preventDefault();
                ask(input.value);
            }
        });
        input.addEventListener('input', function () {
            input.style.height = 'auto';
            input.style.height = Math.min(140, input.scrollHeight) + 'px';
        });
        $$('[data-ai-suggest]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                ask(chip.dataset.aiSuggest);
            });
        });

        if (chat.dataset.greeting === '1') {
            setTimeout(function () {
                addMessage('assistant', '你好，我是你的财务助手。可以问我「这个月花了多少」，也可以直接说「记一笔：午饭 28 元，微信」，或让我「导出本月流水表格」。');
            }, 300);
        }
    }

    /* ---------------- 复制 ---------------- */
    $$('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const text = btn.dataset.copy;
            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(function () { toast('已复制'); });
            }
        });
    });

    /* ---------------- 文件选择 ---------------- */
    function syncFileField(input) {
        const field = input.closest('.file-field');
        if (!field) return;
        const label = field.querySelector('[data-file-name]');
        if (!label) return;
        const files = input.files ? Array.from(input.files) : [];
        if (!files.length) {
            label.textContent = '未选择文件';
            field.classList.remove('has-file');
        } else if (files.length === 1) {
            label.textContent = files[0].name;
            field.classList.add('has-file');
        } else {
            label.textContent = '已选择 ' + files.length + ' 个文件';
            field.classList.add('has-file');
        }
    }
    document.addEventListener('change', function (e) {
        if (e.target && e.target.matches('.file-field input[type="file"]')) syncFileField(e.target);
    });
    document.addEventListener('reset', function (e) {
        $$('.file-field input[type="file"]', e.target).forEach(function (input) {
            setTimeout(function () { syncFileField(input); }, 0);
        });
    });

    /* ---------------- 凭据预览 ---------------- */
    const previewDlg = $('#previewDialog');
    if (previewDlg) {
        const previewBody = $('[data-preview-body]', previewDlg);
        const previewTitle = $('[data-preview-title]', previewDlg);
        const previewMeta = $('[data-preview-meta]', previewDlg);
        const previewDownload = $('[data-preview-download]', previewDlg);

        function closePreview() {
            previewDlg.close();
            if (previewBody) previewBody.innerHTML = '';
        }
        $$('[data-preview-url]').forEach(function (el) {
            el.addEventListener('click', function (ev) {
                ev.preventDefault();
                const url = el.dataset.previewUrl;
                if (!url) return;
                const type = el.dataset.previewType === 'image' ? 'image' : 'pdf';
                const name = el.dataset.previewName || '凭据';
                previewTitle.textContent = name;
                previewMeta.textContent = type === 'image' ? '图片凭据' : 'PDF 凭据';
                previewDownload.href = el.dataset.previewDownload || url;
                previewBody.innerHTML = '';
                if (type === 'image') {
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = name;
                    previewBody.appendChild(img);
                } else {
                    const frame = document.createElement('iframe');
                    frame.src = url;
                    frame.title = name;
                    previewBody.appendChild(frame);
                }
                previewDlg.showModal();
            });
        });
        $$('[data-close-preview]', previewDlg).forEach(function (b) {
            b.addEventListener('click', closePreview);
        });
        previewDlg.addEventListener('click', function (ev) {
            if (ev.target === previewDlg) closePreview();
        });
        previewDlg.addEventListener('close', function () {
            if (previewBody) previewBody.innerHTML = '';
        });
    }

    /* ---------------- 记账先上传凭据，再保存账目 ---------------- */
    const progressBox = $('#txProgress');
    const tpTitle = progressBox ? $('[data-tp-title]', progressBox) : null;
    const tpStep = progressBox ? $('[data-tp-step]', progressBox) : null;
    const tpBar = progressBox ? $('[data-tp-bar]', progressBox) : null;
    const tpHint = progressBox ? $('[data-tp-hint]', progressBox) : null;

    function showProgress(title, step, hint, percent, isError) {
        if (!progressBox) return;
        progressBox.hidden = false;
        progressBox.classList.toggle('is-error', !!isError);
        if (tpTitle) tpTitle.textContent = title;
        if (tpStep) tpStep.textContent = step;
        if (tpHint) tpHint.textContent = hint || '';
        if (tpBar) tpBar.style.width = Math.max(4, Math.min(100, percent || 0)) + '%';
    }
    function hideProgress(delay) {
        if (!progressBox) return;
        setTimeout(function () { progressBox.hidden = true; }, delay || 0);
    }

    $$('form[data-tx-form]').forEach(function (form) {
        const fileInput = form.querySelector('input[type="file"][name="attachments[]"]');
        const submitBtn0 = form.querySelector('button[type="submit"]');
        if (submitBtn0 && !submitBtn0.dataset.originalText) submitBtn0.dataset.originalText = submitBtn0.textContent;
        form.addEventListener('submit', function (ev) {
            if (form.dataset.uploading === '1') return;
            if (form.querySelector('input[name="upload_token"]')) return;

            const submitBtn = form.querySelector('button[type="submit"]');
            const oldText = submitBtn ? (submitBtn.dataset.originalText || submitBtn.textContent) : '';
            const files = fileInput && fileInput.files ? Array.from(fileInput.files) : [];

            function restore() {
                form.dataset.uploading = '0';
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = oldText;
                }
            }

            ev.preventDefault();
            form.dataset.uploading = '1';

            // 没有附件：仍然显示进度，立即提交，避免用户以为没反应
            if (!files.length) {
                showProgress('正在保存账目', '第 2 步 / 共 2 步', '正在写入流水与余额…', 88);
                setTimeout(function () { form.submit(); }, 60);
                return;
            }

            const fd = new FormData();
            fd.append('_csrf', window.INK.csrf || '');
            const txInput = form.querySelector('input[name="transaction_id"]');
            if (txInput) fd.append('transaction_id', txInput.value);
            files.forEach(function (f) { fd.append('attachments[]', f, f.name); });

            showProgress('正在上传凭据', '第 1 步 / 共 2 步', files.length + ' 个文件 · 准备上传', 6);
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = '上传中…';
            }

            const xhr = new XMLHttpRequest();
            xhr.open('POST', window.INK.uploadUrl || 'index.php?r=attachment_upload', true);
            xhr.timeout = 180000;
            xhr.upload.onprogress = function (e) {
                if (!e.lengthComputable) return;
                const pct = Math.round(e.loaded / e.total * 100);
                showProgress('正在上传凭据', '第 1 步 / 共 2 步', files.length + ' 个文件 · ' + pct + '%', Math.max(8, pct * 0.85));
            };
            xhr.onload = function () {
                let data = null;
                try { data = JSON.parse(xhr.responseText); } catch (e) {}
                if (!data || !data.ok) {
                    const msg = (data && data.error) ? data.error : '凭据上传失败（HTTP ' + xhr.status + '）';
                    showProgress('凭据上传失败', '第 1 步 / 共 2 步', msg, 100, true);
                    hideProgress(6500);
                    restore();
                    toast(msg, 'err');
                    return;
                }
                const token = document.createElement('input');
                token.type = 'hidden';
                token.name = 'upload_token';
                token.value = data.token;
                form.appendChild(token);
                if (fileInput) fileInput.disabled = true;
                if (submitBtn) submitBtn.textContent = '保存中…';
                showProgress('凭据已上传，正在保存账目', '第 2 步 / 共 2 步', data.count + ' 份凭据已就绪 · 正在写入流水…', 94);
                setTimeout(function () { form.submit(); }, 120);
            };
            xhr.onerror = function () {
                showProgress('上传中断', '第 1 步 / 共 2 步', '网络连接失败，请检查后重试', 100, true);
                hideProgress(6500);
                restore();
                toast('凭据上传失败，请重试', 'err');
            };
            xhr.ontimeout = function () {
                showProgress('上传超时', '第 1 步 / 共 2 步', '文件较大或网络较慢，请重试', 100, true);
                hideProgress(6500);
                restore();
            };
            xhr.send(fd);
        });
    });

    /* ---------------- 发消息：接收范围 ---------------- */
    const msgScope = $('[data-msg-scope]');
    const msgOne = $('[data-msg-one]');
    if (msgScope && msgOne) {
        const syncScope = function () {
            msgOne.hidden = msgScope.value !== 'one';
        };
        msgScope.addEventListener('change', syncScope);
        syncScope();
    }

    /* ---------------- PWA ---------------- */
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            const base = window.INK.base || '/';
            navigator.serviceWorker.register(base + 'sw.js').catch(function () {});
        });
    }
})();
