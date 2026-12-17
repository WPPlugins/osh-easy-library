(function(){
  'use strict';
  document.addEventListener('click',function(event){
    const btn=event.target.closest('.elib-preset');
    if(!btn)return;
    const wrap=btn.closest('.elib-icon-picker');
    const input=wrap&&wrap.querySelector('.elib-icon-input');
    if(input){
      input.value=btn.dataset.emoji||'';
      input.dispatchEvent(new Event('input',{bubbles:true}));
      input.focus();
    }
  });
  document.addEventListener('DOMContentLoaded',function(){
    const desc=document.querySelector('.term-parent-wrap .description');
    if(desc && typeof elibFolderHelp!=='undefined')desc.textContent=elibFolderHelp.parent;
  });
})();
