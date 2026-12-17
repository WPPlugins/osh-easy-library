/* One request at a time. Pause stops scheduling, not a request already running. */
(function () {
    'use strict';
    const cfg = window.elibBackupJob;
    const status = document.getElementById('elib-job-status');
    if (!cfg || !status) return;
    const progress = document.getElementById('elib-job-progress');
    const resume = document.getElementById('elib-job-resume');
    const pause = document.getElementById('elib-job-pause');
    const message = document.getElementById('elib-job-message');
    const downloads = document.getElementById('elib-job-downloads');
    let running = false, inFlight = false, phase = cfg.status.phase, approved = false;
    function render(s) {
        phase = s.phase; resume.textContent = phase === 'review' ? cfg.labels.create : cfg.labels.resume;
        status.textContent = s.label + ' | ' + cfg.labels.articles + ': ' + s.articles + ' / ' + s.articles_total + ' | ' + cfg.labels.tags + ': ' + s.tags + ' / ' + s.tags_total + ' | ' + cfg.labels.media + ': ' + s.media + ' | ' + cfg.labels.parts + ': ' + s.packed + ' / ' + s.total_parts;
        if (s.phase === 'review') {
            status.textContent += ' | ' + cfg.labels.folders + ': ' + s.folders + (s.tabs===null?'':' | '+cfg.labels.tabs+': '+s.tabs) + ' | ' + cfg.labels.size + ': ' + (s.estimated_bytes/1048576).toFixed(2) + ' MB | ' + (s.single ? cfg.labels.single : cfg.labels.multi);
            progress.max = 1; progress.value = 1;
        } else if (s.phase === 'verify') {
            status.textContent += ' | ' + cfg.labels.verified + ': ' + s.verified + ' / ' + s.articles_total;
            progress.max = Math.max(1, s.verify_total); progress.value = s.verify_chunks;
        } else if (s.phase === 'tags' || s.phase === 'articles') {
            progress.max = Math.max(1, s.articles_total + s.tags_total);
            progress.value = s.articles + s.tags;
        } else if (s.phase === 'pack' || s.phase === 'ready') {
            progress.max = Math.max(1, s.total_parts); progress.value = s.packed;
        } else progress.removeAttribute('value');
    }
    function leave(e) { e.preventDefault(); e.returnValue = ''; }
    function controls() {
        if (running || inFlight) window.addEventListener('beforeunload',leave); else window.removeEventListener('beforeunload',leave);
        const finished = phase === 'ready';
        resume.disabled = running || inFlight || finished; pause.disabled = !running || finished;
        resume.hidden = finished; pause.hidden = finished;
        resume.style.display = finished ? 'none' : ''; pause.style.display = finished ? 'none' : '';
    }
    function showDownloads(info) {
        if (!downloads || !info || !Array.isArray(info.files) || !info.files.length) throw new Error(cfg.labels.error);
        downloads.textContent = '';
        const heading = document.createElement('p'), strong = document.createElement('strong');
        strong.textContent = info.label; heading.appendChild(strong); downloads.appendChild(heading);
        const note = document.getElementById('elib-job-keep-open'); if (note) note.hidden = true;
        status.hidden = true; progress.hidden = true;
        const clear = document.getElementById('elib-job-clear'); if (clear) clear.value = cfg.labels.newBackup;
        [info.fallback, info.audit, info.retention].filter(Boolean).forEach(text => { const p = document.createElement('p'); p.textContent = text; downloads.appendChild(p); });
        const list = document.createElement('ul'); list.style.maxHeight = '300px'; list.style.overflow = 'auto';
        info.files.forEach(file => {
            const url = new URL(file.url, window.location.href);
            if (url.origin !== window.location.origin) throw new Error(cfg.labels.error);
            const li = document.createElement('li'), a = document.createElement('a');
            a.href = url.href; a.textContent = file.name;
            if (info.single) a.className = 'button button-primary';
            li.appendChild(a); list.appendChild(li);
        });
        downloads.appendChild(list); downloads.hidden = false;
    }
    async function step() {
        if (!running || inFlight) return;
        inFlight = true; controls();
        try {
            const body = new URLSearchParams({action:'elib_job_step', nonce:cfg.nonce, set:cfg.set, approve:approved?'1':'0'});
            const response = await fetch(cfg.url,{method:'POST',credentials:'same-origin',body});
            const result = await response.json();
            if (!result.success) throw new Error(result.data && result.data.message || cfg.labels.error);
            render(result.data);
            if (result.data.phase === 'review') { running = false; approved = false; }
            if (result.data.phase === 'ready') {
                running = false;
                showDownloads(result.data.downloads); message.textContent = ''; return;
            }
        } catch (e) { running = false; if (phase === 'ready') { phase = 'verify'; } message.textContent = e instanceof SyntaxError ? cfg.labels.error : (e.message || cfg.labels.error); }
        finally { inFlight = false; controls(); }
        if (running) window.setTimeout(step,150);
    }
    resume.addEventListener('click',function(){approved=phase==='review';running=true;message.textContent='';controls();step();});
    pause.addEventListener('click',function(){running=false;message.textContent=cfg.labels.paused;controls();});
    render(cfg.status);controls();
    if (phase === 'ready') showDownloads(cfg.status.downloads);
    if (cfg.auto && phase !== 'ready') {
        const url = new URL(window.location.href);url.searchParams.delete('elib_job_run');window.history.replaceState(null,'',url.href);
        resume.click();
    }
})();
