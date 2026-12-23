import { sanctumGet, sanctumPost } from '../utils/sanctum-client.js';

/**
 * TopBar の通知ポップオーバー（受講生 / コーチ）。
 *
 * - ベルクリックで開閉し、開くたびに GET /api/v1/notifications を取得して描画する
 * - タブ（全件 / 未読）は API の `tab` パラメータで絞り込む。件数は一覧の長さではなく `meta.unread_count` を使う
 * - 行クリック: POST /api/v1/notifications/{id}/read → 成功後に `meta.redirect_url` へ遷移
 * - 全件既読: POST /api/v1/notifications/read-all → バッジ・タブの件数を 0 にする
 * - 管理者（API が 403）はポップオーバー対象外のため、全通知ページへ遷移させる
 * - 通知の中身は textContent でのみ描画し、HTML を注入しない
 *
 * Blade 側の契約は notifications/_partials/notification-popover.blade.php と layouts/_partials/topbar.blade.php の
 * `data-notification-popover-*` 属性（変更しない）。
 */

const API_BASE = '/api/v1/notifications';
const BADGE_MAX = 99;

export function initNotificationPopover() {
    const root = document.querySelector('[data-notification-popover-root]');
    if (!root) return;

    const trigger = root.querySelector('[data-notification-popover-trigger]');
    const panel = root.querySelector('[data-notification-popover-panel]');
    const badge = root.querySelector('[data-notification-popover-badge]');
    const tabs = [...root.querySelectorAll('[data-notification-popover-tab]')];
    const unreadCountEl = root.querySelector('[data-notification-popover-unread-count]');
    const markAllBtn = root.querySelector('[data-notification-popover-mark-all]');
    const loadingEl = root.querySelector('[data-notification-popover-loading]');
    const emptyEl = root.querySelector('[data-notification-popover-empty]');
    const itemsEl = root.querySelector('[data-notification-popover-items]');
    const rowTemplate = root.querySelector('[data-notification-popover-row-template]');
    const footerLink = root.querySelector('[data-notification-popover-footer-link]');

    if (!trigger || !panel || !itemsEl || !rowTemplate) return;

    const fullPageUrl = footerLink?.getAttribute('href') ?? '/notifications';
    const initialBadge = Number.parseInt(badge?.textContent ?? '0', 10);

    let isOpen = false;
    let activeTab = 'all';
    let unreadCount = Number.isNaN(initialBadge) ? 0 : initialBadge;
    let busy = false;
    let requestSeq = 0;
    let errorEl = null;

    // ---- 表示の更新 ---------------------------------------------------------

    function renderCounts() {
        if (badge) {
            badge.textContent = unreadCount > BADGE_MAX ? `${BADGE_MAX}+` : String(unreadCount);
            badge.classList.toggle('hidden', unreadCount <= 0);
        }
        if (unreadCountEl) unreadCountEl.textContent = String(unreadCount);
        trigger.setAttribute('aria-label', `通知 (${unreadCount} 件未読)`);
    }

    function setLoading(on) {
        loadingEl?.classList.toggle('hidden', !on);
    }

    function clearItems() {
        itemsEl.replaceChildren();
        emptyEl?.classList.add('hidden');
        clearError();
    }

    function clearError() {
        errorEl?.remove();
        errorEl = null;
    }

    function showError(message) {
        clearError();
        errorEl = document.createElement('div');
        errorEl.setAttribute('role', 'alert');
        errorEl.className = 'p-6 text-center text-xs text-red-600';
        errorEl.textContent = message;
        itemsEl.after(errorEl);
    }

    function buildRow(notification) {
        const fragment = rowTemplate.content.cloneNode(true);
        const row = fragment.querySelector('[data-notification-popover-row]');
        const dot = fragment.querySelector('[data-notification-popover-row-dot]');
        const unread = notification.is_unread === true;

        row.setAttribute('href', notification.url);
        row.dataset.unread = String(unread);
        row.dataset.notificationId = notification.id;
        if (unread) row.classList.add('bg-primary-50/30');
        dot?.classList.toggle('invisible', !unread);

        fragment.querySelector('[data-notification-popover-row-title]').textContent = notification.title;
        fragment.querySelector('[data-notification-popover-row-message]').textContent = notification.message;
        fragment.querySelector('[data-notification-popover-row-time]').textContent = notification.created_at_human;

        return fragment;
    }

    function renderList(notifications) {
        clearItems();
        if (notifications.length === 0) {
            emptyEl?.classList.remove('hidden');
            return;
        }
        itemsEl.append(...notifications.map(buildRow));
    }

    function renderTabs() {
        tabs.forEach((tab) => {
            tab.setAttribute('aria-selected', String(tab.dataset.notificationPopoverTab === activeTab));
        });
    }

    // ---- API ---------------------------------------------------------------

    // 管理者(403)など対象外のときは、ポップオーバーを閉じて全通知ページへ誘導する
    function handleForbidden() {
        window.location.assign(fullPageUrl);
    }

    async function load() {
        const seq = ++requestSeq;
        clearItems();
        setLoading(true);
        try {
            const { data, meta } = await sanctumGet(`${API_BASE}?tab=${activeTab}`);
            if (seq !== requestSeq) return; // 後続のリクエストがあれば古い結果は捨てる
            unreadCount = meta.unread_count;
            renderCounts();
            renderList(data);
        } catch (error) {
            if (seq !== requestSeq) return;
            if (error.status === 403) return handleForbidden();
            showError(
                error.status === 401
                    ? 'ログインの有効期限が切れました。再読み込みしてログインしてください。'
                    : '通知を取得できませんでした。時間をおいて再度お試しください。',
            );
        } finally {
            if (seq === requestSeq) setLoading(false);
        }
    }

    async function markAsRead(row) {
        if (busy) return;
        busy = true;
        try {
            const { meta } = await sanctumPost(`${API_BASE}/${row.dataset.notificationId}/read`);
            unreadCount = meta.unread_count;
            renderCounts();
            window.location.assign(meta.redirect_url);
        } catch (error) {
            busy = false;
            if (error.status === 403) return handleForbidden();
            showError('通知を既読にできませんでした。時間をおいて再度お試しください。');
        }
    }

    async function markAllAsRead() {
        if (busy) return;
        busy = true;
        try {
            const { meta } = await sanctumPost(`${API_BASE}/read-all`);
            unreadCount = meta.unread_count;
            renderCounts();
            await load();
        } catch (error) {
            if (error.status === 403) return handleForbidden();
            showError('全件既読にできませんでした。時間をおいて再度お試しください。');
        } finally {
            busy = false;
        }
    }

    // ---- 開閉 --------------------------------------------------------------

    function open() {
        isOpen = true;
        panel.classList.remove('hidden');
        panel.classList.add('flex');
        panel.style.display = 'flex';
        // display を切り替えた次フレームで transition を発火させる
        requestAnimationFrame(() => panel.classList.remove('opacity-0', '-translate-y-1'));
        trigger.setAttribute('aria-expanded', 'true');
        load();
    }

    function close({ restoreFocus = false } = {}) {
        if (!isOpen) return;
        isOpen = false;
        panel.classList.add('opacity-0', '-translate-y-1');
        trigger.setAttribute('aria-expanded', 'false');
        window.setTimeout(() => {
            if (isOpen) return;
            panel.classList.add('hidden');
            panel.classList.remove('flex');
            panel.style.display = 'none';
        }, 150);
        if (restoreFocus) trigger.focus();
    }

    trigger.addEventListener('click', () => (isOpen ? close() : open()));

    document.addEventListener('click', (event) => {
        if (isOpen && !root.contains(event.target)) close();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen) close({ restoreFocus: true });
    });

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const next = tab.dataset.notificationPopoverTab;
            if (next === activeTab) return;
            activeTab = next;
            renderTabs();
            load();
        });
    });

    markAllBtn?.addEventListener('click', markAllAsRead);

    // 行クリックは通常の遷移を止め、既読化に成功してから遷移する
    itemsEl.addEventListener('click', (event) => {
        const row = event.target.closest('[data-notification-popover-row]');
        if (!row) return;
        event.preventDefault();
        markAsRead(row);
    });

    renderCounts();
    renderTabs();
}
