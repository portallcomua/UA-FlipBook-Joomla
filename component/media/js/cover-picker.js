(() => {
'use strict';
const pageInput=document.querySelector('[data-cover-page]'),canvas=document.querySelector('[data-cover-canvas]');
const urlInput=document.querySelector('[data-cover-pdf-url]'),status=document.querySelector('[data-cover-status]');
if(!pageInput||!canvas||!urlInput||!urlInput.value)return;
let pdf=null;
function loadLibrary(){
 if(window.pdfjsLib)return Promise.resolve(window.pdfjsLib);
 if(window.__uafbPdfJsPromise)return window.__uafbPdfJsPromise;
 window.__uafbPdfJsPromise=new Promise((resolve,reject)=>{
  const script=document.createElement('script');script.src=new URL('../vendor/pdfjs/pdf.js',document.querySelector('script[src*="cover-picker.js"]')?.src||location.href).href;script.async=true;
  script.onload=()=>{const lib=window.pdfjsLib;if(!lib){reject(new Error('PDF.js did not expose pdfjsLib'));return;}lib.GlobalWorkerOptions.workerSrc=new URL('../vendor/pdfjs/pdf.worker.js',script.src).href;resolve(lib);};
  script.onerror=()=>reject(new Error('PDF.js script could not be loaded: '+script.src));document.head.append(script);
 });return window.__uafbPdfJsPromise;
}
async function preview(){
 const requested=Math.max(1,Number.parseInt(pageInput.value||'1',10));pageInput.value=String(requested);status.textContent='Завантаження сторінки…';
 try{
  if(!pdf)pdf=await(await loadLibrary()).getDocument({url:urlInput.value,isEvalSupported:false,disableRange:true,disableStream:true}).promise;
  const number=Math.min(requested,pdf.numPages);if(number!==requested)pageInput.value=String(number);
  const page=await pdf.getPage(number),base=page.getViewport({scale:1}),viewport=page.getViewport({scale:Math.min(.7,260/base.height)});
  canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
  await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,background:'#fff'}).promise;page.cleanup();
  status.textContent='Сторінка '+number+' із '+pdf.numPages+'. Номер збережеться разом із каталогом.';
 }catch(error){status.textContent='Не вдалося показати PDF. Перевірте файл і спробуйте ще раз.';console.error('UA FlipBook cover preview:',error);}
}
document.querySelector('[data-cover-preview]')?.addEventListener('click',preview);
document.querySelector('[data-cover-prev]')?.addEventListener('click',()=>{pageInput.value=String(Math.max(1,Number(pageInput.value||1)-1));preview();});
document.querySelector('[data-cover-next]')?.addEventListener('click',()=>{pageInput.value=String(Math.min(999,Number(pageInput.value||1)+1));preview();});
pageInput.addEventListener('change',preview);
document.querySelector('[data-cover-file-select]')?.addEventListener('change',event=>{const option=event.target.selectedOptions?.[0];if(option?.dataset.pdfUrl){urlInput.value=option.dataset.pdfUrl;pdf=null;preview();}});
preview();
})();