(function(){
    'use strict';
    const cfg=window.elibRestoreJob, status=document.getElementById('elib-restore-status');
    if(!cfg||!status)return;
    const progress=document.getElementById('elib-restore-progress'),resume=document.getElementById('elib-restore-resume'),pause=document.getElementById('elib-restore-pause'),message=document.getElementById('elib-restore-message');
    let running=false,busy=false,seq=cfg.status.seq,finished=false;
    function render(s){seq=s.seq;status.textContent=s.label+' | '+s.cursor+' / '+s.phase_total;progress.max=Math.max(1,s.total);progress.value=s.done;}
    function leave(e){e.preventDefault();e.returnValue='';}
    function controls(){if((running||busy)&&!finished)window.addEventListener('beforeunload',leave);else window.removeEventListener('beforeunload',leave);resume.disabled=running||busy||finished;pause.disabled=!running||finished;}
    async function step(){
        if(!running||busy)return;
        busy=true;controls();
        try{
            const body=new URLSearchParams({action:'elib_restore_job_step',nonce:cfg.nonce,set:cfg.set,seq:String(seq)});
            const response=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body});
            const result=await response.json();
            if(!result.success)throw new Error(result.data&&result.data.message||cfg.error);
            render(result.data);
            if(result.data.phase==='ready'){running=false;finished=true;controls();message.textContent=result.data.label;window.location.reload();return;}
        }catch(e){running=false;message.textContent=e instanceof SyntaxError?cfg.error:(e.message||cfg.error);}
        finally{busy=false;controls();}
        if(running)window.setTimeout(step,150);
    }
    resume.addEventListener('click',function(){running=true;message.textContent='';controls();step();});
    pause.addEventListener('click',function(){running=false;message.textContent=cfg.paused;controls();});
    render(cfg.status);controls();if(cfg.auto)resume.click();
})();
