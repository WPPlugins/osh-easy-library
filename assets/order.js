(function(){
  'use strict';
  const form=document.querySelector('.elib-order-filter');
  if(form)form.querySelectorAll('select').forEach(select=>select.addEventListener('change',()=>{
    if(form.requestSubmit)form.requestSubmit();else form.submit();
  }));
  const list=document.querySelector('.elib-order-list');
  if(!list)return;
  const status=document.querySelector('.elib-order-status');
  const preview=document.querySelector('#elib-preview-tree');
  let busy=false,pending=false;
  const ids=()=>Array.from(list.querySelectorAll(':scope > .elib-order-item')).map(row=>row.dataset.id);
  function openFolders(){return new Set(Array.from(preview?.querySelectorAll('details[open][data-folder]')||[]).map(el=>el.dataset.folder));}
  function save(){
    if(busy){pending=true;return;}busy=true;
    status.classList.remove('is-error');status.textContent=elibOrder.saving;
    const payload=new URLSearchParams({action:'elib_save_order',nonce:elibOrder.nonce,scope:list.dataset.scope,parent:list.dataset.parent});
    ids().forEach((id,i)=>payload.append('ids['+i+']',id));
    fetch(elibOrder.ajaxUrl,{method:'POST',body:payload,credentials:'same-origin'})
      .then(async res=>{const json=await res.json();if(!res.ok||!json.success)throw new Error('save');return json;})
      .then(data=>{status.textContent=elibOrder.saved;
        if(preview&&typeof data.data?.preview==='string'){
          const opened=openFolders();preview.innerHTML=data.data.preview;
          preview.querySelectorAll('details[data-folder]').forEach(el=>{el.open=opened.has(el.dataset.folder);});
        }
      })
      .catch(()=>{status.classList.add('is-error');status.textContent=elibOrder.failed;})
      .finally(()=>{busy=false;if(pending){pending=false;save();}});
  }
  list.addEventListener('click',event=>{
    const btn=event.target.closest('.elib-move-up,.elib-move-down');if(!btn)return;
    const row=btn.closest('.elib-order-item'),up=btn.classList.contains('elib-move-up');
    const sibling=up?row.previousElementSibling:row.nextElementSibling;if(!sibling)return;
    if(up)list.insertBefore(row,sibling);else list.insertBefore(sibling,row);
    save();btn.focus();
  });
  
})();
