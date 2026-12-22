"""ChromeDriver on a disposable CI storefront, no external dependencies."""
import json
import os
import subprocess
import time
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
    finally:
        try:
            if session:
                urlopen(Request("http://127.0.0.1:9515/"+session.rstrip("/"), method="DELETE"), timeout=5).close()
        finally:
            driver.terminate()
