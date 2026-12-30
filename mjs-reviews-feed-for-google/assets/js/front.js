/* MJ Google Reviews: read-more toggles and carousel controls. No libraries. */
(function(){
  var L=window.mjgrL10n||{readMore:'Read more',showLess:'Show less',showReview:'Show review %d'};
  function initReadMore(root){
    root.querySelectorAll('.mjgr__text').forEach(function(t){
      var b=t.nextElementSibling; if(!b||!b.classList.contains('mjgr__more')){return;}
      if(!t.classList.contains('is-open')){b.hidden=!(t.scrollHeight>t.clientHeight+2);}
      if(b.dataset.bound){return;} b.dataset.bound='1';
      var modal=root.getAttribute('data-readmore')==='modal'&&typeof window.HTMLDialogElement==='function';
      if(modal){b.setAttribute('aria-haspopup','dialog');b.removeAttribute('aria-expanded');b.removeAttribute('aria-controls');}
      b.addEventListener('click',function(){
        if(modal){openModal(b.closest('.mjgr__card'),b,root);return;}
        var open=t.classList.toggle('is-open');b.setAttribute('aria-expanded',open?'true':'false');b.textContent=open?L.showLess:L.readMore;
      });
    });
  }
  /* Popup for the full review: one native <dialog> per page (focus trap, Esc and backdrop close built in). */
  function openModal(card,trigger,root){
    if(!card){return;}
    var dlg=document.getElementById('mjgr-modal');
    if(!dlg){
      dlg=document.createElement('dialog');dlg.id='mjgr-modal';dlg.className='mjgr-modal';
      dlg.addEventListener('click',function(e){if(e.target===dlg){dlg.close();}});
      dlg.addEventListener('close',function(){document.documentElement.classList.remove('mjgr-modal-open');var t=dlg._mjgrTrigger;dlg._mjgrTrigger=null;if(t&&t.focus){t.focus();}});
      document.body.appendChild(dlg);
    }
    while(dlg.firstChild){dlg.removeChild(dlg.firstChild);}
    var wrap=document.createElement('div');wrap.className='mjgr mjgr--modal';
    var st=root.getAttribute('style');if(st){wrap.setAttribute('style',st);}
    var c=card.cloneNode(true);c.removeAttribute('role');
    var more=c.querySelector('.mjgr__more');if(more){more.parentNode.removeChild(more);}
    var txt=c.querySelector('.mjgr__text');if(txt){txt.classList.add('is-open');txt.removeAttribute('id');}
    var name=c.querySelector('.mjgr__name');if(name){name.id='mjgr-modal-title';dlg.setAttribute('aria-labelledby','mjgr-modal-title');}
    var x=document.createElement('button');x.type='button';x.className='mjgr-modal__close';x.setAttribute('aria-label',L.close||'Close');
    x.innerHTML='<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>';
    x.addEventListener('click',function(){dlg.close();});
    wrap.appendChild(c);wrap.appendChild(x);dlg.appendChild(wrap);
    dlg._mjgrTrigger=trigger;
    document.documentElement.classList.add('mjgr-modal-open');
    dlg.showModal();x.focus();
  }
  function initCarousel(root){
    var track=root.querySelector('.mjgr__track'),prev=root.querySelector('.mjgr__prev'),next=root.querySelector('.mjgr__next'),dots=root.querySelector('.mjgr__dots');
    if(!track||!prev||!next){return;}
    function step(){var c=track.querySelector('.mjgr__card');if(!c){return track.clientWidth;}var gap=parseFloat(getComputedStyle(track).columnGap)||0;return c.getBoundingClientRect().width+gap;}
    function pages(){var max=track.scrollWidth-track.clientWidth;return max<=2?1:Math.round(max/step())+1;}
    function current(){return Math.round(track.scrollLeft/step());}
    function buildDots(){
      if(!dots){return;} var n=pages(); if(dots.childElementCount===n){return;}
      while(dots.firstChild){dots.removeChild(dots.firstChild);}
      if(n<2){return;}
      for(var i=0;i<n;i++){(function(i){var d=document.createElement('button');d.type='button';d.className='mjgr__dot';d.setAttribute('aria-label',L.showReview.replace('%d',String(i+1)));d.addEventListener('click',function(){track.scrollTo({left:i*step(),behavior:'smooth'});});dots.appendChild(d);})(i);}
    }
    function sync(){
      var max=track.scrollWidth-track.clientWidth;
      prev.disabled=track.scrollLeft<=2; next.disabled=track.scrollLeft>=max-2;
      if(dots){var c=current();Array.prototype.forEach.call(dots.children,function(d,i){d.setAttribute('aria-current',i===c?'true':'false');});}
    }
    prev.addEventListener('click',function(){track.scrollBy({left:-step(),behavior:'smooth'});});
    next.addEventListener('click',function(){track.scrollBy({left:step(),behavior:'smooth'});});
    var raf=0; track.addEventListener('scroll',function(){if(raf){return;}raf=window.requestAnimationFrame(function(){raf=0;sync();});},{passive:true});
    window.addEventListener('resize',function(){buildDots();sync();initReadMore(root);},{passive:true});
    buildDots(); sync();
  }
  /* Match the website: measure how the theme styles a heading, a paragraph, a link and a button
     at the spot where the widget is placed, then hand those fonts to the widget. Works on any theme. */
  function matchSite(root){
    var host=root.parentElement||document.body;
    function probe(tag,cls){
      var e=document.createElement(tag); if(cls){e.className=cls;} e.textContent='Ag'; e.setAttribute('aria-hidden','true');
      e.style.cssText='position:absolute!important;left:-9999px!important;top:0!important;visibility:hidden!important;pointer-events:none!important;margin:0!important';
      host.appendChild(e); var c=window.getComputedStyle(e); var out={f:c.fontFamily,w:c.fontWeight,color:c.color,r:c.borderTopLeftRadius}; host.removeChild(e); return out;
    }
    try{
      var h=probe('h3'),p=probe('p'),b=probe('a','elementor-button wp-element-button button');
      if(h.f){root.style.setProperty('--mjgr-font-heading',h.f);root.style.setProperty('--mjgr-weight-heading',h.w||'700');}
      if(p.f){root.style.setProperty('--mjgr-font-body',p.f);}
      if(b.f){root.style.setProperty('--mjgr-font-button',b.f);}
      /* corners follow the theme's buttons: square buttons give square cards, rounded give rounded */
      if(b.r){root.style.setProperty('--mjgr-radius',b.r);root.style.setProperty('--mjgr-btn-radius',b.r);root.style.setProperty('--mjgr-arrow-radius',parseFloat(b.r)>=20?'50%':b.r);}
      var hasAccent=root.getAttribute('data-accent')==='custom';
      var elementorPrimary=window.getComputedStyle(document.body).getPropertyValue('--e-global-color-primary').trim();
      if(!hasAccent&&!elementorPrimary){var a=probe('a');if(a.color){root.style.setProperty('--mjgr-accent',a.color);}}
    }catch(err){}
  }
  function run(){document.querySelectorAll('.mjgr').forEach(function(root){if(root.dataset.mjgrReady){return;}root.dataset.mjgrReady='1';matchSite(root);initReadMore(root);initCarousel(root);});}
  if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',run);}else{run();}
  window.addEventListener('load',function(){document.querySelectorAll('.mjgr').forEach(initReadMore);});
})();
