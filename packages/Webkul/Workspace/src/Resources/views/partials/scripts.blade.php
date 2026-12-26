<script>
(function () {
    'use strict';

    const config = {
        csrf: document.querySelector('meta[name="csrf-token"]').content,
        loginUrl: @json(route('admin.session.create')),
        currency: @json(core()->currencySymbol(config('app.currency'))),
        searchUrl: @json(route('admin.workspace.search')),
        smartViewUrl: @json(route('admin.workspace.smart_views.store')),
        notificationsUrl: @json(route('admin.workspace.notifications.index')),
        notificationsCountUrl: @json(route('admin.workspace.notifications.count')),
        notificationsReadAllUrl: @json(route('admin.workspace.notifications.read_all')),
        messages: {
            sessionExpired: @json(trans('workspace::app.common.session-expired')),
            signInAgain: @json(trans('workspace::app.common.sign-in-again')),
            bulkResult: @json(trans('workspace::app.focus.bulk-result', ['done' => '__DONE__', 'failed' => '__FAILED__'])),
            noNotifications: @json(trans('workspace::app.notifications.empty')),
            copied: @json(trans('workspace::app.common.copied')),
            working: @json(trans('workspace::app.common.loading')),
            error: @json(trans('workspace::app.common.something-wrong')),
            noResults: @json(trans('workspace::app.common.no-results')),
            selected: @json(trans('workspace::app.common.selected', ['count' => '__COUNT__'])),
        },
    };

    const ws = window.ws = {};

    /* ---------- Requests & toasts ---------- */
    ws.toast = function (message, isError) {
        let holder = document.querySelector('.ws-toasts');

        if (! holder) {
            holder = document.createElement('div');
            holder.className = 'ws-toasts';
            document.body.appendChild(holder);
        }

        const toast = document.createElement('div');
        toast.className = 'ws-toast' + (isError ? ' is-error' : '');
        toast.setAttribute('role', isError ? 'alert' : 'status');
        toast.textContent = message;
        holder.appendChild(toast);

        setTimeout(() => toast.remove(), 3500);
    };

    ws.request = async function (method, url, body) {
        const response = await fetch(url, {
            method: method,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': config.csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: body ? JSON.stringify(body) : undefined,
        });

        if (response.redirected && new URL(response.url).pathname === new URL(config.loginUrl).pathname) {
            const error = new Error(config.messages.sessionExpired);
            error.data = { login_url: config.loginUrl };
            throw error;
        }

        let data = {};

        try { data = await response.json(); } catch (e) { /* empty body */ }

        if (! response.ok) {
            const firstError = data.errors ? Object.values(data.errors)[0][0] : null;

            const error = new Error(firstError || data.message || config.messages.error);

            if (response.status === 419) { error.message = config.messages.sessionExpired; data.login_url = config.loginUrl; }
            error.data = data;

            throw error;
        }

        return data;
    };

    ws.money = function (value) {
        value = Number(value) || 0;

        const abs = Math.abs(value);

        if (abs >= 1e6) return config.currency + (value / 1e6).toFixed(1).replace(/\.0$/, '') + 'M';
        if (abs >= 1e4) return config.currency + (value / 1e3).toFixed(1).replace(/\.0$/, '') + 'K';

        return config.currency + value.toLocaleString(undefined, { maximumFractionDigits: 0 });
    };

    /* ---------- Menus ---------- */
    document.addEventListener('click', function (event) {
        const toggle = event.target.closest('[data-ws-menu-toggle]');

        document.querySelectorAll('.ws-menu.is-open').forEach(function (menu) {
            if (! menu.contains(event.target) || event.target.closest('.ws-menu-item')) {
                menu.classList.remove('is-open');
            }
        });

        if (toggle) {
            event.preventDefault();
            toggle.closest('.ws-menu').classList.toggle('is-open');
        }
    });

    /* ---------- Modals ---------- */
    let modalOpener = null;

    ws.openModal = function (id) {
        const modal = document.getElementById(id);

        if (! modal) return;

        modalOpener = document.activeElement;
        modal.hidden = false;
        const dialog = modal.querySelector('[role=dialog], form, .ws-modal, .ws-palette');
        if (dialog) {
            dialog.setAttribute('role', 'dialog');
            dialog.setAttribute('aria-modal', 'true');
        }

        const focusable = modal.querySelector('[autofocus], input:not([type=hidden]), textarea, select');

        if (focusable) focusable.focus();
    };

    ws.closeModals = function () {
        clearTimeout(searchTimer);
        searchVersion++;
        document.querySelectorAll('.ws-modal-backdrop').forEach(function (modal) {
            if (modal.contains(document.activeElement)) document.activeElement.blur();

            modal.hidden = true;
        });
        if (modalOpener && modalOpener.isConnected) modalOpener.focus();
    };

    // Text box: saved texts fill the message; the counter shows how many SMS segments the carrier will bill.
    const wsSmsCount = function (box) {
        const out = box.form && box.form.querySelector('[data-ws-sms-count]');
        if (!out) return;
        const text = box.value;
        const gsm = /^[@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'()*+,\-.\/0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà^{}\\\[~\]|€]*$/.test(text);
        const one = gsm ? 160 : 70, many = gsm ? 153 : 67;
        const parts = text.length <= one ? (text.length ? 1 : 0) : Math.ceil(text.length / many);
        out.textContent = text.length + ' characters · ' + parts + ' text' + (parts === 1 ? '' : 's') + (gsm ? '' : ' (emoji or special characters use shorter texts)');
    };
    document.addEventListener('input', function (event) { if (event.target.matches && event.target.matches('[data-ws-sms-body]')) wsSmsCount(event.target); });
    document.addEventListener('click', function (event) {
        const chip = event.target.closest('[data-ws-sms-template]');
        if (!chip) return;
        const box = chip.closest('form').querySelector('[data-ws-sms-body]');
        if (box) { box.value = chip.dataset.wsSmsTemplate; box.focus(); wsSmsCount(box); }
    });

    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-ws-open]');

        if (opener) {
            event.preventDefault();
            ws.openModal(opener.dataset.wsOpen);

            return;
        }

        if (event.target.closest('[data-ws-close]') || event.target.classList.contains('ws-modal-backdrop')) {
            ws.closeModals();
        }
    });

    /* ---------- Forms posted over fetch ---------- */
    document.addEventListener('submit', async function (event) {
        const form = event.target.closest('form[data-ws-ajax]');

        if (! form) return;

        event.preventDefault();

        if (form.dataset.wsConfirm && ! window.confirm(form.dataset.wsConfirm)) return;

        const button = form.querySelector('[type=submit]');

        if (button) button.disabled = true;

        const body = {};

        new FormData(form).forEach(function (value, key) {
            if (key === '_token' || key === '_method') return;
            body[key] = value;
        });

        form.querySelectorAll('.ws-error').forEach((node) => node.remove());

        try {
            const data = await ws.request((form.querySelector('[name=_method]') || {}).value || form.method || 'POST', form.action, body);

            if (data.redirect || data.url) {
                window.location.href = data.redirect || data.url;

                return;
            }

            sessionStorage.setItem('ws-toast', data.message || '');
            window.location.reload();
        } catch (error) {
            if (error.data && error.data.errors) {
                Object.entries(error.data.errors).forEach(function ([key, messages]) {
                    const input = form.querySelector('[name="' + key + '"]');

                    if (input) {
                        const node = document.createElement('div');
                        node.className = 'ws-error';
                        node.textContent = messages[0];
                        input.insertAdjacentElement('afterend', node);
                    }
                });
            }

            if (error.data && error.data.login_url) {
                const node = document.createElement('div');
                node.className = 'ws-error';
                node.setAttribute('role', 'alert');
                node.textContent = error.message + ' ';
                const link = document.createElement('a');
                link.href = config.loginUrl;
                link.className = 'ws-link';
                link.textContent = config.messages.signInAgain;
                node.append(link);
                (form.querySelector('.ws-modal-body') || form).append(node);
            }

            ws.toast(error.message, true);
        } finally {
            if (button) button.disabled = false;
        }
    });

    const pendingToast = sessionStorage.getItem('ws-toast');

    if (pendingToast) {
        sessionStorage.removeItem('ws-toast');
        ws.toast(pendingToast);
    }

    /* Filter forms submit themselves on change. */
    document.addEventListener('change', function (event) {
        const form = event.target.closest('form[data-ws-autosubmit]');

        if (form && event.target.name && !event.target.hasAttribute('data-ws-defer')) form.requestSubmit ? form.requestSubmit() : form.submit();
    });

    /* ---------- Sidebar collapse ---------- */
    document.querySelectorAll('[data-ws-collapse]').forEach(function (button) {
        button.addEventListener('click', function () {
            document.body.classList.toggle('ws-collapsed');
            localStorage.setItem('ws-collapsed', document.body.classList.contains('ws-collapsed') ? '1' : '0');
        });
    });

    /* ---------- Search palette ---------- */
    const palette = document.getElementById('ws-search');
    const paletteInput = palette ? palette.querySelector('input') : null;
    const paletteResults = palette ? palette.querySelector('.ws-palette-results') : null;
    let searchTimer = null;
    let searchVersion = 0;
    let activeIndex = 0;

    function renderResults(items) {
        activeIndex = 0;

        if (! items.length) {
            paletteResults.innerHTML = '<div class="ws-palette-empty">' + config.messages.noResults + '</div>';

            return;
        }

        paletteResults.innerHTML = '';

        items.forEach(function (item, index) {
            const link = document.createElement('a');
            link.className = 'ws-palette-result' + (index === 0 ? ' is-active' : '');
            link.href = item.url;

            const text = document.createElement('div');
            const title = document.createElement('div');
            title.className = 'ws-strong';
            title.textContent = item.title;
            text.appendChild(title);

            if (item.subtitle) {
                const subtitle = document.createElement('div');
                subtitle.className = 'ws-muted';
                subtitle.textContent = item.subtitle;
                text.appendChild(subtitle);
            }

            const tag = document.createElement('span');
            tag.className = 'ws-tag';
            tag.textContent = item.type;

            link.appendChild(text);
            link.appendChild(tag);
            paletteResults.appendChild(link);
        });
    }

    ws.openSearch = function () {
        if (! palette) return;

        ws.openModal('ws-search');
        clearTimeout(searchTimer);
        searchVersion++;
        paletteInput.value = '';
        paletteResults.innerHTML = '';
        paletteInput.focus();
    };

    if (palette) {
        paletteInput.addEventListener('input', function () {
            clearTimeout(searchTimer);
            const version = ++searchVersion;
            paletteResults.innerHTML = '';

            const term = paletteInput.value.trim();

            if (term.length < 2) {
                paletteResults.innerHTML = '';

                return;
            }

            searchTimer = setTimeout(async function () {
                try {
                    const data = await ws.request('GET', config.searchUrl + '?q=' + encodeURIComponent(term));

                    if (version === searchVersion && ! palette.hidden) renderResults(data.data || []);
                } catch (error) {
                    if (version === searchVersion && ! palette.hidden) ws.toast(error.message, true);
                }
            }, 180);
        });

        paletteInput.addEventListener('keydown', function (event) {
            const results = paletteResults.querySelectorAll('.ws-palette-result');

            if (! results.length) return;

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                results[activeIndex].classList.remove('is-active');
                activeIndex = (activeIndex + (event.key === 'ArrowDown' ? 1 : -1) + results.length) % results.length;
                results[activeIndex].classList.add('is-active');
                results[activeIndex].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter') {
                event.preventDefault();
                window.location.href = results[activeIndex].href;
            }
        });
    }

    document.querySelectorAll('[data-ws-search]').forEach((button) => button.addEventListener('click', ws.openSearch));

    /* ---------- Keyboard ---------- */
    function isTyping(target) {
        return target.closest('input, textarea, select, [contenteditable]');
    }

    let goPending = false;
    let goTimer = null;

    document.addEventListener('keydown', function (event) {
        if (document.querySelector('.cw-more-panel:not([hidden])')) return;

        if (event.key === 'Escape') {
            ws.closeModals();
            document.querySelectorAll('.ws-menu.is-open').forEach((menu) => menu.classList.remove('is-open'));

            return;
        }

        if ((event.key === 'k' && (event.metaKey || event.ctrlKey)) || (event.key === '/' && ! isTyping(event.target))) {
            if (document.querySelector('.ws-modal-backdrop:not([hidden]):not(#ws-search)')) return;
            event.preventDefault();
            ws.openSearch();

            return;
        }

        const openModal = document.querySelector('.ws-modal-backdrop:not([hidden])');

        if (openModal) {
            if (event.key === 'Tab') {
                const fields = Array.from(openModal.querySelectorAll('a[href], button:not([disabled]), input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex="0"]')).filter((node) => node.getClientRects().length);
                const first = fields[0];
                const last = fields[fields.length - 1];
                if (fields.length && (event.shiftKey ? document.activeElement === first : document.activeElement === last)) {
                    event.preventDefault();
                    (event.shiftKey ? last : first).focus();
                }
            }
            return;
        }

        if (isTyping(event.target) || event.ctrlKey || event.metaKey || event.altKey) return;

        /* ? shows the shortcuts; g then a letter goes to a page. */
        if (event.key === '?') {
            event.preventDefault();
            ws.openModal('ws-shortcuts');

            return;
        }
        if (goPending) {
            goPending = false;
            const sheet = document.querySelector('#ws-shortcuts');
            const target = sheet ? (JSON.parse(sheet.dataset.wsGo || '{}')[event.key.toLowerCase()]) : null;
            if (target) {
                event.preventDefault();
                window.location.href = target;

                return;
            }
        }
        if (event.key === 'g' && ! event.shiftKey) {
            goPending = true;
            clearTimeout(goTimer);
            goTimer = setTimeout(() => { goPending = false; }, 1200);

            return;
        }

        /* Inbox navigation: j / k to move, e to mark done, Enter to open. */
        const rows = Array.from(document.querySelectorAll('.ws-row[data-ws-item]'));

        if (! rows.length) return;

        let current = rows.findIndex((row) => row.classList.contains('is-selected'));

        if (event.key === 'j' || event.key === 'k') {
            if (current >= 0) rows[current].classList.remove('is-selected');
            current = event.key === 'j' ? Math.min(rows.length - 1, current + 1) : Math.max(0, current - 1);
            rows[current].classList.add('is-selected');
            rows[current].scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'e' && current >= 0) {
            const done = rows[current].querySelector('[data-ws-done]');

            if (done) done.click();
        } else if (event.key === 'Enter' && current >= 0) {
            const link = rows[current].querySelector('[data-ws-primary-link]');

            if (link) window.location.href = link.href;
        }
    });

    /* ---------- Inbox actions ---------- */
    let inboxCountsTimer = null;
    let inboxCountsVersion = 0;

    function refreshInboxCounts() {
        if (! document.querySelector('.ws-focus')) return;
        clearTimeout(inboxCountsTimer);
        const version = ++inboxCountsVersion;
        inboxCountsTimer = setTimeout(async function () {
            try {
                const response = await fetch(window.location.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } });
                if (! response.ok || version !== inboxCountsVersion) return;
                const html = new DOMParser().parseFromString(await response.text(), 'text/html');
                if (version !== inboxCountsVersion) return;
                const focus = html.querySelector('.ws-focus');
                if (focus) document.querySelector('.ws-focus').innerHTML = focus.innerHTML;
                html.querySelectorAll('.ws-tabs .ws-tab-count').forEach(function (count, index) {
                    const target = document.querySelectorAll('.ws-tabs .ws-tab-count')[index];
                    if (target) target.textContent = count.textContent;
                });
            } catch (error) { /* Keep the current view usable if a background refresh fails. */ }
        }, 350);
    }

    function removeRow(row) {
        const next = row.nextElementSibling;
        const wasSelected = row.classList.contains('is-selected');

        row.classList.add('is-leaving');

        setTimeout(function () {
            row.remove();
            refreshSelection();
            refreshInboxCounts();

            if (wasSelected && next && next.matches('.ws-row[data-ws-item]')) next.classList.add('is-selected');

            const tabCount = document.querySelector('.ws-tab.is-active .ws-tab-count');

            if (tabCount && /^\d+$/.test(tabCount.textContent.trim())) {
                tabCount.textContent = Math.max(0, parseInt(tabCount.textContent, 10) - 1);
            }

            if (! document.querySelector('.ws-row[data-ws-item]')) {
                const empty = document.getElementById('ws-inbox-empty');

                if (empty) empty.hidden = false;
            }
        }, 250);
    }

    document.addEventListener('click', async function (event) {
        const done = event.target.closest('[data-ws-done]');

        if (done) {
            event.preventDefault();
            if (done.disabled) return;
            done.disabled = true;

            try {
                const data = await ws.request('PUT', done.dataset.wsDone, done.dataset.wsBody ? JSON.parse(done.dataset.wsBody) : {});

                ws.toast(data.message);

                const row = done.closest('[data-ws-item]');

                if (row) removeRow(row);
            } catch (error) {
                ws.toast(error.message, true);
            }

            done.disabled = false;
            return;
        }

        const snooze = event.target.closest('[data-ws-snooze]');

        if (snooze) {
            event.preventDefault();
            if (snooze.disabled) return;
            snooze.disabled = true;

            try {
                const data = await ws.request('PUT', snooze.dataset.wsUrl, { until: snooze.dataset.wsSnooze });

                ws.toast(data.message);

                const row = snooze.closest('[data-ws-item]');

                if (row) removeRow(row);
            } catch (error) {
                ws.toast(error.message, true);
            } finally {
                snooze.disabled = false;
            }
        }
    });

    /* ---------- Inline status pickers ---------- */
    document.addEventListener('change', async function (event) {
        const select = event.target.closest('select[data-ws-status-url]');

        if (! select) return;

        const option = select.options[select.selectedIndex];

        const picker = select.closest('.ws-status-picker') || select;

        select.disabled = true;
        picker.style.setProperty('--dot', option.dataset.color || '#cbd5e1');
        picker.classList.toggle('is-empty', ! select.value);

        try {
            const data = await ws.request('PUT', select.dataset.wsStatusUrl, { status_id: select.value || null });

            ws.toast(data.message);
        } catch (error) {
            ws.toast(error.message, true);
            window.location.reload();
        } finally {
            select.disabled = false;
        }
    });

    /* ---------- Bulk selection ---------- */
    const selectBar = document.querySelector('[data-ws-select-bar]');

    function selectedIds() {
        return Array.from(document.querySelectorAll('[data-ws-check]:checked')).map((box) => box.value);
    }

    function refreshSelection() {
        if (! selectBar) return;

        const ids = selectedIds();
        const boxes = document.querySelectorAll('[data-ws-check]');
        const all = document.querySelector('[data-ws-select-all]');
        if (all) {
            all.checked = boxes.length > 0 && ids.length === boxes.length;
            all.indeterminate = ids.length > 0 && ids.length < boxes.length;
        }
        const complete = selectBar.querySelector('[data-ws-bulk-complete]');
        if (complete) complete.hidden = ! ids.length;

        selectBar.classList.toggle('has-selection', ids.length > 0);

        const label = selectBar.querySelector('[data-ws-selected-label]');

        if (label) label.textContent = ids.length ? config.messages.selected.replace('__COUNT__', ids.length) : label.dataset.default;

        document.querySelectorAll('[data-ws-check]').forEach((box) => box.closest('tr, .ws-row').classList.toggle('is-selected', box.checked));
    }

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-ws-select-all]')) {
            document.querySelectorAll('[data-ws-check]').forEach((box) => box.checked = event.target.checked);
        }

        if (event.target.matches('[data-ws-select-all], [data-ws-check]')) refreshSelection();
    });

    document.addEventListener('click', async function (event) {
        const bulk = event.target.closest('[data-ws-bulk-status]');

        if (! bulk) return;

        event.preventDefault();

        try {
            const data = await ws.request('POST', bulk.dataset.wsUrl, {
                indices: selectedIds(),
                status_id: bulk.dataset.wsBulkStatus || null,
            });

            sessionStorage.setItem('ws-toast', data.message);
            window.location.reload();
        } catch (error) {
            ws.toast(error.message, true);
        }
    });

    /* Complete selected inbox rows sequentially; retain failed rows for retry. */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-ws-bulk-complete]');
        if (! button || button.disabled) return;
        button.disabled = true;
        let completed = 0;
        let failed = 0;
        const boxes = Array.from(document.querySelectorAll('[data-ws-check]:checked'));
        for (const box of boxes) {
            const row = box.closest('[data-ws-item]');
            const action = row && row.querySelector('[data-ws-done]');
            if (! action || action.disabled) { failed++; continue; }
            action.disabled = true;
            try {
                await ws.request('PUT', action.dataset.wsDone, action.dataset.wsBody ? JSON.parse(action.dataset.wsBody) : {});
                box.checked = false;
                removeRow(row);
                completed++;
            } catch (error) {
                failed++;
                action.disabled = false;
            }
        }
        refreshSelection();
        button.disabled = false;
        ws.toast(config.messages.bulkResult.replace('__DONE__', completed).replace('__FAILED__', failed), failed > 0);
    });

    /* ---------- Intelligent Lists and pipeline navigation ---------- */
    document.addEventListener('click', (event) => {
        const picker = document.querySelector('[data-pipeline-picker]');
        if (picker && !picker.contains(event.target)) picker.open = false;
    });
    document.addEventListener('keydown', (event) => {
        const picker = document.querySelector('[data-pipeline-picker][open]');
        if (picker && event.key === 'Escape') {
            picker.open = false;
            picker.querySelector('summary').focus();
        }
    });
    document.querySelector('[data-copy-filters]')?.addEventListener('click', async () => {
        const url = new URL(window.location.href);
        url.searchParams.delete('view');
        url.searchParams.delete('page');
        const pipeline = document.querySelector('.ws-toolbar input[name=pipeline]');
        if (pipeline) url.searchParams.set('pipeline', pipeline.value);
        try {
            await navigator.clipboard.writeText(url.href);
            ws.toast('Filter link copied');
        } catch {
            window.prompt('Copy this filter link', url.href);
        }
    });

    document.addEventListener('submit', async function (event) {
        const form = event.target.closest('form[data-ws-smart-view]');

        if (! form) return;

        event.preventDefault();

        const params = new URLSearchParams(window.location.search);
        if (form.dataset.wsSmartView === 'opportunities') {
            params.set('pipeline', document.querySelector('.ws-toolbar input[name=pipeline]').value);
        }
        const filters = {};

        params.forEach(function (value, key) {
            const clean = key.replace(/\[\d*\]$/, '');

            if (/\[\d*\]$/.test(key)) {
                filters[clean] = (filters[clean] || []).concat(value);
            } else {
                filters[clean] = value;
            }
        });

        try {
            const data = await ws.request('POST', config.smartViewUrl, {
                name: form.querySelector('[name=name]').value,
                entity: form.dataset.wsSmartView,
                filters: filters,
            });

            sessionStorage.setItem('ws-toast', data.message);
            window.location.href = data.url;
        } catch (error) {
            ws.toast(error.message, true);
        }
    });

    /* ---------- Pipeline board drag & drop ---------- */
    let dragged = null;

    document.addEventListener('dragstart', function (event) {
        const card = event.target.closest('.ws-card[draggable]');

        if (! card) return;

        dragged = card;
        card.classList.add('is-dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.dataset.id);
    });

    document.addEventListener('dragend', function () {
        if (dragged) dragged.classList.remove('is-dragging');
        document.querySelectorAll('.ws-col-body.is-over').forEach((body) => body.classList.remove('is-over'));
        dragged = null;
    });

    document.addEventListener('dragover', function (event) {
        const body = event.target.closest('.ws-col-body');

        if (! body || ! dragged) return;

        event.preventDefault();

        document.querySelectorAll('.ws-col-body.is-over').forEach((other) => other !== body && other.classList.remove('is-over'));
        body.classList.add('is-over');
    });

    function adjustColumn(column, countDelta, valueDelta) {
        column.dataset.count = Number(column.dataset.count) + countDelta;
        column.dataset.value = Number(column.dataset.value) + valueDelta;

        column.querySelector('[data-ws-col-count]').textContent = column.dataset.count;
        column.querySelector('[data-ws-col-value]').textContent = ws.money(column.dataset.value);
    }

    document.addEventListener('drop', function (event) {
        const body = event.target.closest('.ws-col-body');

        if (! body || ! dragged) return;

        event.preventDefault();
        body.classList.remove('is-over');
        moveCard(dragged, body.closest('.ws-col'));
    });

    /* Touch and keyboard: the card's "Move to stage" menu does the same as a drag. */
    document.addEventListener('change', function (event) {
        const select = event.target.closest('[data-ws-move]');

        if (! select) return;

        const card = select.closest('.ws-card');
        const column = document.querySelector('.ws-col[data-stage="' + CSS.escape(select.value) + '"]');

        if (card && column) moveCard(card, column, true);
    });

    /* Dragging near the board's edge scrolls it, so far stages can be reached. */
    document.addEventListener('dragover', function (event) {
        const board = dragged && event.target.closest('.ws-board');

        if (! board) return;

        const box = board.getBoundingClientRect();
        const edge = Math.min(90, box.width / 6);

        if (event.clientX < box.left + edge) board.scrollLeft -= 18;
        else if (event.clientX > box.right - edge) board.scrollLeft += 18;
    });

    async function moveCard(card, toColumn, fromMenu) {
        const fromColumn = card.closest('.ws-col');
        const body = toColumn.querySelector('.ws-col-body');

        if (! fromColumn || ! body || fromColumn === toColumn) return;

        const value = Number(card.dataset.value) || 0;
        const fromBody = card.parentElement;
        const nextSibling = card.nextElementSibling;
        const placeholder = body.querySelector('.ws-col-empty');

        if (placeholder) placeholder.remove();

        body.prepend(card);
        adjustColumn(fromColumn, -1, -value);
        adjustColumn(toColumn, 1, value);

        const probability = card.querySelector('[data-ws-prob]');

        const previousProbability = probability?.textContent;
        if (probability) probability.textContent = (probability.dataset.probabilityOverride || toColumn.dataset.probability) + '%';
        if (probability) card.style.setProperty('--ws-prob', (probability.dataset.probabilityOverride || toColumn.dataset.probability) + '%');

        try {
            const data = await ws.request('PUT', card.dataset.url, { lead_pipeline_stage_id: toColumn.dataset.stage });

            ws.toast(data.message);
            const select = card.querySelector('[data-ws-move]');
            if (select) select.value = toColumn.dataset.stage;
            if (fromMenu) {
                card.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
                card.classList.add('is-moved');
                setTimeout(() => card.classList.remove('is-moved'), 1600);
                card.querySelector('[data-ws-move]')?.focus({ preventScroll: true });
            }
        } catch (error) {
            if (probability) probability.textContent = previousProbability;
            fromBody.insertBefore(card, nextSibling);
            adjustColumn(fromColumn, 1, value);
            adjustColumn(toColumn, -1, -value);
            const select = card.querySelector('[data-ws-move]');
            if (select) select.value = fromColumn.dataset.stage;
            ws.toast(error.message, true);
        }
    }

    /* ---------- Activity composer ---------- */
    document.querySelectorAll('[data-ws-composer]').forEach(function (composer) {
        const typeInput = composer.querySelector('[name=type]');
        const doneInput = composer.querySelector('[name=is_done]');
        const textarea = composer.querySelector('textarea');
        const schedule = composer.querySelectorAll('[data-ws-schedule]');

        composer.querySelectorAll('[data-ws-composer-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                composer.querySelectorAll('[data-ws-composer-tab]').forEach((other) => other.classList.toggle('is-active', other === tab));

                typeInput.value = tab.dataset.type;
                doneInput.value = tab.dataset.done;
                textarea.placeholder = tab.dataset.placeholder;

                const titleInput = composer.querySelector('[name=title]');

                titleInput.hidden = titleInput.disabled = tab.dataset.title !== '1';
                composer.querySelectorAll('[data-ws-task-only]').forEach((node) => { node.hidden = node.disabled = tab.dataset.type !== 'lunch'; });

                schedule.forEach(function (node) {
                    node.hidden = tab.dataset.schedule !== '1';
                    node.querySelectorAll('input').forEach((input) => input.disabled = node.hidden);
                });

                textarea.focus();
            });
        });
    });

    /* ---------- Helpers ---------- */
    ws.escape = function (value) {
        const node = document.createElement('div');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    };

    ws.icon = function (name) {
        const template = document.querySelector('template[data-ws-icon="' + name + '"]') || document.querySelector('template[data-ws-icon="bell"]');
        return template ? template.innerHTML : '';
    };

    ws.copy = async function (text) {
        try {
            await navigator.clipboard.writeText(text);
        } catch (e) {
            const area = document.createElement('textarea');
            area.value = text;
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }
    };

    /* Forms that ask before submitting. Runs in the capture phase, ahead of the ajax handler. */
    document.addEventListener('submit', function (event) {
        const form = event.target.closest('form[data-ws-confirm]');

        if (form && ! window.confirm(form.dataset.wsConfirm)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    /* Buttons that POST to a URL, then toast and reload. */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-ws-post]');

        if (! button) return;

        event.preventDefault();

        if (button.dataset.wsConfirm && ! window.confirm(button.dataset.wsConfirm)) return;

        button.disabled = true;

        try {
            const data = await ws.request(button.dataset.wsMethod || 'POST', button.dataset.wsPost, button.dataset.wsBody ? JSON.parse(button.dataset.wsBody) : {});

            if (data.url && button.hasAttribute('data-ws-copy-result')) {
                await ws.copy(data.url);
                ws.toast(data.message || config.messages.copied);
                return;
            }

            if (button.dataset.wsReload === '0') {
                ws.toast(data.message || '', data.warning);
                return;
            }

            sessionStorage.setItem('ws-toast', data.message || '');
            window.location.reload();
        } catch (error) {
            ws.toast(error.message, true);
        } finally {
            button.disabled = false;
        }
    });

    /* Selects that save a single field on change. */
    document.addEventListener('change', async function (event) {
        const select = event.target.closest('[data-ws-field-url]');

        if (! select) return;

        const body = {};
        body[select.name] = select.type === 'checkbox' ? (select.checked ? 1 : 0) : select.value;

        try {
            const data = await ws.request(select.dataset.wsMethod || 'PUT', select.dataset.wsFieldUrl, body);
            ws.toast(data.message || '');

            if (select.dataset.wsReload === '1') setTimeout(() => window.location.reload(), 400);
        } catch (error) {
            ws.toast(error.message, true);

            if (select.dataset.wsOriginal !== undefined) select.value = select.dataset.wsOriginal;
        }
    });

    /* ---------- Notifications bell ---------- */
    const bell = document.querySelector('[data-ws-bell]');

    if (bell) {
        const panel = bell.querySelector('[data-ws-bell-panel]');
        const list = bell.querySelector('[data-ws-bell-list]');
        const counter = bell.querySelector('[data-ws-bell-count]');
        let unread = parseInt(counter.textContent, 10) || 0;
        let lastSeen = null;

        const setCount = function (count) {
            unread = count;
            counter.hidden = count < 1;
            counter.textContent = count > 99 ? '99+' : String(count);
            document.title = document.title.replace(/^\(\d+\+?\) /, '');
            if (count > 0) document.title = '(' + (count > 99 ? '99+' : count) + ') ' + document.title;
        };

        const render = function (items) {
            if (! items.length) {
                list.innerHTML = '<div class="ws-empty-line">' + ws.escape(config.messages.noNotifications) + '</div>';
                return;
            }

            list.innerHTML = items.map(function (item) {
                return '<a class="ws-bell-item' + (item.read ? '' : ' is-unread') + '" href="' + ws.escape(item.url) + '">'
                    + '<span class="ws-bell-icon is-' + ws.escape(item.type) + '">' + ws.icon(item.icon) + '</span>'
                    + '<span class="ws-bell-text"><span class="ws-bell-title">' + ws.escape(item.title) + '</span>'
                    + (item.body ? '<span class="ws-bell-body">' + ws.escape(item.body) + '</span>' : '')
                    + '</span><span class="ws-bell-time">' + ws.escape(item.time) + '</span></a>';
            }).join('');
        };

        const load = async function () {
            try {
                const data = await ws.request('GET', config.notificationsUrl);
                setCount(data.unread);
                render(data.items);
            } catch (error) {
                list.innerHTML = '<div class="ws-empty-line">' + ws.escape(error.message) + '</div>';
            }
        };

        bell.querySelector('[data-ws-bell-toggle]').addEventListener('click', function (event) {
            event.stopPropagation();
            panel.hidden = ! panel.hidden;
            if (! panel.hidden) load();
        });

        document.addEventListener('click', function (event) {
            if (! panel.hidden && ! event.target.closest('[data-ws-bell]')) panel.hidden = true;
        });

        bell.querySelector('[data-ws-bell-read-all]').addEventListener('click', async function () {
            try {
                await ws.request('POST', config.notificationsReadAllUrl);
                setCount(0);
                list.querySelectorAll('.is-unread').forEach((node) => node.classList.remove('is-unread'));
            } catch (error) {
                ws.toast(error.message, true);
            }
        });

        const poll = async function () {
            if (document.hidden) return;

            try {
                const data = await ws.request('GET', config.notificationsCountUrl);

                if (data.latest && data.unread > unread && data.latest.id !== lastSeen) {
                    lastSeen = data.latest.id;
                    ws.toast(data.latest.title);

                    if ('Notification' in window && Notification.permission === 'granted') {
                        const desktop = new Notification(data.latest.title, { body: data.latest.body || '', tag: data.latest.id });
                        desktop.onclick = function () { window.focus(); window.location.href = data.latest.url; };
                    }
                }

                setCount(data.unread);
            } catch (e) { /* offline or signed out */ }
        };

        setCount(unread);
        setInterval(poll, 30000);
        document.addEventListener('visibilitychange', () => { if (! document.hidden) poll(); });

        document.querySelectorAll('[data-ws-desktop-alerts]').forEach(function (button) {
            if (! ('Notification' in window) || Notification.permission !== 'default') {
                button.hidden = true;
                return;
            }

            button.addEventListener('click', async function () {
                await Notification.requestPermission();
                button.hidden = true;
            });
        });
    }

    /* ---------- Email composer ---------- */
    document.querySelectorAll('[data-ws-composer]').forEach(function (composer) {
        const activityForm = composer.querySelector('[data-ws-activity-form]');
        const emailForm = composer.querySelector('[data-ws-email-form]');

        if (! emailForm) return;

        composer.querySelectorAll('[data-ws-composer-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                const isEmail = tab.dataset.type === 'email';

                activityForm.hidden = isEmail;
                emailForm.hidden = ! isEmail;

                if (isEmail) {
                    composer.querySelectorAll('[data-ws-composer-tab]').forEach((other) => other.classList.toggle('is-active', other === tab));
                    (emailForm.querySelector('[name=subject]').value ? emailForm.querySelector('textarea') : emailForm.querySelector('[name=subject]')).focus();
                }
            }, true);
        });

        const to = emailForm.querySelector('[name=to]');
        const personInput = emailForm.querySelector('[name=person_id]');

        const syncPerson = function () {
            const option = Array.from(emailForm.querySelectorAll('datalist option')).find((node) => node.value.toLowerCase() === to.value.trim().toLowerCase());
            personInput.value = option ? option.dataset.person : '';
        };

        to.addEventListener('change', syncPerson);
        syncPerson();

        const draftButton = emailForm.querySelector('[data-ws-ai-draft]');

        if (draftButton) {
            draftButton.addEventListener('click', async function () {
                const label = draftButton.innerHTML;
                draftButton.disabled = true;
                draftButton.textContent = config.messages.working;

                try {
                    syncPerson();
                    const data = await ws.request('POST', draftButton.dataset.wsAiDraft, {
                        person_id: personInput.value || null,
                        instruction: emailForm.querySelector('[data-ws-ai-instruction]').value,
                    });

                    emailForm.querySelector('[name=subject]').value = data.subject;
                    emailForm.querySelector('textarea[name=body]').value = data.body;
                } catch (error) {
                    ws.toast(error.message, true);
                } finally {
                    draftButton.disabled = false;
                    draftButton.innerHTML = label;
                }
            });
        }
    });

    /* ---------- AI rewrite ("Polish") ---------- */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-ws-ai-rewrite]');

        if (! button) return;

        const form = button.closest('form');
        const textarea = form.querySelector('textarea');

        if (! textarea.value.trim()) {
            textarea.focus();
            return;
        }

        const menu = button.closest('.ws-menu');
        if (menu) menu.classList.remove('is-open');

        textarea.disabled = true;

        try {
            const data = await ws.request('POST', button.dataset.wsAiRewrite, { text: textarea.value, mode: button.dataset.mode });
            textarea.value = data.text;
        } catch (error) {
            ws.toast(error.message, true);
        } finally {
            textarea.disabled = false;
            textarea.focus();
        }
    });

    /* ---------- AI brief ---------- */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-ws-ai-brief]');

        if (! button) return;

        const card = button.closest('[data-ws-brief]');
        const body = card.querySelector('[data-ws-brief-body]');

        button.disabled = true;
        card.classList.add('is-loading');

        try {
            const data = await ws.request('POST', button.dataset.wsAiBrief);
            body.innerHTML = data.html;
        } catch (error) {
            ws.toast(error.message, true);
        } finally {
            button.disabled = false;
            card.classList.remove('is-loading');
        }
    });

    /* ---------- Provider tabs (connect modal) ---------- */
    document.querySelectorAll('[data-ws-provider-tabs]').forEach(function (holder) {
        holder.querySelectorAll('[data-ws-provider-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                holder.querySelectorAll('[data-ws-provider-tab]').forEach((other) => other.classList.toggle('is-active', other === tab));
                holder.querySelectorAll('[data-ws-provider-form]').forEach((form) => form.hidden = form.dataset.wsProviderForm !== tab.dataset.wsProviderTab);
            });
        });
    });

    /* ---------- Sync progress ---------- */
    const syncStatus = document.querySelector('[data-ws-sync-status-url]');

    if (syncStatus) {
        let wasBusy = document.querySelectorAll('[data-ws-integration][data-busy="1"]').length > 0;

        const refresh = async function () {
            try {
                const data = await ws.request('GET', syncStatus.dataset.wsSyncStatusUrl);
                let busy = false;

                data.integrations.forEach(function (integration) {
                    const card = document.querySelector('[data-ws-integration="' + integration.id + '"]');

                    if (! card) return;

                    busy = busy || integration.busy;

                    const label = card.querySelector('[data-ws-integration-status]');
                    if (label && label.dataset.labels) {
                        const labels = JSON.parse(label.dataset.labels);
                        label.textContent = labels[integration.status] || integration.status;
                        label.className = 'ws-badge is-' + integration.status;
                    }

                    const progress = card.querySelector('[data-ws-integration-progress]');
                    if (progress && integration.run && integration.busy) {
                        progress.hidden = false;
                        progress.textContent = progress.dataset.template
                            .replace(':created', integration.run.created)
                            .replace(':updated', integration.run.updated)
                            .replace(':failed', integration.run.failed);
                    }
                });

                if (wasBusy && ! busy) {
                    window.location.reload();
                    return;
                }

                wasBusy = busy;
            } catch (e) { /* retry on next tick */ }
        };

        setInterval(refresh, 4000);
    }
})();
</script>
<script>
(()=>{let previousFocus;const overlay=document.querySelector('#ws-lead-overlay'),frame=document.querySelector('#ws-lead-frame');function openLead(url){if(document.body.classList.contains('ws-embedded'))return;previousFocus=document.activeElement;const target=new URL(url,location.origin);overlay.querySelector('[data-ws-panel-full]').href=target.href;target.searchParams.set('panel','1');frame.src=target.href;overlay.querySelector('[data-ws-panel-title]').textContent='Lead';overlay.hidden=false;requestAnimationFrame(()=>requestAnimationFrame(()=>overlay.classList.add('is-open')));document.body.style.overflow='hidden';overlay.querySelector('button').focus()}window.ws.openLead=openLead;function closeLead(){if(overlay.hidden)return;overlay.classList.remove('is-open');setTimeout(()=>{if(overlay.classList.contains('is-open'))return;overlay.hidden=true;frame.src='about:blank'},matchMedia('(prefers-reduced-motion: reduce)').matches?0:320);document.body.style.overflow='';previousFocus?.focus()}frame.addEventListener('load',()=>{try{const d=frame.contentDocument;const name=d?.querySelector('.ws-record-name,h1')?.textContent?.trim();if(name)overlay.querySelector('[data-ws-panel-title]').textContent=name;d?.addEventListener('keydown',e=>{if(e.key==='Escape')closeLead()})}catch{}});overlay.addEventListener('click',e=>{const tab=e.target.closest('[data-ws-panel-tab]');if(!tab)return;try{const b=frame.contentDocument.querySelector(`[data-ws-tab="${tab.dataset.wsPanelTab}"]`);b?.click();b?.scrollIntoView({behavior:'smooth',block:'start'})}catch{}});document.addEventListener('click',e=>{if(e.target.closest('[data-ws-panel-close]'))closeLead();const link=e.target.closest('a');if(link&& !e.ctrlKey&&!e.metaKey&&/\/admin\/workspace\/leads\/\d+$/.test(new URL(link.href,location.origin).pathname)&&!document.body.classList.contains('ws-embedded')){e.preventDefault();openLead(link.href)}const compose=e.target.closest('[data-ws-compose]');if(compose){document.querySelector(`[data-ws-composer-tab][data-type="${compose.dataset.wsCompose}"]`)?.click();document.querySelector('[data-ws-composer]')?.scrollIntoView({behavior:'smooth'})}});document.addEventListener('dblclick',e=>{if(e.target.closest('button,a,input,select,textarea'))return;const card=e.target.closest('.ws-card');const link=card?.querySelector('a[href*="/workspace/leads/"]');if(link)openLead(link.href)});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!overlay.hidden){e.stopPropagation();closeLead()}if(e.key==='Tab'&&!overlay.hidden){const items=[...overlay.querySelectorAll('a,button,iframe')];if(e.shiftKey&&document.activeElement===items[0]){e.preventDefault();items.at(-1).focus()}else if(!e.shiftKey&&document.activeElement===items.at(-1)){e.preventDefault();items[0].focus()}}});document.addEventListener('change',e=>{if(!e.target.matches('[data-ws-object-schema]'))return;const box=e.target.closest('form').querySelector('[data-ws-object-fields]');box.replaceChildren();let fields=[];try{fields=JSON.parse(e.target.selectedOptions[0].dataset.fields||'[]')}catch{}fields.forEach(field=>{const label=document.createElement('label');label.className='ws-field';label.textContent=field;const input=document.createElement('input');input.className='ws-input';input.name=`values[${field}]`;input.maxLength=10000;label.append(input);box.append(label)})})})();
</script>

