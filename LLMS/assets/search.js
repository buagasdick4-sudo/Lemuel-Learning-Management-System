(() => {
    let timer;
    let controller;
    let requestId = 0;

    const tableSelector = () => document.querySelector('.user-table-card') ? '.user-table-card' : '.table-card';

    async function loadResults(url) {
        const thisRequest = ++requestId;
        if (controller) {
            controller.abort();
        }
        controller = new AbortController();
        const target = document.querySelector(tableSelector());
        const activeSearch = target?.querySelector('input[type="search"]');
        const searchValue = activeSearch?.value ?? '';
        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) {
                throw new Error(`Search failed (${response.status}).`);
            }
            const html = await response.text();
            const nextDocument = new DOMParser().parseFromString(html, 'text/html');
            const replacement = nextDocument.querySelector(tableSelector());
            if (!target || !replacement) {
                throw new Error('Search results could not be displayed.');
            }
            if (thisRequest !== requestId) {
                return;
            }
            target.replaceWith(replacement);
            history.pushState({}, '', url);
            const nextSearch = replacement.querySelector('input[type="search"]');
            if (nextSearch) {
                nextSearch.focus();
                nextSearch.setSelectionRange(searchValue.length, searchValue.length);
            }
            document.querySelector('.search-error')?.remove();
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            const notice = document.createElement('div');
            notice.className = 'notice error search-error';
            notice.textContent = error.message || 'Search is temporarily unavailable.';
            document.querySelector('.main-area')?.prepend(notice);
        }
    }

    document.addEventListener('input', (event) => {
        const input = event.target.closest('.search-form input[type="search"]');
        if (!input) {
            return;
        }
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
            const url = new URL(input.form.action || window.location.href, window.location.href);
            url.search = new URLSearchParams(new FormData(input.form)).toString();
            loadResults(url);
        }, 250);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('.search-form');
        if (!form) {
            return;
        }
        event.preventDefault();
        window.clearTimeout(timer);
        const url = new URL(form.action || window.location.href, window.location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        loadResults(url);
    });

    document.addEventListener('click', (event) => {
        const link = event.target.closest('.pagination a');
        if (link) {
            event.preventDefault();
            loadResults(new URL(link.href, window.location.href));
        }
    });

    window.addEventListener('popstate', () => loadResults(window.location.href));
})();
