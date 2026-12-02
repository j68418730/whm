<style>
.dashboard-activity{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:start;gap:10px;margin-bottom:12px}
.dashboard-activity .activity-card{min-width:0;padding:0;margin:0;color:var(--text,#e8f1ff)}
.activity-card summary{display:flex;align-items:center;gap:8px;padding:10px 14px;cursor:pointer;list-style:none;font-size:13px;font-weight:600}
.activity-card summary::-webkit-details-marker{display:none}
.activity-card summary .activity-chevron{margin-left:auto;transition:transform .15s}
.activity-card[open] summary .activity-chevron{transform:rotate(180deg)}
.activity-count{border-radius:20px;padding:2px 8px;color:var(--text,#e8f1ff);background:rgba(0,140,255,.16);font-size:11px}
.activity-content{padding:10px 14px;border-top:1px solid var(--border,#17385b);font-size:13px}
.activity-content a{color:var(--primary-light,#71bbff)}
.activity-content ul{list-style:none;max-height:15rem;overflow:auto;margin:0;padding:0;overflow-wrap:anywhere}
.activity-content li{padding:7px 0;border-bottom:1px solid var(--border,#17385b)}
.activity-content li:last-child{border-bottom:0}
.activity-content p{margin:3px 0 0;color:var(--text-secondary,#a7b9cd);font-size:12px;white-space:pre-wrap}
.activity-links{display:flex;align-items:center;gap:6px 14px;flex-wrap:wrap}
.activity-update{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid var(--border,#17385b);font-size:13px}
.activity-update[hidden]{display:none}
.activity-dismiss{margin-left:auto;border:0;background:transparent;color:var(--text-secondary,#a7b9cd);cursor:pointer;font-size:13px;line-height:1;padding:2px 4px}
.activity-dismiss:hover{color:var(--text,#e8f1ff)}
.activity-content .activity-email{margin-top:8px}
@media(max-width:540px){.dashboard-activity{grid-template-columns:1fr}}
</style>

<div class="dashboard-activity" id="dashboardActivity">
    <details class="card activity-card">
        <summary><i class="bi bi-bell" aria-hidden="true"></i> Alerts <span class="activity-count" data-unread aria-live="polite">—</span><span class="activity-count" data-chat-count hidden></span><i class="bi bi-chevron-down activity-chevron" aria-hidden="true"></i></summary>
        <div class="activity-content">
            <?php
            $__updFile = BASE_PATH . '/storage/update_available.json';
            $__updBehind = 0;
            $__updKey = '';
            if (is_file($__updFile)) {
                $__updJson = json_decode((string)@file_get_contents($__updFile), true);
                if (!empty($__updJson['behind']) && (int)$__updJson['behind'] > 0) {
                    $__updBehind = (int)$__updJson['behind'];
                    $__updKey = trim((string)($__updJson['head'] ?? ''));
                    if ($__updKey === '') $__updKey = (string)$__updBehind;
                }
            }
            ?>
            <?php if ($__updBehind > 0): ?>
            <div class="activity-update" data-commits-row data-dismiss-key="commits-<?php echo htmlspecialchars($__updKey); ?>">
                <i class="bi bi-git" aria-hidden="true"></i>
                <strong>Update available</strong> &mdash; <?php echo $__updBehind; ?> commit(s) behind
                <a href="/admin/settings/update">Review update</a>
                <button type="button" class="activity-dismiss" data-row-dismiss title="Hide this notice">&#x2715;</button>
            </div>
            <?php endif; ?>
            <div class="activity-update" data-update-row hidden data-dismiss-key="">
                <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                <strong>Update available</strong> &mdash; <span data-update-label></span>
                <a href="/admin/settings/update">Update now</a>
                <button type="button" class="activity-dismiss" data-row-dismiss title="Hide this notice">&#x2715;</button>
            </div>
            <ul data-attack-list></ul>
            <div class="activity-links">
                <a href="/admin/notifications">All notifications</a>
                <a href="/admin/livechat" data-waiting>Live Chat</a>
                <a href="#" data-mark-read>Mark all read</a>
            </div>
            <div class="activity-email">
                <a href="/admin/email?tab=accounts">Server email</a>
                <p data-email-status>Loading server email alerts…</p>
                <ul data-email-list></ul>
            </div>
        </div>
    </details>

    <details class="card activity-card">
        <summary><i class="bi bi-people" aria-hidden="true"></i> Live Visitors <span class="activity-count" data-visitor-count aria-live="polite">—</span><i class="bi bi-chevron-down activity-chevron" aria-hidden="true"></i></summary>
        <div class="activity-content">
            <p data-visitor-status>Loading live visitors…</p>
            <ul data-visitor-list></ul>
            <a href="/admin/livechat">Open Live Chat</a>
        </div>
    </details>
</div>

<script>
(function () {
    const cards = document.getElementById('dashboardActivity');
    const unreadCount = cards.querySelector('[data-unread]');
    const attackList = cards.querySelector('[data-attack-list]');
    const chatLink = cards.querySelector('[data-waiting]');
    const chatCount = cards.querySelector('[data-chat-count]');
    const emailStatus = cards.querySelector('[data-email-status]');
    const emailList = cards.querySelector('[data-email-list]');
    const visitorCount = cards.querySelector('[data-visitor-count]');
    const visitorStatus = cards.querySelector('[data-visitor-status]');
    const visitorList = cards.querySelector('[data-visitor-list]');
    const updateRow = cards.querySelector('[data-update-row]');
    const updateLabel = cards.querySelector('[data-update-label]');
    const markRead = cards.querySelector('[data-mark-read]');
    const csrfToken = <?php echo json_encode($_csrf_token ?? ($_SESSION['_csrf_token'] ?? '')); ?>;
    const updateStore = 'ph_alert_dismissed';

    function element(tag, text) {
        const node = document.createElement(tag);
        node.textContent = text;
        return node;
    }

    function setText(node, text) {
        if (node.textContent !== text) node.textContent = text;
    }

    function link(text, url) {
        const node = element('a', text);
        node.href = url;
        return node;
    }

    function poll(url, interval, render, onError) {
        let pending = false;
        async function refresh() {
            if (pending || document.hidden) return;
            pending = true;
            try {
                const response = await fetch(url, {headers: {Accept: 'application/json'}});
                if (!response.ok) throw new Error('Dashboard feed unavailable');
                render(await response.json());
            } catch {
                if (onError) onError();
            } finally {
                pending = false;
            }
        }
        refresh();
        setInterval(refresh, interval);
    }

    const updateUnread = count => setText(unreadCount, count === null ? 'Unavailable' : count + ' unread');
    poll('/admin/notifications/api/latest?dashboard=1', 30000, data => {
        updateUnread(data.unread);
        attackList.replaceChildren(...data.notifications.map(alert => {
            const item = document.createElement('li');
            item.append(element('strong', alert.title), element('p', alert.message));
            return item;
        }));
    }, () => updateUnread(null));

    // Update notices live in this card instead of sticky banners, and stay
    // dismissed once the admin hides that specific notice.
    const dismissed = key => {
        try { return window.localStorage.getItem(updateStore) === key; } catch { return false; }
    };
    const dismissRow = (row, key) => {
        row.hidden = true;
        try { window.localStorage.setItem(updateStore, key); } catch {}
    };
    cards.querySelectorAll('[data-row-dismiss]').forEach(button => {
        button.addEventListener('click', () => {
            const row = button.closest('.activity-update');
            if (row) dismissRow(row, row.dataset.dismissKey || '');
        });
    });
    cards.querySelectorAll('[data-commits-row]').forEach(row => {
        if (row.dataset.dismissKey && dismissed(row.dataset.dismissKey)) row.hidden = true;
    });

    function showUpdateNotice(update) {
        const code = String(update.new_version_code || update.new_version || '');
        if (!code) return;
        updateRow.dataset.dismissKey = 'version-' + code;
        if (dismissed(updateRow.dataset.dismissKey)) return;
        updateLabel.textContent = (update.new_version || 'New version') + ' (v' + code + ')';
        updateRow.hidden = false;
    }
    poll('/api/version', 60000, data => {
        const update = data && data.update;
        if (!update || !update.update_available) return;
        showUpdateNotice(update);
    });

    // Dismissing server-email alerts marks them read so they stop coming back.
    if (markRead) {
        markRead.addEventListener('click', async event => {
            event.preventDefault();
            try {
                const body = new URLSearchParams({_csrf_token: csrfToken});
                const response = await fetch('/admin/notifications/mark-all-read', {method: 'POST', body});
                if (!response.ok) throw new Error('mark read failed');
                updateUnread(0);
                attackList.replaceChildren();
                emailList.replaceChildren();
                emailStatus.hidden = false;
                setText(emailStatus, 'No unread server email alerts.');
            } catch {
                updateUnread(null);
            }
        });
    }

    poll('/admin/livechat/waiting-count', 15000, data => {
        setText(chatLink, 'Live Chat · ' + data.waiting + ' waiting');
        setText(chatCount, data.waiting + ' chat waiting');
        chatCount.hidden = data.waiting === 0;
    }, () => {
        setText(chatLink, 'Live Chat');
        chatCount.hidden = true;
    });

    poll('/admin/notifications/api/server-email?dashboard=1', 15000, data => {
        emailList.replaceChildren(...data.alerts.map(alert => {
            const item = document.createElement('li');
            item.append(element('strong', alert.title), element('p', alert.message));
            return item;
        }));
        emailStatus.hidden = data.alerts.length > 0;
        setText(emailStatus, 'No unread server email alerts.');
    }, () => {
        setText(emailStatus, 'Could not refresh server email alerts.');
        emailStatus.hidden = false;
    });

    poll('/admin/livechat/visitors/online', 5000, visitors => {
        setText(visitorCount, visitors.length + ' online');
        visitorStatus.hidden = visitors.length > 0;
        setText(visitorStatus, 'No visitors online.');
        if (visitorList.contains(document.activeElement)) return;

        visitorList.replaceChildren(...visitors.map(visitor => {
            const item = document.createElement('li');
            const seconds = Number(visitor.time_on_site) || 0;
            const duration = seconds >= 60 ? Math.floor(seconds / 60) + 'm' : seconds + 's';
            const details = [visitor.browser, visitor.os, duration, visitor.ip_address, visitor.timezone];
            const actions = document.createElement('div');
            actions.className = 'activity-links';
            actions.append(link('Chat', '/admin/livechat'), link('Remote support', '/remote_support.php'));
            item.append(element('strong', visitor.name || 'Anonymous'),
                element('p', visitor.current_page || 'Homepage'),
                element('p', details.filter(Boolean).join(' · ')), actions);
            return item;
        }));
    }, () => {
        setText(visitorCount, 'Unavailable');
        setText(visitorStatus, 'Could not refresh live visitors.');
        visitorStatus.hidden = false;
    });
})();
</script>
