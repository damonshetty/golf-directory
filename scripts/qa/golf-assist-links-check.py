#!/usr/bin/env python3
"""Golf Assist answer links check (mu-plugin 0.3.4, 30 Nov 2026). Test site only.

  python3 scripts/qa/golf-assist-links-check.py [--base http://localhost:8083] [--demo-api http://127.0.0.1:5078] [--out DIR]

1. Popup with a stubbed answer: bare URLs in the answer text become labelled links (course name, Club website, Booking),
   a javascript: link and an <img onerror> in the text stay inert text, and the source list is unchanged.
2. Popup Formby fee answer: the popup's /wp-json/ukgm/v1/ask call is answered from a LOCAL Golf Assist API
   (--demo-api, AzureLive=false, ChatProvider=None) so the box never calls Azure; skipped when --demo-api is empty.
3. "Ask about this course" on Formby's page (real WordPress proxy -> local API on 127.0.0.1:5077): the fee answer
   names the winter weekday adult rate and the weekend/summer bands; the booking answer links "Booking"; the
   "Source:" line under the answer is unchanged.
Fails (exit 1) on any bare URL in answer text. Screenshots go to --out. Sends X-UKGM-Check (not counted).
"""
import argparse, json, sys, urllib.request
from pathlib import Path
from playwright.sync_api import sync_playwright

CHECK_JS = """(el) => {
  const bare = [], links = [], other = [];
  const walk = (n) => {
    for (const c of n.childNodes) {
      if (c.nodeType === 3) { if (/https?:\\/\\//i.test(c.textContent)) bare.push(c.textContent); }
      else if (c.nodeType === 1) {
        if (c.tagName === 'A') links.push({text: c.textContent, href: c.getAttribute('href'), target: c.target, rel: c.rel});
        else other.push(c.tagName);
      }
    }
  };
  walk(el);
  return {bare, links, other, text: el.innerText};
}"""

STUB = {
    "answer": "Formby Golf Club (Liverpool, Merseyside): 18 holes.\nGreen fee: £155 (adult Monday - Friday; November 2026 - February 2027).\n"
              "Book a tee time: https://www.brsgolf.com/formby/visitor_home.php.\nListing: {base}/golf/formby-golf-club/\n"
              "Official site: https://www.formbygolfclub.co.uk/\nNot a link: javascript:alert(1) <img src=x onerror=alert(2)>",
    "citations": [{"name": "Formby Golf Club", "listing_url": "{base}/golf/formby-golf-club/"}],
    "suggestions": [], "unavailable": False,
}

fails = []
def expect(ok, msg):
    print(("OK   " if ok else "FAIL ") + msg)
    if not ok: fails.append(msg)

