(() => {
    const input = document.getElementById('siteBookSearch');
    const box = document.getElementById('bookSearchSuggestions');
    if (!input || !box) return;
    const form = input.closest('form');
    const base = form.action.replace(/index\.php(?:\?.*)?$/, '');
    let timer;
    let controller;
    let active = -1;

    const close = () => {
        clearTimeout(timer);
        controller?.abort();
        box.hidden = true;
        box.replaceChildren();
        input.setAttribute('aria-expanded', 'false');
        active = -1;
    };
    const render = (items) => {
        box.replaceChildren();
        items.forEach((item) => {
            const link = document.createElement('a');
            link.className = 'book-search-suggestion';
            link.setAttribute('role', 'option');
            link.href = `${base}detail.php?id=${encodeURIComponent(item.product_id)}`;
            const title = document.createElement('strong');
            title.textContent = item.title;
            const info = document.createElement('small');
            info.textContent = `${item.category_name} · ${item.author || 'Chưa rõ tác giả'}${Number(item.stock) < 1 ? ' · Hết hàng' : ''}`;
            link.append(title, info);
            box.append(link);
        });
        const all = document.createElement('a');
        all.className = 'book-search-all';
        all.href = `${base}index.php?q=${encodeURIComponent(input.value.trim())}`;
        all.textContent = 'Xem tất cả kết quả';
        box.append(all);
        box.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    };
    input.addEventListener('input', () => {
        close();
        const query = input.value.trim();
        if (query.length < 2 || query.length > 80) return;
        timer = setTimeout(async () => {
            const request = new AbortController();
            controller = request;
            try {
                const response = await fetch(`${base}search_suggest.php?q=${encodeURIComponent(query)}`, { signal: request.signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Search failed');
                const items = await response.json();
                if (!request.signal.aborted) render(items);
            } catch (error) { if (!request.signal.aborted) close(); }
        }, 180);
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') return close();
        if (box.hidden) return;
        const options = [...box.querySelectorAll('a')];
        if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            options[active]?.click();
            return;
        }
        if (!['ArrowDown', 'ArrowUp'].includes(event.key) || options.length === 0) return;
        event.preventDefault();
        active = active < 0
            ? (event.key === 'ArrowDown' ? 0 : options.length - 1)
            : (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
        options.forEach((option, i) => option.classList.toggle('is-active', i === active));
    });
    document.addEventListener('click', (event) => { if (!form.contains(event.target)) close(); });
    form.addEventListener('submit', close);
})();
