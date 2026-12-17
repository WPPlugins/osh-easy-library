(function(){
  'use strict';
  const labels = (typeof elibFront !== 'undefined') ? elibFront : {};
  const normalize = value => String(value || '').toLocaleLowerCase()
    .replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ؤ/g, 'و').replace(/ئ/g, 'ي')
    .replace(/[\u064B-\u065F\u0670\u06D6-\u06ED\u0640]/g, '').replace(/\s+/gu, ' ');

  document.querySelectorAll('.elib-article').forEach(article => {
    article.querySelectorAll('.elib-copy-source p, .elib-copy-source li, .elib-copy-source blockquote, .elib-copy-source h2, .elib-copy-source h3, .elib-copy-source h4')
      .forEach(block => { if (!block.hasAttribute('dir')) block.setAttribute('dir', 'auto'); });
    const buttons = [...article.querySelectorAll('.elib-tabs [role="tab"]')];
    const links = [...article.querySelectorAll('.elib-tabs .elib-translation-link')];
    const panels = [...article.querySelectorAll('.elib-tab-content')];
    const activate = panelId => {
      const target = panels.find(p => p.id === panelId);
      if (!target) return;
      panels.forEach(panel => { panel.hidden = panel !== target; });
      buttons.forEach(button => {
        const selected = button.getAttribute('aria-controls') === panelId;
        button.setAttribute('aria-selected', String(selected));
        button.tabIndex = selected ? 0 : -1;
      });
      links.forEach(link => link.classList.toggle('is-active', target.id === link.dataset.panel));
      const badge=article.querySelector('.elib-reading-time'); if(badge){badge.hidden=!Number(target.dataset.readingMinutes);badge.querySelector('.elib-reading-value').textContent=target.dataset.readingLabel||'';}
      article.dispatchEvent(new CustomEvent('elib:tabchange')); 
    };
    buttons.forEach((button, index) => {
      button.addEventListener('click', () => activate(button.getAttribute('aria-controls')));
      button.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1
          : (index + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
        const target = buttons[next];
        if (target) { activate(target.getAttribute('aria-controls')); target.focus(); }
      });
    });
    const hash = window.location.hash;
    if (hash.startsWith('#elib-panel-')) activate(hash.substring(1));

    const copy = article.querySelector('.elib-copy');
    if (copy) copy.addEventListener('click', async () => {
      const current = panels.find(panel => !panel.hidden) || panels[0];
      const text = (current?.querySelector('.elib-copy-source')?.innerText || '').trim();
      const source = (current?.querySelector('.elib-tab-source')?.innerText || '').trim();
      const full = text + (source ? '\n\n'+source : '') + '\n\n' + window.location.href.split('#')[0].split('?')[0];
      try {
        if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(full);
        else {
          const ta = document.createElement('textarea'); ta.value = full;
          ta.style.position = 'fixed'; ta.style.left = '-9999px'; document.body.append(ta);
          ta.select(); if (!document.execCommand('copy')) throw new Error('copy failed'); ta.remove();
        }
        const label = article.querySelector('.elib-copy-feedback');
        if (label) { label.textContent = labels.copied || 'Copied'; copy.classList.add('is-copied'); clearTimeout(copy.elibFeedbackTimer); copy.elibFeedbackTimer=setTimeout(() => { label.textContent = ''; copy.classList.remove('is-copied'); }, 1800); }
      } catch (_) { window.alert(labels.failed || 'Unable to copy automatically'); }
    });
    article.querySelector('.elib-print')?.addEventListener('click', () => window.print());

    // In-article search is local and never navigates away from the open article.
    const main = article.closest('main.elib');
    const form = main?.querySelector('.elib-search');
    const field = form?.querySelector('input[name="elib_q"]');
    const scope = form?.querySelector('input[name="elib_scope"][value="article"]');
    if (!form || !field || !scope) return;
    const nav = document.createElement('div'); nav.className = 'elib-find-navigation'; nav.hidden = true;
    nav.setAttribute('role', 'group');
    nav.setAttribute('aria-label', field.placeholder || 'Search within article');
    nav.dir = main.getAttribute('dir') || document.documentElement.dir || 'ltr';
    const floatingInput = document.createElement('input');
    floatingInput.type = 'search'; floatingInput.className = 'elib-find-term';
    floatingInput.setAttribute('aria-label', field.placeholder || 'Search within article');
    floatingInput.placeholder = field.placeholder || '';
    const count = document.createElement('span'); count.className = 'elib-find-count';
    count.setAttribute('role', 'status'); count.setAttribute('aria-live', 'polite');
    count.setAttribute('aria-atomic', 'true');
    const iconButton = (text, icon) => {
      const button = document.createElement('button'); button.type = 'button';
      button.setAttribute('aria-label', text);
      button.setAttribute('title', text);
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('width', '18'); svg.setAttribute('height', '18');
      svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor');
      svg.setAttribute('stroke-width', '2'); svg.setAttribute('stroke-linecap', 'round');
      svg.setAttribute('stroke-linejoin', 'round'); svg.setAttribute('aria-hidden', 'true');
      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', icon === 'up' ? 'M12 19V5m-7 7 7-7 7 7' : icon === 'down' ? 'M12 5v14m-7-7 7 7 7-7' : 'M18 6 6 18M6 6l12 12');
      svg.appendChild(path);
      const caption = document.createElement('span'); caption.className = 'elib-find-button-label'; caption.textContent = text;
      button.append(svg, caption);
      return button;
    };
    const prev = iconButton(labels.previous || 'Previous', 'up');
    const next = iconButton(labels.next || 'Next', 'down');
    const clear = iconButton(labels.clear || 'Clear', 'close');
    nav.append(floatingInput, count, prev, next, clear);
    const anchor = document.createElement('div'); anchor.className = 'elib-find-anchor'; anchor.hidden = true;
    form.append(anchor, nav);
    let marks = []; let position = -1; let queryInUse = ''; let isFloating = false;

    // Keep the search controls accessible while scrolling through a long article.
    // Move the existing toolbar to the document body rather than cloning controls;
    // this keeps one source of truth for the match position and button handlers.
    function toolbarTop() {
      let top = 10;
      const adminBar = document.getElementById('wpadminbar');
      if (adminBar) {
        const box = adminBar.getBoundingClientRect();
        if (box.top < 10 && box.bottom > 0) top = Math.max(top, box.bottom + 8);
      }
      document.querySelectorAll('#masthead, .site-header, .elementor-location-header, header[role="banner"]').forEach(header => {
        const style = window.getComputedStyle(header);
        if (style.position !== 'fixed' && style.position !== 'sticky') return;
        const box = header.getBoundingClientRect();
        if (box.top <= top + 8 && box.bottom > top && box.height < 180) top = box.bottom + 8;
      });
      return Math.min(top, Math.round(window.innerHeight * 0.35));
    }
    function dockToolbar() {
      if (!isFloating) return;
      nav.classList.remove('is-floating');
      nav.style.removeProperty('top'); nav.style.removeProperty('left');
      nav.style.removeProperty('width'); nav.style.removeProperty('max-height');
      form.insertBefore(nav, anchor.nextSibling);
      anchor.hidden = true; anchor.style.removeProperty('height');
      isFloating = false;
    }
    function syncToolbar() {
      if (nav.hidden || !marks.length || !nav.isConnected) { dockToolbar(); return; }
      const top = toolbarTop();
      const shouldFloat = form.getBoundingClientRect().bottom < top + 10;
      if (shouldFloat && !isFloating) {
        // Preserve the search form height to avoid scroll jumps when undocking.
        anchor.style.height = (nav.getBoundingClientRect().height + 12) + 'px';
        anchor.hidden = false;
        nav.classList.add('is-floating');
        document.body.appendChild(nav);
        isFloating = true;
      } else if (!shouldFloat && isFloating) {
        dockToolbar();
      }
      if (isFloating) {
        const rect = form.getBoundingClientRect();
        const width = Math.min(rect.width || 850, window.innerWidth - 24);
        const left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12));
        nav.style.top = top + 'px';
        nav.style.left = left + 'px';
        nav.style.width = width + 'px';
        nav.style.maxHeight = Math.max(75, window.innerHeight - top - 12) + 'px';
      }
    }
    let toolbarScheduled = false;
    function scheduleToolbar() {
      if (toolbarScheduled) return;
      toolbarScheduled = true;
      window.requestAnimationFrame(() => { toolbarScheduled = false; syncToolbar(); });
    }
    window.addEventListener('scroll', scheduleToolbar, {passive: true});
    window.addEventListener('resize', scheduleToolbar, {passive: true});

    function clearMarks() {
      article.querySelectorAll('mark.elib-find-mark').forEach(mark => {
        const parent = mark.parentNode;
        mark.replaceWith(document.createTextNode(mark.textContent));
        if (parent) parent.normalize();
      });
      marks = []; position = -1; queryInUse = ''; nav.hidden = true;
      dockToolbar();
    }
    function makeMarks(textNode, query) {
      const chars = Array.from(textNode.nodeValue || '');
      const mapping = []; let normalized = '';
      chars.forEach((char, i) => {
        const part=normalize(char); normalized += part; for(let j=0;j<part.length;j++) mapping.push(i);
      });
      const needle = normalize(query); if (!needle) return;
      const matches = []; let startFrom = 0;
      while (startFrom < normalized.length) {
        const offset = normalized.indexOf(needle, startFrom);
        if (offset === -1) break;
        const originalStart = mapping[offset];
        const originalEnd = mapping[offset + needle.length - 1] + 1;
        if (originalStart === undefined || originalEnd === undefined) break;
        let stop = originalEnd;
        while (stop < chars.length && /[\u064B-\u065F\u0670\u06D6-\u06ED]/u.test(chars[stop])) stop++;
        matches.push([originalStart, stop]); startFrom = offset + needle.length;
      }
      if (!matches.length) return;
      const fragment = document.createDocumentFragment(); let at = 0;
      matches.forEach(([start, end]) => {
        if (start < at) return;
        if (start > at) fragment.append(document.createTextNode(chars.slice(at, start).join('')));
        const mark = document.createElement('mark'); mark.className = 'elib-find-mark';
        mark.textContent = chars.slice(start, end).join(''); fragment.append(mark); at = end;
      });
      if (at < chars.length) fragment.append(document.createTextNode(chars.slice(at).join('')));
      textNode.replaceWith(fragment);
    }
    function goto(index) {
      if (!marks.length) return;
      marks.forEach(mark => mark.classList.remove('is-current'));
      position = (index + marks.length) % marks.length;
      const mark = marks[position]; const panel = mark.closest('.elib-tab-content');
      if (panel && panel.hidden) activate(panel.id);
      mark.classList.add('is-current');
      count.textContent = `${position + 1} / ${marks.length}`;
      // Aim for the unobstructed center of the viewport, beneath any floating controls.
      syncToolbar();
      const rect = mark.getBoundingClientRect();
      const unobstructedTop = isFloating ? parseFloat(nav.style.top || '0') + nav.getBoundingClientRect().height + 14 : 14;
      const unobstructedBottom = window.innerHeight - 18;
      if (rect.top < unobstructedTop || rect.bottom > unobstructedBottom) {
        const center = (Math.min(unobstructedTop, unobstructedBottom - 20) + unobstructedBottom) / 2;
        window.scrollTo({top: Math.max(0, window.scrollY + rect.top - center), behavior: 'smooth'});
      }
    }
    function findInArticle(query) {
      clearMarks();
      if (!normalize(query)) return;
      queryInUse = query;
      floatingInput.value = query;
      const sources = [...article.querySelectorAll('.elib-copy-source,.elib-tab-source')];
      sources.forEach(source => {
        const walker = document.createTreeWalker(source, NodeFilter.SHOW_TEXT, {
          acceptNode(node) {
            if (!node.nodeValue?.trim() || node.parentElement?.closest('script,style,noscript,mark')) return NodeFilter.FILTER_REJECT;
            return NodeFilter.FILTER_ACCEPT;
          }
        });
        const nodes = []; while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach(node => makeMarks(node, query));
      });
      marks = [...article.querySelectorAll('mark.elib-find-mark')].slice(0, 300);
      nav.hidden = false;
      if (!marks.length) { count.textContent = labels.noMatches || 'No matches in this article'; return; }
      goto(0);
      scheduleToolbar();
    }
    form.addEventListener('submit', event => {
      const selected = form.querySelector('input[name="elib_scope"]:checked');
      if (selected?.value !== 'article') { clearMarks(); return; }
      event.preventDefault();
      findInArticle(field.value.trim());
    });
    form.addEventListener('change', event => {
      if (event.target.name === 'elib_scope' && event.target.value !== 'article') clearMarks();
    });
    const goOrRefresh = step => {
      if (floatingInput.value.trim() !== queryInUse) {
        field.value = floatingInput.value.trim();
        findInArticle(field.value);
      } else goto(position + step);
    };
    prev.addEventListener('click', () => goOrRefresh(-1));
    next.addEventListener('click', () => goOrRefresh(1));
    floatingInput.addEventListener('keydown', event => {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      field.value = floatingInput.value.trim();
      findInArticle(field.value);
    });
    clear.addEventListener('click', () => {
      const wasFloating = isFloating;
      clearMarks(); field.value = ''; floatingInput.value = '';
      // Do not jump the reader back to the top when closing a floating toolbar.
      if (!wasFloating) field.focus();
    });
    const params = new URLSearchParams(location.search);
    if (params.get('elib_scope') === 'article' && params.get('elib_q')) findInArticle(params.get('elib_q'));
  });
})();