<script>document.addEventListener('submit',async e=>{const form=e.target;if(!form.matches('[data-ws-enroll]'))return;e.preventDefault();const url=form.elements.workflow.value;if(!url)return;const button=form.querySelector('[type=submit]');button.disabled=true;try{const response=await fetch(url,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:new FormData(form)});const data=await response.json();if(!response.ok)throw new Error(data.message||'Could not enroll workflow');location.reload()}catch(error){ws.toast(error.message,true);button.disabled=false}});</script>

<script>(()=>{function filter(){const type=document.querySelector('[data-ws-timeline-filter]')?.value||'all',q=(document.querySelector('[data-ws-timeline-search]')?.value||'').toLowerCase();document.querySelectorAll('.ws-timeline .ws-event').forEach(row=>{const kind=row.dataset.wsTimelineKind||'email';row.hidden=!(row.textContent.toLowerCase().includes(q)&&(type==='all'||(type==='important'&&row.dataset.important==='1')||(type==='conversations'&&['email','sms','call'].includes(kind))||(type==='notes'&&(kind==='note'||row.dataset.wsHasSummary==='1'))))})}document.addEventListener('input',e=>{if(e.target.matches('[data-ws-timeline-search]'))filter()});document.addEventListener('change',e=>{if(e.target.matches('[data-ws-timeline-filter]'))filter()})})();</script>

