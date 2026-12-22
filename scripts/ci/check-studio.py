"""ChromeDriver on a disposable CI storefront, no external dependencies."""
import json
import os
import subprocess
import time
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
                const hero = document.querySelector('.cm-lead');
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
    finally:
        try:
            if session:
                urlopen(Request("http://127.0.0.1:9515/"+session.rstrip("/"), method="DELETE"), timeout=5).close()
        finally:
            driver.terminate()
