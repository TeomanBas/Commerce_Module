"""Read-only admin UI regression audit on the isolated Studio fixture.

Visits authorized menu destinations and safe add/edit forms; never submits forms,
executes maintenance actions, opens external links or reports tokens.
"""
import base64
import os
import re
from collections import Counter
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

# Contrast is computed from rendered, composited colors. Do not inspect editable
# document previews, decorative glyphs, disabled controls or hidden tab panes.
SURFACES = r"""
const visible = e => !!(e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden');
const rgba = value => {
  const m = value.match(/^rgba?\(([^)]+)\)$/);
  if (!m) return null;
  const n = m[1].split(/[,\s/]+/).map(Number);
  return n.length >= 3 && n.every(Number.isFinite) ? [n[0],n[1],n[2],n[3]??1] : null;
};
const blend = (a,b) => [0,1,2].map(i=>a[i]*a[3]+b[i]*(1-a[3])).concat(1);
function background(e) {
  const layers=[];
  for(let n=e;n;n=n.parentElement){
    const c=rgba(getComputedStyle(n).backgroundColor);
    if(c&&c[3])layers.push(c);
    if(c&&c[3]===1)break;
  }
  return layers.reverse().reduce((b,a)=>blend(a,b),[255,255,255,1]);
}
const luminance = c=>c.slice(0,3).map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4)
 .reduce((v,n,i)=>v+n*[.2126,.7152,.0722][i],0);
const ratio=(a,b)=>{const x=luminance(a),y=luminance(b);return (Math.max(x,y)+.05)/(Math.min(x,y)+.05)};
const root=document.documentElement, mode=root.dataset.cmMode, header=document.querySelector('#header');
const errors=[], warnings=[];
const identify=e=>e.tagName.toLowerCase()+(e.id?'#'+e.id:'')+
 (typeof e.className==='string'?'.'+e.className.trim().split(/\s+/).slice(0,3).join('.'):'');
const surface=rgba(getComputedStyle(header).backgroundColor);
const headerRect=header.getBoundingClientRect();
for(const e of header.querySelectorAll('.nav-link,.cm-icon-button,.product-brand')){
 if(!visible(e))continue;
 const r=e.getBoundingClientRect(),fg=rgba(getComputedStyle(e).color),bg=background(e);
 if(r.top<headerRect.top-1 || r.bottom>headerRect.bottom+1 || r.left<0 || r.right>root.clientWidth+1)
   errors.push('header bounds '+identify(e));
 if(fg&&ratio(blend(fg,bg),bg)<4.5)errors.push('header contrast '+identify(e));
 if(mode==='dark'&&luminance(bg)>.35)errors.push('light header surface '+identify(e));
}
const icon=header.querySelector('.cm-brand-icon');
if(icon&&(!icon.complete||!icon.naturalWidth||getComputedStyle(icon).backgroundColor!=='rgba(0, 0, 0, 0)'))
 errors.push('brand icon is missing or has a painted background');
if(mode==='dark'&&luminance(surface)>.2)errors.push('light header');
const footer=document.querySelector('#footer');
if(visible(footer)&&mode==='dark'&&luminance(background(footer))>.35)errors.push('light footer');
const side=document.querySelector('#column-left');
if(root.clientWidth<992&&!side.classList.contains('active')&&side.getBoundingClientRect().right>1)errors.push('closed mobile sidebar visible');
for(const e of header.querySelectorAll('.dropdown-menu.show')){
 const r=e.getBoundingClientRect();
 if(r.left<-2||r.right>root.clientWidth+2)errors.push('header dropdown outside screen');
}

for(const e of document.querySelectorAll('#content :is(.card-header,.form-control,.form-select,.form-check-input,.input-group-text,.nav-tabs .nav-link,.page-link,.dropdown-item,.list-group-item,.btn,.form-label,.col-form-label,.alert),#header .dropdown-item,.modal.show :is(.form-control,.form-select,.btn,.modal-title,.accordion-button,.input-group-text)')){
 if(!visible(e)||e.matches(':disabled,[disabled],.disabled,[aria-disabled=true]')||e.closest('.disabled,[aria-disabled=true],.cke,.CodeMirror'))continue;
 const cs=getComputedStyle(e),bg=background(e),fg=rgba(cs.color);
 if(mode==='dark'&&e.matches('.card-header,.form-control,.form-select,.input-group-text,.nav-tabs .nav-link,.dropdown-item,.accordion-button')&&luminance(bg)>.42)
   errors.push('light widget '+identify(e));
 if(e.matches('.form-check-input')){
   if(e.checked&&ratio(bg,background(e.parentElement))<1.5)errors.push('checked state invisible '+identify(e));
   continue;
 }
 if(fg&&(e.textContent.trim()||e.matches('input,textarea,select'))){
   const r=ratio(blend(fg,bg),bg);
   if(r<2.5)errors.push('low contrast '+identify(e)+' '+r.toFixed(2));
   else if(r<4.5)warnings.push('contrast '+identify(e)+' '+r.toFixed(2));
 }
}
if(root.scrollWidth>root.clientWidth+1)errors.push('document horizontal overflow');
for(const e of document.querySelectorAll('#content .page-header,#content>.container-fluid,#content .card,#content .cm-studio,#content .nav-tabs')){
 if(!visible(e)||e.closest('.table-responsive,.overflow-auto,.overflow-scroll'))continue;
 const r=e.getBoundingClientRect();
 if(r.left<-1||r.right>root.clientWidth+2)errors.push('layout outside screen '+identify(e));
}
return {errors:[...new Set(errors)].slice(0,30),warnings:[...new Set(warnings)].slice(0,30)};
"""


