const $=s=>document.querySelector(s);
const profile=$('#profile'),editor=$('#editor'),save=$('#save');
if(profile){profile.showModal();profile.oncancel=e=>{e.preventDefault();location.href=profile.querySelector('a').href}}
$('#new').onclick=()=>editor.showModal();
if($('#edit'))$('#edit').onclick=()=>{
 for(const i of save.querySelectorAll('[data-value]'))i.value=i.dataset.value;
 save.elements.op.value='edit';
 save.elements.id.value=profile.querySelector('[name="ids[]"]').value;
 save.elements.password.required=save.elements.confirm.required=false;
 $('#heading').textContent='Edit customer';editor.showModal();
};
$('#reveal').onclick=e=>{
 const show=save.elements.password.type==='password';
 for(const k of ['password','confirm'])save.elements[k].type=show?'text':'password';
 e.target.textContent=show?'Hide passwords':'Show passwords';
};
save.onsubmit=e=>{
 const p=save.elements.password.value;
 if(p!==save.elements.confirm.value||(p&&(new TextEncoder().encode(p).length<12||new TextEncoder().encode(p).length>72))){
 e.preventDefault();alert('Passwords must match and contain 12–72 bytes.');return}
 save.querySelector('.primary').disabled=true;
};
document.querySelectorAll('[data-copy]').forEach(b=>b.onclick=async()=>{
 try{await navigator.clipboard.writeText(b.dataset.copy);b.textContent='Copied'}catch{prompt('Copy email',b.dataset.copy)}
});
const checks=[...document.querySelectorAll('tbody input[type=checkbox]')];
const update=()=>{const n=checks.filter(i=>i.checked).length;$('#count').textContent=n+' selected';$('#all').indeterminate=n>0&&n<checks.length;$('#all').checked=n>0&&n===checks.length};
$('#all').onchange=e=>{checks.forEach(i=>i.checked=e.target.checked);update()};
checks.forEach(i=>i.onchange=update);
document.querySelectorAll('.actions').forEach(a=>{
 const f=a.closest('form'),op=f.elements.op;
 op.onchange=()=>{f.elements.days.parentElement.hidden=op.value!=='suspended';f.elements.reason.required=['blocked','archive','suspended','note'].includes(op.value)};
 op.onchange();
 f.onsubmit=e=>{
 const n=f.id==='batch'?checks.filter(i=>i.checked).length:1;
 if(!n){e.preventDefault();alert('Select at least one customer.');return}
 if(!confirm(op.selectedOptions[0].textContent+' for '+n+' customer(s)?'))e.preventDefault();else a.querySelector('button').disabled=true;
 };
});
document.addEventListener('keydown',e=>{if(e.key==='/'&&!profile&&!editor.open&&!/INPUT|SELECT|TEXTAREA/.test(e.target.tagName)){e.preventDefault();$('#filters input').focus()}});
