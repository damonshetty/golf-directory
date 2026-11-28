import json,sys
from playwright.sync_api import sync_playwright
AXE=open('__import__('os').environ.get('AXE_JS','/workspace/golf/qa/tools/axe.min.js')').read()
pages=['/','/golf/england/cheshire/','/golf/england/west-yorkshire/pudsey/','/golf/fulneck-golf-club/','/golf/royal-liverpool-golf-club/','/compare/','/trip-planner/','/golf/','/clubs/']
out=sys.argv[1] if len(sys.argv)>1 else '/tmp/axe.json'
res={}
with sync_playwright() as p:
    b=p.chromium.launch(executable_path='/usr/bin/google-chrome',args=['--no-sandbox'])
    for w in (390,1280):
        pg=b.new_page(viewport={'width':w,'height':844},extra_http_headers={'X-UKGM-Check':'1'})
        for u in pages:
            r=pg.goto('http://localhost:8083'+u,wait_until='networkidle')
            if r.status!=200: print('HTTP',r.status,u); continue
            if 'fulneck' in u:
                pg.fill('#ukgm-la-q','What is the green fee?'); pg.click('.ukgm-la-go'); pg.wait_for_selector('.ukgm-la-a')
            pg.add_script_tag(content=AXE)
            v=pg.evaluate("async()=>{const r=await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa','best-practice']}});return {v:r.violations.map(x=>({id:x.id,impact:x.impact,tags:x.tags.filter(t=>t.startsWith('wcag')),n:x.nodes.length,t:x.nodes.slice(0,4).map(n=>n.target.join(' ')+' :: '+(n.failureSummary||'').slice(0,160))})),inc:r.incomplete.map(x=>x.id+':'+x.nodes.length)}}")
            res[f'{w} {u}']=v
            print(w,u,'violations:',[(x['id'],x['n']) for x in v['v']],'| incomplete:',v['inc'])
        pg.close()
    b.close()
json.dump(res,open(out,'w'),indent=1)
