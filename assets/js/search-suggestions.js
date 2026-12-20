(() => {
    const input = document.getElementById('siteBookSearch');
    const box = document.getElementById('bookSearchSuggestions');
    if (!input || !box) return;
    const form = input.closest('form');
    const base = form.action.replace(/index\.php(?:\?.*)?$/, '');
    const keywords = JSON.parse(input.dataset.keywords || '[]');
    const normalise = (value) => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '')
        .replace(/đ/g, 'd').replace(/[^a-z0-9]+/g, ' ').trim();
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
        active = -1;
        const query = input.value.trim();
        const key = normalise(query);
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
        const appendLink = (url, label) => {
            const link = document.createElement('a');
            link.className = 'book-search-all';
            link.href = base + url;
            link.textContent = label;
            box.append(link);
        };
        const topics = keywords.filter((topic) => !key || topic.query.split('|').some((phrase) =>
            phrase.startsWith(key) || ` ${key} `.includes(` ${phrase} `)));
        topics.slice(0, key ? 3 : 6).forEach(({ label, example }) => {
            appendLink(`index.php?q=${encodeURIComponent(example)}`, label);
        });
        if (query) {
            if (items.length === 0) {
                appendLink(`index.php?vibe=${encodeURIComponent(query)}#mood-finder`, 'Tìm theo cảm xúc');
            }
            appendLink(`index.php?q=${encodeURIComponent(query)}`, 'Xem tất cả kết quả');
        }
        box.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    };
    const update = () => {
        close();
        const query = input.value.trim();
        if (!query) return render([]);
        if (query.length < 2) return;
        if (query.length > 80) return render([]);
        timer = setTimeout(async () => {
            const request = new AbortController();
            controller = request;
            try {
                const response = await fetch(`${base}search_suggest.php?q=${encodeURIComponent(query)}`, { signal: request.signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Search failed');
                const items = await response.json();
                if (!request.signal.aborted) render(items);
            } catch (error) { if (!request.signal.aborted) render([]); }
        }, 180);
    };
    input.addEventListener('focus', update);
    input.addEventListener('input', update);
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
