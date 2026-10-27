#!/usr/bin/env python3
"""0.3.41 canonical / duplicate audit for GeoDirectory URL types. python3 canonical-audit.py out.tsv
For each sample URL: status, Location, robots (X-Dirs-QA preview), canonical; then the canonical target's status,
robots, self-canonical, in sitemap. Flags: indexable page whose canonical is not 200/indexable/self/in-sitemap;
noindex page that is in the sitemap; thin (0-1 result) page indexable."""
import sys, re, urllib.request, html
class NR(urllib.request.HTTPRedirectHandler):
    def redirect_request(s,*a,**k): return None
OP=urllib.request.build_opener(NR); B='http://localhost:8083'
def get(u):
    try: r=OP.open(urllib.request.Request(u,headers={'X-Dirs-QA':'1','User-Agent':'dirs-qa-canon'}),timeout=60); return r.status,'',r.read().decode('utf8','replace')
    except urllib.error.HTTPError as e: return e.code,e.headers.get('Location',''),e.read().decode('utf8','replace')
def meta(h):
    rb=re.findall(r"<meta name=['\"]robots['\"] content=['\"]([^'\"]*)",h); cn=re.findall(r"<link rel=['\"]canonical['\"] href=['\"]([^'\"]*)",h)
    return ','.join(rb), [html.unescape(c) for c in cn]
SM=set()
idx=get(B+'/wp-sitemap.xml')[2]
for s in re.findall(r'<loc>([^<]*)',idx): SM.update(re.findall(r'<loc>([^<]*)',get(s)[2]))
rows=[]
for line in open(sys.argv[2] if len(sys.argv)>2 else '/dev/stdin'):
    if not line.strip() or line.startswith('#'): continue
    pat,path=line.rstrip('\n').split('\t'); u=B+path
    st,loc,h=get(u); rb,cn=meta(h); c=cn[0] if cn else ''
    ni='noindex' in rb
    t=(0,'','',[]) if not c or c==u else (lambda r:(r[0],r[1],)+meta(r[2]))(get(c))
    flag=[]
    if st==200 and len(cn)>1: flag.append('multi-canonical')
    if st==200 and not ni and not c: flag.append('no-canonical')
    if st==200 and not ni and c and c!=u: flag.append('indexable-but-canonical-elsewhere')
    if c and c!=u and (t[0]!=200 or 'noindex' in t[2] or (t[3] and t[3][0]!=c)): flag.append('canonical-target-bad(%s %s)'%(t[0],t[2]))
    if c and c!=u and c not in SM: flag.append('canonical-not-in-sitemap')
    if ni and u in SM: flag.append('noindex-in-sitemap')
    if st==200 and not ni and u not in SM and '?' not in path: flag.append('indexable-not-in-sitemap')
    if st==200 and ni and 'nofollow' in rb: flag.append('nofollow')
    rows.append([pat,path,str(st),loc.replace(B,''),rb,c.replace(B,''),' '.join(flag) or 'ok'])
o=open(sys.argv[1],'w'); o.write('pattern\turl\tstatus\tlocation\trobots\tcanonical\tflags\n')
for r in rows: o.write('\t'.join(r)+'\n'); print(' | '.join(r))
print('sitemap urls',len(SM))
