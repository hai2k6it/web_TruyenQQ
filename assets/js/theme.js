(() => {
    const root = document.documentElement;
    const key = 'smartbook-theme';
    const stored = localStorage.getItem(key);
    const preferred = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    const setTheme = (theme) => {
        root.dataset.theme = theme;
        document.querySelectorAll('[data-theme-icon]').forEach((icon) => {
            icon.className = theme === 'dark' ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
        });
        document.querySelectorAll('.theme-toggle').forEach((button) => {
            button.setAttribute('aria-label', theme === 'dark' ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối');
            button.title = theme === 'dark' ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối';
        });
    };
    setTheme(stored === 'dark' || stored === 'light' ? stored : preferred);
    document.querySelectorAll('.theme-toggle').forEach((button) => button.addEventListener('click', () => {
        const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
        localStorage.setItem(key, next);
        setTheme(next);
    }));
})();
