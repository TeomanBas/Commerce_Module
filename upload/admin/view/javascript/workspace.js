(() => {
  const user = document.body.dataset.operator;
  if (!user) return;
  const words = {
    tr:['Menüde ara','İçeriğe geç','Sütunlar','Filtreyi kaydet','Kaydedileni uygula','Tercihleri sil','Kaydedildi','Sonuç yok','Tarayıcı kaydı kullanılamıyor'],
    en:['Find a page','Skip to content','Columns','Save filter','Apply saved filter','Clear preferences','Saved','No results','Storage unavailable'],
    fr:['Rechercher une page','Aller au contenu','Colonnes','Enregistrer le filtre','Appliquer le filtre','Effacer les préférences','Enregistré','Aucun résultat','Stockage indisponible']
  };
  const t = words[document.documentElement.lang.slice(0,2)] || words.en;
  function el(tag, label=''){const item=document.createElement(tag);item.textContent=label;return item}
  const skip=el('a',t[1]);skip.href='#content';skip.className='cm-skip';document.body.prepend(skip);
  const menu=document.querySelector('#column-left #menu');
  if(menu){
    const box=el('div'),search=el('input'),list=el('div');
    box.className='cm-find';search.type='search';search.placeholder=t[0];search.setAttribute('aria-label',t[0]);
    list.setAttribute('aria-live','polite');box.append(search,list);menu.before(box);
    const norm=s=>s.toLocaleLowerCase(document.documentElement.lang || 'en').trim();
    search.oninput=()=>{
      const q=norm(search.value);list.replaceChildren();menu.hidden=!!q;
      if(!q)return;
      for(const link of menu.querySelectorAll('a[href]:not([href^="#"])')){
        if(norm(link.textContent).includes(q)){
          const a=el('a',link.textContent.trim());a.href=link.href;list.append(a);
        }
      }
      if(!list.children.length)list.textContent=t[7];
    };
    search.onkeydown=e=>{if(e.key==='Escape'){search.value='';search.oninput()}};
  }
  const target=document.querySelector('#product'),form=document.querySelector('#form-filter');
  if(!form||!target)return;
  const key='cm:products:v1:'+location.pathname+':'+user;
  let prefs={};
  try{prefs=JSON.parse(localStorage.getItem(key))||{}}catch{}
  if(!prefs || typeof prefs!=='object' || Array.isArray(prefs))prefs={};
  if(!Array.isArray(prefs.hidden))prefs.hidden=[];
  const tools=el('div'),columns=el('details'),message=el('span');
  tools.className='cm-tools';message.setAttribute('role','status');tools.append(columns);target.before(tools);
  function save(){try{localStorage.setItem(key,JSON.stringify(prefs));message.textContent=t[6]}catch{message.textContent=t[8]}}
  function sortChoice(){
    const current=target.querySelector('thead a.asc,thead a.desc');
    if(!current)return null;
    const sort=new URL(current.href).searchParams.get('sort');
    return {sort,order:current.classList.contains('asc')?'ASC':'DESC'};
  }
  function apply(){
    for(const row of target.querySelectorAll('#form-product tr')){
      if(row.cells.length===7)for(const i of [1,3,4,5])row.cells[i].classList.toggle('cm-off',prefs.hidden.includes(i));
    }
  }
  function draw(){
    columns.replaceChildren(el('summary',t[2]));
    const heads=target.querySelectorAll('#form-product thead th');
    for(const i of [1,3,4,5]){
      if(!heads[i])continue;
      const label=el('label',heads[i].textContent.trim()),check=el('input');
      check.type='checkbox';check.checked=!prefs.hidden.includes(i);
      check.onchange=()=>{prefs.hidden=prefs.hidden.filter(n=>n!==i);if(!check.checked)prefs.hidden.push(i);save();apply()};
      label.prepend(check);columns.append(label);
    }
    apply();
  }
  const fields=Array.from(form.elements).filter(f=>/^filter_[a-z_]+$/.test(f.name));
  function button(text,fn){const b=el('button',text);b.type='button';b.className='btn btn-light';b.onclick=fn;tools.append(b);return b}
  button(t[3],()=>{prefs.sort=sortChoice();prefs.filters=Object.fromEntries(fields.map(f=>[f.name,f.value]));save();load.disabled=false});
  const load=button(t[4],()=>{
    for(const f of fields)f.value=prefs.filters[f.name]??'';
    const submit=document.querySelector('#button-filter');
    if(!submit)return;
    if(prefs.sort && ['pd.name','p.model','p.price','p.quantity'].includes(prefs.sort.sort) && ['ASC','DESC'].includes(prefs.sort.order)){
      submit.dataset.sort=prefs.sort.sort;
      submit.dataset.order=prefs.sort.order;
    }
    submit.click();
    delete submit.dataset.sort;
    delete submit.dataset.order;
  });
  load.disabled=!prefs.filters;
  button(t[5],()=>{prefs={hidden:[]};load.disabled=true;save();draw()});
  tools.append(message);draw();new MutationObserver(draw).observe(target,{childList:true});
})();
