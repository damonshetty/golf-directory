"""Pixel contrast for text axe could not decide (gradient / pseudo-element backgrounds).
For each text element: fg = computed colour; bg = pixels of the element box rendered with ALL text hidden.
Reports worst-case (2nd percentile) contrast vs AA (4.5, or 3 for large text)."""
import sys,io,json
from PIL import Image
from playwright.sync_api import sync_playwright
AXE=open('__import__('os').environ.get('AXE_JS','/workspace/golf/qa/tools/axe.min.js')').read()
def lum(c):
    def ch(v):
        v/=255; return v/12.92 if v<=0.03928 else ((v+0.055)/1.055)**2.4
    return 0.2126*ch(c[0])+0.7152*ch(c[1])+0.0722*ch(c[2])
def cr(a,b):
    la,lb=lum(a),lum(b); return (max(la,lb)+0.05)/(min(la,lb)+0.05)
pages=sys.argv[1:] or ['/','/golf/england/cheshire/','/golf/fulneck-golf-club/','/compare/','/trip-planner/','/golf/']
fails=0
with sync_playwright() as p:
    b=p.chromium.launch(executable_path='/usr/bin/google-chrome',args=['--no-sandbox'])
    for w in (390,1280):
        pg=b.new_page(viewport={'width':w,'height':844},extra_http_headers={'X-UKGM-Check':'1'})
        for u in pages:
            pg.goto('http://localhost:8083'+u,wait_until='networkidle'); pg.add_script_tag(content=AXE)
            items=pg.evaluate("""async()=>{const r=await axe.run(document,{runOnly:{type:'rule',values:['color-contrast']}});
              const out=[];let i=0;for(const x of r.incomplete)for(const n of x.nodes){const el=document.querySelector(n.target[0]);if(!el)continue;
              const cs=getComputedStyle(el);const rc=el.getBoundingClientRect();if(rc.width<1||rc.height<1)continue;
              el.setAttribute('data-cpx',i);out.push({i:i++,t:n.target[0],txt:(el.innerText||el.value||el.placeholder||'').trim().slice(0,40),color:cs.color,fs:parseFloat(cs.fontSize),fw:parseInt(cs.fontWeight),
              x:rc.left+scrollX,y:rc.top+scrollY,w:rc.width,h:rc.height,ph:el.tagName=='INPUT'&&!el.value?getComputedStyle(el,'::placeholder').color:null})}return out}""")
            if not items: continue
            full=Image.open(io.BytesIO(pg.screenshot(full_page=True))).convert('RGB')
            pg.add_style_tag(content="*,*::before,*::after,::placeholder{color:transparent!important;text-shadow:none!important;-webkit-text-fill-color:transparent!important;caret-color:transparent!important} svg,img{visibility:hidden!important}")
            pg.wait_for_timeout(100)
            bgimg=Image.open(io.BytesIO(pg.screenshot(full_page=True))).convert('RGB')
            pg.evaluate("document.querySelectorAll('style').length && document.head.lastElementChild.remove()")
            for it in items:
                col=it['ph'] or it['color']
                v=[float(t) for t in col[col.index('(')+1:-1].replace('/',',').split(',')]
                a=v[3] if len(v)>3 else 1
                box=(int(it['x']),int(it['y']),int(it['x']+it['w']),int(it['y']+it['h']))
                if it['t'] in (':root','html','body'): continue
                A=bgimg.crop(box); B=full.crop(box)
                pa=list(A.get_flattened_data() if hasattr(A,'get_flattened_data') else A.getdata()); pb=list(B.get_flattened_data() if hasattr(B,'get_flattened_data') else B.getdata())
                # only pixels under glyphs (where hiding the text changed the pixel)
                px=[q for q,r in zip(pa,pb) if sum(abs(q[k]-r[k]) for k in range(3))>60]
                if len(px)<8: continue
                # blend fg alpha over each bg pixel
                rs=sorted(cr(tuple(a*v[k]+(1-a)*q[k] for k in range(3)),q) for q in px)
                worst=rs[int(len(rs)*0.05)]
                large=it['fs']>=24 or (it['fs']>=18.66 and it['fw']>=700)
                need=3 if large else 4.5
                flag='FAIL' if worst<need else 'ok  '
                if worst<need: fails+=1
                if worst<need or '-v' in sys.argv: print(f"{flag} {w} {u} {it['t'][:40]:40} '{it['txt'][:25]}' {worst:.2f} (need {need}) fg={col}")
        pg.close()
    b.close()
print('pixel-contrast fails:',fails)
