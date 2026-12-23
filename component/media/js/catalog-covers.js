(() => {
    'use strict';
    const canvases = [...document.querySelectorAll('canvas[data-cover-url]')];
    if (!canvases.length) return;
    let libraryPromise;
    const library = () => libraryPromise ||= import('../vendor/pdfjs/pdf.mjs').then((pdfjs) => {
        pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.mjs', import.meta.url).href;
        return pdfjs;
    });
    canvases.forEach(async (canvas) => {
        try {
            const pdfjs = await library();
            const pdf = await pdfjs.getDocument({url:canvas.dataset.coverUrl}).promise;
            const number = Math.max(1, Math.min(pdf.numPages, Number(canvas.dataset.coverPage || 1)));
            const page = await pdf.getPage(number);
            const base = page.getViewport({scale:1});
            const viewport = page.getViewport({scale:Math.min(0.8, 220/base.width)});
            canvas.width = Math.ceil(viewport.width);
            canvas.height = Math.ceil(viewport.height);
            await page.render({canvasContext:canvas.getContext('2d'),viewport}).promise;
            if (typeof pdf.destroy === 'function') await pdf.destroy();
        } catch (error) {
            canvas.parentElement.textContent = 'PDF';
            console.error('UA FlipBook catalog cover:', error);
        }
    });
})();