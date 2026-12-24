(() => {
  const root = document.querySelector('#cm-theme-studio');
  if (!root) return;
  const dict = {
    tr: ['Dosyalar','Dosyalarda ara','Yeni dosya','Bir dosya seçin','Kaydet ve yayınla','Önceki sürüm','Varsayılana dön','Yayındaki tema','Etkin olmayan tema','Kaydedilmemiş değişiklikler var. Devam edilsin mi?','Yükleniyor…','Kaydedildi','İstek başarısız.','Özelleştirilmiş','Varsayılan','Salt okunur','Dosya adı ve uzantısı (ör. badge.twig, colors.scss, layout.css, menu.js)','Bu dosyayı varsayılana döndür?','Önceki kayıt geri yüklensin mi?','Yalnız mağazanın tema kaynakları düzenlenir. Aktif temada kayıt, sonraki sayfa yüklemesinde görünür. Yeni dosyalar tam dizin yoluyla oluşturulur. Twig include/extends desteklenir; SCSS dosyaları bağımsız derlenir.','Değişiklik var','Sass kaydedildiğinde CSS üretilir.'],
    en: ['Files','Search files','New file','Select a file','Save & publish','Previous revision','Restore default','Live theme','Inactive theme','Discard unsaved changes?','Loading…','Saved','Request failed.','Customized','Default','Read only','Filename and extension (e.g. badge.twig, colors.scss, layout.css, menu.js)','Restore the default file?','Restore the previous revision?','Only storefront theme sources are editable. Saving the active theme is visible on the next page load. Create files with full relative paths. Twig includes/inheritance work; Sass files compile individually.','Unsaved changes','Saving Sass compiles CSS.'],
    fr: ['Fichiers','Rechercher','Nouveau fichier','Sélectionner un fichier','Enregistrer et publier','Version précédente','Restaurer','Thème actif','Thème inactif','Abandonner les modifications ?','Chargement…','Enregistré','Échec de la requête.','Personnalisé','Par défaut','Lecture seule','Nom et extension (ex. badge.twig, colors.scss, layout.css, menu.js)','Restaurer le fichier par défaut ?','Restaurer la version précédente ?','Seules les sources du thème de la boutique sont modifiables. Le thème actif change au prochain chargement. Les chemins relatifs, includes et héritage Twig sont pris en charge ; Sass est compilé par fichier.','Modifications non enregistrées','La sauvegarde Sass compile le CSS.']
  };
  const t = dict[root.dataset.locale] || dict.en;
  const $ = id => root.querySelector('#cm-'+id);
  const search = $('file-search'), tree = $('file-tree'), textarea = $('source');
  const save = $('save'), undo = $('undo'), restore = $('restore'), status = $('studio-status');
  const canEdit = root.dataset.modify === '1' && !!root.dataset.draftEndpoint;
  const canPublish = root.dataset.canPublish === '1';
  const canPublishAll = root.dataset.canPublishAll === '1';
  const publishAll = $('publish-all');
  const batchText = {tr:['Tüm taslakları yayınla','Yayınlanacak dosyalar:','Yayınlanmış taslak kalmadı.','Dosyalar yayınlandı.','Yayın başarılı; bazı taslaklar temizlenemedi.'],en:['Publish all drafts','Files to publish:','No unpublished drafts.','Files published.','Published; some drafts could not be removed.'],fr:['Publier tous les brouillons','Fichiers à publier :','Aucun brouillon non publié.','Fichiers publiés.','Publication réussie ; certains brouillons subsistent.']}[root.dataset.locale] || ['Publish all drafts','Files to publish:','No unpublished drafts.','Files published.','Published; some drafts could not be removed.'];
  publishAll.textContent=batchText[0]; publishAll.hidden=!canPublishAll;
  const publishDraft = $('publish-draft'), discardDraft = $('discard-draft');
  const draftText = {tr:['Taslağı kaydet','Yayınla','Taslağı sil','Taslak — yayında değil','Yayındaki dosya değişmiş; taslağı silip tekrar başlayın.','Bu dosyayı yayına al?','Yayınlanmamış taslak silinsin mi?','Taslak düzenlemeleri canlı mağazayı değiştirmez. Tek dosya veya tüm kayıtlı taslaklar doğrulanarak yayınlanabilir.'],en:['Save draft','Publish','Discard draft','Draft — not live','Live source changed; discard the draft and start again.','Publish this file?','Discard the unpublished draft?','Drafts do not change the live store. Publish one file or all saved drafts after validation and conflict checks.'],fr:['Enregistrer le brouillon','Publier','Supprimer le brouillon','Brouillon non publié','Le fichier publié a changé ; abandonnez le brouillon.','Publier ce fichier ?','Supprimer le brouillon non publié ?','Le brouillon ne modifie pas la boutique. La publication vérifie chaque fichier.']}[root.dataset.locale] || ['Save draft','Publish','Discard draft','Draft — not live','Live source changed; discard the draft and start again.','Publish this file?','Discard the unpublished draft?','Publishing validates one file.'];
  publishDraft.textContent=draftText[1]; discardDraft.textContent=draftText[2];
  const selected = root.dataset.active;
  const publicNote = {tr:'Herkese açık tema verisi; parola, anahtar veya kişisel veri eklemeyin. Twig: cm_theme_config / cm_theme_data.',en:'Public theme data; do not enter passwords, keys or personal data. Twig: cm_theme_config / cm_theme_data.',fr:'Données publiques du thème ; aucun mot de passe, clé ou donnée personnelle. Twig : cm_theme_config / cm_theme_data.'}[root.dataset.locale] || 'Public theme data; no secrets.';
  let current = null, files = {}, busy = false, dirty = false, editor;
  const extra = {tr:['Tam dosya yolu','Oluştur','İptal','Dosyayı boşalt','Bu dosyanın içeriği silinsin mi? Kaydetmeden yayınlanmaz.','Geçerli bir Twig, CSS, SCSS veya JS yolu girin.','Yeni dosya','Dosyayı kaldır'],en:['Full file path','Create','Cancel','Clear file','Clear this file? Nothing is published until you save.','Enter a valid Twig, CSS, SCSS or JS path.','New file','Remove file'],fr:['Chemin complet','Créer','Annuler','Vider le fichier','Vider ce fichier ? Rien ne change avant la sauvegarde.','Saisissez un chemin Twig, CSS, SCSS ou JS valide.','Nouveau fichier','Supprimer le fichier']}[root.dataset.locale] || ['Full file path','Create','Cancel','Clear file','Clear this file? Nothing is published until you save.','Enter a valid Twig, CSS, SCSS or JS path.','New file','Remove file'];
  const newForm = $('new-file'), newPath = $('new-path');
  $('file-title').textContent = t[0]; search.placeholder = t[1]; search.setAttribute('aria-label', t[1]);
  $('add-partial').title = t[2]; $('add-partial').setAttribute('aria-label', t[2]);
  $('file-path').textContent = t[3]; save.querySelector('span').textContent = draftText[0];
  undo.textContent = t[5]; restore.textContent = t[6]; $('studio-note').textContent = draftText[7];
  $('new-label').textContent=extra[0]; $('new-create').textContent=extra[1]; $('new-cancel').textContent=extra[2]; $('blank').textContent=extra[3];
  textarea.setAttribute('aria-label', t[0]+' — source');
  if (window.CodeMirror) {
    editor = CodeMirror.fromTextArea(textarea, {lineNumbers:true, lineWrapping:false, indentUnit:2, tabSize:2, matchBrackets:true, readOnly:true, mode:'twig', theme:document.documentElement.dataset.cmMode === 'dark' ? 'monokai' : 'default', extraKeys:{'Ctrl-S':()=>publish('save'),'Cmd-S':()=>publish('save'),'Tab':cm=>cm.replaceSelection('  ')}});
    editor.setSize('100%', '100%');
    editor.on('change', changed);
  } else textarea.addEventListener('input', changed);
  document.addEventListener('cm-mode', () => editor?.setOption('theme', document.documentElement.dataset.cmMode === 'dark' ? 'monokai' : 'default'));
  function value(){ return editor ? editor.getValue() : textarea.value; }
  function ui(){
    $('profile-state').textContent = t[7];
    $('profile-state').classList.toggle('is-live',true);
    save.disabled = busy || !current || (!dirty && current.exists) || !canEdit;
    undo.disabled = busy || !current?.previous || !canPublish || dirty || current?.draft_exists;
    restore.disabled = busy || !current?.modified || !canPublish || dirty || current?.draft_exists;
    publishAll.disabled = busy || dirty || !canPublishAll;
    publishDraft.disabled = busy || !canPublish || !current?.draft_exists || dirty || current?.conflict;
    discardDraft.disabled = busy || !canEdit || !current?.draft_exists || dirty;
    $('blank').disabled = busy || !current || !canEdit || !value();
    restore.textContent = current?.modified && current.created ? extra[7] : t[6];
    undo.textContent = t[5]+(current?.history ? ' ('+current.history+')' : '');
    search.disabled = busy; $('add-partial').disabled = busy || !canEdit;
    if (editor) editor.setOption('readOnly',busy || !current || !canEdit);
    else textarea.readOnly = busy || !current || !canEdit;
    root.classList.toggle('cm-busy',busy);
    $('source-info').textContent = current ? [current.conflict ? draftText[4] : current.draft_exists ? draftText[3] : current.exists ? (current.modified?t[13]:t[14]) : extra[6], !canEdit?t[15]:dirty?t[20]:'', current.path.endsWith('.scss')?t[21]:current.path.endsWith('.json')?publicNote:''].filter(Boolean).join(' · ') : t[3];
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
  async function request(path='',body,endpoint=root.dataset.draftEndpoint || root.dataset.endpoint){
    const url=new URL(endpoint.replace(/&amp;/g,'&'),document.baseURI);
    url.searchParams.set('profile',selected);if(path)url.searchParams.set('path',path);
    const response=await fetch(url,{method:body?'POST':'GET',body:body?new URLSearchParams(body):undefined,credentials:'same-origin',cache:'no-store'});
    const result=await response.json();
    if(!response.ok || result.error)throw new Error(result.error || t[12]);
    return result;
  }
  function setFile(file){
    current=file;dirty=false;
    if(file.exists)files[file.path]=file.modified || file.draft_exists; else delete files[file.path];
    const parts=file.path.split('/');parts.pop();let dir='';for(const part of parts){dir+=(dir?'/':'')+part;expanded.add(dir);}
    $('file-path').textContent=file.path;
    if(editor){editor.setOption('mode',file.path.endsWith('.twig')?'twig':file.path.endsWith('.json')?{name:'javascript',json:true}:file.path.endsWith('.js')?'javascript':file.path.endsWith('.scss')?'text/x-scss':'css');editor.setValue(file.source);editor.clearHistory();}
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
      const result=await request();if(result.active!==selected)throw new Error(t[12]);files=result.files;renderTree();
      const start='templates/common/home.twig';
      if(Object.hasOwn(files,start))setFile((await request(start)).file);
      say('');
    }catch(e){say(e.message,true);}finally{busy=false;ui();}
  }
  function encode(source){const bytes=new TextEncoder().encode(source);let str='';for(let i=0;i<bytes.length;i+=8192)str+=String.fromCharCode(...bytes.subarray(i,i+8192));return btoa(str);}
  async function publish(action){
    if(busy||!current||(action==='save'?!canEdit:!canPublish)|| (action==='save'&&!dirty&&current.exists))return;
    if(action!=='save'&&!confirm(action==='restore'?t[17]:t[18]))return;
    busy=true;say(t[10]);ui();
    try{const body=action==='save'?{source64:encode(value()),draft_revision:current.draft_revision || '',live_revision:current.live_revision || current.revision,action}:{source64:encode(value()),revision:current.revision,action};
      const file=(await request(current.path,body,action==='save'?root.dataset.draftEndpoint:root.dataset.endpoint)).file;setFile(file);if(!file.exists){current=null;dirty=false; $('file-path').textContent=t[3]; if(editor)editor.setValue('');else textarea.value='';renderTree();}say(t[11]);}
    catch(e){say(e.message,true);}finally{busy=false;ui();}
  }
  search.addEventListener('input',renderTree);
  save.onclick=()=>publish('save');undo.onclick=()=>publish('undo');restore.onclick=()=>publish('restore');
  async function draftAction(discard){
    if(busy||!current?.draft_exists||dirty||!(discard?canEdit:canPublish)||(!discard&&current.conflict)||!confirm(draftText[discard?6:5]))return;
    busy=true;say(t[10]);ui();
    try{
      const file=(await request(current.path,{action:discard?'discard':'publish',draft_revision:current.draft_revision},discard?root.dataset.draftEndpoint:root.dataset.publishEndpoint)).file;
      setFile(file);say(t[11]);
    }catch(error){say(error.message,true);}finally{busy=false;ui();}
  }
  publishAll.onclick=async()=>{
    if(busy||dirty||!canPublishAll)return;
    busy=true;ui();say(t[10]);
    try{
      const batch=(await request()).batch;
      if(!batch?.paths?.length){say(batchText[2]);return;}
      const paths=batch.paths.slice(0,12).join('\n')+(batch.paths.length>12?'\n…':'');
      if(!confirm(batchText[1]+' '+batch.paths.length+'\n'+paths)){say('');return;}
      const result=await request('',{revision:batch.revision},root.dataset.batchEndpoint);
      await list();
      say(result.cleanup_pending?.length?batchText[4]:result.published+' '+batchText[3],!!result.cleanup_pending?.length);
    }catch(error){say(error.message,true);}finally{busy=false;ui();}
  };
  publishDraft.onclick=()=>draftAction(false);discardDraft.onclick=()=>draftAction(true);
  $('add-partial').onclick=()=>{newForm.hidden=false;newPath.focus();};
  $('new-cancel').onclick=()=>{newForm.hidden=true;};
  newForm.addEventListener('submit', event=>{
    event.preventDefault();
    const path=newPath.value.trim();
    if(!/^(?:templates\/(?:[a-zA-Z0-9_-]+\/)*[a-zA-Z0-9_-]+\.twig|assets\/custom\/(?:[a-zA-Z0-9_-]+\/)*[a-zA-Z0-9_-]+\.(?:css|scss|js))$/.test(path) || path.length>180){
      say(extra[5],true);newPath.focus();return;
    }
    newForm.hidden=true;open(path);
  });
  $('blank').onclick=()=>{if(current && canEdit && confirm(extra[4])){if(editor)editor.setValue('');else {textarea.value='';changed();}}};
  
  window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
  list();
})();
