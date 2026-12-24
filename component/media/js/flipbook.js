(() => {
'use strict';
const root=document.querySelector('[data-uaflipbook]');if(!root)return;
let docs=[];try{docs=JSON.parse(root.querySelector('[data-pdfs]')?.textContent||'[]');}catch(e){console.error('UA FlipBook: invalid PDF list',e);return;}
const grid=root.querySelector('[data-grid]'),viewer=root.querySelector('[data-viewer]');
if(!viewer)return;
const host=viewer.querySelector('[data-book-host]'),errorBox=viewer.querySelector('[data-viewer-error]'),fallback=root.querySelector('[data-reader-fallback]');
const loading=viewer.querySelector('[data-book-loading]'),range=viewer.querySelector('[data-page-range]');
const pageLabel=viewer.querySelector('[data-page-label]'),pageCount=viewer.querySelector('[data-page-count]');
let pdf=null,pageFlip=null,currentDoc=null,zoom=1,renderToken=0,flipLibPromise=null;
let pages=[],renderJobs=new Map(),fallbackIndex=0;
const label=(key,fallback)=>root.dataset[key]||fallback;
function pdfLibrary(){
 if(window.pdfjsLib){window.pdfjsLib.GlobalWorkerOptions.workerSrc=new URL('../vendor/pdfjs/pdf.worker.js',import.meta.url).href;return Promise.resolve(window.pdfjsLib);}
 if(window.__uafbPdfJsPromise)return window.__uafbPdfJsPromise;
 window.__uafbPdfJsPromise=new Promise((resolve,reject)=>{
  const script=document.createElement('script');script.src=new URL('../vendor/pdfjs/pdf.js',import.meta.url).href;script.async=true;
  script.onload=()=>{const lib=window.pdfjsLib;if(!lib){reject(new Error('PDF.js library did not expose pdfjsLib'));return;}lib.GlobalWorkerOptions.workerSrc=new URL('../vendor/pdfjs/pdf.worker.js',import.meta.url).href;resolve(lib);};
  script.onerror=()=>reject(new Error('PDF.js script could not be loaded: '+script.src));document.head.append(script);
 });
 return window.__uafbPdfJsPromise;
}
const pageFlipLibrary=()=>flipLibPromise||=new Promise((resolve,reject)=>{
 if(window.St?.PageFlip)return resolve(window.St.PageFlip);
 const script=document.createElement('script');script.src=new URL('../vendor/pageflip/page-flip.browser.js',import.meta.url).href;script.async=true;
 script.onload=()=>window.St?.PageFlip?resolve(window.St.PageFlip):reject(new Error('PageFlip engine unavailable'));
 script.onerror=()=>reject(new Error('PageFlip engine failed to load'));document.head.append(script);
});
async function loadPdf(url){
 const lib=await pdfLibrary();
 try{return await lib.getDocument({url,isEvalSupported:false,disableRange:true,disableStream:true,useWorkerFetch:false}).promise;}
 catch(firstError){
  const response=await fetch(url,{credentials:'same-origin',cache:'no-store'});
  if(!response.ok)throw new Error('PDF HTTP '+response.status+'; '+firstError.message);
  const data=await response.arrayBuffer();
  if(data.byteLength<5||new TextDecoder().decode(data.slice(0,5))!=='%PDF-')throw new Error('The response is not a PDF file');
  return await lib.getDocument({data:new Uint8Array(data),isEvalSupported:false}).promise;
 }
}
function showError(error){errorBox.textContent=label('pdfError','Не вдалося відкрити PDF.')+' ('+(error?.message||String(error))+')';errorBox.hidden=false;if(fallback)fallback.hidden=false;console.error('UA FlipBook:',error);}
function setPage(index){
 if(!pdf)return;const n=Math.max(0,Math.min(pdf.numPages-1,Number(index)||0));
 pageLabel.textContent=(n+1)+' / '+pdf.numPages;pageCount.textContent=pdf.numPages+' '+label('pagesLabel','сторінок');range.max=String(pdf.numPages);range.value=String(n+1);
 viewer.querySelector('[data-prev]').disabled=n<=0;viewer.querySelector('[data-next]').disabled=n>=pdf.numPages-1;
 if(!pageFlip){pages.forEach((el,i)=>{el.hidden=i!==n;});fallbackIndex=n;renderAround(n,renderToken).catch(showError);}
}
async function renderPage(index,token){
 if(token!==renderToken||!pdf||index<0||index>=pdf.numPages)return;
 const existing=pages[index];if(!existing||existing.querySelector('canvas'))return;
 if(renderJobs.has(index))return renderJobs.get(index);
 const job=(async()=>{
  const page=await pdf.getPage(index+1);if(token!==renderToken){page.cleanup();return;}
  const base=page.getViewport({scale:1}),scale=Math.min(1.15,500/base.width,690/base.height),viewport=page.getViewport({scale});
  const canvas=document.createElement('canvas');canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
  canvas.setAttribute('aria-label',label('pageLabel','Сторінка')+' '+(index+1));
  await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,background:'#fff'}).promise;page.cleanup();
  if(token===renderToken&&existing.isConnected){existing.replaceChildren(canvas);existing.dataset.rendered='1';}
 })();
 renderJobs.set(index,job);try{await job;}finally{renderJobs.delete(index);}
}
async function renderAround(index,token){
 const wanted=[index,index+1,index-1,index+2].filter(n=>n>=0&&n<(pdf?.numPages||0));
 for(const n of wanted){if(token!==renderToken)return;await renderPage(n,token);}
}
function destroyReader(){
 renderToken++;if(pageFlip){try{pageFlip.destroy();}catch(e){console.warn(e);}pageFlip=null;}
 if(pdf?.destroy){try{pdf.destroy();}catch(e){console.warn(e);}}
 pdf=null;pages=[];renderJobs.clear();fallbackIndex=0;host.replaceChildren();host.classList.remove('uafb-simple-reader');host.style.transform='';host.style.visibility='visible';zoom=1;
}
function closeViewer(){destroyReader();viewer.hidden=true;document.body.classList.remove('uafb-lock');currentDoc=null;}
async function renderBook(item,token){
 const loaded=await loadPdf(item.url);if(token!==renderToken){await loaded.destroy();return;}pdf=loaded;
 const first=await pdf.getPage(1),base=first.getViewport({scale:1});first.cleanup();
 const height=650,width=Math.max(280,Math.min(500,Math.round(height*base.width/base.height)));host.style.visibility='hidden';
 const fragment=document.createDocumentFragment();pages=[];
 for(let n=0;n<pdf.numPages;n++){const el=document.createElement('div');el.className='uafb-book-page';el.style.width=width+'px';el.style.height=height+'px';el.dataset.pageIndex=String(n);el.hidden=false;if(n===0||n===pdf.numPages-1)el.dataset.density='hard';fragment.append(el);pages.push(el);}
 host.replaceChildren(fragment);fallbackIndex=0;await renderAround(0,token);if(token!==renderToken)return;
 try{
  const PageFlip=await pageFlipLibrary();if(token!==renderToken)return;
  pageFlip=new PageFlip(host,{width,height,size:'stretch',minWidth:260,maxWidth:520,minHeight:360,maxHeight:720,drawShadow:true,flippingTime:650,usePortrait:true,startPage:0,autoSize:true,maxShadowOpacity:.42,showCover:true,mobileScrollSupport:false,swipeDistance:24,clickEventForward:true,useMouseEvents:true});
  pageFlip.on('flip',e=>{setPage(e.data);renderAround(e.data,token).catch(showError);});pageFlip.loadFromHTML(host.querySelectorAll('.uafb-book-page'));host.style.visibility='visible';
 }catch(engineError){console.warn('UA FlipBook: page-turn engine unavailable; using page viewer.',engineError);if(pageFlip){try{pageFlip.destroy();}catch(e){}pageFlip=null;}host.classList.add('uafb-simple-reader');pages.forEach((el,i)=>{el.hidden=i!==0;});host.style.visibility='visible';}
 loading.hidden=true;setPage(0);
}
async function openBook(item){
 currentDoc=item;if(fallback)fallback.hidden=true;viewer.hidden=false;document.body.classList.add('uafb-lock');viewer.querySelector('[data-book-title]').textContent=item.title;
 const download=viewer.querySelector('[data-download-pdf]');download.href=item.url;download.setAttribute('download',(item.path||item.title||'book.pdf').split('/').pop());download.hidden=false;
 errorBox.hidden=true;loading.hidden=false;loading.textContent=label('loadingLabel','Підготовка книги…');pageLabel.textContent='—';pageCount.textContent='';range.value='1';
 destroyReader();const token=++renderToken;try{await renderBook(item,token);}catch(e){if(token===renderToken){loading.hidden=true;showError(e);}}
}
if(grid)Array.from(grid.querySelectorAll('[data-pdf-card]')).forEach((card,i)=>{const item=docs[i];if(!item)return;card.querySelectorAll('[data-open-book]').forEach(button=>button.addEventListener('click',()=>openBook(item)));});
viewer.querySelector('[data-close]').addEventListener('click',closeViewer);
viewer.querySelector('[data-prev]').addEventListener('click',()=>pageFlip?pageFlip.flipPrev('bottom'):setPage(fallbackIndex-1));
viewer.querySelector('[data-next]').addEventListener('click',()=>pageFlip?pageFlip.flipNext('bottom'):setPage(fallbackIndex+1));
viewer.querySelector('[data-zoom-in]').addEventListener('click',()=>{zoom=Math.min(1.4,zoom+.1);host.style.transform='scale('+zoom+')';});
viewer.querySelector('[data-zoom-out]').addEventListener('click',()=>{zoom=Math.max(.7,zoom-.1);host.style.transform='scale('+zoom+')';});
viewer.querySelector('[data-fullscreen]').addEventListener('click',()=>document.fullscreenElement?document.exitFullscreen?.():viewer.requestFullscreen?.());
range.addEventListener('change',()=>{const n=Math.max(0,Number(range.value)-1);if(pageFlip)pageFlip.turnToPage(n);else setPage(n);});
document.addEventListener('keydown',e=>{if(viewer.hidden)return;if(e.key==='Escape'&&!document.fullscreenElement)closeViewer();if(e.key==='ArrowRight')pageFlip?pageFlip.flipNext('bottom'):setPage(fallbackIndex+1);if(e.key==='ArrowLeft')pageFlip?pageFlip.flipPrev('bottom'):setPage(fallbackIndex-1);});
viewer.querySelector('[data-download-pdf]').addEventListener('click',e=>{if(!currentDoc?.url)e.preventDefault();});
if(root.dataset.autoOpen==='1'&&docs[0])requestAnimationFrame(()=>openBook(docs[0]));
else if(fallback)fallback.hidden=false;
})();