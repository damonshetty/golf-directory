import re,json,urllib.request,sys
B='http://localhost:8083'
urls=sys.argv[1:]
def get(u):
    r=urllib.request.Request(B+u,headers={'X-UKGM-Check':'1'})
    try: return urllib.request.urlopen(r,timeout=30).read().decode()
    except Exception as e: return 'ERR '+str(e)
bad=0
for u in urls:
    h=get(u)
    nav=re.search(r'<nav class="ds-crumb"[^>]*>(.*?)</nav>',h,re.S)
    vis=re.findall(r'<a href="([^"]+)">([^<]+)</a>',nav.group(1)) if nav else []
    ld=None
    for b in re.findall(r'<script type="application/ld\+json"[^>]*>(.*?)</script>',h,re.S):
        d=json.loads(b); g=d.get('@graph',[d])
        for x in g:
            if x.get('@type')=='BreadcrumbList': ld=x['itemListElement']
    v2=vis[1] if len(vis)>1 else None; l2=ld[1] if ld and len(ld)>1 else None
    ok = v2 and l2 and v2[1]=='Golf courses' and v2[0]==B+'/golf/' and l2['name']=='Golf courses' and l2.get('item')==B+'/golf/'
    # visible and LD item lists must match by name
    names_vis=[n for _,n in vis]; names_ld=[i['name'] for i in ld] if ld else []
    same = names_ld[:len(names_vis)]==names_vis
    if u in ('/golf/',) : ok = True
    if not ok or not same: bad+=1
    print('ok ' if ok and same else 'BAD', u, '| visible:', ' > '.join(names_vis), '| item2:', v2, '| ld:', ' > '.join(names_ld))
print('crumb problems:',bad)
