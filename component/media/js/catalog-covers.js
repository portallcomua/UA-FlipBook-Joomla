(() => {
'use strict';
const canvases=[...document.querySelectorAll('canvas[data-cover-url]')];
if(!canvases.length)return;
function pdfLibrary(){
 if(window.pdfjsLib){window.pdfjsLib.GlobalWorkerOptions.workerSrc=new URL('../vendor/pdfjs/pdf.worker.js',import.meta.url).href;return Promise.resolve(window.pdfjsLib);}
 if(window.__uafbPdfJsPromise)return window.__uafbPdfJsPromise;
 window.__uafbPdfJsPromise=new Promise((resolve,reject)=>{
  const script=document.createElement('script');script.src=new URL('../vendor/pdfjs/pdf.js',import.meta.url).href;script.async=true;
  script.onload=()=>{const lib=window.pdfjsLib;if(!lib){reject(new Error('PDF.js did not expose pdfjsLib'));return;}lib.GlobalWorkerOptions.workerSrc=new URL('../vendor/pdfjs/pdf.worker.js',import.meta.url).href;resolve(lib);};
  script.onerror=()=>reject(new Error('PDF.js script could not be loaded: '+script.src));document.head.append(script);
 });
 return window.__uafbPdfJsPromise;
}
async function loadPdf(lib,url){
 try{return await lib.getDocument({url,isEvalSupported:false,disableRange:true,disableStream:true,useWorkerFetch:false}).promise;}
 catch(firstError){
  const response=await fetch(url,{credentials:'same-origin',cache:'no-store'});
  if(!response.ok)throw new Error('PDF HTTP '+response.status+': '+firstError.message);
  const data=await response.arrayBuffer();
  if(data.byteLength<5||new TextDecoder().decode(data.slice(0,5))!=='%PDF-')throw new Error('The cover source did not return a PDF file');
  return lib.getDocument({data:new Uint8Array(data),isEvalSupported:false}).promise;
 }
}
async function render(canvas,lib){
 let pdf;
 try{
  pdf=await loadPdf(lib,canvas.dataset.coverUrl);
  const requested=Math.max(1,Number.parseInt(canvas.dataset.coverPage||'1',10)||1);
  const number=Math.min(requested,pdf.numPages),page=await pdf.getPage(number),base=page.getViewport({scale:1});
  const viewport=page.getViewport({scale:Math.min(.9,240/base.width,340/base.height)});
  canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
  await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,background:'#fff'}).promise;
  page.cleanup();canvas.dataset.coverRendered='1';
 }catch(error){canvas.parentElement.textContent=canvas.dataset.coverError||'Unable to render PDF cover';console.error('UA FlipBook catalog cover:',error);}
 finally{if(pdf?.destroy)await pdf.destroy();}
}
(async()=>{
 try{const lib=await pdfLibrary();let next=0;const worker=async()=>{while(next<canvases.length)await render(canvases[next++],lib);};await Promise.all([worker(),worker()]);}
 catch(error){canvases.forEach(canvas=>{canvas.parentElement.textContent=canvas.dataset.coverLoadError||'Unable to load PDF';});console.error('UA FlipBook PDF.js:',error);}
})();
})();
