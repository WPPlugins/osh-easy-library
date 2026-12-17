(function(){
  'use strict';
  document.addEventListener('DOMContentLoaded',function(){
    var form=document.getElementById('elib-appearance-form');
    var preview=document.getElementById('elib-look-preview');
    if(!form||!preview||!window.elibAppearanceData)return;
    var palettes=window.elibAppearanceData.palettes||{};
    var mapping={primary:'primary',heading:'heading',text:'text',background:'background',surface:'surface',sidebar:'sidebar',border:'border',muted:'muted'};
    var palettesBox=form.querySelector('.elib-palette-grid');
    var customBox=form.querySelector('#elib-custom-colors');
    function currentValue(name){var el=form.querySelector('input[name="elib_appearance['+name+']"]:checked');return el?el.value:'';}
    function selectedColors(){
      
      return palettes[currentValue('palette')]||palettes.classic||{};
    }
    function luminance(hex){
      var parts=(hex||'#ffffff').replace('#','');if(parts.length===3)parts=parts.split('').map(function(c){return c+c;}).join('');
      var v=[0,2,4].map(function(i){var x=parseInt(parts.slice(i,i+2),16)/255;return x<=0.04045?x/12.92:Math.pow((x+0.055)/1.055,2.4);});
      return 0.2126*v[0]+0.7152*v[1]+0.0722*v[2];
    }
    function onPrimary(hex){
      return luminance(hex)>0.179?'#111827':'#ffffff';
    }
    function repaint(){
      
      var colors=selectedColors();
      Object.keys(mapping).forEach(function(k){if(colors[k])preview.style.setProperty('--pv-'+mapping[k],colors[k]);});
      preview.style.setProperty('--pv-on-primary',onPrimary(colors.primary));
      ['copy','print','listening','featured','reading_time','tags'].forEach(function(tool){var field=form.querySelector('input[data-elib-tool="'+tool+'"]');var block=preview.querySelector('[data-preview-tool="'+tool+'"]');if(field&&block)block.hidden=!field.checked;});
      var warning=document.getElementById('elib-contrast-notice');
      if(warning){var ratios=[[colors.text,colors.surface],[colors.muted,colors.surface],[colors.heading,colors.surface]].map(function(pair){var a=luminance(pair[0]),b=luminance(pair[1]);return (Math.max(a,b)+0.05)/(Math.min(a,b)+0.05);});warning.textContent=ratios.some(function(r){return r<4.5;})?warning.getAttribute('data-warning'):'';}
      
    }
    form.addEventListener('input',function(e){
      
      repaint();
    });
    form.addEventListener('change',function(e){
      
      repaint();
    });
    repaint();
  });
})();
