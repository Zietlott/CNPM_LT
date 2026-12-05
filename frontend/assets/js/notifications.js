/**
 * FITZONE - Global Notifications Handler
 */
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnNotification');
    const badge = document.getElementById('notifBadge');
    const dropdown = document.getElementById('notifDropdown');
    const list = document.getElementById('notifList');
    const btnMarkAll = document.getElementById('btnMarkAllRead');

    if (!btn || !dropdown) return;

    function getNotificationCsrfToken() {
        return document.querySelector(
            '.sidebar-bottom input[name="csrf_token"]'
        )?.value || '';
    }

    async function markRead(body) {
        const response = await fetch('/backend/api/notification/read.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': getNotificationCsrfToken()
            },
            body: JSON.stringify(body),
            keepalive: true
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Không thể đánh dấu thông báo.');
        }
    }

    function notificationTarget(value) {
        if (typeof value !== 'string' || !value.startsWith('/frontend/pages/')) return '';
        const url = new URL(value, window.location.origin);
        return url.origin === window.location.origin && url.pathname.startsWith('/frontend/pages/')
            ? url.pathname + url.search + url.hash
            : '';
    }

    // Toggle dropdown
    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        const isOpen = dropdown.style.display === 'block';
        dropdown.style.display = isOpen ? 'none' : 'block';
        btn.setAttribute('aria-expanded', String(!isOpen));
        if (!isOpen) {
            fetchNotifications();
        }
    });

    // Close dropdown on click outside
    document.addEventListener('click', function (e) {
        if (!dropdown.contains(e.target) && !btn.contains(e.target)) {
            dropdown.style.display = 'none';
            btn.setAttribute('aria-expanded', 'false');
        }
    });

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || dropdown.style.display !== 'block') return;
        dropdown.style.display = 'none';
        btn.setAttribute('aria-expanded', 'false');
        btn.focus();
    });

    // Mark all as read
    if (btnMarkAll) {
        btnMarkAll.addEventListener('click', async function (e) {
            e.stopPropagation();
            try {
                await markRead({ all: true });
                badge.style.display = 'none';
                badge.textContent = '0';
                fetchNotifications();
            } catch (err) {
                console.error('Mark read error:', err);
            }
        });
    }

    // Fetch notifications
    async function fetchNotifications() {
        try {
            const res = await fetch('/backend/api/notification/list.php');
            if (!res.ok) return;
            const payload = await res.json();
            const data = payload.data || payload;

            const notifs = data.notifications || [];
            const unread = data.unread_count || 0;

            if (unread > 0) {
                badge.textContent = unread > 99 ? '99+' : unread;
                badge.style.display = 'inline-block';
            } else {
                badge.style.display = 'none';
            }

            renderNotifications(notifs);
        } catch (err) {
            console.error('Fetch notifications error:', err);
        }
    }

    function renderNotifications(notifs) {
        if (!list) return;
        if (!notifs || notifs.length === 0) {
            list.innerHTML = '<p class="notification-empty">Không có thông báo nào</p>';
            return;
        }

        list.innerHTML = notifs.map(n => {
            const isUnread = Number(n.is_read) === 0;
            const target = notificationTarget(n.target_url);
            const tag = target ? 'a' : 'button';
            const icons = { Booking: '📅', Reschedule: '📅', PaymentRefund: '💳', Membership: '▣' };

            return `
                <${tag} ${target ? `href="${escapeHtml(target)}"` : 'type="button"'} class="notif-item"
                    data-id="${Number(n.id)}" data-unread="${Number(isUnread)}">
                    <span class="notif-item__icon" aria-hidden="true">${icons[n.category] || '🔔'}</span>
                    <span class="notif-item__body">
                        <span class="notif-item__heading">
                            <strong>${escapeHtml(n.title)}</strong>
                            <span>${escapeHtml(formatNotifTime(n.created_at))}</span>
                        </span>
                        <span class="notif-item__content">${escapeHtml(n.content)}</span>
                    </span>
                </${tag}>
            `;
        }).join('');
    }

    list?.addEventListener('click', event => {
        const item = event.target.closest('.notif-item[data-unread="1"]');
        if (!item) return;
        // A link keeps its native navigation. Keep the read request alive during the page change.
        markRead({ id: Number(item.dataset.id) })
            .then(() => { if (dropdown.style.display === 'block') fetchNotifications(); })
            .catch(error => console.error('Mark notification read error:', error));
    });

    function formatNotifTime(dt) {
        if (!dt) return '';
        const d = new Date(dt.replace(' ', 'T'));
        if (isNaN(d.getTime())) return dt;
        const now = new Date();
        const diffMin = Math.floor((now - d) / 60000);
        if (diffMin < 1) return 'Vừa xong';
        if (diffMin < 60) return `${diffMin} phút trước`;
        const diffHours = Math.floor(diffMin / 60);
        if (diffHours < 24) return `${diffHours} giờ trước`;
        return `${String(d.getDate()).padStart(2,'0')}/${String(d.getMonth()+1).padStart(2,'0')}`;
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // Initial check
    fetchNotifications();
    // Poll every 45s
    setInterval(fetchNotifications, 45000);
});
