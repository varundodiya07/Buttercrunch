(()=>{
const mode=document.getElementById('mode');
function setMode(dark){document.body.classList.toggle('cocoa',dark);mode.setAttribute('aria-pressed',String(dark))}
try{setMode(localStorage.shopMode==='dark')}catch{}
mode.onclick=()=>{setMode(!document.body.classList.contains('cocoa'));try{localStorage.shopMode=document.body.classList.contains('cocoa')?'dark':'light'}catch{}};
document.addEventListener('error',e=>{const img=e.target;if(img.tagName==='IMG'&&!img.src.endsWith('placeholder.svg')){img.removeAttribute('onerror');img.src='assets/placeholder.svg'}},true);
document.querySelectorAll('img').forEach(img=>{if(img.complete&&!img.naturalWidth)img.src='assets/placeholder.svg'});
const picker=document.getElementById('savedAddress');
if(picker)picker.onchange=()=>{
 if(!picker.value)return;
 const address=JSON.parse(picker.value);
 for(const [field,key] of Object.entries({full_name:'recipient',phone:'phone',street_address:'street',city:'city',zip_code:'postal'}))document.getElementById(field).value=address[key];
};
document.addEventListener('click',e=>{
 if(e.target.id!=='mainMediaImg')return;
 const box=document.createElement('dialog'),photo=new Image(),close=document.createElement('button');
 box.className='zoom';photo.src=e.target.src;photo.alt=e.target.alt;close.textContent='Close ×';
 box.append(close,photo);document.body.append(box);box.onclick=()=>box.close();box.onclose=()=>box.remove();box.showModal();
});
})();