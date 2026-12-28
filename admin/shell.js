(()=>{
 const get=id=>document.getElementById(id), menu=get('bcMenu'), box=get('bcPalette'), q=get('bcQuery'), matches=get('bcMatches');
 function toggle(on){
   document.body.classList.toggle('bc-open',on);
   menu.setAttribute('aria-expanded',on);
 }
 menu.onclick=()=>toggle(!document.body.classList.contains('bc-open'));
 get('bcSide').addEventListener('click', e=>{ if(e.target.closest('a')) toggle(false); });
 get('bcShade').onclick=()=>toggle(false);
 const links=[...document.querySelectorAll('.bc-route')].slice(0,-1);
 function search(){
   matches.replaceChildren();
   const term=q.value.trim();
   for(const a of links.filter(a=>a.textContent.toLowerCase().includes(term.toLowerCase()))){
     const link=document.createElement('a');
     link.textContent=a.textContent.trim();link.href=a.href;matches.append(link);
   }
   if(term)for(const [label,url] of Object.entries({Products:'products.php?search=',Orders:'orders.php?search=',Customers:'users.php?q='})){
     const a=document.createElement('a');a.href=url+encodeURIComponent(term);a.textContent=label+' → '+term;matches.append(a);
   }
 }
 function open(){toggle(false);box.showModal();q.value='';search();q.focus()}
 get('bcFind').onclick=open;box.querySelector('button').onclick=()=>box.close();
 q.oninput=search;q.onkeydown=e=>{if(e.key==='Enter')matches.firstElementChild?.click()};
 document.addEventListener('keydown',e=>{
   if(e.key==='Escape')toggle(false);
   if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='k'){e.preventDefault();open()}
 });
 document.querySelectorAll('.fa-edit,.fa-trash,.fa-eye').forEach(i=>{
   const el=i.closest('button,a');
   if(el&&!el.textContent.trim()) el.setAttribute('aria-label',el.title=i.classList.contains('fa-trash')?'Delete':i.classList.contains('fa-eye')?'View':'Edit');
 });
 document.querySelectorAll('[data-bs-toggle="modal"]').forEach(button=>{
   button.addEventListener('click',()=>document.querySelector(button.dataset.bsTarget).showModal());
 });
 document.querySelectorAll('[data-bs-dismiss]').forEach(button=>{
   button.onclick=()=>button.dataset.bsDismiss==='alert'?button.closest('.alert').remove():button.closest('dialog').close();
 });
 if(location.hash==='#add')document.querySelector('[data-bs-toggle="modal"]')?.click();
})();(()=>{
 const selector=document.querySelector('#tracking + form select[name="order_id"]');
 if(selector){
   const fields=selector.form.elements;
   function selectOrder(){
     const data=selector.selectedOptions[0]?.dataset || {};
     fields.courier_name.value=data.courier || '';
     fields.tracking_number.value=data.tracking || '';
     const stage=fields.fulfillment_stage;
     const current=Array.from(stage.options).findIndex(o=>o.value===data.stage);
     Array.from(stage.options).forEach((o,i)=>o.disabled=i>0 && i<current);
     stage.value='';
   }
   selector.addEventListener('change',selectOrder);
   selectOrder();
 }
 const currentTab=document.querySelector('.work-tabs [aria-current]');
 if(currentTab) currentTab.parentElement.scrollLeft=Math.max(0,currentTab.offsetLeft-currentTab.parentElement.offsetLeft-10);
 const theme=document.getElementById('bcTheme');
 function display(dark){
   document.body.classList.toggle('night',dark);
   theme.textContent=dark?'Light mode':'Dark mode';
 }
 theme.onclick=()=>{
   display(!document.body.classList.contains('night'));
   try{localStorage.bcTheme=document.body.classList.contains('night')?'dark':'light'}catch{}
 };
 try{display(localStorage.bcTheme==='dark')}catch{}
 const link=document.querySelector('.bc-route[aria-current]');
 if(link && link.getBoundingClientRect().bottom>innerHeight) getSidePosition(link);
 function getSidePosition(a){const side=a.closest('nav');side.scrollTop=a.offsetTop-side.clientHeight/2;}
})();