<script>
(() => {
    /* BlackSync fit card: analyze in place. */
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-ws-fit-form]');
        if (! form) return;
        event.preventDefault();
        const card = form.closest('[data-ws-fit]');
        const button = form.querySelector('[type=submit]');
        button.disabled = true;
        card.classList.add('is-loading');
        try {
            const body = {};
            if (form.elements.website) body.website = form.elements.website.value;
            const data = await ws.request('POST', form.action, body);
            card.outerHTML = data.html;
            ws.toast(data.message);
        } catch (error) {
            ws.toast(error.message, true);
            button.disabled = false;
            card.classList.remove('is-loading');
        }
    });

    /* Copy a ready-made snippet. */
    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-ws-copy-text]');
        if (! button) return;
        await ws.copy(button.dataset.wsCopyText);
    });
})();
</script>

<script>document.addEventListener('change',event=>{if(!event.target.matches('[data-ws-invite-role]'))return;const help=event.target.closest('form').querySelector('[data-ws-role-description]');if(help)help.textContent=event.target.selectedOptions[0]?.dataset.description||'';});</script>

@include('workspace::partials.avatar-sync-script')

<script>(()=>{
const token=()=>document.querySelector('meta[name="csrf-token"]')?.content;
const tones={good:['interested','meeting_booked','qualified','closed_won'],bad:['not_interested','already_has_solution','price_objection','not_a_fit','hung_up','do_not_call'],warn:['wrong_number','disconnected','call_failed','missed'],info:['connected','callback_requested','follow_up','sent_info','not_decision_maker']};
const toneOf=c=>Object.keys(tones).find(t=>tones[t].includes(c))||(c?'muted':'none');
async function saveOutcome(url,body){const res=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token(),'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(body),credentials:'same-origin'});const data=await res.json().catch(()=>({}));if(!res.ok)throw new Error(data.message||'Could not save the outcome.');return data;}
window.wsSaveOutcome=saveOutcome;
document.addEventListener('change',async e=>{const sel=e.target.closest('[data-ws-outcome-select]');if(!sel||!sel.value)return;const box=sel.closest('[data-ws-outcome]');box.classList.add('is-saving');
 try{const d=await saveOutcome(box.dataset.wsOutcome,{outcome:sel.value});box.className='ws-outcome is-'+toneOf(sel.value);let src=box.querySelector('[data-ws-outcome-src]');if(!src){src=document.createElement('span');src.className='ws-outcome-src';src.dataset.wsOutcomeSrc='';sel.after(src);}src.textContent=d.outcome?.set_by?'Set by '+d.outcome.set_by:'Saved';box.querySelectorAll('.ws-outcome-why').forEach(n=>n.remove());window.ws?.toast?.(d.message);}
 catch(err){window.ws?.toast?.(err.message,true);}finally{box.classList.remove('is-saving');}});
})();</script>
<script>
/* "Remind me": a follow-up task due at the chosen time. */
(() => {
    const pad = n => String(n).padStart(2, '0');
    const local = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    const when = key => {
        const d = new Date();
        if (key === '1h') d.setHours(d.getHours() + 1);
        else if (key === '3h') d.setHours(d.getHours() + 3);
        else if (key === 'tomorrow') { d.setDate(d.getDate() + 1); d.setHours(9, 0, 0, 0); }
        else if (key === '3d') { d.setDate(d.getDate() + 3); d.setHours(9, 0, 0, 0); }
        else if (key === 'week') { d.setDate(d.getDate() + ((8 - d.getDay()) % 7 || 7)); d.setHours(9, 0, 0, 0); }
        d.setSeconds(0, 0);
        return d;
    };
    async function save(box, date) {
        const note = box.querySelector('[data-ws-remind-note]').value.trim();
        const body = { type: 'lunch', title: 'Reminder: ' + box.dataset.title, comment: note || null, is_done: 0, schedule_from: local(date) };
        if (box.dataset.org) body.organization_id = box.dataset.org;
        if (box.dataset.person) body.person_id = box.dataset.person;
        if (box.dataset.board) body.pipeline_id = box.dataset.board;
        box.querySelectorAll('button').forEach(b => b.disabled = true);
        try {
            await ws.request('POST', box.dataset.url, body);
            box.open = false;
            const label = date.toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
            sessionStorage.setItem('ws-toast', `Reminder set for ${label}. You'll get a notification 15 minutes before.`);
            location.reload();
        } catch (error) {
            ws.toast(error.message || 'Could not set the reminder.', true);
            box.querySelectorAll('button').forEach(b => b.disabled = false);
        }
    }
    document.addEventListener('click', e => {
        const preset = e.target.closest('[data-ws-remind-at]');
        if (preset) return save(preset.closest('[data-ws-remind]'), when(preset.dataset.wsRemindAt));
        const custom = e.target.closest('[data-ws-remind-save]');
        if (custom) {
            const box = custom.closest('[data-ws-remind]');
            const value = box.querySelector('[data-ws-remind-custom]').value;
            if (value) save(box, new Date(value));
        }
        document.querySelectorAll('[data-ws-remind][open]').forEach(d => { if (!d.contains(e.target)) d.open = false; });
    });
    document.addEventListener('input', e => {
        if (!e.target.matches('[data-ws-remind-custom]')) return;
        e.target.closest('[data-ws-remind]').querySelector('[data-ws-remind-save]').hidden = !e.target.value;
    });

    // Phones show tables as stacked cards: give each cell its column name as a label.
    ws.labelTables = function (scope) {
        (scope || document).querySelectorAll('table.ws-table:not(.is-stackable)').forEach(function (table) {
            const heads = Array.from(table.querySelectorAll('thead th')).map(function (th) { return th.textContent.replace(/\s+/g, ' ').trim(); });
            if (! heads.length) return;
            table.querySelectorAll('tbody tr').forEach(function (tr) {
                Array.from(tr.children).forEach(function (td, i) {
                    if (heads[i] && ! td.hasAttribute('data-label')) td.setAttribute('data-label', heads[i]);
                    if (! td.textContent.trim() && ! td.querySelector('img,svg,input,button,a,select')) td.classList.add('is-blank');
                });
            });
            table.classList.add('is-stackable');
        });
    };
    ws.labelTables();
    let wsLabelQueued = false;
    new MutationObserver(function () {
        if (wsLabelQueued) return;
        wsLabelQueued = true;
        requestAnimationFrame(function () { wsLabelQueued = false; ws.labelTables(); });
    }).observe(document.body, { childList: true, subtree: true });
})();
</script>
