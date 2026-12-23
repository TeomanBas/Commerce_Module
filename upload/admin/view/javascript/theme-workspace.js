(() => {
  const root = document.querySelector('#cm-theme-studio');
  if (!root) return;
  const dict = {
    tr: ['Dosyalar','Dosyalarda ara','Yeni dosya','Bir dosya seçin','Kaydet ve yayınla','Önceki sürüm','Varsayılana dön','Yayındaki tema','Etkin olmayan tema','Kaydedilmemiş değişiklikler var. Devam edilsin mi?','Yükleniyor…','Kaydedildi','İstek başarısız.','Özelleştirilmiş','Varsayılan','Salt okunur','Dosya adı ve uzantısı (ör. badge.twig, colors.scss, layout.css, menu.js)','Bu dosyayı varsayılana döndür?','Önceki kayıt geri yüklensin mi?','Yalnız mağazanın tema kaynakları düzenlenir. Aktif temada kayıt, sonraki sayfa yüklemesinde görünür. SCSS tek giriş dosyasıdır; dosya importları kapalıdır.','Değişiklik var','Sass kaydedildiğinde CSS üretilir.'],
    en: ['Files','Search files','New file','Select a file','Save & publish','Previous revision','Restore default','Live theme','Inactive theme','Discard unsaved changes?','Loading…','Saved','Request failed.','Customized','Default','Read only','Filename and extension (e.g. badge.twig, colors.scss, layout.css, menu.js)','Restore the default file?','Restore the previous revision?','Only storefront theme sources are editable. Saving the active theme is visible on the next page load. SCSS is a single entry file; file imports are disabled.','Unsaved changes','Saving Sass compiles CSS.'],
    fr: ['Fichiers','Rechercher','Nouveau fichier','Sélectionner un fichier','Enregistrer et publier','Version précédente','Restaurer','Thème actif','Thème inactif','Abandonner les modifications ?','Chargement…','Enregistré','Échec de la requête.','Personnalisé','Par défaut','Lecture seule','Nom et extension (ex. badge.twig, colors.scss, layout.css, menu.js)','Restaurer le fichier par défaut ?','Restaurer la version précédente ?','Seules les sources du thème de la boutique sont modifiables. Le thème actif change au prochain chargement. SCSS utilise un fichier sans import.','Modifications non enregistrées','La sauvegarde Sass compile le CSS.']
  };
  const t = dict[root.dataset.locale] || dict.en;
  const $ = id => root.querySelector('#cm-'+id);
  const profile = $('profile'), search = $('file-search'), tree = $('file-tree'), textarea = $('source');
  const save = $('save'), undo = $('undo'), restore = $('restore'), status = $('studio-status');
  const canEdit = root.dataset.modify === '1';
  let selected = profile.value, current = null, files = {}, busy = false, dirty = false, editor;
  $('file-title').textContent = t[0]; search.placeholder = t[1]; search.setAttribute('aria-label', t[1]);
  $('add-partial').title = t[2]; $('add-partial').setAttribute('aria-label', t[2]);
  $('file-path').textContent = t[3]; save.querySelector('span').textContent = t[4];
  undo.textContent = t[5]; restore.textContent = t[6]; $('studio-note').textContent = t[19];
  textarea.setAttribute('aria-label', t[0]+' — source');
  if (window.CodeMirror) {
    editor = CodeMirror.fromTextArea(textarea, {lineNumbers:true, lineWrapping:false, indentUnit:2, tabSize:2, matchBrackets:true, readOnly:true, mode:'twig', theme:document.documentElement.dataset.cmMode === 'dark' ? 'monokai' : 'default', extraKeys:{'Ctrl-S':()=>publish('save'),'Cmd-S':()=>publish('save'),'Tab':cm=>cm.replaceSelection('  ')}});
    editor.setSize('100%', '100%');
    editor.on('change', changed);
  } else textarea.addEventListener('input', changed);
  document.addEventListener('cm-mode', () => editor?.setOption('theme', document.documentElement.dataset.cmMode === 'dark' ? 'monokai' : 'default'));
  function value(){ return editor ? editor.getValue() : textarea.value; }
  function ui(){
    $('profile-state').textContent = selected === root.dataset.active ? t[7] : t[8];
    $('profile-state').classList.toggle('is-live',selected === root.dataset.active);
    save.disabled = busy || !current || !dirty || !canEdit;
    undo.disabled = busy || !current?.previous || !canEdit || dirty;
    restore.disabled = busy || !current?.modified || !canEdit || dirty;
    profile.disabled = busy; search.disabled = busy; $('add-partial').disabled = busy || !canEdit;
    if (editor) editor.setOption('readOnly',busy || !current || !canEdit);
    else textarea.readOnly = busy || !current || !canEdit;
    root.classList.toggle('cm-busy',busy);
    $('source-info').textContent = current ? [current.modified?t[13]:t[14], !canEdit?t[15]:dirty?t[20]:'', current.path.endsWith('.scss')?t[21]:''].filter(Boolean).join(' · ') : t[3];
  }
  function changed(){dirty=!!current && value()!==current.source;ui();}
  function say(message,error=false){status.textContent=message;status.classList.toggle('cm-error',error);}
  function allowed(){return !dirty || confirm(t[9]);}
  function create(tag,text){const n=document.createElement(tag);if(text!==undefined)n.textContent=text;return n;}
  function icon(cls){const i=create('i');i.className=cls;i.setAttribute('aria-hidden','true');return i;}
  const expanded = new Set(['templates','assets']);
  function renderTree(){
    tree.replaceChildren();
    const q=search.value.toLowerCase().trim(), dirs=new Map();
    for(const path of Object.keys(files).sort()){
      if(q && !path.toLowerCase().includes(q))continue;
      const parts=path.split('/');const name=parts.pop();let parent=tree, key='';
      for(const folder of parts){
        key+=(key?'/':'')+folder;
        if(!dirs.has(key)){
          const detail=create('details'), summary=create('summary');summary.append(icon('fa-regular fa-folder'),create('span',folder));detail.append(summary);detail.open=!!q||expanded.has(key);
          const folderKey=key;detail.addEventListener('toggle',()=>{if(!search.value)detail.open?expanded.add(folderKey):expanded.delete(folderKey);});
          parent.append(detail);dirs.set(key,detail);
        }
        parent=dirs.get(key);
      }
      const button=create('button');button.type='button';button.className='cm-file';button.title=path;
      button.append(icon(path.endsWith('.twig')?'fa-solid fa-code':path.endsWith('.js')?'fa-brands fa-js':'fa-regular fa-file-code'),create('span',name));
      if(files[path]){const dot=create('span','M');dot.className='cm-modified';dot.title=t[13];button.append(dot);}
      if(current?.path===path){button.classList.add('selected');button.setAttribute('aria-current','true');}
      button.addEventListener('click',()=>open(path));parent.append(button);
    }
  }
  async function request(path='',body){
    const url=new URL(root.dataset.endpoint.replace(/&amp;/g,'&'),document.baseURI);
    url.searchParams.set('profile',selected);if(path)url.searchParams.set('path',path);
    const response=await fetch(url,{method:body?'POST':'GET',body:body?new URLSearchParams(body):undefined,credentials:'same-origin',cache:'no-store'});
    const result=await response.json();
    if(!response.ok || result.error)throw new Error(result.error || t[12]);
    return result;
  }
  function setFile(file){
    current=file;dirty=false;files[file.path]=file.modified;
    const parts=file.path.split('/');parts.pop();let dir='';for(const part of parts){dir+=(dir?'/':'')+part;expanded.add(dir);}
    $('file-path').textContent=file.path;
    if(editor){editor.setOption('mode',file.path.endsWith('.twig')?'twig':file.path.endsWith('.js')?'javascript':file.path.endsWith('.scss')?'text/x-scss':'css');editor.setValue(file.source);editor.clearHistory();}
    else textarea.value=file.source;
    renderTree();ui();
  }
  async function open(path){
    if(busy || !allowed())return;
    busy=true;say(t[10]);ui();
    try{setFile((await request(path)).file);say('');}catch(e){say(e.message,true);}finally{busy=false;ui();}
  }
  async function list(){
    busy=true;current=null;dirty=false;say(t[10]);ui();
    try{
      files=(await request()).files;renderTree();
      const start='templates/common/home.twig';
      if(Object.hasOwn(files,start))setFile((await request(start)).file);
      say('');
    }catch(e){say(e.message,true);}finally{busy=false;ui();}
  }
  function encode(source){const bytes=new TextEncoder().encode(source);let str='';for(let i=0;i<bytes.length;i+=8192)str+=String.fromCharCode(...bytes.subarray(i,i+8192));return btoa(str);}
  async function publish(action){
    if(busy||!canEdit||!current|| (action==='save'&&!dirty))return;
    if(action!=='save'&&!confirm(action==='restore'?t[17]:t[18]))return;
    busy=true;say(t[10]);ui();
    try{setFile((await request(current.path,{source64:encode(value()),revision:current.revision,action})).file);say(t[11]);}
    catch(e){say(e.message,true);}finally{busy=false;ui();}
  }
  profile.addEventListener('change',()=>{if(!allowed()){profile.value=selected;return;}selected=profile.value;list();});
  search.addEventListener('input',renderTree);
  save.onclick=()=>publish('save');undo.onclick=()=>publish('undo');restore.onclick=()=>publish('restore');
  $('add-partial').onclick=()=>{const name=prompt(t[16]);if(name && /^[a-zA-Z0-9_-]+\.(twig|scss|css|js)$/.test(name))open((name.endsWith('.twig')?'templates/partials/':'assets/custom/')+name);};
  window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
  list();
})();
