(() => {
 const root=document.querySelector('.cm-editor');
 if(!root)return;
 const t=({tr:['Ana sayfa düzeni','Vitrin','Üst modüller','Alt modüller','Ekle','Kaldır','Yukarı','Aşağı','Geri al','İlk düzene dön','Önizleme'],fr:['Accueil','Sélection','Modules du haut','Modules du bas','Ajouter','Supprimer','Monter','Descendre','Annuler','Réinitialiser','Aperçu']})[root.dataset.locale]||['Home layout','Spotlight','Top modules','Bottom modules','Add','Remove','Move up','Move down','Undo','Reset','Preview'];
 const input=root.querySelector('input'),initial=input.value,history=[],keys=['focus','top','bottom'];
 const el=(tag,text,cls)=>{const n=document.createElement(tag);n.textContent=text;n.className=cls||'';return n};
 const button=(label,action,disabled=false)=>{let b=el('button',label,'btn btn-light');b.type='button';b.disabled=disabled;b.onclick=action;return b};
 function set(next){history.push(input.value);input.value=next.join(',');draw()}
 function draw(){
  const blocks=input.value.split(',').filter(x=>keys.includes(x)),preview=el('div','','cm-map');
  const canvas=el('div','','cm-wireframe');
  canvas.setAttribute('role','img');
  canvas.setAttribute('aria-label',t[10]+': '+blocks.map(id=>t[keys.indexOf(id)+1]).join(', '));
  root.replaceChildren(input,el('h5',t[0]),canvas,preview);
  preview.setAttribute('aria-label',t[10]);
  blocks.forEach((id,i)=>{
    const row=el('div','','cm-row'),name=t[keys.indexOf(id)+1];
    const strip=el('div',name,'cm-wire-'+id);
    strip.setAttribute('aria-hidden','true');
    canvas.append(strip);
    row.append(el('strong',name));
    for(const dir of [-1,1]){
      const j=i+dir;
      row.append(button(dir<0?t[6]:t[7],()=>{const next=blocks.slice();[next[i],next[j]]=[next[j],next[i]];set(next)},j<0||j>=blocks.length));
    }
    row.append(button(t[5],()=>set(blocks.filter(x=>x!==id)),blocks.length===1));
    preview.append(row);
  });
  for(const id of keys.filter(x=>!blocks.includes(x)))root.append(button(t[4]+' · '+t[keys.indexOf(id)+1],()=>set([...blocks,id])));
  root.append(button(t[8],()=>{input.value=history.pop();draw()},!history.length),button(t[9],()=>set(initial.split(','))));
 }
 draw();
})();
