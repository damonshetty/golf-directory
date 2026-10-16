#!/usr/bin/env python3
"""0.3.25 website health pass (Carp lesson: lapsed club domains get taken over).
Checks every listed venue website: https works, where it redirects, and whether the page still looks like the venue
(parked / for sale / casino / spam / malware / no golf words). robots.txt respected (UA golf-directory-research), max 4 at
once, one host at a time, short pause per request, no CAPTCHA or bot-wall bypass (a challenge page is just recorded).
Usage: site-health.py sites.tsv out.csv   (sites.tsv: post_id, post_name, website, booking_url, phone, source_url)
Verdicts: ok | suspect (needs a person: broken https, 4xx/5xx, off-domain redirect, no golf words, unreachable, blocked)
          | bad (hijacked: parked/for sale/casino/spam/malware signals) -> site-health-apply.php hides the links.
"""
import csv, sys, re, time, threading, urllib.robotparser
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urlparse
import requests, urllib3
urllib3.disable_warnings()
UA = 'golf-directory-research (local fact check; contact owner)'
H = {'User-Agent': UA, 'Accept': 'text/html,*/*;q=0.5', 'Accept-Language': 'en-GB'}
PARKED = r"domain (name )?(is|may be) for sale|buy this domain|this domain (has expired|is parked|is for sale)|parked (free|domain)|sedoparking|hugedomains|dan\.com|afternic|domain parking|parkingcrew|bodis\.com|this site can.t be reached|account suspended|website is (currently )?(unavailable|suspended)|renew (your|this) domain"
CASINO = r"\b(casino|slots?\s+online|online slots|slot gacor|gacor|togel|judi|bandar|sbobet|poker online|betting tips|sportsbook|bonus new member|situs|bet365|1xbet|baccarat|maxwin)\b"
SPAM = r"\b(viagra|cialis|levitra|payday loans?|escort|replica watches|cbd gummies|crypto airdrop|keto pills)\b|[\u30a0-\u30ff]{20,}"
MALW = r"document\.write\(unescape\(|<script[^>]+src=['\"]https?://[^'\"]*(\.(tk|top|xyz|cn)/|jquery\.min\.php)"
GOLF = r"golf|driving range|putt|fairway|tee time|green fee|course|clubhouse|footgolf|par 3"
CHAL = r"cf-chl|just a moment\.\.\.|captcha|attention required|access denied"
def reg(h):
    h = (h or '').lower().split(':')[0]
    h = re.sub(r'^www\d?\.', '', h)
    p = h.split('.')
    return '.'.join(p[-3:]) if len(p) >= 3 and p[-2] in ('co', 'org', 'ac', 'gov', 'me', 'ltd', 'plc', 'net', 'sch') and p[-1] == 'uk' else '.'.join(p[-2:])
robots, rlock, hlocks = {}, threading.Lock(), {}
def allowed(u):
    pr = urlparse(u); key = pr.scheme + '://' + pr.netloc
    with rlock:
        rp = robots.get(key)
    if rp is None:
        rp = urllib.robotparser.RobotFileParser()
        try:
            r = requests.get(key + '/robots.txt', headers=H, timeout=12, verify=False)
            rp.parse(r.text.splitlines() if r.status_code == 200 and 'html' not in r.headers.get('content-type', '') else [])
        except Exception:
            rp.parse([])
        with rlock:
            robots[key] = rp
    return rp.can_fetch(UA, u)
class Resp:
    pass
def fetch(u, verify=True):
    # Stream and keep the first 400 KB only; decode as UTF-8 (no slow charset guessing on big pages).
    with requests.get(u, headers=H, timeout=12, verify=verify, allow_redirects=True, stream=True) as r:
        body, t0 = b'', time.time()
        for chunk in r.iter_content(65536):
            body += chunk
            if len(body) > 400000 or time.time() - t0 > 15: break
        o = Resp(); o.status_code, o.url, o.headers = r.status_code, r.url, r.headers
        enc = r.encoding if r.encoding and r.encoding.lower() != 'iso-8859-1' else 'utf-8'
        try: o.text = body.decode(enc, 'replace')
        except LookupError: o.text = body.decode('utf-8', 'replace')
        return o
