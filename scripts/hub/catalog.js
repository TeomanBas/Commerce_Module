(() => {
  const find = selector => document.querySelector(selector);
  const make = (tag, value) => {
    const node = document.createElement(tag);
    node.textContent = value;
    return node;
  };
  const cards = find('section'), status = find('[role=status]');
  let last = 1, request = 0;
  async function load(page) {
    const id = ++request;
    const params = new URLSearchParams({page, limit:12, kind:find('#kind').value, q:find('#query').value});
    cards.replaceChildren();
    find('#prev').disabled = find('#next').disabled = true;
    status.textContent = 'Paketler yükleniyor…';
    try {
      const response = await fetch('/v1/packages?' + params, {
        headers: {Authorization:'Bearer ' + find('#token').value}, redirect:'error'
      });
      if (!response.ok) throw new Error();
      const items = await response.json();
      if (id !== request) return;
      for (const item of items) {
        const card = make('article',''), detail = make('details','');
        const type = make('span',item.kind === 'theme' ? 'Tema' : 'Eklenti');
        type.className = 'type';
        detail.append(make('summary','Paket bilgileri'), make('pre',JSON.stringify(item.manifest,null,2)),
                      make('code','SHA-256 · '+item.digest));
        card.append(type,make('h2',item.manifest.name),make('strong',item.code+' · v'+item.version),
          make('p',item.owner+' / '+(item.access === 'free' ? 'Ücretsiz' : 'Yetki gerekli')),
          make('p',item.trusted ? 'İndirmede imza doğrulanır' : 'Yayıncı anahtarı eksik'),detail);
        cards.append(card);
      }
      status.textContent = items.length ? 'Sayfa '+page+' · '+items.length+' paket' : 'Bu sayfada paket bulunamadı.';
      last = page;
      find('#prev').disabled = page === 1;
      find('#next').disabled = items.length < 12;
    } catch {
      if (id === request) status.textContent = 'Erişim anahtarını ve katalog bağlantısını kontrol edin.';
    }
  }
  find('form').onsubmit = e => { e.preventDefault();load(1); };
  find('#prev').onclick = () => load(last-1);
  find('#next').onclick = () => load(last+1);
  find('#token').oninput = () => { request++; cards.replaceChildren(); status.textContent='Listelemek için anahtarı doğrulayın.'; };
})();