def check_answer(r, label):
    expect(not r["bare"], f"{label}: no bare URL in the answer text {r['bare'][:1]}")
    expect(not r["other"], f"{label}: answer holds only text and links (no injected elements) {r['other']}")
    for a in r["links"]:
        expect(a["href"].startswith(("http://", "https://")), f"{label}: link '{a['text']}' is http(s)")
        expect("://" not in a["text"], f"{label}: link label '{a['text']}' is not a URL")
        if "localhost" not in a["href"] and "127.0.0.1" not in a["href"]:
            expect(a["target"] == "_blank" and "noopener" in a["rel"] and "nofollow" in a["rel"], f"{label}: outside link '{a['text']}' opens safely")

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", default="http://localhost:8083")
    ap.add_argument("--demo-api", default="http://127.0.0.1:5078")
    ap.add_argument("--out", default="/workspace/golf/qa-shots/answer-links-20261130")
    a = ap.parse_args()
    out = Path(a.out); out.mkdir(parents=True, exist_ok=True)
    base = a.base.rstrip("/")
    # 0. the link block is identical in the three scripts
    js = Path(__file__).resolve().parents[2] / "mu-plugins" / "ukgm-golf-assist"
    blocks = []
    for f in ["ukgm-golf-assist.js", "ukgm-golf-assist-popup.js", "ukgm-listing-ask.js"]:
        t = (js / f).read_text()
        i, j = t.find("// 0.3.4 (30 Nov 2026): links inside answer text"), t.find("el.appendChild(document.createTextNode(s.slice(last)));")
        blocks.append(t[i:j] if i >= 0 and j > i else None)
    expect(None not in blocks and len(set(blocks)) == 1, "link block identical in the three scripts")
    with sync_playwright() as p:
        b = p.chromium.launch()
        ctx = b.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, extra_http_headers={"X-UKGM-Check": "1"})
        pg = ctx.new_page()

        # 1. stubbed popup answer
        stub = json.loads(json.dumps(STUB).replace("{base}", base))
        pg.route("**/wp-json/ukgm/v1/ask", lambda route: route.fulfill(status=200, content_type="application/json", body=json.dumps(stub)))
        pg.goto(base + "/", wait_until="networkidle")
        pg.click("#ukgm-ga-launcher")
        pg.fill("#ukgm-ga-pop-q", "How do I book Formby?")
        pg.click("#ukgm-ga-pop-ask")
        pg.wait_for_function("() => [...document.querySelectorAll('.ukgm-ga-dialog__msg--assist .ukgm-ga-dialog__text')].some(e => e.textContent.includes('18 holes'))")
        msg = pg.locator(".ukgm-ga-dialog__msg--assist .ukgm-ga-dialog__text").last
        r = msg.evaluate(CHECK_JS)
        check_answer(r, "popup stub")
        labels = [l["text"] for l in r["links"]]
        expect(labels == ["Booking", "Formby Golf Club", "Club website"], f"popup stub: labels {labels}")
        expect("javascript:alert(1) <img src=x onerror=alert(2)>" in r["text"], "popup stub: javascript: and <img> stay plain text")
        cites = pg.locator(".ukgm-ga-dialog__msg--assist .ukgm-ga-dialog__cites a").last
        expect(cites.inner_text() == "Formby Golf Club" and cites.get_attribute("href") == stub["citations"][0]["listing_url"], "popup stub: source list unchanged")
        pg.locator("#ukgm-ga-dialog").screenshot(path=str(out / "popup-links-stub.png"))
        pg.unroute("**/wp-json/ukgm/v1/ask")

        # 2. Formby fee through the local API (never Azure)
        if a.demo_api:
            def proxy(route):
                q = json.loads(route.request.post_data or "{}").get("question", "")
                req = urllib.request.Request(a.demo_api.rstrip("/") + "/api/ask", data=json.dumps({"question": q, "mode": "llm"}).encode(), headers={"Content-Type": "application/json"})
                body = json.load(urllib.request.urlopen(req, timeout=20))["response"]
                payload = {"answer": body["answer"], "citations": [{"name": c["name"], "listing_url": c["listing_url"]} for c in body["citations"]], "suggestions": [], "unavailable": False}
                route.fulfill(status=200, content_type="application/json", body=json.dumps(payload))
            pg2 = ctx.new_page()
            pg2.route("**/wp-json/ukgm/v1/ask", proxy)
            pg2.goto(base + "/", wait_until="networkidle")
            pg2.evaluate("sessionStorage.clear()")
            pg2.reload(wait_until="networkidle")
            pg2.click("#ukgm-ga-launcher")
            pg2.fill("#ukgm-ga-pop-q", "Whats the green fee at Formby Golf Club?")
            pg2.click("#ukgm-ga-pop-ask")
            pg2.wait_for_function("() => [...document.querySelectorAll('.ukgm-ga-dialog__msg--assist .ukgm-ga-dialog__text')].some(e => e.textContent.includes('£155'))")
            m2 = pg2.locator(".ukgm-ga-dialog__msg--assist .ukgm-ga-dialog__text").last
            r2 = m2.evaluate(CHECK_JS)
            check_answer(r2, "popup Formby")
            for s in ["£155", "Monday - Friday", "November 2026 - February 2027", "£175", "£320"]:
                expect(s in r2["text"], f"popup Formby: answer says {s}")
            pg2.locator("#ukgm-ga-dialog").screenshot(path=str(out / "popup-formby-fee.png"))
            pg2.close()

        # 3. Ask about this course (real WP proxy -> 127.0.0.1:5077)
        pg.goto(base + "/golf/formby-golf-club/", wait_until="networkidle")
        box = pg.locator(".ukgm-la")
        box.scroll_into_view_if_needed()
        for q, must, shot in [
            ("What is the green fee?", ["£155", "Monday to Friday", "November 2026 - February 2027", "Saturday/Sunday £175", "April-September 2027 £320"], "listing-ask-formby-fee.png"),
            ("How do I book a tee time?", ["Book a tee time:"], "listing-ask-formby-booking.png"),
        ]:
            pg.fill("#ukgm-la-q", q)
            pg.click(".ukgm-la-go")
            pg.wait_for_selector(".ukgm-la-out .ukgm-la-a")
            pg.wait_for_function("() => !document.querySelector('.ukgm-la-go').disabled")
            r3 = pg.locator(".ukgm-la-out .ukgm-la-a").evaluate(CHECK_JS)
            check_answer(r3, f"listing-ask '{q}'")
            for s in must:
                expect(s in r3["text"], f"listing-ask '{q}': says {s}")
            src = pg.locator(".ukgm-la-out .ukgm-la-src").inner_text()
            expect(src.startswith("Source: formbygolfclub.co.uk/play/play-formby, checked "), f"listing-ask '{q}': source line unchanged ({src})")
            if "book" in q:
                expect([l["text"] for l in r3["links"]] == ["Booking"], f"listing-ask booking link labelled Booking {r3['links']}")
            box.screenshot(path=str(out / shot))
        b.close()
    print(f"{'FAILED' if fails else 'PASSED'}: {len(fails)} failure(s); screenshots in {out}")
    return 1 if fails else 0

if __name__ == "__main__":
    sys.exit(main())
