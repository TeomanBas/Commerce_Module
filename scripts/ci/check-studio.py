"""ChromeDriver on a disposable CI storefront, no external dependencies."""
import json
import os
import subprocess
import time
from admin_ui import audit
from pathlib import Path
from urllib.request import Request, urlopen


def call(path, data=None):
    request = Request("http://127.0.0.1:9515/"+path, None if data is None else json.dumps(data).encode(),
                      {"Content-Type": "application/json"})
    with urlopen(request, timeout=45) as response:
        return json.load(response)["value"]


with subprocess.Popen(["chromedriver", "--port=9515", "--allowed-ips=127.0.0.1"]) as driver:
    session = None
    try:
        for attempt in range(50):
            try:
                if call("status")["ready"]:
                    break
            except OSError:
                time.sleep(0.1)
        session = "session/" + call("session", {"capabilities": {"alwaysMatch": {
            "browserName": "chrome", "goog:chromeOptions": {"args": ["--headless=new", "--disable-dev-shm-usage"]}
        }}})["sessionId"] + "/"
        call(session+"timeouts", {"pageLoad": 40000})
        for width in (320, 390, 768, 1440):
            call(session+"goog/cdp/execute", {"cmd": "Emulation.setDeviceMetricsOverride",
                "params": {"width": width, "height": 900, "deviceScaleFactor": 1, "mobile": width < 768}})
            call(session+"url", {"url": "http://127.0.0.1:"+str(int(os.environ["DEV_HTTP_PORT"]))+"/"})
            metrics = call(session+"execute/sync", {"script": """
                const hero = document.querySelector('[data-cm-template=studio-home] .cm-studio-lead');
                const photo = hero?.querySelector('img');
                const cta = hero?.querySelector('a');
                return [document.documentElement.clientWidth, document.documentElement.scrollWidth,
                    hero && getComputedStyle(hero).display, photo?.naturalWidth, cta?.offsetHeight,
                    document.querySelectorAll('.cm-mini').length];
                """, "args": []})
            print("Studio viewport, page width, display, image width, CTA height, cards", metrics)
            assert metrics[0] <= width and metrics[1] <= width+1 and metrics[2] == "grid"
            assert metrics[3] and metrics[4] >= 44 and metrics[5] == 3
        # Exercise the editor without admin credentials or changing live settings.
        fixture = """
          document.documentElement.lang='tr';
          document.body.dataset.operator='ci';
          document.body.innerHTML='<aside id="column-left"><div id="menu"><a href="items">Ürünler</a></div></aside>'+
              '<div class="cm-editor" data-locale="tr"><input type="hidden" value="focus,top,bottom"></div>'+
              '<form id="form-filter"><input name="filter_name" value="sample"></form>'+
              '<div id="product"><form id="form-product"><table><thead><tr>'+
              '<th>X</th><th>Image</th><th><a class="asc" href="?sort=pd.name">Name</a></th>'+
              '<th>Model</th><th>Price</th><th>Quantity</th><th>Action</th></tr></thead></table></form></div>';
        """
        for script in ("workspace", "layout-editor"):
            fixture += "\n;" + Path("upload/admin/view/javascript", script+".js").read_text()
        fixture += """
          const find=s=>document.querySelector(s), editor=find('.cm-editor input');
          const search=find('.cm-find input');
          search.value='ürün'; search.dispatchEvent(new Event('input'));
          const found=find('.cm-find a')?.textContent;
          document.querySelectorAll('.cm-row button')[1].click();
          const moved=editor.value;
          find('.cm-editor > button').click();
          find('.cm-tools input').click();
          find('.cm-tools > button').click();
          const saved=JSON.parse(localStorage.getItem('cm:products:v1:'+location.pathname+':ci'));
          return [found,moved,editor.value,find('th.cm-off')?.textContent,saved.filters.filter_name,saved.sort.order];
        """
        result = call(session+"execute/sync", {"script": fixture, "args":[]})
        assert result == ["Ürünler", "top,focus,bottom", "focus,top,bottom", "Image", "sample", "ASC"], result
        # Real authenticated panel, using only temporary CI credentials.
        auth_path = Path(os.environ["RUNNER_TEMP"]) / "cm-studio-auth.json"
        auth = json.loads(auth_path.read_text())
        auth_path.unlink()
        def script(source, args=None):
            return call(session+"execute/sync", {"script":source, "args":args or []})

        def until(source):
            for _ in range(100):
                value = script(source)
                if value:
                    return value
                time.sleep(.1)
            raise AssertionError("Admin browser stage timed out")

        def width(px):
            call(session+"goog/cdp/execute", {"cmd":"Emulation.setDeviceMetricsOverride",
                 "params":{"width":px,"height":900,"deviceScaleFactor":1,"mobile":px<768}})

        base = "http://127.0.0.1:"+str(int(os.environ["DEV_HTTP_PORT"]))
        width(1440)
        call(session+"url", {"url":base+"/admin/"})
        until("return !!document.querySelector('#form-login')")
        script("""
            const form=document.querySelector('#form-login');
            form.querySelector('[name=username]').value=arguments[0].username;
            form.querySelector('[name=password]').value=arguments[0].password;
            form.querySelector('button[type=submit]').click();
        """,[auth])
        del auth
        until("return !!document.querySelector('#cm-menu-collapse')")
        token=script("return new URL(location.href).searchParams.get('user_token')")
        assert token
        call(session+"url", {"url":base+"/admin/index.php?route=design/theme&user_token="+token})
        until("return !!document.querySelector('#cm-file-tree .cm-file.selected') && !!document.querySelector('.CodeMirror')")
        assert script("return document.querySelector('#cm-file-path').textContent") == "templates/common/home.twig"
        script("document.querySelector('#cm-menu-collapse').click()")
        until("return document.querySelector('#column-left').getBoundingClientRect().width < 80")
        script("document.querySelector('#cm-mode-toggle').click()")
        assert script("return document.documentElement.dataset.cmMode") in ("light","dark")
        before = script("return document.documentElement.dataset.cmMode")
        call(session+"refresh", {})
        until("return !!document.querySelector('#cm-file-tree .cm-file.selected')")
        assert script("return document.documentElement.dataset.cmMode") == before
        assert script("return document.documentElement.dataset.cmCompact") == "1"
        if before != "dark":
            script("document.querySelector('#cm-mode-toggle').click()")
        assert script("return document.documentElement.dataset.cmMode") == "dark"
        # The active CodeMirror source must remain legible/editable after the mode switch.
        assert script("return document.querySelector('.CodeMirror').classList.contains('cm-s-monokai')")
        for px in (320,390,768,1440):
            width(px)
            time.sleep(.25)
            sizes=script("return [document.documentElement.clientWidth,document.documentElement.scrollWidth,document.querySelector('#content').getBoundingClientRect().width]")
            print("Admin editor viewport", px, sizes)
            assert sizes[1] <= px+1 and sizes[2] > 0
        width(390)
        script("document.querySelector('#button-menu').click()")
        until("return !document.querySelector('.cm-menu-backdrop').hidden")
        script("document.querySelector('.cm-menu-backdrop').click()")
        until("return document.querySelector('.cm-menu-backdrop').hidden")
        print("Real admin editor, collapsed rail, persisted dark mode and mobile overlay OK")
        audit(call, session, base, token, width, script, until)
    finally:
        try:
            if session:
                urlopen(Request("http://127.0.0.1:9515/"+session.rstrip("/"), method="DELETE"), timeout=5).close()
        finally:
            driver.terminate()
