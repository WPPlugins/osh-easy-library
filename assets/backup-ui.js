/* One upload per request, using the existing authenticated staging endpoint. */
(function(){
    'use strict';
    const cfg=window.elibBackupUI, root=document.getElementById('elib-restore-choice');
    if(!cfg||!root)return;
    const radios=root.querySelectorAll('input[name="elib_restore_mode"]');
    const single=document.getElementById('elib-restore-single'), multi=document.getElementById('elib-restore-multi');
    function switchMode(){const r=root.querySelector('input[name="elib_restore_mode"]:checked');const many=r&&r.value==='multi';single.hidden=many;multi.hidden=!many;}
    radios.forEach(r=>r.addEventListener('change',switchMode));switchMode();
    const form=document.getElementById('elib-multi-upload');if(!form)return;
    const input=form.querySelector('input[type="file"]'), status=document.getElementById('elib-upload-status'), errors=document.getElementById('elib-upload-errors');
    const key='elib-upload-errors:'+location.pathname+location.search;
    function show(items){errors.textContent='';items.forEach(item=>{const p=document.createElement('p');p.textContent=item;errors.appendChild(p);});}
    try{const items=JSON.parse(sessionStorage.getItem(key)||'[]');sessionStorage.removeItem(key);if(Array.isArray(items)&&items.length){radios.forEach(r=>{r.checked=r.value==='multi';});switchMode();show(items);}}catch(e){}
    input.multiple=true;
    let busy=false;
    function leave(e){e.preventDefault();e.returnValue='';}
    async function upload(file){
        const body=new FormData();body.append('action','elib_parts_stage');body.append('parts_operation','upload');body.append('_wpnonce',cfg.nonce);body.append('elib_part_file',file,file.name);
        try{const res=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body});const result=await res.json();return result.success?null:(result.data&&result.data.message||cfg.failed);}catch(e){return cfg.failed;}
    }
    form.addEventListener('submit',async e=>{
        e.preventDefault();if(busy||!input.files.length)return;
        busy=true;window.addEventListener('beforeunload',leave);show([]);const files=Array.from(input.files).sort((a,b)=>a.name.localeCompare(b.name,undefined,{numeric:true}));
        const controls=Array.from(root.querySelectorAll('button,input,select'));const prev=controls.map(el=>el.disabled);controls.forEach(el=>{el.disabled=true;});
        let failed=[],success=0;
        try{
            for(let i=0;i<files.length;i++){status.textContent=cfg.uploading+' '+(i+1)+' / '+files.length+' — '+files[i].name;const error=await upload(files[i]);if(error)failed.push({file:files[i],error});else success++;}
            // A manifest-bearing part may have arrived after another file. Retry rejected files once.
            if(success&&failed.length){const retry=failed;failed=[];for(const item of retry){status.textContent=cfg.uploading+' — '+item.file.name;const error=await upload(item.file);if(error)failed.push({file:item.file,error});}}
            const messages=failed.map(item=>item.file.name+': '+item.error);show(messages);
            try{sessionStorage.setItem(key,JSON.stringify(messages));window.removeEventListener('beforeunload',leave);location.reload();return;}catch(e){status.textContent=cfg.refresh;}
        }finally{busy=false;window.removeEventListener('beforeunload',leave);controls.forEach((el,i)=>{el.disabled=prev[i];});}
    });
    root.addEventListener('submit',e=>{if(busy&&e.target!==form)e.preventDefault();});
})();
