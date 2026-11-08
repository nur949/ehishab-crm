/*
 * CRM front end: Alpine.js (CSP build) components plus small helpers.
 * CSP build rules: templates use plain property and method names only,
 * methods use this.$root (never this.$el), and no DOM nodes live on component state.
 */
(function () {
    'use strict';

    var csrf = (document.querySelector('meta[name=csrf-token]') || {}).content || '';
    var AJAX_HEADERS = { 'X-Requested-With': 'XMLHttpRequest' };

    /* ---------- Helpers ---------- */

    function toast(message, type) {
        var box = document.getElementById('toasts');
        if (!box || !message) return;
        var item = document.createElement('div');
        item.className = 'toast-item' + (type === 'error' ? ' is-error' : '');
        item.setAttribute('role', type === 'error' ? 'alert' : 'status');
        var text = document.createElement('span');
        text.textContent = message;
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'toast-close';
        close.setAttribute('aria-label', 'Close');
        close.textContent = '×';
        close.addEventListener('click', function () { item.remove(); });
        item.appendChild(text);
        item.appendChild(close);
        box.appendChild(item);
        while (box.children.length > 3) box.firstElementChild.remove();
        setTimeout(function () { item.classList.add('is-leaving'); }, type === 'error' ? 7000 : 3500);
        setTimeout(function () { item.remove(); }, type === 'error' ? 7300 : 3800);
    }

    // A toast that survives the redirect after a save.
    function toastAfterRedirect(message) {
        try { sessionStorage.setItem('crm-toast', message || ''); } catch (e) { /* storage blocked: skip the toast */ }
    }
    function showPendingToast() {
        try {
            var message = sessionStorage.getItem('crm-toast');
            if (message) { sessionStorage.removeItem('crm-toast'); toast(message); }
        } catch (e) { /* storage blocked */ }
    }

    function askConfirm(message, okLabel) {
        var dialog = document.getElementById('confirm-dialog');
        if (!dialog || typeof dialog.showModal !== 'function') return Promise.resolve(window.confirm(message));
        dialog.querySelector('[data-confirm-text]').textContent = message;
        dialog.querySelector('[data-confirm-ok]').textContent = okLabel || 'Delete';
        dialog.returnValue = '';
        dialog.showModal();
        return new Promise(function (resolve) {
            dialog.addEventListener('close', function done() {
                dialog.removeEventListener('close', done);
                resolve(dialog.returnValue === 'ok');
            });
        });
    }

    function setBusy(button, busy) {
        if (!button) return;
        button.disabled = busy;
        button.classList.toggle('btn-loading', busy);
    }

    function progress(on) {
        document.documentElement.classList.toggle('is-loading', on);
    }

    // "items.0.unit_price" => "items[0][unit_price]"
    function fieldName(key) {
        var parts = key.split('.');
        return parts.shift() + parts.map(function (p) { return '[' + p + ']'; }).join('');
    }

    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); el.removeAttribute('aria-invalid'); });
        form.querySelectorAll('[data-error]').forEach(function (el) { el.remove(); });
    }

    function showErrors(form, errors) {
        var first = null;
        var unplaced = [];
        Object.keys(errors).forEach(function (key) {
            var message = [].concat(errors[key])[0];
            var name = fieldName(key);
            var field = form.querySelector('[name="' + name + '"]:not([type=hidden])') || form.querySelector('[name="' + name + '[]"]');
            // A field the form is not showing cannot carry the message; the toast does.
            if (!field || field.disabled || field.closest('[hidden]')) { unplaced.push(message); return; }
            field.classList.add('is-invalid');
            field.setAttribute('aria-invalid', 'true');
            var note = document.createElement('div');
            note.className = 'invalid-feedback d-block';
            note.setAttribute('data-error', '');
            note.textContent = message;
            var anchor = field.closest('.input-group') || field;
            anchor.insertAdjacentElement('afterend', note);
            first = first || field;
        });
        if (first) first.focus({ preventScroll: false });
        return unplaced;
    }

    function today(offsetDays) {
        var d = new Date();
        d.setDate(d.getDate() + (offsetDays || 0));
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    // The words beside a date-pick box, written the way the server writes them: "05 Nov 2026".
    function showPickedDay(input) {
        var box = input.closest('.date-pick');
        var words = box && box.querySelector('span');
        if (!words) return;
        var day = input.value ? new Date(input.value + 'T00:00:00') : null;
        words.textContent = day && !isNaN(day) ? day.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : (box.getAttribute('data-empty') || 'Pick a day');
    }

    // A tab row that scrolls sideways (phones): bring the open tab to the middle without moving the page.
    function centreInRow(button) {
        var row = button.parentElement;
        if (!row || row.scrollWidth <= row.clientWidth) return;
        var r = row.getBoundingClientRect();
        var b = button.getBoundingClientRect();
        row.scrollLeft += (b.left - r.left) - (r.width - b.width) / 2;
    }

    // Values set by script fire no change event; tell the engineer picker in the form to ask again.
    function refreshPicker(el) {
        var form = el.matches('form') ? el : (el.querySelector('form') || el.closest('form'));
        if (form) form.dispatchEvent(new CustomEvent('picker:refresh'));
    }

    // Highlight a value the parser filled in until someone edits it.
    function markFilled(input) {
        input.classList.add('is-autofilled');
        var clear = function () { input.classList.remove('is-autofilled'); };
        input.addEventListener('input', clear, { once: true });
        input.addEventListener('change', clear, { once: true });
    }

    var taka = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 });
    function money(n) { return 'Tk ' + taka.format(n); }
    function num(el) { var v = parseFloat(el && el.value); return isNaN(v) ? 0 : v; }

    /* ---------- Components ---------- */

    function pushSupported() {
        return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    }

    function pushKeyBytes(key) {
        var text = atob(key.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((key.length + 3) % 4));
        var bytes = new Uint8Array(text.length);
        for (var i = 0; i < text.length; i++) bytes[i] = text.charCodeAt(i);
        return bytes;
    }

    document.addEventListener('alpine:init', function () {
        var Alpine = window.Alpine;

        /*
         * The page that stands between signing in and the CRM until this
         * browser has notifications on. Allowed earlier: it passes by itself.
         */
        Alpine.data('pushGate', function () {
            return {
                state: 'asking',
                busy: false,
                init: function () {
                    if (!pushSupported()) { this.state = 'unsupported'; return; }
                    if (Notification.permission === 'denied') { this.state = 'blocked'; return; }
                    if (Notification.permission === 'granted') this.subscribe();
                },
                get isAsking() { return this.state === 'asking'; },
                get isDismissed() { return this.state === 'dismissed'; },
                get isBlocked() { return this.state === 'blocked'; },
                get isUnsupported() { return this.state === 'unsupported'; },
                get isFailed() { return this.state === 'failed'; },
                enable: function () {
                    var self = this;
                    this.busy = true;
                    Notification.requestPermission().then(function (answer) {
                        self.busy = false;
                        if (answer === 'granted') self.subscribe();
                        else self.state = answer === 'denied' ? 'blocked' : 'dismissed';
                    });
                },
                subscribe: function () {
                    var self = this;
                    var root = this.$root;
                    this.busy = true;
                    navigator.serviceWorker.register('/sw.js')
                        .then(function () { return navigator.serviceWorker.ready; })
                        .then(function (registration) {
                            return registration.pushManager.getSubscription().then(function (existing) {
                                return existing || registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: pushKeyBytes(root.getAttribute('data-key')) });
                            });
                        })
                        .then(function (subscription) { return self.post(root.getAttribute('data-subscribe'), { endpoint: subscription.endpoint }); })
                        .catch(function () { self.busy = false; self.state = 'failed'; });
                },
                skip: function () { this.post(this.$root.getAttribute('data-unsupported'), {}); },
                reload: function () { location.reload(); },
                post: function (url, body) {
                    return fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: Object.assign({ 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, AJAX_HEADERS),
                        body: JSON.stringify(body)
                    }).then(function (r) {
                        if (!r.ok) throw new Error('not saved');
                        return r.json();
                    }).then(function (data) { location.assign(data.redirect); });
                }
            };
        });

        /*
         * App shell: side menu as a drawer on phones and tablets, and the
         * search row that drops down from the top bar on phones.
         */
        Alpine.data('shell', function () {
            return {
                navOpen: false,
                searchOpen: false,
                init: function () {
                    var self = this;
                    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') self.closeNav(); });
                    window.addEventListener('crm:navigated', function () { self.closeNav(); });
                    this.checkPush();
                },
                // Blocked in the browser after signing in: the gate takes over again.
                checkPush: function () {
                    var forget = this.$root.getAttribute('data-push-forget');
                    if (!forget || !pushSupported()) return;
                    var lost = function () {
                        fetch(forget, { method: 'POST', credentials: 'same-origin', headers: Object.assign({ 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, AJAX_HEADERS) })
                            .then(function (r) { return r.json(); })
                            .then(function (data) { location.assign(data.redirect); });
                    };
                    if (Notification.permission !== 'granted') { lost(); return; }
                    navigator.serviceWorker.getRegistration()
                        .then(function (registration) { return registration ? registration.pushManager.getSubscription() : null; })
                        .then(function (subscription) { if (!subscription) lost(); });
                },
                openNav: function () {
                    this.navOpen = true;
                    document.documentElement.classList.add('nav-locked');
                    var root = this.$root;
                    setTimeout(function () { var first = root.querySelector('#side .side-link'); if (first) first.focus(); }, 60);
                },
                closeNav: function () {
                    this.navOpen = false;
                    document.documentElement.classList.remove('nav-locked');
                },
                toggleSearch: function () {
                    this.searchOpen = !this.searchOpen;
                    var input = this.$root.querySelector('.topbar-search input');
                    if (this.searchOpen && input) setTimeout(function () { input.focus(); }, 30);
                },
                get shellClass() { return this.navOpen ? 'nav-open' : ''; },
                get searchClass() { return this.searchOpen ? 'is-open' : ''; }
            };
        });

        // Filters fold away behind a button on phones; always shown on wider screens.
        Alpine.data('filterPanel', function () {
            return {
                open: false,
                toggle: function () { this.open = !this.open; },
                get panelClass() { return this.open ? 'is-open' : ''; },
                get toggleLabel() { return this.open ? 'Hide filters' : 'Filters'; }
            };
        });

        // Light / Dark / System switch in the top bar.
        Alpine.data('themeMenu', function () {
            return {
                mode: 'system',
                init: function () { this.mode = window.crmTheme ? window.crmTheme.mode() : 'system'; },
                pick: function (mode) { this.mode = mode; if (window.crmTheme) window.crmTheme.set(mode); },
                light: function () { this.pick('light'); },
                dark: function () { this.pick('dark'); },
                system: function () { this.pick('system'); },
                get lightClass() { return this.mode === 'light' ? 'active' : ''; },
                get darkClass() { return this.mode === 'dark' ? 'active' : ''; },
                get systemClass() { return this.mode === 'system' ? 'active' : ''; }
            };
        });

        /*
         * Page region: filters, tabs, search, pagination and month switches on
         * the same page load over AJAX and swap the region in place. The URL is
         * updated so refresh and the back button keep working.
         */
        Alpine.data('region', function () {
            return {
                timer: 0,
                enterTimer: 0,
                busy: false,
                init: function () {
                    var self = this;
                    var root = this.$root;
                    // The first page arrives with is-entering from the server; just clear it once the motion is done.
                    this.enterTimer = setTimeout(function () { root.classList.remove('is-entering'); }, 1000);
                    root.addEventListener('click', function (e) { self.onClick(e); });
                    root.addEventListener('submit', function (e) { self.onSubmit(e); });
                    root.addEventListener('input', function (e) { self.onInput(e); });
                    root.addEventListener('change', function (e) { self.onChange(e); });
                    window.addEventListener('crm:refresh', function () { self.load(location.href, false, true); });
                    window.addEventListener('popstate', function (e) { if (e.state && e.state.region) self.load(location.href, false, true); });
                    try { history.replaceState({ region: true }, '', location.href); } catch (e) { /* ignore */ }
                    showPendingToast();
                },
                samePage: function (url) {
                    return url.origin === location.origin && url.pathname === location.pathname && !url.searchParams.has('export');
                },
                onClick: function (e) {
                    var link = e.target.closest('a[href]');
                    if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                    if (link.target || link.hasAttribute('download') || link.hasAttribute('data-no-ajax')) return;
                    var url = new URL(link.href, location.href);
                    if (!this.samePage(url) || (url.hash && url.search === location.search)) return;
                    e.preventDefault();
                    this.load(url.href, true, link.hasAttribute('data-keep-scroll'));
                },
                onSubmit: function (e) {
                    var form = e.target;
                    if (e.defaultPrevented || (form.getAttribute('method') || 'get').toLowerCase() !== 'get' || form.hasAttribute('data-no-ajax')) return;
                    var url = new URL(form.getAttribute('action') || location.href, location.href);
                    if (!this.samePage(url)) return;
                    e.preventDefault();
                    url.search = '';
                    new FormData(form).forEach(function (value, key) { if (value !== '') url.searchParams.append(key, value); });
                    this.load(url.href, true, true);
                },
                onInput: function (e) {
                    if (!e.target.matches('[data-live]')) return;
                    var form = e.target.form;
                    clearTimeout(this.timer);
                    this.timer = setTimeout(function () { if (form) form.requestSubmit(); }, 350);
                },
                onChange: function (e) {
                    var field = e.target;
                    if (field.closest('.date-pick')) showPickedDay(field);
                    // A month and a date range cannot both filter: picking one empties the other.
                    var clears = field.getAttribute('data-clears');
                    if (clears && field.value && field.form) {
                        clears.split(' ').forEach(function (name) {
                            var other = field.form.elements[name];
                            if (!other) return;
                            other.value = '';
                            if (other.closest('.date-pick')) showPickedDay(other);
                        });
                    }
                    if (field.matches('[data-autosubmit]') && field.form) field.form.requestSubmit();
                },
                // Arrival motion (see the end of app.css). Live search and saves keep the scroll and skip it.
                enter: function () {
                    var root = this.$root;
                    clearTimeout(this.enterTimer);
                    root.classList.remove('is-entering');
                    void root.offsetWidth;
                    root.classList.add('is-entering');
                    this.enterTimer = setTimeout(function () { root.classList.remove('is-entering'); }, 1000);
                },
                load: function (href, push, keepScroll) {
                    var self = this;
                    var root = this.$root;
                    var name = root.getAttribute('data-region');
                    var active = document.activeElement;
                    var focusId = active && root.contains(active) ? active.id : '';
                    var caret = focusId && typeof active.selectionStart === 'number' ? active.selectionStart : null;

                    this.busy = true;
                    progress(true);
                    return fetch(href, { headers: Object.assign({ Accept: 'text/html' }, AJAX_HEADERS), credentials: 'same-origin' })
                        .then(function (res) {
                            if (res.redirected && new URL(res.url).pathname !== new URL(href, location.href).pathname) { location.assign(res.url); return null; }
                            if (!res.ok) throw new Error(res.status);
                            return res.text();
                        })
                        .then(function (html) {
                            if (html === null) return;
                            var doc = new DOMParser().parseFromString(html, 'text/html');
                            var fresh = doc.querySelector('[data-region="' + name + '"]');
                            if (!fresh) { location.assign(href); return; }
                            root.innerHTML = fresh.innerHTML;
                            document.title = doc.title;
                            // Elements marked data-sync (sidebar badges) live outside the region but follow it.
                            doc.querySelectorAll('[data-sync]').forEach(function (el) {
                                var current = document.getElementById(el.id);
                                if (current) current.innerHTML = el.innerHTML;
                            });
                            if (push) history.pushState({ region: true }, '', href);
                            if (!keepScroll) self.enter();
                            window.dispatchEvent(new CustomEvent('crm:navigated'));
                            // After the next frame, so Alpine has set up the new region (a tab panel may have to be shown first).
                            if (focusId) {
                                window.requestAnimationFrame(function () {
                                    var again = document.getElementById(focusId);
                                    if (!again) return;
                                    again.focus({ preventScroll: true });
                                    if (caret !== null && typeof again.setSelectionRange === 'function') { try { again.setSelectionRange(caret, caret); } catch (e) { /* not a text input */ } }
                                });
                            }
                            if (!keepScroll && root.getBoundingClientRect().top < 0) root.scrollIntoView({ block: 'start' });
                        })
                        .catch(function () { toast('Could not load. Check the connection and try again.', 'error'); })
                        .finally(function () { self.busy = false; progress(false); });
                }
            };
        });

        /*
         * Any POST form: sent with fetch, validation errors shown under the
         * fields, a toast on success, then either a redirect or a refresh of
         * the page region. data-confirm asks first, data-reset clears the form.
         * A select with data-switch shows only the [data-for] fields it needs.
         */
        Alpine.data('ajaxForm', function () {
            return {
                busy: false,
                init: function () {
                    var self = this;
                    this.$root.addEventListener('change', function (e) { if (e.target.matches('[data-switch]')) self.syncSwitch(); });
                    this.syncSwitch();
                },
                syncSwitch: function () {
                    var form = this.$root;
                    var select = form.querySelector('[data-switch]');
                    if (!select) return;
                    form.querySelectorAll('[data-for]').forEach(function (box) {
                        var on = box.getAttribute('data-for').split(' ').indexOf(select.value) !== -1;
                        box.hidden = !on;
                        box.querySelectorAll('input, select, textarea').forEach(function (i) { i.disabled = !on; });
                    });
                },
                submit: function (e) {
                    e.preventDefault();
                    if (this.busy) return;
                    var self = this;
                    var form = this.$root;
                    var button = e.submitter || form.querySelector('[type=submit]');
                    var question = form.getAttribute('data-confirm');
                    var ready = question ? askConfirm(question, form.getAttribute('data-confirm-label')) : Promise.resolve(true);

                    ready.then(function (ok) {
                        if (!ok) return;
                        self.busy = true;
                        setBusy(button, true);
                        clearErrors(form);
                        var body = new FormData(form);
                        if (button && button.name) body.append(button.name, button.value);

                        return fetch(form.getAttribute('action') || location.href, {
                            method: 'POST',
                            body: body,
                            headers: Object.assign({ Accept: 'application/json' }, AJAX_HEADERS),
                            credentials: 'same-origin'
                        }).then(function (res) {
                            return res.json().catch(function () { return {}; }).then(function (data) { return { res: res, data: data }; });
                        }).then(function (r) {
                            var data = r.data;
                            if (r.res.ok) {
                                if (data.redirect && !form.hasAttribute('data-stay')) {
                                    toastAfterRedirect(data.message);
                                    location.assign(data.redirect);
                                    return;
                                }
                                toast(data.message || 'Saved.');
                                var dialog = form.closest('dialog');
                                if (dialog && dialog.open) dialog.close();
                                if (form.hasAttribute('data-reset')) { form.reset(); self.syncSwitch(); }
                                window.dispatchEvent(new CustomEvent('crm:refresh'));
                                return;
                            }
                            if (r.res.status === 422) {
                                var unplaced = showErrors(form, data.errors || {});
                                toast(unplaced.length ? unplaced.join(' ') : (data.errors ? 'Check the marked fields.' : data.message), 'error');
                            } else if (r.res.status === 419) {
                                toast('This page was open too long. Refresh it and try again.', 'error');
                            } else if (r.res.status === 403) {
                                toast('You are not allowed to do that.', 'error');
                            } else if (r.res.status === 429) {
                                toast('Too many attempts. Wait a minute and try again.', 'error');
                            } else {
                                toast(data.message && r.res.status < 500 ? data.message : 'Something went wrong. Try again.', 'error');
                            }
                        }).catch(function () {
                            toast('No connection. Check the internet and try again.', 'error');
                        }).finally(function () {
                            self.busy = false;
                            setBusy(button, false);
                        });
                    });
                }
            };
        });

        // Switch in a table row that saves straight away.
        Alpine.data('toggleSwitch', function () {
            return {
                save: function () {
                    var input = this.$root;
                    fetch(input.getAttribute('data-url'), {
                        method: 'POST',
                        headers: Object.assign({ 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, AJAX_HEADERS),
                        body: JSON.stringify({ field: input.getAttribute('data-field') }),
                        credentials: 'same-origin'
                    })
                        .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
                        .then(function (d) { input.checked = d.value; toast(d.value ? 'Switched on.' : 'Switched off.'); })
                        .catch(function () { input.checked = !input.checked; toast('Could not save. Refresh the page and try again.', 'error'); });
                }
            };
        });

        // Installations day strip: a month of days that slides; opens on the picked day or today.
        Alpine.data('dayStrip', function () {
            return {
                init: function () {
                    var track = this.$root.querySelector('.day-strip');
                    var start = track && (track.querySelector('.is-on') || track.querySelector('.is-today'));
                    if (start) track.scrollTo({ left: Math.max(0, start.offsetLeft - track.offsetLeft - 8), behavior: 'instant' });
                },
                slide: function (direction) {
                    var track = this.$root.querySelector('.day-strip');
                    if (track) track.scrollBy({ left: direction * Math.max(track.clientWidth * 0.8, 160) });
                },
                back: function () { this.slide(-1); },
                forward: function () { this.slide(1); }
            };
        });

        /*
         * Sales and follow-up lists: status dropdowns and "Update" menus open one
         * shared popup per page. Rows carry their data in data-* attributes
         * (deals/partials/row-data); the popup form posts through ajaxForm.
         */
        Alpine.data('salesBoard', function () {
            return {
                modalTitle: '',
                modalSub: '',
                init: function () {
                    this.$root.querySelectorAll('dialog.crm-modal').forEach(function (dialog) {
                        // A click on the dimmed backdrop (the dialog box itself, not its content) closes it.
                        dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
                    });
                },
                rowData: function (e) {
                    var row = e.currentTarget.closest('[data-deal]');
                    return row ? row.dataset : null;
                },
                // Found from the clicked button: inside a nested component (tabs) $root is that component, not the board.
                dialog: function (e, id) {
                    return e.currentTarget.closest('[x-data="salesBoard"]').querySelector('#' + id);
                },
                prepare: function (dialog, title, d) {
                    var form = dialog.querySelector('form');
                    clearErrors(form);
                    form.reset();
                    this.modalTitle = title;
                    this.modalSub = [d.ref, d.client, d.saleDate ? 'Sold ' + d.saleDate : '', d.installLabel].filter(Boolean).join(' · ');
                    return form;
                },
                openStatus: function (e) {
                    var d = this.rowData(e);
                    if (!d) return;
                    var status = e.currentTarget.getAttribute('data-status');
                    var dialog = this.dialog(e, 'status-dialog');
                    var form = this.prepare(dialog, e.currentTarget.getAttribute('data-label'), d);
                    form.setAttribute('action', d.statusUrl);
                    form.querySelector('[name=status]').value = status;
                    var set = function (name, value) { var f = form.querySelector('[name=' + name + ']'); if (f) f.value = value || ''; };
                    set('install_date', d.installDate || today(1));
                    set('engineer_id', d.engineer);
                    set('installed_at', d.installedAt || today(0));
                    form.querySelectorAll('[data-for]').forEach(function (box) {
                        var on = box.getAttribute('data-for').split(' ').indexOf(status) !== -1;
                        box.hidden = !on;
                        box.querySelectorAll('input, select, textarea').forEach(function (i) { i.disabled = !on; });
                    });
                    form.setAttribute('data-deal', d.deal);
                    form.dispatchEvent(new CustomEvent('picker:refresh', { detail: { fresh: true } }));
                    dialog.showModal();
                    var first = form.querySelector('.crm-modal-body [data-for]:not([hidden]) input, .crm-modal-body [data-for]:not([hidden]) select, .crm-modal-body textarea');
                    if (first) first.focus();
                },
                openNote: function (e) {
                    var d = this.rowData(e);
                    if (!d) return;
                    var dialog = this.dialog(e, 'note-dialog');
                    var form = this.prepare(dialog, e.currentTarget.getAttribute('data-label') || 'Add a note', d);
                    form.setAttribute('action', d.noteUrl);
                    dialog.showModal();
                    form.querySelector('textarea').focus();
                },
                closeModal: function (e) {
                    var dialog = e.currentTarget.closest('dialog');
                    if (dialog) dialog.close();
                }
            };
        });

        /*
         * Stat tiles count up from zero to the number the server rendered. The
         * server text is put back at the end, so the final value is always exact.
         */
        Alpine.data('countUp', function () {
            return {
                init: function () {
                    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                    if (!this.$root.closest('.is-entering')) return;
                    this.$root.querySelectorAll('[data-count]').forEach(function (el) {
                        var target = parseFloat(el.getAttribute('data-count')) || 0;
                        var asMoney = el.getAttribute('data-format') === 'money';
                        var final = el.textContent;
                        var whole = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
                        var start = null;
                        if (target <= 0) return;
                        var step = function (now) {
                            if (start === null) start = now;
                            var t = Math.min(1, (now - start) / 900);
                            var value = Math.round(target * (1 - Math.pow(1 - t, 3)));
                            el.textContent = t < 1 ? (asMoney ? 'Tk ' + whole.format(value) : whole.format(value)) : final;
                            if (t < 1) requestAnimationFrame(step);
                        };
                        requestAnimationFrame(step);
                    });
                }
            };
        });

        /*
         * Device rows on a supplier purchase: add and remove rows, fill the
         * last buying price of a picked device, keep the total in view.
         */
        Alpine.data('purchaseForm', function () {
            return {
                next: 0,
                totalText: 'Tk 0',
                init: function () {
                    var self = this;
                    this.next = this.$root.querySelectorAll('[data-line-rows] .purchase-line').length;
                    this.$root.addEventListener('input', function () { self.recalc(); });
                    this.recalc();
                },
                addLine: function () {
                    var root = this.$root;
                    var rows = root.querySelector('[data-line-rows]');
                    rows.insertAdjacentHTML('beforeend', root.querySelector('template[data-line-template]').innerHTML.replace(/__i__/g, String(this.next++)));
                    rows.lastElementChild.querySelector('select').focus();
                },
                removeLine: function (e) {
                    var row = e.target.closest('.purchase-line');
                    if (row && this.$root.querySelectorAll('[data-line-rows] .purchase-line').length > 1) row.remove();
                    else if (row) row.querySelectorAll('input[data-name], input[data-cost]').forEach(function (i) { i.value = ''; });
                    this.recalc();
                },
                pickProduct: function (e) {
                    var option = e.target.selectedOptions[0];
                    var cost = e.target.closest('.purchase-line').querySelector('[data-cost]');
                    if (option && option.dataset.lastCost && !cost.value) cost.value = option.dataset.lastCost;
                    this.recalc();
                },
                recalc: function () {
                    var sum = 0;
                    this.$root.querySelectorAll('[data-line-rows] .purchase-line').forEach(function (row) {
                        sum += num(row.querySelector('[data-qty]')) * num(row.querySelector('[data-cost]'));
                    });
                    this.totalText = money(sum);
                }
            };
        });

        /*
         * The engineer's last step: QR of the review link, share or copy it,
         * and reload once the client's review has submitted the install.
         */
        Alpine.data('finishInstall', function () {
            return {
                timer: null,
                init: function () {
                    var root = this.$root;
                    var box = root.querySelector('[data-qr]');
                    var draw = function () {
                        var qr = window.qrcode(0, 'M');
                        qr.addData(root.dataset.url);
                        qr.make();
                        box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
                        box.hidden = false;
                    };
                    if (window.qrcode) {
                        draw();
                    } else {
                        // Arrived through an in-page update, where script tags do not run.
                        box.hidden = true;
                        var tag = document.createElement('script');
                        tag.src = 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js';
                        tag.integrity = 'sha384-8FWZA6BGMXhsfO+BLtrJK0We6gg5o1JyO8xQm6peWDEUs17ACA5ziE/NIAkl9z2k';
                        tag.crossOrigin = 'anonymous';
                        tag.onload = function () { if (window.qrcode) draw(); };
                        document.head.appendChild(tag);
                    }
                    var check = root.dataset.check;
                    this.timer = setInterval(function () {
                        if (document.hidden) return;
                        fetch(check, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                            .then(function (r) { return r.ok ? r.json() : null; })
                            .then(function (data) {
                                if (data && data.submitted) location.reload();
                            })
                            .catch(function () {});
                    }, 6000);
                },
                destroy: function () { clearInterval(this.timer); },
                share: function () {
                    var root = this.$root;
                    if (navigator.share) {
                        navigator.share({ text: root.dataset.text }).catch(function () {});
                        return;
                    }
                    this.copy();
                },
                copy: function () {
                    var field = this.$root.querySelector('[data-copy-text]');
                    var done = function () { toast('Link copied.'); };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(field.value).then(done, function () { toast('Could not copy. Select the link and copy it.', 'error'); });
                        return;
                    }
                    field.select();
                    try { document.execCommand('copy'); done(); } catch (e) { toast('Could not copy. Select the link and copy it.', 'error'); }
                }
            };
        });

        /*
         * Supplier challan: opens WhatsApp on the picked supplier's number with
         * the list filled in, and records it as sent. WhatsApp must open from
         * the click itself or the browser blocks it, so the record comes after.
         */
        Alpine.data('challanSend', function () {
            return {
                busy: false,
                init: function () { if (this.$root.querySelector('[data-challan-note]')) this.preview(); },
                note: function () { return this.$root.querySelector('[data-challan-note]').value.trim(); },
                message: function () {
                    var note = this.note();
                    return this.$root.getAttribute('data-message') + (note ? '\n\n*Note*\n' + note : '');
                },
                preview: function () { this.$root.querySelector('[data-challan-text]').value = this.message(); },
                changeStatus: function (e) {
                    var select = e.target;
                    var root = this.$root;
                    var before = select.querySelector('option[selected]');
                    var option = root.querySelector('[data-supplier]').selectedOptions[0];
                    var ask = select.value === 'not_sent' && before && before.value !== 'not_sent'
                        ? askConfirm('Mark as not sent? The record of the sent challan is removed.', 'Mark as not sent')
                        : Promise.resolve(true);
                    ask.then(function (ok) {
                        if (!ok) { select.value = before ? before.value : 'not_sent'; return; }
                        send();
                    });
                    var send = function () { fetch(root.getAttribute('data-status'), {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: Object.assign({ 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, AJAX_HEADERS),
                        body: JSON.stringify({ status: select.value, supplier_id: option ? option.value : null })
                    }).then(function (r) {
                        return r.json().then(function (data) {
                            if (!r.ok) throw new Error(data.message || 'Could not save.');
                            toastAfterRedirect(data.message);
                            location.reload();
                        });
                    }).catch(function (error) {
                        select.value = before ? before.value : 'not_sent';
                        toast(error.message, 'error');
                    }); };
                },
                send: function () {
                    var self = this;
                    var root = this.$root;
                    var option = root.querySelector('[data-supplier]').selectedOptions[0];
                    if (!option || !option.value) { toast('Pick the supplier first.', 'error'); return; }
                    var digits = (option.getAttribute('data-phone') || '').replace(/\D/g, '');
                    if (digits.length < 10) { toast(option.textContent + ' has no WhatsApp number. Add it under Suppliers.', 'error'); return; }
                    if (digits.charAt(0) === '0') digits = '88' + digits;
                    window.open('https://wa.me/' + digits + '?text=' + encodeURIComponent(this.message()), '_blank', 'noopener');
                    this.busy = true;
                    fetch(root.getAttribute('data-record'), {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: Object.assign({ 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, AJAX_HEADERS),
                        body: JSON.stringify({ supplier_id: option.value, note: this.note() })
                    }).then(function (r) {
                        if (!r.ok) throw new Error('not saved');
                        return r.json();
                    }).then(function (data) {
                        toastAfterRedirect(data.message);
                        location.reload();
                    }).catch(function () {
                        self.busy = false;
                        toast('WhatsApp opened, but this could not be marked as sent. Try again.', 'error');
                    });
                }
            };
        });

        /* Copies the text of the [data-copy-text] field in the component (the client review link). */
        Alpine.data('copyLink', function () {
            return {
                copy: function () {
                    var field = this.$root.querySelector('[data-copy-text]');
                    var done = function () { toast('Link copied.'); };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(field.value).then(done, function () { toast('Could not copy. Select the link and copy it.', 'error'); });
                        return;
                    }
                    field.select();
                    try { document.execCommand('copy'); done(); } catch (e) { toast('Could not copy. Select the link and copy it.', 'error'); }
                }
            };
        });

        /*
         * Install details for the engineer on WhatsApp: opens wa.me with the
         * prepared text for the number in the popup (88 added for local
         * numbers), or copies the text to paste anywhere.
         */
        Alpine.data('jobShare', function () {
            return {
                open: function () {
                    var dialog = this.$root.querySelector('dialog');
                    dialog.showModal();
                    if (!dialog.hasAttribute('data-ready')) {
                        dialog.setAttribute('data-ready', '');
                        dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
                    }
                },
                close: function () { this.$root.querySelector('dialog').close(); },
                text: function () { return this.$root.querySelector('[data-job-text]').value; },
                send: function () {
                    var digits = (this.$root.querySelector('[data-job-phone]').value || '').replace(/\D/g, '');
                    if (digits.length < 10) { toast('Type the WhatsApp number first.', 'error'); return; }
                    if (digits.charAt(0) === '0') digits = '88' + digits;
                    window.open('https://wa.me/' + digits + '?text=' + encodeURIComponent(this.text()), '_blank', 'noopener');
                },
                copy: function () {
                    var text = this.text();
                    var done = function () { toast('Install details copied.'); };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text).then(done, function () { toast('Could not copy. Select the text and copy it.', 'error'); });
                        return;
                    }
                    var area = this.$root.querySelector('[data-job-text]');
                    area.select();
                    try { document.execCommand('copy'); done(); } catch (e) { toast('Could not copy. Select the text and copy it.', 'error'); }
                }
            };
        });

        /*
         * Tabs: buttons with data-tab, panels with data-panel, inside one
         * x-data="tabs" with a data-tabs name. The open tab is remembered for
         * the page in sessionStorage, so a save (which reloads the region)
         * comes back to the same tab. Arrow keys move between tabs.
         */
        Alpine.data('tabs', function () {
            return {
                storeKey: function () {
                    return 'tab:' + location.pathname + ':' + (this.$root.getAttribute('data-tabs') || '');
                },
                init: function () {
                    var root = this.$root;
                    var saved = null;
                    try { saved = sessionStorage.getItem(this.storeKey()); } catch (e) { /* storage off */ }
                    // The server marks the tab to open first (for example Today, or Overdue when today is empty).
                    var first = root.querySelector('[data-tab].is-active') || root.querySelector('[data-tab]');
                    if (!first) return;
                    this.show(saved && root.querySelector('[data-tab="' + saved + '"]') ? saved : first.getAttribute('data-tab'), false);
                },
                show: function (tab, focus) {
                    var root = this.$root;
                    root.querySelectorAll('[data-tab]').forEach(function (button) {
                        var on = button.getAttribute('data-tab') === tab;
                        button.classList.toggle('is-active', on);
                        button.setAttribute('aria-selected', on ? 'true' : 'false');
                        button.tabIndex = on ? 0 : -1;
                        if (on && focus) button.focus();
                        if (on) centreInRow(button);
                    });
                    root.querySelectorAll('[data-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-panel') !== tab; });
                    // A shared scroll area would otherwise keep the last tab's scroll position.
                    var scroller = root.querySelector('.tab-panels');
                    if (scroller) scroller.scrollTop = 0;
                    try { sessionStorage.setItem(this.storeKey(), tab); } catch (e) { /* storage off */ }
                },
                pick: function (e) {
                    this.show(e.currentTarget.getAttribute('data-tab'), false);
                },
                key: function (e) {
                    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                    var buttons = Array.prototype.slice.call(this.$root.querySelectorAll('[data-tab]'));
                    var i = buttons.indexOf(e.currentTarget);
                    var next = buttons[(i + (e.key === 'ArrowRight' ? 1 : buttons.length - 1)) % buttons.length];
                    e.preventDefault();
                    this.show(next.getAttribute('data-tab'), true);
                }
            };
        });

        /*
         * Engineer select that knows the install: the server says who fits the
         * client's district and device count and who is already busy on the
         * day (one install a day), and the list is rebuilt best first. Busy
         * engineers stay visible but cannot be picked. Wrap the select in
         * x-data="engineerPicker" data-suggest="url" (data-deal on it or on the
         * form; data-plan="0" where the day is not being planned).
         */
        Alpine.data('engineerPicker', function () {
            return {
                timer: 0,
                ticket: 0,
                hintText: '',
                busyNames: {},
                init: function () {
                    var self = this;
                    var form = this.$root.closest('form');
                    if (!form) return;
                    form.addEventListener('change', function (e) {
                        var name = e.target.name || '';
                        if (name === 'engineer_id') self.showHint();
                        else if (/^(install_date|district|address|status)$|^items\[/.test(name)) self.later();
                    });
                    form.addEventListener('picker:refresh', function (e) {
                        // The shared status popup is reused row after row: drop the last row's answer first.
                        if (e.detail && e.detail.fresh) self.clear();
                        self.refresh();
                    });
                    if (this.$root.hasAttribute('data-deal') || form.querySelector('[data-item-rows]')) this.refresh();
                },
                later: function () {
                    var self = this;
                    clearTimeout(this.timer);
                    this.timer = setTimeout(function () { self.refresh(); }, 300);
                },
                clear: function () {
                    var root = this.$root;
                    this.ticket++;
                    this.hintText = '';
                    this.busyNames = {};
                    root.querySelectorAll('option').forEach(function (o) { o.disabled = false; });
                    this.showHint();
                },
                refresh: function () {
                    var self = this;
                    var root = this.$root;
                    var form = root.closest('form');
                    var field = function (name) { var f = form.querySelector('[name="' + name + '"]'); return f && !f.disabled ? f.value : ''; };
                    var url = new URL(root.getAttribute('data-suggest'), location.href);
                    var deal = root.getAttribute('data-deal') || form.getAttribute('data-deal') || '';
                    var status = field('status');
                    // Planning means picking a day: the sale form and Scheduled. Starting work checks today; marking it done checks nothing.
                    var planning = root.getAttribute('data-plan') !== '0' && status !== 'installed';
                    var date = !planning ? '' : (status === 'in_progress' ? today(0) : field('install_date'));
                    if (deal) url.searchParams.set('deal', deal);
                    if (date) url.searchParams.set('date', date);
                    if (!planning || status === 'in_progress') url.searchParams.set('plan', '0');
                    if (field('district')) url.searchParams.set('district', field('district'));
                    if (field('address')) url.searchParams.set('address', field('address'));
                    // The sale form counts its own device rows; elsewhere the saved sale's devices are used.
                    if (form.querySelector('[data-item-rows]')) {
                        var skip = (root.getAttribute('data-not-devices') || '').split('|');
                        var devices = 0;
                        form.querySelectorAll('[data-item-rows] .item-row').forEach(function (row) {
                            var name = row.querySelector('[data-name]').value.trim().replace(/,\s*\d+\s*pcs$/i, '').toLowerCase();
                            if ((row.querySelector('select').value || name) && skip.indexOf(name) === -1) {
                                devices += Math.max(1, parseInt(row.querySelector('[data-qty]').value, 10) || 1);
                            }
                        });
                        url.searchParams.set('devices', devices);
                    }
                    var ticket = ++this.ticket;
                    fetch(url.href, { headers: Object.assign({ Accept: 'application/json' }, AJAX_HEADERS), credentials: 'same-origin' })
                        .then(function (res) { return res.ok ? res.json() : Promise.reject(res.status); })
                        .then(function (data) { if (ticket === self.ticket) self.fill(data); })
                        // The plain list stays; saving still checks the engineer's day on the server.
                        .catch(function () { return null; });
                },
                fill: function (data) {
                    var root = this.$root;
                    var select = root.querySelector('select');
                    var current = select.value;
                    var groups = { held: [], best: [], other: [], busy: [] };
                    var busyNames = {};
                    data.engineers.forEach(function (e) {
                        groups[e.busy ? 'busy' : (e.held ? 'held' : (e.best ? 'best' : 'other'))].push(e);
                        if (e.busy) busyNames[e.id] = e.name + ' already has an install that day (' + e.why.replace(/^Busy: /, '') + '). Pick someone else or another date.';
                    });
                    select.querySelectorAll('optgroup, option:not([value=""])').forEach(function (el) { el.remove(); });
                    [['held', 'Kept for this day'], ['best', 'Best fit'], ['other', 'Others'], ['busy', 'Busy that day']].forEach(function (pair) {
                        var list = groups[pair[0]];
                        if (!list.length) return;
                        var group = document.createElement('optgroup');
                        group.label = pair[1];
                        list.forEach(function (e) {
                            // "Name (where they work)", plus the reason only when it matters: busy, kept for the day, already going there.
                            var text = e.name + (e.place ? ' (' + e.place + ')' : '') + (e.busy || e.held || e.trip ? ' · ' + e.why : '');
                            var option = new Option(text, e.id);
                            // The engineer already on this sale stays pickable, so the warning below explains the clash.
                            option.disabled = e.busy && String(e.id) !== current;
                            group.appendChild(option);
                        });
                        select.appendChild(group);
                    });
                    select.value = current;
                    this.hintText = data.hint;
                    this.busyNames = busyNames;
                    this.showHint();
                },
                showHint: function () {
                    var hint = this.$root.querySelector('[data-picker-hint]');
                    if (!hint) return;
                    var clash = this.busyNames[this.$root.querySelector('select').value] || '';
                    hint.classList.toggle('text-danger', !!clash);
                    hint.textContent = clash || this.hintText;
                }
            };
        });

        // Permissions page: a person on role defaults shows those, greyed out; "Own permissions" frees the boxes.
        Alpine.data('permRow', function () {
            return {
                init: function () {
                    var self = this;
                    this.$root.addEventListener('change', function (e) { if (e.target.matches('[data-perm-custom]')) self.sync(true); });
                    this.sync(false);
                },
                sync: function (switched) {
                    var root = this.$root;
                    var own = root.querySelector('[data-perm-custom]').value === '1';
                    root.querySelectorAll('.perm-box').forEach(function (box) {
                        if (!own) box.checked = box.getAttribute('data-default') === '1';
                        box.disabled = !own;
                    });
                    if (switched && own) root.querySelector('.perm-box').focus();
                }
            };
        });

        // Team member form: engineer type only for engineers, the district list only for freelancers.
        Alpine.data('engineerWork', function () {
            return {
                init: function () {
                    var self = this;
                    var form = this.$root.closest('form');
                    form.addEventListener('change', function (e) { if (e.target.id === 'role' || e.target.id === 'engineer_type') self.sync(); });
                    this.sync();
                },
                sync: function () {
                    var root = this.$root;
                    var role = root.closest('form').querySelector('#role');
                    var engineer = !role || role.value === 'engineer';
                    var freelance = engineer && root.querySelector('#engineer_type').value === 'freelance';
                    var show = function (selector, on) {
                        root.querySelectorAll(selector).forEach(function (box) {
                            box.hidden = !on;
                            box.querySelectorAll('input, select').forEach(function (i) { i.disabled = !on; });
                        });
                    };
                    show('[data-engineer-only]', engineer);
                    show('[data-freelance-only]', freelance);
                }
            };
        });

        // Cost claim form: cost lines and the running total.
        Alpine.data('claimForm', function () {
            return {
                next: 0,
                totalText: 'Tk 0',
                init: function () {
                    var self = this;
                    var root = this.$root;
                    this.next = root.querySelectorAll('.claim-line').length;
                    root.addEventListener('input', function () { self.recalc(); });
                    // ajaxForm resets the form after a save; recount once the reset has happened.
                    root.closest('form').addEventListener('reset', function () { setTimeout(function () { self.recalc(); }, 0); });
                    this.recalc();
                },
                addLine: function () {
                    var root = this.$root;
                    var rows = root.querySelector('[data-line-rows]');
                    rows.insertAdjacentHTML('beforeend', root.querySelector('template[data-line-template]').innerHTML.replace(/__i__/g, String(this.next++)));
                    var select = rows.lastElementChild.querySelector('select');
                    if (select) select.focus();
                },
                removeLine: function (e) {
                    var row = e.target.closest('.claim-line');
                    if (row && this.$root.querySelectorAll('.claim-line').length > 1) row.remove();
                    else if (row) row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                    this.recalc();
                },
                recalc: function () {
                    var sum = 0;
                    this.$root.querySelectorAll('.claim-line input[data-amount]').forEach(function (i) { sum += num(i); });
                    this.totalText = money(sum);
                }
            };
        });

        // Approve / reject / pay panels under a cost claim; one open at a time.
        Alpine.data('reviewPanel', function () {
            return {
                mode: '',
                show: function (mode) {
                    this.mode = this.mode === mode ? '' : mode;
                    var root = this.$root;
                    var self = this;
                    setTimeout(function () {
                        var panel = root.querySelector('.claim-panel:not([style*="display: none"]) input:not([type=hidden])');
                        if (panel && self.mode) panel.focus();
                    }, 30);
                },
                openApprove: function () { this.show('approve'); },
                openReject: function () { this.show('reject'); },
                openPay: function () { this.show('pay'); },
                close: function () { this.mode = ''; },
                get showApprove() { return this.mode === 'approve'; },
                get showReject() { return this.mode === 'reject'; },
                get showPay() { return this.mode === 'pay'; }
            };
        });

        /*
         * Sale form: device rows, running totals, a check whether the phone
         * number already belongs to a client, and filling the whole form from
         * a pasted installation requirement (read on the server by
         * RequirementParser). Filled fields stay highlighted until edited.
         */
        Alpine.data('dealForm', function () {
            return {
                next: 0,
                hardwareText: 'Tk 0',
                totalText: 'Tk 0',
                dueText: 'Tk 0',
                lookupTimer: 0,
                lookupState: '',
                foundName: '',
                foundUrl: '',
                foundDeals: '',
                foundFields: null,
                hasPaste: false,
                parsing: false,
                parsed: false,
                summaryText: '',
                step: 'form',
                addingSeller: false,
                sellerBusy: false,
                get sellerPanelHidden() { return !this.addingSeller; },
                openSellerAdd: function (name) {
                    var input = this.$root.querySelector('#quick_seller_name');
                    if (!input) return;
                    this.addingSeller = true;
                    if (typeof name === 'string') input.value = name;
                    input.focus({ preventScroll: typeof name === 'string' });
                },
                addSeller: function () {
                    var self = this;
                    var panel = this.$root.querySelector('[data-quick-seller]');
                    var input = this.$root.querySelector('#quick_seller_name');
                    var select = this.$root.querySelector('#sold_by');
                    if (!panel || !input || !select || this.sellerBusy) return;
                    if (!input.value.trim()) { input.focus(); return; }
                    this.sellerBusy = true;
                    fetch(panel.getAttribute('data-quick-seller'), {
                        method: 'POST',
                        headers: Object.assign({ 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, AJAX_HEADERS),
                        body: JSON.stringify({ name: input.value.trim() }),
                        credentials: 'same-origin'
                    })
                        .then(function (res) { return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, status: res.status, data: data }; }); })
                        .then(function (r) {
                            if (!r.ok) {
                                var errors = r.data.errors || {};
                                toast(errors.name ? errors.name[0] : (r.status === 419 ? 'This page was open too long. Refresh it and try again.' : 'Could not add the salesperson.'), 'error');
                                return;
                            }
                            var option = document.createElement('option');
                            option.value = String(r.data.id);
                            option.textContent = r.data.name;
                            select.appendChild(option);
                            select.value = option.value;
                            markFilled(select);
                            select.dispatchEvent(new Event('change', { bubbles: true }));
                            input.value = '';
                            self.addingSeller = false;
                            toast(r.data.message);
                        })
                        .catch(function () { toast('No connection. Check the internet and try again.', 'error'); })
                        .finally(function () { self.sellerBusy = false; });
                },
                init: function () {
                    var self = this;
                    var root = this.$root;
                    var paste = root.querySelector('#requirement_text');
                    this.hasPaste = !!(paste && paste.value.trim());
                    this.step = root.closest('form').classList.contains('is-pasting') ? 'paste' : 'form';
                    // On phones focusing would pop the keyboard over the hint; there the paste starts with a long press anyway.
                    if (this.step === 'paste' && paste && window.matchMedia('(min-width: 768px)').matches) paste.focus();
                    this.next = root.querySelectorAll('.item-row').length;
                    root.addEventListener('input', function () { self.recalc(); });
                    root.addEventListener('change', function () { self.recalc(); });
                    this.recalc();
                },
                appendRow: function () {
                    var root = this.$root;
                    var rows = root.querySelector('[data-item-rows]');
                    rows.insertAdjacentHTML('beforeend', root.querySelector('#item-template').innerHTML.replace(/__i__/g, String(this.next++)));
                    return rows.lastElementChild;
                },
                addItem: function () {
                    var select = this.appendRow().querySelector('select');
                    if (select) select.focus();
                },
                addPayment: function () {
                    var root = this.$root;
                    var rows = root.querySelector('[data-pay-rows]');
                    rows.insertAdjacentHTML('beforeend', root.querySelector('#pay-template').innerHTML.replace(/__p__/g, String(this.next++)));
                    root.querySelector('[data-pay-empty]').hidden = true;
                    rows.lastElementChild.querySelector('[data-pay-amount]').focus();
                    this.recalc();
                },
                removePayment: function (e) {
                    var row = e.target.closest('[data-pay-row]');
                    if (row) row.remove();
                    this.recalc();
                },
                trackPaste: function (e) {
                    this.hasPaste = e.target.value.trim() !== '';
                },
                clearPaste: function () {
                    var root = this.$root;
                    root.querySelector('#requirement_text').value = '';
                    this.hasPaste = false;
                    this.parsed = false;
                    root.querySelector('[data-warnings]').textContent = '';
                    root.querySelectorAll('.is-autofilled').forEach(function (el) { el.classList.remove('is-autofilled'); });
                },
                setStep: function (step) {
                    this.step = step;
                    this.$root.closest('form').classList.toggle('is-pasting', step === 'paste');
                    window.scrollTo(0, 0);
                },
                typeIt: function () {
                    this.setStep('form');
                    var first = this.$root.querySelector('#owner_name');
                    if (first) first.focus({ preventScroll: true });
                },
                pasteAgain: function () {
                    this.setStep('paste');
                    var paste = this.$root.querySelector('#requirement_text');
                    if (paste) paste.focus({ preventScroll: true });
                },
                get isPasteStep() { return this.step === 'paste'; },
                get isFormStep() { return this.step === 'form'; },
                get summaryLine() { return this.parsed ? this.summaryText : 'Have the requirement message? Paste it and the form fills itself.'; },
                get pasteLabel() { return this.parsed ? 'Paste again' : 'Paste requirement'; },
                get cannotParse() { return !this.hasPaste || this.parsing; },
                get parseLabel() { return this.parsing ? 'Reading...' : (this.parsed ? 'Fill again' : 'Fill the form'); },
                parse: function () {
                    var self = this;
                    var root = this.$root;
                    var text = root.querySelector('#requirement_text').value;
                    if (!text.trim() || this.parsing) return;
                    this.parsing = true;
                    fetch(root.getAttribute('data-parse'), {
                        method: 'POST',
                        headers: Object.assign({ 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, AJAX_HEADERS),
                        body: JSON.stringify({ text: text }),
                        credentials: 'same-origin'
                    })
                        .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
                        .then(function (result) { self.fill(result); })
                        .catch(function (status) { toast(status === 419 ? 'This page was open too long. Refresh it and try again.' : 'Could not read the requirement. Try again.', 'error'); })
                        .finally(function () { self.parsing = false; });
                },
                fill: function (result) {
                    var root = this.$root;
                    var fields = result.fields || {};
                    var count = 0;

                    root.querySelectorAll('.is-autofilled').forEach(function (el) { el.classList.remove('is-autofilled'); });
                    Object.keys(fields).forEach(function (name) {
                        var input = root.querySelector('[name="' + name + '"]:not([type=hidden])');
                        if (!input) return;
                        if (input.type === 'checkbox') input.checked = !!fields[name];
                        else input.value = fields[name];
                        markFilled(input);
                        count++;
                    });

                    var items = result.items || [];
                    if (items.length) {
                        root.querySelectorAll('[data-item-rows] .item-row').forEach(function (row) { row.remove(); });
                        var self = this;
                        items.forEach(function (item) {
                            var row = self.appendRow();
                            row.querySelector('select').value = item.product_id ? String(item.product_id) : '';
                            row.querySelector('input[data-name]').value = item.name;
                            row.querySelector('input[data-qty]').value = item.quantity;
                            row.querySelector('input[data-price]').value = item.unit_price;
                            row.querySelectorAll('select, input').forEach(markFilled);
                        });
                    }

                    var list = root.querySelector('[data-warnings]');
                    list.textContent = '';
                    (result.warnings || []).forEach(function (w) {
                        var li = document.createElement('li');
                        li.textContent = w;
                        list.appendChild(li);
                    });

                    // Someone new sold it: nobody is picked, and a manager can add them right here.
                    var soldBy = root.querySelector('#sold_by');
                    if (result.new_seller && soldBy) {
                        soldBy.value = '';
                        this.openSellerAdd(result.new_seller);
                    }

                    this.summaryText = 'Filled ' + count + ' fields' + (items.length ? ' and ' + items.length + ' devices' : '') + ' from the requirement. Highlighted fields came from the message; check each one, then tick the box at the bottom.';
                    this.parsed = true;
                    this.recalc();
                    this.lookup();
                    this.setStep('form');
                    refreshPicker(root);
                },
                removeItem: function (e) {
                    var row = e.target.closest('.item-row');
                    if (row) row.remove();
                    this.recalc();
                    refreshPicker(this.$root);
                },
                pickProduct: function (e) {
                    var option = e.target.selectedOptions[0];
                    var row = e.target.closest('.item-row');
                    row.querySelector('input[data-name]').value = option && option.value ? option.textContent.trim() : '';
                    if (option && option.dataset.defaultPrice !== undefined) row.querySelector('input[data-price]').value = option.dataset.defaultPrice;
                    this.recalc();
                },
                recalc: function () {
                    var root = this.$root;
                    var hardware = 0;
                    root.querySelectorAll('.item-row').forEach(function (row) {
                        hardware += num(row.querySelector('input[data-qty]')) * num(row.querySelector('input[data-price]'));
                    });
                    var total = Math.max(0, num(root.querySelector('#software_price')) + hardware - num(root.querySelector('#discount')));
                    var paid = root.querySelector('#advance') ? num(root.querySelector('#advance')) : parseFloat(root.getAttribute('data-paid') || '0');
                    // Payments being edited on the form: what they add up to now, maintenance left out.
                    if (root.querySelector('[data-pay-rows]')) {
                        paid = 0;
                        root.querySelectorAll('[data-pay-row]').forEach(function (row) {
                            var removed = row.querySelector('[data-pay-remove]');
                            row.classList.toggle('is-removed', !!(removed && removed.checked));
                            if (removed && removed.checked) return;
                            if (row.querySelector('[data-pay-type]').value === 'maintenance') return;
                            paid += num(row.querySelector('[data-pay-amount]'));
                        });
                    }
                    this.hardwareText = money(hardware);
                    this.totalText = money(total);
                    this.dueText = money(Math.max(0, total - paid));
                },
                lookup: function () {
                    var self = this;
                    var root = this.$root;
                    var input = root.querySelector('#phone');
                    clearTimeout(this.lookupTimer);
                    if (!root.hasAttribute('data-lookup')) return;
                    var digits = (input.value || '').replace(/\D/g, '');
                    if (digits.length < 11) { this.lookupState = ''; return; }
                    this.lookupTimer = setTimeout(function () {
                        var url = new URL(root.getAttribute('data-lookup'), location.href);
                        url.searchParams.set('phone', input.value);
                        fetch(url, { headers: Object.assign({ Accept: 'application/json' }, AJAX_HEADERS), credentials: 'same-origin' })
                            .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
                            .then(function (d) {
                                if (!d.found) { self.lookupState = 'new'; return; }
                                if (!d.visible) { self.lookupState = 'hidden'; return; }
                                self.lookupState = 'found';
                                self.foundName = d.name;
                                self.foundUrl = d.url;
                                self.foundDeals = d.deals === 1 ? '1 earlier sale' : d.deals + ' earlier sales';
                                self.foundFields = d.fields;
                            })
                            .catch(function () { self.lookupState = ''; });
                    }, 400);
                },
                fillClient: function () {
                    var root = this.$root;
                    var fields = this.foundFields || {};
                    Object.keys(fields).forEach(function (key) {
                        var input = root.querySelector('[name="' + key + '"]');
                        if (input && fields[key]) input.value = fields[key];
                    });
                    refreshPicker(root);
                    toast('Client details filled in.');
                },
                get isFound() { return this.lookupState === 'found'; },
                get isHidden() { return this.lookupState === 'hidden'; },
                get isNew() { return this.lookupState === 'new'; }
            };
        });
    });
})();
