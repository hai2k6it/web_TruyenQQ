(() => {
    const widget = document.querySelector('.ai-chat-widget');
    if (!widget) return;

    const launcher = widget.querySelector('.ai-chat-launcher');
    const panel = widget.querySelector('.ai-chat-panel');
    const closeButton = widget.querySelector('.ai-chat-close');
    const form = widget.querySelector('.ai-chat-form');
    const input = widget.querySelector('.ai-chat-input');
    const messages = widget.querySelector('.ai-chat-messages');
    const csrfToken = widget.dataset.csrf || '';
    const endpoint = widget.dataset.endpoint;
    const history = [];
    let catalogContext = {};
    let busy = false;

    const addMessage = (role, text) => {
        const bubble = document.createElement('div');
        bubble.className = 'ai-message ai-message-' + role;
        bubble.textContent = text;
        messages.appendChild(bubble);
        messages.scrollTop = messages.scrollHeight;
        return bubble;
    };

    const addProducts = (products) => {
        for (const product of products || []) {
            const link = document.createElement('a');
            link.className = 'ai-product-link';
            link.href = 'detail.php?id=' + encodeURIComponent(product.product_id);
            const name = document.createElement('strong');
            name.textContent = product.title;
            const details = document.createElement('span');
            details.textContent = product.author + ' · ' + Number(product.price).toLocaleString('vi-VN') + ' đ';
            link.append(name, details);
            messages.appendChild(link);
        }
        messages.scrollTop = messages.scrollHeight;
    };

    const setOpen = (open) => {
        panel.hidden = !open;
        launcher.setAttribute('aria-expanded', String(open));
        if (open) input.focus();
    };

    launcher.addEventListener('click', () => setOpen(panel.hidden));
    closeButton.addEventListener('click', () => setOpen(false));

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = input.value.trim();
        if (!message || busy) return;

        addMessage('user', message);
        input.value = '';
        busy = true;
        const pending = addMessage('assistant', 'Okarun đang trả lời…');
        form.querySelector('button[type="submit"]').disabled = true;

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: csrfToken, message, history: history.slice(-8), catalog_context: catalogContext }),
            });
            const responseText = await response.text();
            let data;
            try {
                data = JSON.parse(responseText);
            } catch {
                throw new Error('Máy chủ trả về lỗi PHP thay vì JSON. Kiểm tra nhật ký lỗi PHP của XAMPP.');
            }
            if (!response.ok) throw new Error(data.error || 'Chưa gửi được tin nhắn.');
            catalogContext = { ...(data.catalog_context || catalogContext), category_picker: data.category_picker === true };
            pending.textContent = data.reply;
            messages.scrollTop = messages.scrollHeight;
            history.push({ role: 'user', content: message }, { role: 'assistant', content: data.reply });
            if (history.length > 8) history.splice(0, history.length - 8);
            addProducts(data.products);
        } catch (error) {
            pending.textContent = error.message || 'Có lỗi kết nối. Bạn thử lại nhé.';
        } finally {
            busy = false;
            form.querySelector('button[type="submit"]').disabled = false;
            input.focus();
        }
    });
})();
