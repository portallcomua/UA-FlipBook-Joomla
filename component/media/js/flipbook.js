(() => {
    'use strict';

    const root = document.querySelector('[data-uaflipbook]');
    if (!root) return;

    const docs = JSON.parse(root.querySelector('[data-pdfs]')?.textContent || '[]');
    const grid = root.querySelector('[data-grid]');
    const search = root.querySelector('[data-search]');
    const viewer = root.querySelector('[data-viewer]');
    const left = viewer.querySelector('[data-page-left]');
    const right = viewer.querySelector('[data-page-right]');
    const leftContext = left.getContext('2d');
    const rightContext = right.getContext('2d');
    const errorBox = viewer.querySelector('[data-viewer-error]');
    const mobile = window.matchMedia('(max-width: 640px)');
    const coverCache = new Map();

    let filtered = docs;
    let page = 1;
    let pdf = null;
    let zoom = 1;
    let touchStart = null;
    let mouseStart = null;
    let pdfLibraryPromise = null;
    let searchTimer = null;
    let renderToken = 0;

    const message = (key, fallback) => root.dataset[key] || fallback;
    const pageStep = () => mobile.matches ? 1 : 2;
    const library = () => {
        if (!pdfLibraryPromise) {
            pdfLibraryPromise = import('../vendor/pdfjs/pdf.mjs').then((pdfjs) => {
                pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.mjs', import.meta.url).href;
                return pdfjs;
            });
        }
        return pdfLibraryPromise;
    };
    const loadPdf = async (url) => (await library()).getDocument({ url }).promise;

    async function drawPage(number, canvas, context, token) {
        const loadedPage = await pdf.getPage(number);
        if (token !== renderToken) return;
        const base = loadedPage.getViewport({ scale: 1 });
        const availableWidth = mobile.matches ? viewer.clientWidth - 48 : (viewer.clientWidth / 2) - 44;
        const scale = Math.min(1.4, zoom, Math.max(0.2, availableWidth / base.width));
        const viewport = loadedPage.getViewport({ scale });
        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);
        await loadedPage.render({ canvasContext: context, viewport }).promise;
    }

    async function paint() {
        if (!pdf) return;
        const token = ++renderToken;
        const step = pageStep();
        const first = Math.min(page, pdf.numPages);
        const second = step === 2 ? Math.min(page + 1, pdf.numPages) : 0;
        left.hidden = false;
        right.hidden = !second || second <= first;
        try {
            await drawPage(first, left, leftContext, token);
            if (second > first) await drawPage(second, right, rightContext, token);
            if (token !== renderToken) return;
            viewer.querySelector('[data-page-label]').textContent =
                second > first ? first + '–' + second + ' / ' + pdf.numPages : first + ' / ' + pdf.numPages;
            viewer.querySelector('[data-page-count]').textContent =
                pdf.numPages + ' ' + message('pagesLabel', 'pages');
            const range = viewer.querySelector('[data-page-range]');
            range.max = pdf.numPages;
            range.value = first;
            viewer.querySelector('[data-prev]').disabled = page <= 1;
            viewer.querySelector('[data-next]').disabled = page + step > pdf.numPages;
        } catch (error) {
            if (token === renderToken) showError(error);
        }
    }

    function showError(error) {
        if (errorBox) {
            errorBox.textContent = message('pdfError', 'Unable to load PDF');
            errorBox.hidden = false;
        }
        console.error('UA FlipBook PDF error:', error);
    }

    function turn(direction) {
        if (!pdf) return;
        page = Math.max(1, Math.min(pdf.numPages, page + direction * pageStep()));
        paint();
    }

    function closeViewer() {
        renderToken++;
        viewer.hidden = true;
        document.body.classList.remove('uafb-lock');
        if (pdf && typeof pdf.destroy === 'function') pdf.destroy();
        pdf = null;
    }

    async function openBook(documentItem) {
        viewer.hidden = false;
        document.body.classList.add('uafb-lock');
        viewer.querySelector('[data-book-title]').textContent = documentItem.title;
        if (errorBox) errorBox.hidden = true;
        page = 1;
        zoom = 1;
        renderToken++;
        if (pdf && typeof pdf.destroy === 'function') pdf.destroy();
        pdf = null;
        try {
            pdf = await loadPdf(documentItem.url);
            await paint();
        } catch (error) {
            showError(error);
        }
    }

    async function renderCover(documentItem) {
        if (coverCache.has(documentItem.url)) return coverCache.get(documentItem.url);
        const task = (async () => {
            const coverPdf = await loadPdf(documentItem.url);
            try {
                const firstPage = await coverPdf.getPage(1);
                const viewport = firstPage.getViewport({ scale: 0.42 });
                const canvas = document.createElement('canvas');
                canvas.width = Math.ceil(viewport.width);
                canvas.height = Math.ceil(viewport.height);
                await firstPage.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                return canvas;
            } finally {
                if (typeof coverPdf.destroy === 'function') await coverPdf.destroy();
            }
        })();
        coverCache.set(documentItem.url, task);
        try {
            const canvas = await task;
            coverCache.set(documentItem.url, canvas);
            return canvas;
        } catch (error) {
            coverCache.delete(documentItem.url);
            throw error;
        }
    }

    function renderCards() {
        grid.replaceChildren();
        filtered.forEach((documentItem) => {
            const card = document.createElement('article');
            card.className = 'uafb-card';
            const button = document.createElement('button');
            button.className = 'uafb-cover';
            button.type = 'button';
            button.setAttribute('aria-label', documentItem.title);
            button.addEventListener('click', () => openBook(documentItem));
            const heading = document.createElement('h3');
            const titleLink = document.createElement('a');
            titleLink.href = documentItem.url;
            titleLink.target = '_blank';
            titleLink.rel = 'noopener';
            titleLink.textContent = documentItem.title;
            titleLink.setAttribute('aria-label', documentItem.title + ' — PDF');
            heading.append(titleLink);
            card.append(button, heading);
            grid.append(card);

            renderCover(documentItem).then((canvas) => {
                if (button.isConnected) button.replaceChildren(canvas);
            }).catch(() => {
                if (button.isConnected) button.textContent = message('pdfLabel', 'PDF');
            });
        });
    }

    search?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            const term = search.value.trim().toLocaleLowerCase();
            filtered = docs.filter((item) => item.title.toLocaleLowerCase().includes(term));
            renderCards();
        }, 180);
    });

    viewer.querySelector('[data-close]').addEventListener('click', closeViewer);
    viewer.querySelector('[data-prev]').addEventListener('click', () => turn(-1));
    viewer.querySelector('[data-next]').addEventListener('click', () => turn(1));
    viewer.querySelector('[data-zoom-in]').addEventListener('click', () => {
        zoom = Math.min(2, zoom + 0.15);
        paint();
    });
    viewer.querySelector('[data-zoom-out]').addEventListener('click', () => {
        zoom = Math.max(0.5, zoom - 0.15);
        paint();
    });
    viewer.querySelector('[data-fullscreen]').addEventListener('click', () => viewer.requestFullscreen?.());
    viewer.querySelector('[data-page-range]').addEventListener('input', (event) => {
        page = Number(event.target.value);
        paint();
    });

    mobile.addEventListener?.('change', () => {
        if (pdf) {
            page = Math.max(1, Math.min(pdf.numPages, page));
            paint();
        }
    });

    viewer.addEventListener('touchstart', (event) => {
        touchStart = event.changedTouches[0].screenX;
    }, { passive: true });
    viewer.addEventListener('touchend', (event) => {
        if (touchStart === null) return;
        const distance = event.changedTouches[0].screenX - touchStart;
        if (Math.abs(distance) > 40) turn(distance < 0 ? 1 : -1);
        touchStart = null;
    }, { passive: true });
    viewer.addEventListener('mousedown', (event) => {
        if (!event.target.closest('button,input')) mouseStart = event.clientX;
    });
    viewer.addEventListener('mouseup', (event) => {
        if (mouseStart === null) return;
        const distance = event.clientX - mouseStart;
        if (Math.abs(distance) > 40) turn(distance < 0 ? 1 : -1);
        mouseStart = null;
    });

    document.addEventListener('keydown', (event) => {
        if (viewer.hidden) return;
        if (event.key === 'Escape') closeViewer();
        if (event.key === 'ArrowRight') turn(1);
        if (event.key === 'ArrowLeft') turn(-1);
    });

    renderCards();
})();
