(function(){
  'use strict';
  const root=document.querySelector('.elib-editor');
  if(!root)return;
  const nav=root.querySelector('.elib-tab-nav');
  const panels=root.querySelector('.elib-tab-panels');
  const addBtn=document.getElementById('elib-add-tab');
  let next=Number(root.dataset.next)||1;
  function saveEditors(){if(window.tinymce)window.tinymce.triggerSave();}
  function activate(panel){
    saveEditors();
    for(const p of panels.querySelectorAll('.elib-tab-panel'))p.classList.toggle('is-active',p===panel);
    for(const b of nav.querySelectorAll('button')){const yes=b.dataset.target===panel.dataset.tab;b.setAttribute('aria-selected',String(yes));b.setAttribute('tabindex',yes?'0':'-1');}
  }
  function refresh(){
    nav.replaceChildren();
    const count=document.getElementById('elib-tab-count');if(count)count.value=String(panels.querySelectorAll('.elib-tab-panel').length);
    const all=[...panels.querySelectorAll('.elib-tab-panel')];
    all.forEach((p,index)=>{
      const btn=document.createElement('button');btn.type='button';btn.dataset.target=p.dataset.tab;
      const name=p.querySelector('.elib-tab-label').value.trim();
      btn.textContent=name||(`${elibAdmin.add} ${index+1}`);
      btn.addEventListener('click',()=>activate(p));nav.append(btn);
      const kind=p.querySelector('.elib-kind');p.classList.toggle('is-translation',kind.value==='translation');
    });
    if(all.length){const current=all.find(p=>p.classList.contains('is-active'))||all[0];activate(current);}
  }
  panels.addEventListener('input',e=>{if(e.target.classList.contains('elib-tab-label'))refresh()});
  panels.addEventListener('change',e=>{if(e.target.classList.contains('elib-kind'))refresh()});
  panels.addEventListener('click',e=>{
    const btn=e.target.closest('.elib-remove-tab');if(!btn)return;
    const panel=btn.closest('.elib-tab-panel');const all=panels.querySelectorAll('.elib-tab-panel');
    if(all.length===1){window.alert(elibAdmin.add+' — 1');return;}
    const id='elibeditor'+panel.dataset.tab;
    if(window.wp&&wp.editor&&wp.editor.remove){try{wp.editor.remove(id)}catch(err){}}
    panel.remove();refresh();
  });
  addBtn.addEventListener('click',()=>{
    if(panels.querySelectorAll('.elib-tab-panel').length>=100){window.alert(elibAdmin.maxTabs);return;}
    saveEditors();const id=next++;
    const section=document.createElement('section');section.className='elib-tab-panel is-active';section.dataset.tab=String(id);
    const field=(label,control)=>{const wrap=document.createElement('div');wrap.className='elib-field';const l=document.createElement('label');l.textContent=label;l.append(document.createElement('br'),control);wrap.append(l);return wrap};
    const name=document.createElement('input');name.type='text';name.className='widefat elib-tab-label';name.name=`elib_tab_label[${id}]`;name.placeholder=elibAdmin.labelHint;
    section.append(field(elibAdmin.label,name));
    const kind=document.createElement('select');kind.className='elib-kind';kind.name=`elib_tab_kind[${id}]`;
    [['content',elibAdmin.general],['translation',elibAdmin.translation]].forEach(([v,t])=>{const o=document.createElement('option');o.value=v;o.textContent=t;kind.append(o)});
    section.append(field(elibAdmin.kind,kind));
    const kindHint=document.createElement('details');kindHint.className='elib-kind-help';const hintTitle=document.createElement('summary');hintTitle.textContent='ⓘ '+(elibAdmin.translationQuestion||'Multilingual');const hintText=document.createElement('p');hintText.textContent=elibAdmin.translationHelp||'';kindHint.append(hintTitle,hintText);section.append(kindHint);
    const lang=document.createElement('input');lang.type='text';lang.className='elib-language';lang.name=`elib_tab_lang[${id}]`;lang.placeholder='en';lang.maxLength=12;
    const langField=field(elibAdmin.lang,lang);langField.classList.add('elib-language-field');section.append(langField);
    const pageTitle=document.createElement('input');pageTitle.type='text';pageTitle.name=`elib_tab_page_title[${id}]`;pageTitle.className='widefat';
    const pageField=field(elibAdmin.pageTitle,pageTitle);pageField.classList.add('elib-language-field');section.append(pageField);
    const seoDesc=document.createElement('textarea');seoDesc.rows=2;seoDesc.maxLength=320;seoDesc.className='widefat';seoDesc.name=`elib_tab_meta_description[${id}]`;
    const seoField=field(elibAdmin.metaDescription||'SEO description',seoDesc);seoField.classList.add('elib-language-field');section.append(seoField);
    const editor=document.createElement('div');editor.className='elib-field';const strong=document.createElement('strong');strong.textContent=elibAdmin.content;editor.append(strong);
    const text=document.createElement('textarea');text.id='elibeditor'+id;text.name=`elib_tab_body[${id}]`;text.rows=12;text.className='widefat';editor.append(text);section.append(editor);
    const source=document.createElement('input');source.type='text';source.className='widefat';source.dir='auto';source.name=`elib_tab_source[${id}]`;section.append(field(elibAdmin.source,source));
    const remove=document.createElement('button');remove.type='button';remove.className='button-link-delete elib-remove-tab';remove.textContent=elibAdmin.remove;const p=document.createElement('p');p.append(remove);section.append(p);
    panels.append(section);refresh();activate(section);
    if(window.wp&&wp.editor&&wp.editor.initialize){try{wp.editor.initialize(text.id,{tinymce:true,quicktags:true,mediaButtons:true})}catch(err){/*textarea remains usable*/}}
    name.focus();
  });
  const form=document.getElementById('post');let submitting=false,busy=false;
  if(form)form.addEventListener('submit',()=>{saveEditors();submitting=true;});
  refresh();
  const statuses=['elib-recovery-status','elib-recovery-publish'].map(id=>document.getElementById(id)).filter(Boolean);
  function showRecovery(state,message,time){
    let display=message;
    if(state==='saved' && Number.isFinite(Number(time)) && Number(time)>0){
      const stamp=new Date(Number(time)*1000);
      display+=' '+elibAdmin.recoverySavedAt+' '+stamp.toLocaleTimeString(undefined,{hour:'2-digit',minute:'2-digit',second:'2-digit'});
    }
    statuses.forEach(status=>{
      status.dataset.state=state;
      const messageNode=status.querySelector('.elib-recovery-message');
      if(messageNode)messageNode.textContent=display;
    });
  }
  function snapshot(){
    saveEditors();const rows=[...panels.querySelectorAll('.elib-tab-panel')].map(panel=>{
      const data={};for(const field of ['label','kind','lang','body','source','page_title','meta_description']){
        const input=panel.querySelector(`[name="elib_tab_${field}[${panel.dataset.tab}]"]`);data[field]=input?input.value:'';
      }return data;
    });return JSON.stringify({tabs:rows,summary:document.getElementById('elib_summary')?.value||''});
  }
  let last=snapshot(), state='idle';
  function markPending(){
    if(!submitting&&!busy&&state!=='pending'){
      state='pending';showRecovery(state,elibAdmin.recoveryPending);
    }
  }
  if(form){
    form.addEventListener('input',e=>{if(root.contains(e.target)||e.target.id==='elib_summary')markPending();});
    form.addEventListener('change',e=>{if(root.contains(e.target)||e.target.id==='elib_summary')markPending();});
  }
  // TinyMCE edits happen inside iframes, outside the form's input event path.
  const boundEditors=new WeakSet();
  function bindEditors(){
    if(!window.tinymce)return;
    for(const editor of window.tinymce.editors||[]){
      if(!/^elibeditor\d+$/.test(editor.id)||boundEditors.has(editor))continue;
      boundEditors.add(editor);editor.on('input change undo redo',markPending);
    }
  }
  bindEditors();
  window.addEventListener('load',bindEditors);
  window.setInterval(bindEditors,1000);
  async function recover(){
    if(submitting||busy||!elibAdmin.recoveryPost)return;
    const payload=snapshot();if(payload===last){if(state==='pending'){state='idle';showRecovery(state,elibAdmin.recoveryReady);}return;}busy=true;
    state='saving';showRecovery(state,elibAdmin.recoverySaving);
    try{
      const data=new URLSearchParams({action:'elib_recovery_save',post_id:String(elibAdmin.recoveryPost),nonce:elibAdmin.recoveryNonce,base:elibAdmin.recoveryBase,payload});
      const response=await fetch(elibAdmin.recoveryUrl,{method:'POST',credentials:'same-origin',body:data});const result=await response.json();
      if(!response.ok||!result.success)throw new Error(result.data?.message||elibAdmin.recoveryError);
      last=payload;state='saved';showRecovery(state,elibAdmin.recoverySaved,result.data?.time);
      // Do not claim that edits made during the request have already been stored.
      if(snapshot()!==last){state='pending';showRecovery(state,elibAdmin.recoveryPending);}
    }catch(error){state='error';showRecovery(state,elibAdmin.recoveryError);}finally{busy=false;}
  }
  window.setInterval(recover,30000);
})();
