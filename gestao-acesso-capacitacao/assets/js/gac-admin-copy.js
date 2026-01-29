(function(){
  function onClick(e){
    var btn = e.target.closest('[data-gac-copy]');
    if(!btn) return;
    var val = btn.getAttribute('data-gac-copy') || '';
    if(!val) return;
    if(navigator.clipboard && navigator.clipboard.writeText){
      navigator.clipboard.writeText(val).then(function(){
        btn.textContent = btn.getAttribute('data-gac-copied-label') || 'Copiado';
        setTimeout(function(){ btn.textContent = btn.getAttribute('data-gac-label') || 'Copiar'; }, 1500);
      });
      return;
    }
    // fallback
    var t=document.createElement('textarea');
    t.value=val; document.body.appendChild(t); t.select();
    try{ document.execCommand('copy'); }catch(err){}
    document.body.removeChild(t);
  }
  document.addEventListener('click', onClick);
})();
