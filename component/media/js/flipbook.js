(() => {
'use strict';
const root=document.querySelector('[data-uaflipbook]');if(!root)return;
let docs=[];try{docs=JSON.parse(root.querySelector('[data-pdfs]')?.textContent||'[]');}catch(e){console.error('UA FlipBook: invalid PDF list',e);return;}
const grid=root.querySelector('[data-grid]'),viewer=root.querySelector('[data-viewer]');
if(!grid||!viewer)return;
const host=viewer.querySelector('[data-book-host]'),errorBox=viewer.querySelector('[data-viewer-error]');
const loading=viewer.querySelector('[data-book-loading]'),range=viewer.querySelector('[data-page-range]');
const pageLabel=viewer.querySelector('[data-page-label]'),pageCount=viewer.querySelector('[data-page-count]');
let pdf=null,pageFlip=null,currentDoc=null,zoom=1,renderToken=0,pdfLib=null,flipLib=null,fallbackPages=[],fallbackIndex=0;
const label=(key,fallback)=>root.dataset[key]||fallback;
const pdfLibrary=()=>pdfLib||=import('../vendor/pdfjs/pdf.mjs').then(m=>{m.GlobalWorkerOptions.workerSrc=new URL('../vendor/pdfjs/pdf.worker.mjs',import.meta.url).href;return m;});
const pageFlipLibrary=()=>flipLib||=new Promise((resolve,reject)=>{
 if(window.St?.PageFlip)return resolve(window.St.PageFlip);
 const script=document.createElement('script');script.src=new URL('../vendor/pageflip/page-flip.browser.js',import.meta.url).href;script.async=true;
 script.onload=()=>window.St?.PageFlip?resolve(window.St.PageFlip):reject(new Error('PageFlip engine unavailable'));
 script.onerror=()=>reject(new Error('PageFlip engine failed to load'));document.head.append(script);
});
async function loadPdf(url){
 const lib=await pdfLibrary();
 try{return await lib.getDocument({url,isEvalSupported:false,disableRange:true,disableStream:true}).promise;}
 catch(firstError){
  // Some hosts block PDF byte-range requests; fetch the complete same-origin file instead.
  const response=await fetch(url,{credentials:'same-origin',cache:'no-store'});
  if(!response.ok)throw new Error('PDF HTTP '+response.status+'; '+firstError.message);
  const data=await response.arrayBuffer();
  if(data.byteLength<5||new TextDecoder().decode(data.slice(0,5))!=='%PDF-')throw new Error('The response is not a PDF file');
  return await lib.getDocument({data,isEvalSupported:false}).promise;
 }
}
function showError(error){errorBox.textContent=label('pdfError','Не вдалося відкрити PDF.')+' ('+(error?.message||String(error))+')';errorBox.hidden=false;console.error('UA FlipBook:',error);}
function setPage(index){
 if(!pdf)return;const n=Math.max(0,Math.min(pdf.numPages-1,Number(index)||0));
 pageLabel.textContent=(n+1)+' / '+pdf.numPages;pageCount.textContent=pdf.numPages+' '+label('pagesLabel','сторінок');range.max=String(pdf.numPages);range.value=String(n+1);
 viewer.querySelector('[data-prev]').disabled=n<=0;viewer.querySelector('[data-next]').disabled=n>=pdf.numPages-1;
 if(!pageFlip)fallbackPages.forEach((el,i)=>{el.hidden=i!==n;});
}
function destroyReader(){
 renderToken++;if(pageFlip){try{pageFlip.destroy();}catch(e){console.warn(e);}pageFlip=null;}
 if(pdf?.destroy){try{pdf.destroy();}catch(e){console.warn(e);}}pdf=null;fallbackPages=[];fallbackIndex=0;host.replaceChildren();host.style.transform='';zoom=1;
}
function closeViewer(){destroyReader();viewer.hidden=true;document.body.classList.remove('uafb-lock');currentDoc=null;}
async function renderBook(item,token){
 const loaded=await loadPdf(item.url);if(token!==renderToken){await loaded.destroy();return;}pdf=loaded;
 const fragment=document.createDocumentFragment();fallbackPages=[];let width=420,height=594;
 for(let n=1;n<=pdf.numPages;n++){
  if(token!==renderToken)return;
  const page=await pdf.getPage(n),base=page.getViewport({scale:1});
  if(n===1){height=650;width=Math.max(280,Math.min(500,Math.round(height*base.width/base.height)));}
  const viewport=page.getViewport({scale:Math.min(1.1,470/base.width,650/base.height)});
  const el=document.createElement('div');el.className='uafb-book-page';el.hidden=n!==1;if(n===1||n===pdf.numPages)el.dataset.density='hard';
  const canvas=document.createElement('canvas');canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);canvas.setAttribute('aria-label',label('pageLabel','Сторінка')+' '+n);el.append(canvas);fragment.append(el);fallbackPages.push(el);
  await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,background:'#fff'}).promise;page.cleanup();
  if(n%5===0){loading.textContent=label('loadingLabel','Підготовка книги…')+' '+n+' / '+pdf.numPages;await new Promise(requestAnimationFrame);}
 }
 if(token!==renderToken)return;host.replaceChildren(fragment);fallbackIndex=0;
 try{
  const PageFlip=await pageFlipLibrary();if(token!==renderToken)return;
  pageFlip=new PageFlip(host,{width,height,size:'stretch',minWidth:260,maxWidth:520,minHeight:360,maxHeight:720,drawShadow:true,flippingTime:850,usePortrait:true,startPage:0,autoSize:true,maxShadowOpacity:.48,showCover:true,mobileScrollSupport:false,swipeDistance:24,clickEventForward:true,useMouseEvents:true});
  pageFlip.on('flip',e=>setPage(e.data));pageFlip.loadFromHTML(Array.from(host.children));
 }catch(engineError){
  console.warn('UA FlipBook: page-turn engine unavailable; using reliable page viewer.',engineError);
  host.classList.add('uafb-simple-reader');
 }
 loading.hidden=true;setPage(0);
}
async function openBook(item){
 currentDoc=item;viewer.hidden=false;document.body.classList.add('uafb-lock');viewer.querySelector('[data-book-title]').textContent=item.title;
 const download=viewer.querySelector('[data-download-pdf]');download.href=item.url;download.setAttribute('download',(item.path||item.title||'book.pdf').split('/').pop());download.hidden=false;
 errorBox.hidden=true;loading.hidden=false;loading.textContent=label('loadingLabel','Підготовка книги…');pageLabel.textContent='—';pageCount.textContent='';range.value='1';
 destroyReader();const token=++renderToken;try{await renderBook(item,token);}catch(e){if(token===renderToken){loading.hidden=true;showError(e);}}
}
const coverCache=new Map();
async function renderCover(item){
 const p=Math.max(1,Number(item.coverPage||1)),key=item.url+'#'+p;if(coverCache.has(key))return coverCache.get(key);
 const task=(async()=>{const cover=await loadPdf(item.url);try{const page=await cover.getPage(Math.min(p,cover.numPages)),base=page.getViewport({scale:1}),viewport=page.getViewport({scale:Math.min(1,320/base.width,420/base.height)}),canvas=document.createElement('canvas');canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport,background:'#fff'}).promise;return canvas;}finally{await cover.destroy();}})();
 coverCache.set(key,task);try{const canvas=await task;coverCache.set(key,canvas);return canvas;}catch(e){coverCache.delete(key);throw e;}
}
Array.from(grid.querySelectorAll('[data-pdf-card]')).forEach((card,i)=>{const item=docs[i],buttons=card.querySelectorAll('[data-open-book]'),coverButton=card.querySelector('.uafb-cover');if(!item||!buttons.length)return;buttons.forEach(button=>button.addEventListener('click',()=>openBook(item)));renderCover(item).then(canvas=>{if(coverButton?.isConnected)coverButton.replaceChildren(canvas);}).catch(e=>{if(coverButton?.isConnected){const p=document.createElement('span');p.className='uafb-cover-placeholder';p.textContent=label('pdfLabel','PDF');coverButton.replaceChildren(p);}console.warn('Cover preview:',e);});});
viewer.querySelector('[data-close]').addEventListener('click',closeViewer);
viewer.querySelector('[data-prev]').addEventListener('click',()=>pageFlip?pageFlip.flipPrev('bottom'):setPage(fallbackIndex=Math.max(0,fallbackIndex-1)));
viewer.querySelector('[data-next]').addEventListener('click',()=>pageFlip?pageFlip.flipNext('bottom'):setPage(fallbackIndex=Math.min((pdf?.numPages||1)-1,fallbackIndex+1)));
viewer.querySelector('[data-zoom-in]').addEventListener('click',()=>{zoom=Math.min(1.4,zoom+.1);host.style.transform='scale('+zoom+')';});
viewer.querySelector('[data-zoom-out]').addEventListener('click',()=>{zoom=Math.max(.7,zoom-.1);host.style.transform='scale('+zoom+')';});
viewer.querySelector('[data-fullscreen]').addEventListener('click',()=>document.fullscreenElement?document.exitFullscreen?.():viewer.requestFullscreen?.());
range.addEventListener('change',()=>{const n=Math.max(0,Number(range.value)-1);if(pageFlip)pageFlip.turnToPage(n);else{fallbackIndex=n;setPage(n);}});
document.addEventListener('keydown',e=>{if(viewer.hidden)return;if(e.key==='Escape'&&!document.fullscreenElement)closeViewer();if(e.key==='ArrowRight')pageFlip?pageFlip.flipNext('bottom'):setPage(fallbackIndex=Math.min((pdf?.numPages||1)-1,fallbackIndex+1));if(e.key==='ArrowLeft')pageFlip?pageFlip.flipPrev('bottom'):setPage(fallbackIndex=Math.max(0,fallbackIndex-1));});
viewer.querySelector('[data-download-pdf]').addEventListener('click',e=>{if(!currentDoc?.url)e.preventDefault();});
})();