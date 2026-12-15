<script>
(()=>{
 const nodes=()=>Array.from(document.querySelectorAll('[data-ws-avatar-type]'));
 if(!nodes().length)return;
 let attempts=0;
 async function refresh(){
  const groups={organization:new Set(),person:new Set()};
  nodes().forEach(node=>{groups[node.dataset.wsAvatarType]?.add(node.dataset.wsAvatarId);if(node.dataset.fallbackId)groups.person.add(node.dataset.fallbackId)});
  let pending=0;const images={};
  try{
   for(const [entity,ids] of Object.entries(groups)){
    if(!ids.size)continue;
    const url=new URL(@json(route('admin.workspace.assets.status')),location.origin);url.searchParams.set('entity',entity);Array.from(ids).slice(0,300).forEach(id=>url.searchParams.append('ids[]',id));
    const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'}});if(!response.ok)return;
    const data=await response.json();pending+=data.pending;Object.entries(data.images).forEach(([id,url])=>images[entity+':'+id]=url);
   }
   nodes().forEach(node=>{
    const primary=images[node.dataset.wsAvatarType+':'+node.dataset.wsAvatarId],fallback=node.dataset.fallbackId&&images['person:'+node.dataset.fallbackId],url=primary||fallback;
    if(!url||node.getAttribute('src')===url)return;
    const image=document.createElement('img');image.className=node.className;Object.assign(image.dataset,node.dataset);image.alt=node.dataset.avatarName||'';image.loading='lazy';
    const company=primary&&node.dataset.wsAvatarType==='organization';image.style.cssText='flex-shrink:0;object-fit:'+(company?'contain;padding:2px;background:#fff':'cover');
    image.addEventListener('error',()=>{if(!image.isConnected)return;const initials=document.createElement('span');initials.className=image.className;Object.assign(initials.dataset,image.dataset);initials.textContent=image.dataset.avatarInitials||'';image.replaceWith(initials)},{once:true});
    image.src=url;node.replaceWith(image);
   });
  }catch{return}
  if(++attempts<40&&(pending>0||attempts<3))setTimeout(refresh,15000);
 }
 setTimeout(refresh,800);
})();
</script>
