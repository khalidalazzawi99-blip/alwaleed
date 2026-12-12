const notifications = document.querySelector('[data-notifications]');
const bell = notifications.querySelector('.bell');
const badge = notifications.querySelector('.unread-count');
const panel = notifications.querySelector('.notification-panel');
const list = notifications.querySelector('.notification-list');
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

async function request(url, options = {}) {
    const response = await fetch(url, {
        ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
    });

    if (!response.ok) throw new Error(response.statusText);
    return response.json();
}

function render(data) {
    badge.textContent = data.unread;
    badge.hidden = !data.unread;
    list.replaceChildren();

    for (const item of data.notifications) {
        const row = document.createElement(item.link ? 'a' : 'div');
        if (item.link) row.href = item.link;
        const title = document.createElement('strong');
        title.textContent = item.title;
        const message = document.createElement('p');
        message.textContent = item.message;
        const time = document.createElement('small');
        time.textContent = item.time;
        row.append(title, message, time);
        list.append(row);
    }

    if (!data.notifications.length) list.textContent = notifications.dataset.empty;
}

function setPanel(open) {
    panel.hidden = !open;
    bell.setAttribute('aria-expanded', String(open));
}

let pending = Promise.resolve();
function update(markRead = false) {
    pending = pending.then(async () => {
        const data = await request(notifications.dataset.listUrl);
        render(data);
        if (!markRead || !data.unread) return;

        await request(notifications.dataset.readUrl, { method: 'POST' });
        badge.hidden = true;
    }).catch(() => {
        if (!panel.hidden) list.textContent = notifications.dataset.error;
    });
}

bell.addEventListener('click', () => {
    const open = panel.hidden;
    setPanel(open);
    if (open) update(true);
});

document.addEventListener('click', (event) => {
    if (!notifications.contains(event.target)) setPanel(false);
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !panel.hidden) {
        setPanel(false);
        bell.focus();
    }
});

update();
setInterval(update, Number(notifications.dataset.pollMs));
