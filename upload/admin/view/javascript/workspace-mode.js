(() => {
  const root=document.documentElement;
  let mode='light', compact=false;
  try { mode=localStorage.getItem('cm-admin-mode') || (matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');compact=localStorage.getItem('cm-admin-compact')==='1'; } catch {}
  root.dataset.cmMode=mode==='dark'?'dark':'light';
  root.dataset.bsTheme=root.dataset.cmMode;
  root.dataset.cmCompact=compact?'1':'0';
})();
