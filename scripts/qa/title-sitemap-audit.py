#!/usr/bin/env python3
"""Fetch every sitemap URL; report status, noindex, title length, duplicates. Usage: title-sitemap-audit.py BASE OUT.csv"""
import sys,re,csv,html,urllib.request,concurrent.futures as cf
from collections import Counter
B=sys.argv[1].rstrip('/');OUT=sys.argv[2]
UA={'User-Agent':'dirs-qa-bot/1.0','X-Dirs-QA':'1'}
def get(u):
    try:
        r=urllib.request.urlopen(urllib.request.Request(u,headers=UA),timeout=60);return r.status,r.read().decode('utf8','replace'),r.geturl()
    except urllib.error.HTTPError as e:return e.code,'',u
    except Exception as e:return 0,'',u
idx=get(B+'/wp-sitemap.xml')[1]
urls=[]
for sm in re.findall(r'<loc>([^<]+)',idx):urls+=re.findall(r'<loc>([^<]+)',get(sm)[1])
def chk(u):
    s,b,f=get(u);t=re.search(r'<title[^>]*>(.*?)</title>',b,re.S);t=html.unescape(t.group(1).strip()) if t else ''
    rb=' '.join(re.findall(r'<meta[^>]+name=["\']robots["\'][^>]*>',b))
    # X-Dirs-QA header (local helper) shows public robots so page-level noindex is visible
    can=re.search(r'<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)',b)
    return [u,s,f!=u,len(t),t,('noindex' in rb),can.group(1) if can else '']
with cf.ThreadPoolExecutor(12) as ex:rows=list(ex.map(chk,urls))
c=Counter(r[4] for r in rows)
with open(OUT,'w',newline='') as fh:
    w=csv.writer(fh);w.writerow(['url','status','redirected','title_len','title','noindex','canonical','dup_title','canon_mismatch'])
    for r in rows:w.writerow(r+[c[r[4]]>1,bool(r[6]) and r[6].rstrip('/')!=r[0].rstrip('/')])
print('urls',len(rows),'non200',sum(r[1]!=200 for r in rows),'redir',sum(r[2] for r in rows),'over60',sum(r[3]>60 for r in rows),'dups',sum(c[r[4]]>1 for r in rows),'canon_mismatch',sum(bool(r[6]) and r[6].rstrip('/')!=r[0].rstrip('/') for r in rows),'noindex_meta',sum(r[5] for r in rows))
