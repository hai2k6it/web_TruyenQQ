(() => {
    const overlay = document.querySelector('.page-transition');
    if (!overlay) return;

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduceMotion && window.performance && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') {
        overlay.classList.add('is-entering');
        window.setTimeout(() => overlay.classList.remove('is-entering'), 520);
    }

    window.addEventListener('pageshow', () => document.body.classList.remove('is-leaving'));
    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || reduceMotion || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (link.target || link.hasAttribute('download') || link.dataset.noTransition !== undefined) return;

        const destination = new URL(link.href, window.location.href);
        if (destination.origin !== window.location.origin || (destination.pathname === window.location.pathname && destination.search === window.location.search) || (link.hash && destination.pathname === window.location.pathname && destination.search === window.location.search)) return;
        if (!['http:', 'https:'].includes(destination.protocol)) return;

        event.preventDefault();
        document.body.classList.add('is-leaving');
        window.setTimeout(() => window.location.assign(destination.href), 300);
    });
})();