def audit(call, session, base, token, width, script, until):
    pages, tabs, checks = set(), 0, 0
    findings, advisory = set(), set()
    screenshots = Path(os.environ["RUNNER_TEMP"]) / "cm-admin-ui"
    screenshots.mkdir(exist_ok=True)
    # Measure settled states, not intermediate frames of color and width transitions.
    call(session+"goog/cdp/execute", {"cmd":"Emulation.setEmulatedMedia", "params":{"features":[{"name":"prefers-reduced-motion","value":"reduce"}]}})
    # Menu links are index routes only; explicit form pages are added below.
    # No route method that mutates state can enter this scan.
    def route_of(url):
        u = urlsplit(url)
        if u.netloc != urlsplit(base).netloc or u.path != "/admin/index.php":
            return ""
        return parse_qs(u.query).get("route", [""])[0]

    def visit(url):
        call(session+"url", {"url":url})
        until("return !!document.querySelector('#content') && !!document.querySelector('#cm-mode-toggle')")
        # DOM-ready handlers attach the shell and Bootstrap events.
        until("return !!document.querySelector('.cm-menu-backdrop')")
        if script("return !!document.querySelector('#form-login')"):
            raise AssertionError("Admin audit session expired")

    def mode_to(mode):
        if script("return document.documentElement.dataset.cmMode") != mode:
            script("document.querySelector('#cm-mode-toggle').click()")
        assert script("return document.documentElement.dataset.cmMode") == mode

    def measure(route, state, mode, px):
        nonlocal checks
        result = script(SURFACES)
        checks += 1
        for msg in result["errors"]:
            findings.add((route, state, mode, px, msg))
        for msg in result["warnings"]:
            advisory.add((route, mode, msg))

    def take(route, mode, px, suffix=""):
        # Screenshots only selected nonsecret fixture pages; no real credentials.
        if route in {"common/dashboard", "catalog/product", "catalog/product.form", "localisation/currency", "design/theme"}:
            name = route.replace("/", "-").replace(".", "-")
            (screenshots / f"{name}-{mode}-{px}{suffix}.png").write_bytes(base64.b64decode(call(session+"screenshot")))

    width(1440)
    visit(base+"/admin/index.php?route=common/dashboard&user_token="+token)
    if script("return document.documentElement.dataset.cmCompact") == "1":
        script("document.querySelector('#cm-menu-collapse').click()")
    hrefs = script("return [...document.querySelectorAll('#menu a[href]')].map(a=>a.href)")
    menu = {route_of(url): url for url in hrefs if re.fullmatch(r"[a-z_]+/[a-z_]+", route_of(url))}
    assert len(menu) >= 40, "Admin navigation unexpectedly incomplete"
    # Profile is reachable from the header rather than the sidebar.
    menu["user/profile"] = base+"/admin/index.php?route=user/profile&user_token="+token
    queue = list(sorted(menu.items()))
    forms = set()

    while queue:
        route, url = queue.pop(0)
        width(1440)
        visit(url)
        actual = script("return new URL(location.href).searchParams.get('route')")
        if actual != route:
            findings.add((route, "route", "-", 1440, "redirected from expected screen"))
            continue
        pages.add(route)
        if route == "common/dashboard" and script("return !!document.querySelector('#chart-sale')"):
            until("return !!document.querySelector('#chart-sale canvas')")
        expected_menu = route.split(".")[0]
        if expected_menu == "setting/setting":
            expected_menu = "setting/store"
        if expected_menu in menu and expected_menu != "user/profile":
            active = script("const a=document.querySelector('#menu a[aria-current=page]');return a&&new URL(a.href).searchParams.get('route')")
            if active != expected_menu:
                findings.add((route,"navigation","-",1440,"wrong active sidebar link"))
        if route in menu:
            # Only links to the same resource's add/edit form; choose an edit
            # form when available so already populated fields are covered.
            links = script("return [...document.querySelectorAll('#content a[href]')].map(a=>a.href)")
            candidates = [link for link in links if route_of(link) in {route+".form",route+".info"}]
            if route == "setting/store":
                candidates += [link for link in links if route_of(link) == "setting/setting"]
            if candidates:
                target = max(candidates, key=lambda link: len(parse_qs(urlsplit(link).query)))
                r = route_of(target)
                if r not in forms and r not in menu:
                    forms.add(r)
                    queue.append((r,target))

        # All tab groups (including language subtabs) are discovered dynamically.
        # A tab is read-only Bootstrap UI, never a form submission or remote link.
        for mode in ("light", "dark"):
            mode_to(mode)
            # Return to the first top-level tab for comparable screenshots.
            script("const e=document.querySelector('#content [data-bs-toggle=tab]');if(e&&e.getClientRects().length)bootstrap.Tab.getOrCreateInstance(e).show()")
            measure(route,"initial",mode,1440)
            if route == "common/dashboard":
                security = script("return !!document.querySelector('#modal-security')")
                if security:
                    script("bootstrap.Modal.getOrCreateInstance(document.querySelector('#modal-security')).show()")
                    take(route,mode,1440,"-security")
                    for i in range(script("return document.querySelectorAll('#modal-security .accordion-collapse').length")):
                        script("bootstrap.Collapse.getOrCreateInstance(document.querySelectorAll('#modal-security .accordion-collapse')[arguments[0]],{toggle:false}).show()",[i])
                        measure(route,f"security-{i+1}",mode,1440)
                    script("bootstrap.Modal.getOrCreateInstance(document.querySelector('#modal-security')).hide()")
                    until("return !document.querySelector('#modal-security').classList.contains('show')")
            if route == "common/dashboard" and script("return !!document.querySelector('#chart-sale')"):
                theme_matches = script("const p=$('#chart-sale').data('plot');return !!p&&p.getOptions().grid.backgroundColor===getComputedStyle(document.documentElement).getPropertyValue('--surface').trim()")
                if not theme_matches:
                    findings.add((route,"chart",mode,1440,"sales chart background mismatch"))
            take(route,mode,1440)
            if route in ("common/dashboard","catalog/product"):
                # Test open, hovered and focused profile/notification/language.
                for selector in ("#nav-profile > .nav-link","#nav-language > .nav-link","#nav-notification > .nav-link"):
                    rect = script("""const e=document.querySelector(arguments[0]);if(!e)return null;const r=e.getBoundingClientRect();return [r.x+r.width/2,r.y+r.height/2]""",[selector])
                    if not rect:
                        continue
                    call(session+"goog/cdp/execute",{"cmd":"Input.dispatchMouseEvent","params":{"type":"mouseMoved","x":rect[0],"y":rect[1]}})
                    script("document.querySelector(arguments[0]).focus()",[selector])
                    measure(route,"header-hover",mode,1440)
                    script("bootstrap.Dropdown.getOrCreateInstance(document.querySelector(arguments[0])).show()",[selector])
                    measure(route,"header-open",mode,1440)
                    script("bootstrap.Dropdown.getOrCreateInstance(document.querySelector(arguments[0])).hide();document.activeElement.blur()",[selector])
            count = script("return document.querySelectorAll('#content [data-bs-toggle=tab],#content [data-bs-toggle=pill]').length")
            # Repeated passes expose nested tabs that were initially hidden.
            seen = set()
            for _ in range(3):
                changed = False
                for i in range(count):
                    if i in seen:
                        continue
                    selected = script("""
                      const e=document.querySelectorAll('#content [data-bs-toggle=tab],#content [data-bs-toggle=pill]')[arguments[0]];
                      if(!e||!e.getClientRects().length||e.matches('.disabled,[aria-disabled=true]'))return false;
                      const dest=e.getAttribute('data-bs-target')||e.getAttribute('href');
                      if(!dest||!dest.startsWith('#')||!document.getElementById(dest.slice(1)))return false;
                      bootstrap.Tab.getOrCreateInstance(e).show();return true;
                    """,[i])
                    if selected:
                        seen.add(i)
                        changed = True
                        tabs += 1
                        measure(route,f"tab-{i+1}",mode,1440)
                        width(390)
                        measure(route,f"tab-{i+1}",mode,390)
                        width(1440)
                if not changed:
                    break
            width(390)
            measure(route,"mobile",mode,390)
            if route == "common/dashboard":
                for selector in ("#nav-profile > .nav-link", "#nav-language > .nav-link", "#nav-notification > .nav-link"):
                    script("const e=document.querySelector(arguments[0]);if(e)bootstrap.Dropdown.getOrCreateInstance(e).show()",[selector])
                    measure(route,"mobile-header-open",mode,390)
                    script("const e=document.querySelector(arguments[0]);if(e)bootstrap.Dropdown.getOrCreateInstance(e).hide()",[selector])
            take(route,mode,390)
            width(1440)
        print("Admin UI", route, "tabs", count, "checked", flush=True)

    print(f"Admin UI audit: {len(pages)} routes, {tabs} tab views, {checks} rendered checks", flush=True)
    for message, n in Counter(item[-1] for item in findings).most_common(35):
        print("ADMIN UI ERROR SUMMARY",n,message,flush=True)
    for finding in sorted(findings)[:120]:
        print("ADMIN UI ERROR", *finding, flush=True)
    for warning in sorted(advisory)[:80]:
        print("ADMIN UI ADVISORY", *warning, flush=True)
    assert not findings, f"{len(findings)} admin UI regression findings (see route/state above)"
