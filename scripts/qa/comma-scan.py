#!/usr/bin/env python3
"""0.3.76: find \\b\\d,\\d{3}\\b in rendered text that is not a length (unit word after it, or in the Length fact) or a £ price.
Scans the 92 launch courses (published) + hub-urls.txt. Usage: comma-scan.py out.csv [hub-urls.txt]"""
import csv,re,html,sys,subprocess,urllib.request
from concurrent.futures import ThreadPoolExecutor
B='http://localhost:8083'
DB=['/workspace/golf/stack/mariadb/bin/mariadb','--no-defaults','-S','/workspace/golf/stack/run/mysql.sock','-uroot','golf_dir','-N','-B','-e']
slugs=subprocess.run(DB+["select post_name from wp_posts where post_type='gd_place' and post_status='publish'"],capture_output=True,text=True).stdout.split()
urls=[f'/golf/{s}/' for s in slugs]+[l.strip().replace(B,'') for l in open(sys.argv[2] if len(sys.argv)>2 else __file__.rsplit('/',1)[0]+'/comma-scan-hubs.txt') if l.strip()]
UNIT=re.compile(r'^\s*(yards?|yds?|yd|metres?|meters?|m)\b',re.I)
def get(u):
    with urllib.request.urlopen(B+u,timeout=180) as r: return r.read().decode('utf-8','replace')
def scan(u):
    t=get(u); out=[]
    body=re.sub(r'(?s)<script.*?</script>|<style.*?</style>','',t)
    # length facts: mark the Length dd so numbers inside are lengths
    for m in re.finditer(r'(?s)<dt>(?:(?!</dt>).)*?Length\s*</dt>\s*<dd>(.*?)</dd>',body): body=body.replace(m.group(1),' [[LEN]] '+m.group(1)+' [[/LEN]] ')
    txt=re.sub(r'\s+',' ',html.unescape(re.sub(r'<[^>]+>',' ',body)))
    inlen=[(m.start(),m.end()) for m in re.finditer(r'\[\[LEN\]\].*?\[\[/LEN\]\]',txt)]
    for m in re.finditer(r'(?<![\d,.])\d{1,3}(?:,\d{3})+(?![\d,])',txt):
        a,b=m.span(); pre=txt[max(0,a-1):a]; post=txt[b:b+12]
        if pre=='£': continue
        if UNIT.match(post): continue
        if any(x<=a<=y for x,y in inlen): continue
        out.append((u,m.group(0),txt[max(0,a-60):b+40]))
    return out
rows=[]
with ThreadPoolExecutor(6) as ex:
    for r in ex.map(scan,urls): rows+=r
with open(sys.argv[1],'w',newline='') as f:
    w=csv.writer(f); w.writerow(['url','number','context']); w.writerows(rows)
print(len(urls),'pages,',len(rows),'suspect numbers')
for r in rows[:60]: print(' | '.join(r))