def check(row):
    u = row['website'].strip()
    out = dict(post_id=row['post_id'], slug=row['post_name'], website=u, booking_url=row.get('booking_url', ''), phone=row.get('phone', ''),
               phone_from_site=row.get('source_url', '').strip() != '' and reg(urlparse(row.get('source_url', '')).netloc) == reg(urlparse(u).netloc),
               status='', final_url='', https='', redirect='', signals='', verdict='ok', note='')
    host = urlparse(u).netloc.lower()
    lk = hlocks.setdefault(reg(host), threading.Lock())
    with lk:
        sig = []
        try:
            if not allowed(u):
                out.update(verdict='suspect', signals='robots-blocked', note='robots.txt disallows our UA: check by hand'); return out
            r = None
            try:
                r = fetch(u); out['https'] = 'ok' if u.lower().startswith('https') else 'http-only'
            except requests.exceptions.SSLError:
                out['https'] = 'bad-cert'; sig.append('https-broken'); time.sleep(0.5)
                r = fetch(u, verify=False)
            except requests.exceptions.ConnectionError:
                if u.lower().startswith('https'):  # try plain http once before calling it unreachable
                    out['https'] = 'fail'; sig.append('https-unreachable'); time.sleep(0.5)
                    r = fetch('http://' + u.split('://', 1)[1])
                else:
                    raise
            if u.lower().startswith('http:') and urlparse(r.url).scheme != 'https':
                sig.append('no-https')
            out['status'] = r.status_code; out['final_url'] = r.url
            if reg(urlparse(r.url).netloc) != reg(host):
                out['redirect'] = 'off-domain'; sig.append('off-domain-redirect:' + urlparse(r.url).netloc)
            t = r.text[:400000] if 'html' in r.headers.get('content-type', 'text/html') else ''
            low = t.lower()
            title = (re.search(r'<title[^>]*>(.*?)</title>', t, re.S | re.I) or [None, ''])[1].strip()[:120]
            out['note'] = title
            strong = []
            if re.search(CHAL, low) and r.status_code in (403, 429, 503):
                sig.append('bot-wall')
            else:
                if re.search(PARKED, low): strong.append('parked-or-for-sale')
                cas = re.findall(CASINO, low)
                if len(cas) >= 3: strong.append('casino:' + ','.join(sorted(set(cas))[:4]))
                if re.search(SPAM, t, re.I): strong.append('spam')
                # Hidden link-spam injection (hacked site): casino / pharma words inside an off-screen block
                if re.search(r'(left|top|text-indent)\s*:\s*-\d{3,}px[^>]*>[^<]{0,400}(' + CASINO[3:-3] + r')', low): strong.append('hidden-spam-injection')
                # Gambling articles on a club domain (expired-domain takeover keeps the old page and adds a casino blog)
                if re.search(r'<a[^>]+href=[^>]+>[^<]{0,120}\b(crypto casino|best casino|online casino|betting sites?|problem gambling)\b', low): strong.append('gambling-articles')
                if re.search(MALW, low): sig.append('malware-pattern')
                if t and not re.search(GOLF, low): sig.append('no-golf-words')
                if r.status_code >= 400: sig.append('http-%d' % r.status_code)
            sig += strong
            if any(x in strong for x in ('hidden-spam-injection', 'gambling-articles')) or strong and ('no-golf-words' in sig or 'off-domain-redirect' in ' '.join(sig) or 'parked-or-for-sale' in strong and len(low) < 60000):
                out['verdict'] = 'bad'
            elif sig and sig != ['https-broken'] and sig != ['https-unreachable']:
                out['verdict'] = 'suspect'
            elif sig:
                out['verdict'] = 'suspect'
        except Exception as e:
            out.update(verdict='suspect', signals='unreachable:' + type(e).__name__, note=str(e)[:120]); return out
        out['signals'] = ';'.join(sig)
        time.sleep(0.5)
    return out
if __name__ == '__main__':
    rows = list(csv.DictReader(open(sys.argv[1]), delimiter='\t'))
    import os
    done = set()
    if os.path.exists(sys.argv[2]) and '--resume' in sys.argv:
        done = {r['post_id'] for r in csv.DictReader(open(sys.argv[2]))}
    rows = [r for r in rows if r['post_id'] not in done]
    f = open(sys.argv[2], 'a' if done else 'w', newline=''); w = None; n = 0
    with ThreadPoolExecutor(4) as ex:
        for o in ex.map(check, rows):
            if w is None:
                w = csv.DictWriter(f, fieldnames=list(o))
                if not done: w.writeheader()
            w.writerow(o); f.flush(); n += 1
            if n % 100 == 0: print(n, flush=True)
    print('done', n)
