import sys
from playwright.sync_api import sync_playwright
pages=['/','/golf/england/cheshire/','/golf/fulneck-golf-club/','/compare/','/trip-planner/']
bad=0
with sync_playwright() as p:
    b=p.chromium.launch(executable_path='/usr/bin/google-chrome',args=['--no-sandbox'])
    pg=b.new_page(viewport={'width':390,'height':844},extra_http_headers={'X-UKGM-Check':'1'})
    for u in pages:
        pg.goto('http://localhost:8083'+u,wait_until='networkidle')
        seen=set();n=0
        for i in range(120):
            pg.keyboard.press('Tab'); pg.wait_for_timeout(450)
            r=pg.evaluate("""()=>{const e=document.activeElement;if(!e||e===document.body)return null;const c=getComputedStyle(e);
              const vis=(c.outlineStyle!='none'&&parseFloat(c.outlineWidth)>=1)||c.boxShadow!='none';
              const rc=e.getBoundingClientRect();
              const id=e.tagName+'|'+(e.id||'')+'|'+(e.className||'').toString().slice(0,30)+'|'+(e.textContent||e.getAttribute('aria-label')||'').trim().slice(0,30);
              // obscured by fixed/sticky element? (WCAG 2.4.11)
              const cx=rc.left+rc.width/2, cy=rc.top+rc.height/2; const top=document.elementFromPoint(Math.min(Math.max(cx,0),innerWidth-1),Math.min(Math.max(cy,0),innerHeight-1));
              let f=top,fixed=null;while(f&&f!==document.body){const p=getComputedStyle(f).position;if(p=='fixed'||p=='sticky'){fixed=f;break}f=f.parentElement}
              const hidden=top&&!(e===top||e.contains(top)||top.contains(e))&&fixed&&!fixed.contains(e);
              return {id,vis,hidden,top:top?(fixed?fixed.className.toString().slice(0,40):'')+' > '+top.className.toString().slice(0,30):'',oc:c.outline+' / '+c.boxShadow.slice(0,40)+' / '+c.borderColor}}""")
            if not r: continue
            if r['id'] in seen: break
            seen.add(r['id']); n+=1
            if not r['vis'] or r['hidden']:
                bad+=1; print('  ',u,'NO-FOCUS-RING' if not r['vis'] else '', 'OBSCURED by '+r['top'] if r['hidden'] else '', r['id'], '' if r['vis'] else r['oc'])
        print(u,'tab stops',n)
    b.close()
print('focus issues',bad)
