(() => {
'use strict';
const canvases=[...document.querySelectorAll('canvas[data-cover-url]')];if(!canvases.length)return;
function pdfLibrary(){
 if(window.pdfjsLib)return Promise.resolve(window.pdfjsLib);
 if(window.__uafbPdfJsPromise)return window.__uafbPdfJsPromise;
 window.__uafbPdfJsPromise=new Promise((resolve,reject)=>{
  const script=document.createElement('script');script.src=new URL('../vendor/pdfjs/pdf.js',document.querySelector('script[src*="catalog-covers.js"]')?.src||location.href).href;script.async=true;
  script.onload=()=>{const lib=window.pdfjsLib;if(!lib){reject(new Error('PDF.js did not expose pdfjsLib'));return;}lib.GlobalWorkerOptions.workerSrc=new URL('../vendor/pdfjs/pdf.worker.js',script.src).href;resolve(lib);};
  script.onerror=()=>reject(new Error('PDF.js script could not be loaded: '+script.src));document.head.append(script);
 });return window.__uafbPdfJsPromise;
}
async function render(canvas,lib){
 let pdf;try{
  pdf=await lib.getDocument({url:canvas.dataset.coverUrl,isEvalSupported:false,disableRange:true,disableStream:true}).promise;
  const number=Math.max(1,Math.min(pdf.numPages,Number(canvas.dataset.coverPage||1))),page=await pdf.getPage(number),base=page.getViewport({scale:1});
  const viewport=page.getViewport({scale:Math.min(.85,220/base.width,330/base.height)});
  canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
  await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,background:'#fff'}).promise;page.cleanup();
 }catch(error){canvas.parentElement.textContent='PDF';console.error('UA FlipBook catalog cover:',error);}
 finally{if(pdf?.destroy)await pdf.destroy();}
}
(async()=>{try{const lib=await pdfLibrary();let next=0;const worker=async()=>{while(next<canvases.length){const canvas=canvases[next++];await render(canvas,lib);}};await Promise.all([worker(),worker()]);}catch(error){canvases.forEach(canvas=>{canvas.parentElement.textContent='PDF';});console.error('UA FlipBook PDF.js:',error);}})();
})();