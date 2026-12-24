'use strict';
for (const tile of document.querySelectorAll('.qr[data-uri]')) {
  const code = qrcode(0,'M');
  code.addData(tile.dataset.uri,'Byte');
  code.make();
  // Numeric module geometry only. No payment data goes to an external QR service.
  tile.innerHTML=code.createSvgTag({cellSize:6,margin:24,scalable:true});
}
const watch=document.getElementById('watch');
async function checkCredit(){
  if (!document.hidden) {
    try {
      const body=new FormData(document.getElementById('check'));
      body.set('action','poll');
      const response=await fetch(location.href,{method:'POST',body,cache:'no-store'});
      if(!response.ok)throw Error();
      const result=await response.json();
      if(result.reload){location.reload();return;}
      watch.textContent=result.error||'Awaiting merchant confirmation · '+new Date().toLocaleTimeString();
    } catch {watch.textContent='Connection interrupted. Check status before trying again.';}
  }
  setTimeout(checkCredit,15000);
}
if(watch)setTimeout(checkCredit,10000);
