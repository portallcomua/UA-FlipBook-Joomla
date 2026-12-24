(() => {
'use strict';
const pageInput=document.querySelector('[data-cover-page]'),canvas=document.querySelector('[data-cover-canvas]');
const urlInput=document.querySelector('[data-cover-pdf-url]'),status=document.querySelector('[data-cover-status]');
const fileSelect=document.querySelector('[data-cover-file-select]');
if(!pageInput||!canvas||!urlInput||!status)return;
let pdf=null,renderToken=0;
function loadLibrary(){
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
  if(data.byteLength<5||new TextDecoder().decode(data.slice(0,5))!=='%PDF-')throw new Error('The selected file is not a PDF');
  return lib.getDocument({data:new Uint8Array(data),isEvalSupported:false}).promise;
 }
}
async function preview(){
 const token=++renderToken,url=urlInput.value.trim();
 if(!url){canvas.width=0;canvas.height=0;status.textContent=status.dataset.selectLabel||'Select a PDF file.';return;}
 const requested=Math.max(1,Number.parseInt(pageInput.value||'1',10)||1);pageInput.value=String(requested);status.textContent=status.dataset.loadingLabel||'Loading page…';
 try{
  if(!pdf)pdf=await loadPdf(await loadLibrary(),url);
  if(token!==renderToken)return;
  const number=Math.min(requested,pdf.numPages);pageInput.max=String(pdf.numPages);if(number!==requested)pageInput.value=String(number);
  const page=await pdf.getPage(number),base=page.getViewport({scale:1}),viewport=page.getViewport({scale:Math.min(.75,280/base.width,360/base.height)});
  canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
  await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,background:'#fff'}).promise;page.cleanup();
  if(token===renderToken)status.textContent=(status.dataset.pageLabel||'Page')+' '+number+' / '+pdf.numPages;
 }catch(error){if(token===renderToken)status.textContent=(status.dataset.errorLabel||'Could not render PDF page.')+' '+(error.message||error);console.error('UA FlipBook cover preview:',error);}
}
function changePdf(){
 renderToken++;if(pdf?.destroy)pdf.destroy();pdf=null;
 const option=fileSelect?.selectedOptions?.[0],first=fileSelect?.querySelector('option[data-pdf-url]');
 urlInput.value=option?.dataset.pdfUrl||first?.dataset.pdfUrl||'';pageInput.value='1';preview();
}
document.querySelector('[data-cover-preview]')?.addEventListener('click',preview);
document.querySelector('[data-cover-prev]')?.addEventListener('click',()=>{pageInput.value=String(Math.max(1,Number(pageInput.value||1)-1));preview();});
document.querySelector('[data-cover-next]')?.addEventListener('click',()=>{pageInput.value=String(Math.min(Number(pageInput.max||999),Number(pageInput.value||1)+1));preview();});
pageInput.addEventListener('change',preview);fileSelect?.addEventListener('change',changePdf);
if(urlInput.value.trim())preview();else status.textContent=status.dataset.selectLabel||'Select a PDF file to configure the cover.';
})();
