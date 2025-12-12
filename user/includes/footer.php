<?php declare(strict_types=1); ?>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script>
(function(){
  const sb=document.getElementById('sb'), btn=document.getElementById('btnT'); 
  const key='cd.user.sidebar.collapsed';
  const isDesktop=()=>window.matchMedia('(min-width:992px)').matches;
  try{ if(localStorage.getItem(key)==='1' && isDesktop()) sb.classList.add('collapsed'); }catch(e){}
  btn.addEventListener('click',()=>{ if(isDesktop()){ sb.classList.toggle('collapsed'); try{localStorage.setItem(key, sb.classList.contains('collapsed')?'1':'0');}catch(e){} } else { sb.classList.toggle('show'); } });
  document.addEventListener('click',e=>{ if(!isDesktop() && sb.classList.contains('show') && !sb.contains(e.target) && e.target!==btn){ sb.classList.remove('show'); }});
})();
</script>
</body>
</html>
