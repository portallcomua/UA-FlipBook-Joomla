(() => {
    'use strict';
    const pageInput = document.querySelector('[data-cover-page]');
    const canvas = document.querySelector('[data-cover-canvas]');
    const urlInput = document.querySelector('[data-cover-pdf-url]');
    const status = document.querySelector('[data-cover-status]');
    if (!pageInput || !canvas || !urlInput || !urlInput.value) return;
    let pdf = null;
    let libraryPromise = null;
    const loadLibrary = () => libraryPromise ||= import('../vendor/pdfjs/pdf.mjs').then((pdfjs) => {
        pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.mjs', import.meta.url).href;
        return pdfjs;
    });
    async function preview() {
        const requested = Math.max(1, Number.parseInt(pageInput.value || '1', 10));
        pageInput.value = String(requested);
        status.textContent = 'Завантаження сторінки…';
        try {
            if (!pdf) pdf = await (await loadLibrary()).getDocument({url: urlInput.value}).promise;
            const pageNumber = Math.min(requested, pdf.numPages);
            if (pageNumber !== requested) pageInput.value = String(pageNumber);
            const item = await pdf.getPage(pageNumber);
            const base = item.getViewport({scale:1});
            const viewport = item.getViewport({scale:Math.min(0.7, 260/base.height)});
            canvas.width = Math.ceil(viewport.width);
            canvas.height = Math.ceil(viewport.height);
            await item.render({canvasContext:canvas.getContext('2d'), viewport}).promise;
            status.textContent = 'Сторінка ' + pageNumber + ' із ' + pdf.numPages + '. Номер збережеться разом із каталогом.';
        } catch (error) {
            status.textContent = 'Не вдалося показати PDF. Перевірте файл і спробуйте ще раз.';
            console.error('UA FlipBook cover preview:', error);
        }
    }
    document.querySelector('[data-cover-preview]')?.addEventListener('click', preview);
    document.querySelector('[data-cover-prev]')?.addEventListener('click', () => {pageInput.value=String(Math.max(1,Number(pageInput.value||1)-1));preview();});
    document.querySelector('[data-cover-next]')?.addEventListener('click', () => {pageInput.value=String(Math.min(999,Number(pageInput.value||1)+1));preview();});
    pageInput.addEventListener('change', preview);
    document.querySelector('[data-cover-file-select]')?.addEventListener('change', (event) => {
        const option = event.target.selectedOptions?.[0];
        if (option?.dataset.pdfUrl) {
            urlInput.value = option.dataset.pdfUrl;
            pdf = null;
            preview();
        }
    });
    preview();
})();