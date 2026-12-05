#!/usr/bin/env python3
"""
Checks an X account for visibility restrictions, the way shadowban.yuzurisa.com does,
from a separate probe account's session (never the watched account's own session).

Usage:  xcheck.py <handle> --cookies <probe cookies.txt> [--timeout 40]
Output: one JSON object on stdout:
  {"ok": true, "probe": "...", "profile": {...}, "search": {...}, "typeahead": {...},
   "ghost": {...}, "deboost": {...}}
Each test is {"ban": true|false|null, ...}; null means the test could not be run.
Reads the rendered page (DOM), so it does not depend on X's private API formats.
"""
import argparse
import json
import random
import datetime
import re
import time
import sys
import urllib.parse

UA = ("Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 "
      "(KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36")
# headless Chromium announces itself in sec-ch-ua and X answers 403
CH_UA = '"Chromium";v="153", "Google Chrome";v="153", "Not_A Brand";v="8"'
STATUS = re.compile(r"^/([A-Za-z0-9_]{1,15})/status/(\d+)")

# X uses the probe account's own UI language, so match English and Korean
HIDDEN_REPLIES = re.compile(r"show (probable spam|more replies|additional replies)|스팸|답글 더 보기|추가 답글", re.I)


# tombstone shown in place of a parent the viewer cannot see
UNAVAILABLE = r"This post is unavailable|This Post is unavailable|이 게시물을 볼 수 없습니다|게시물을 사용할 수 없습니다"
MIN_AGE = 10 * 60   # seconds a reply should exist before other viewers are expected to see it under its parent


def post_age(a: dict, now: float) -> float:
    """Seconds since the post's <time datetime>; very old when unknown."""
    t = a.get("time") or ""
    try:
        return now - datetime.datetime.fromisoformat(t.replace("Z", "+00:00")).timestamp()
    except ValueError:
        return 10 ** 9



def load_cookies(path: str) -> list[dict]:
    out = []
    try:
        with open(path, encoding="utf-8") as fh:
            for line in fh:
                line = line.strip()
                if not line or line.startswith("#"):
                    continue
                f = line.split("\t")
                if len(f) < 7:
                    continue
                domain, _flag, cpath, secure, expires, name, value = f[:7]
                c = {"name": name, "value": value, "domain": domain, "path": cpath or "/",
                     "secure": secure.upper() == "TRUE", "httpOnly": False, "sameSite": "Lax"}
                try:
                    if int(expires) > 0:
                        c["expires"] = int(expires)
                except ValueError:
                    pass
                out.append(c)
    except OSError:
        return []
    return out


# Reads every rendered post: author handle, status id, time, and whether X labels it a reply.
ARTICLES_JS = """() => [...document.querySelectorAll('article[data-testid="tweet"]')].map(a => {
  const t = a.querySelector('time');
  const link = t ? t.closest('a') : null;
  const head = (a.innerText || '').slice(0, 300);
  const body = a.querySelector('[data-testid="tweetText"]');
  const rm = head.match(/Replying to\\s+@([A-Za-z0-9_]{1,15})|@([A-Za-z0-9_]{1,15})\\s*님에게 보내는 답글/);
  return { href: link ? link.getAttribute('href') : null,
           time: t ? t.getAttribute('datetime') : null,
           reply: /Replying to|님에게 보내는 답글/.test(head),
           quote: a.querySelectorAll('[data-testid="User-Name"]').length > 1,   // same rule as the extension
           text: body ? (body.innerText || '').replace(/\\s+/g, ' ').trim().slice(0, 300) : '',
           reply_to: rm ? (rm[1] || rm[2]) : '' };
})"""


def articles(page) -> list[dict]:
    out = []
    try:
        rows = page.evaluate(ARTICLES_JS)
    except Exception:  # noqa: BLE001
        return out
    for r in rows:
        m = STATUS.match(r.get("href") or "")
        if m:
            out.append({"handle": m.group(1), "id": m.group(2), "time": r.get("time"), "reply": r.get("reply"), "quote": r.get("quote"),
                        "text": r.get("text") or "", "reply_to": r.get("reply_to") or ""})
    return out


def pause(page, lo=1200, hi=2200):
    page.wait_for_timeout(random.randint(lo, hi))


def wait_timeline(page, timeout_ms: int) -> None:
    """Waits until posts or an empty/error state is rendered."""
    try:
        page.wait_for_selector('article[data-testid="tweet"], [data-testid="emptyState"], '
                               '[data-testid="error-detail"]', timeout=timeout_ms)
    except Exception:  # noqa: BLE001
        pass
    pause(page, 1500, 2500)


def body_text(page) -> str:
    try:
        return page.evaluate("() => document.body.innerText || ''")
    except Exception:  # noqa: BLE001
        return ""


def run(handle: str, cookies: str, timeout: int) -> dict:
    from playwright.sync_api import sync_playwright

    me = handle.lower()
    res: dict = {"ok": False, "handle": handle, "probe": None,
                 "profile": {}, "search": {"ban": None}, "typeahead": {"ban": None},
                 "ghost": {"ban": None}, "deboost": {"ban": None}}
    jar = load_cookies(cookies)
    if not jar:
        res["error"] = "probe cookies missing"
        return res
    # The watched account's own posts seen along the way (profile, from: searches). The server
    # keeps them as posting history, so posts made outside the Chrome extension (phone) count too.
    seen_posts: dict[str, dict] = {}

    def note_posts(rows: list[dict], kind: str | None = None) -> None:
        for a in rows:
            if a["handle"].lower() != me or not a.get("time"):
                continue
            k = kind or ("reply" if a.get("reply") else ("quote" if a.get("quote") else "post"))
            cur = seen_posts.get(a["id"])
            if cur is None:
                seen_posts[a["id"]] = {"id": a["id"], "handle": a["handle"], "time": a["time"], "kind": k,
                                       "text": a.get("text", ""), "reply_to": a.get("reply_to", "")}
            else:
                if k == "reply" or (k == "quote" and cur["kind"] == "post"):
                    cur["kind"] = k
                if not cur.get("text") and a.get("text"):
                    cur["text"] = a["text"]
                if not cur.get("reply_to") and a.get("reply_to"):
                    cur["reply_to"] = a["reply_to"]

    with sync_playwright() as pw:
        browser = pw.chromium.launch(args=["--no-sandbox", "--disable-dev-shm-usage", "--disable-gpu",
                                           "--disable-blink-features=AutomationControlled"])
        ctx = browser.new_context(user_agent=UA, locale="en-US", timezone_id="Asia/Seoul",
                                  viewport={"width": 1280, "height": 1800},
                                  extra_http_headers={"sec-ch-ua": CH_UA})
        ctx.add_cookies(jar)
        page = ctx.new_page()
        ms = timeout * 1000
        try:
            # 1. profile, and who the probe is
            page.goto(f"https://x.com/{handle}", wait_until="domcontentloaded", timeout=ms)
            wait_timeline(page, ms)
            probe = page.evaluate("""() => { const a = document.querySelector('[data-testid="AppTabBar_Profile_Link"]');
                                             return a ? a.getAttribute('href').replace(/^\\//, '') : null; }""")
            res["probe"] = probe
            if not probe:
                res["error"] = "probe not logged in (cookies expired?)"
                return res
            if probe.lower() == me:
                res["error"] = "probe account is the watched account; register a different account"
                return res
            text = body_text(page)
            posts = [a for a in articles(page) if a["handle"].lower() == me]
            note_posts(posts)
            prof = {"exists": True, "suspended": False, "protected": False, "has_tweets": bool(posts)}
            # the page text includes the posts themselves (a quoted post about "계정 정지" read as a suspension,
            # 2026-12-01): these notices only count on a profile that shows none of the account's posts
            if posts:
                pass
            elif re.search(r"This account doesn.t exist|계정이 존재하지 않", text):
                prof["exists"] = False
            elif re.search(r"Account suspended|계정이 (?:일시 ?)?정지|계정 정지", text):
                prof["suspended"] = True
            elif re.search(r"These posts are protected|게시물은 비공개|비공개 게시물", text):
                prof["protected"] = True
            m = re.search(r"([\d.,]+[KM만천]?) (?:posts|게시물)", text)
            if m:
                prof["posts"] = m.group(1)
                prof["has_tweets"] = prof["has_tweets"] or m.group(1) not in ("0",)
            res["profile"] = prof
            if not prof["exists"] or prof["suspended"] or prof["protected"]:
                res["ok"] = True
                return res

            # 2. search ban: from:handle on the Latest tab
            pause(page)
            q = urllib.parse.quote(f"from:{handle}")
            page.goto(f"https://x.com/search?q={q}&src=typed_query&f=live", wait_until="domcontentloaded", timeout=ms)
            wait_timeline(page, ms)
            found = [a for a in articles(page) if a["handle"].lower() == me]
            retried = False
            if not found and prof["has_tweets"]:
                # X sometimes answers an empty first page (just-deleted posts, index lag); one more try
                retried = True
                pause(page, 4000, 6000)
                page.goto(f"https://x.com/search?q={q}&src=typed_query&f=live", wait_until="domcontentloaded", timeout=ms)
                wait_timeline(page, ms)
                found = [a for a in articles(page) if a["handle"].lower() == me]
            note_posts(found)
            res["search"] = {"ban": (not found) if prof["has_tweets"] else None, "count": len(found)}
            if retried:
                res["search"]["retried"] = True

            # 3. search suggestion ban: does @handle come up in the search box typeahead?
            try:
                box = page.locator('[data-testid="SearchBox_Search_Input"]').first
                hits: list[str] = []
                for attempt in range(2):
                    box.click(timeout=8000)
                    box.fill("")
                    box.type(f"@{handle}", delay=90)
                    page.wait_for_timeout(3500 if attempt == 0 else 6000)
                    hits = page.evaluate("""() => [...document.querySelectorAll('[data-testid="typeaheadResult"]')]
                                                  .map(e => e.innerText || '')""")
                    if hits:
                        break
                    page.keyboard.press("Escape")
                    pause(page, 3000, 5000)
                ok = any(re.search(r"@" + re.escape(handle) + r"\b", h, re.I) for h in hits)
                # an empty dropdown (no account at all, not even look-alikes) is the probe's page or a
                # rate limit, not a verdict on the watched account
                res["typeahead"] = {"ban": (not ok) if hits else None, "results": len(hits)}
                if not hits:
                    res["typeahead"]["stage"] = "no typeahead results"
            except Exception as e:  # noqa: BLE001
                res["typeahead"] = {"ban": None, "error": type(e).__name__}

            # 4. ghost ban / reply deboosting: find a recent reply, then look for it under its parent
            pause(page)
            q = urllib.parse.quote(f"from:{handle} filter:replies")
            page.goto(f"https://x.com/search?q={q}&src=typed_query&f=live", wait_until="domcontentloaded", timeout=ms)
            wait_timeline(page, ms)
            replies = [a for a in articles(page) if a["handle"].lower() == me]
            note_posts(replies, "reply")
            if not replies:
                res["ghost"] = {"ban": None, "stage": "no reply found"}
                res["deboost"] = {"ban": None, "stage": "no reply found"}
                res["ok"] = True
                return res
            # A reply posted a minute ago is often not yet shown to other viewers under its parent
            # (conversation index lag): prefer replies at least MIN_AGE old, newest first.
            now = time.time()
            aged = [a for a in replies if post_age(a, now) >= MIN_AGE]
            order = aged + [a for a in replies if a not in aged]

            def find_parent(cand: dict) -> dict | None:
                """Opens the reply's page and returns the post right above it, if any."""
                page.goto(f"https://x.com/{handle}/status/{cand['id']}", wait_until="domcontentloaded", timeout=ms)
                wait_timeline(page, ms)
                thread = articles(page)
                for i, a in enumerate(thread):
                    if a["id"] == cand["id"] and i > 0:
                        return thread[i - 1]
                return None

            def look_under(parent: dict, reply: dict) -> tuple[bool, bool, int]:
                """(seen, seen_only_behind_hidden_button, articles_loaded) for the reply under its parent."""
                page.goto(f"https://x.com/{parent['handle']}/status/{parent['id']}", wait_until="domcontentloaded", timeout=ms)
                wait_timeline(page, ms)
                for _ in range(8):
                    if any(a["id"] == reply["id"] for a in articles(page)):
                        return True, False, len(articles(page))
                    page.mouse.wheel(0, 1400)
                    page.wait_for_timeout(1300)
                # replies X ranks low sit behind "Show probable spam" / "Show more replies"
                for _ in range(3):
                    btn = page.get_by_role("button", name=HIDDEN_REPLIES)
                    if btn.count() == 0:
                        break
                    try:
                        btn.first.click(timeout=5000)
                        page.wait_for_timeout(2500)
                    except Exception:  # noqa: BLE001
                        break
                    if any(a["id"] == reply["id"] for a in articles(page)):
                        return True, True, len(articles(page))
                return False, False, len(articles(page))

            skipped = []
            tested = []        # one entry per reply actually looked for under its parent
            verdict = None     # "ok" | "deboost" | "ghost"
            for cand in order[:6]:
                if len(tested) >= 2:
                    break
                pause(page)
                parent = find_parent(cand)
                if not parent:
                    gone = re.search(UNAVAILABLE, body_text(page))
                    skipped.append({"reply": cand["id"], "why": "parent unavailable" if gone else "parent not found"})
                    continue
                pause(page)
                seen, hidden, loaded = look_under(parent, cand)
                tested.append({"reply": cand["id"], "parent": parent["id"], "parent_handle": parent["handle"],
                               "age_min": round(post_age(cand, now) / 60), "seen": seen, "hidden": hidden, "loaded": loaded})
                if seen:
                    verdict = "deboost" if hidden else "ok"
                    break
                # not found once: only a second missing reply makes it a ghost ban
                if len(tested) >= 2:
                    verdict = "ghost"
            if not tested:
                stage = {"ban": None, "stage": "no reply with a viewable parent", "tried": skipped}
                res["ghost"] = dict(stage)
                res["deboost"] = dict(stage)
                res["ok"] = True
                return res
            last = tested[-1]
            info = {"reply": last["reply"], "parent": last["parent"], "parent_handle": last["parent_handle"], "tested": tested}
            if skipped:
                info["skipped"] = skipped
            if verdict == "ok":
                res["ghost"] = {"ban": False, **info}
                res["deboost"] = {"ban": False, **info}
            elif verdict == "deboost":
                res["ghost"] = {"ban": False, **info}
                res["deboost"] = {"ban": True, **info}
            elif verdict == "ghost":
                # in a very long thread the reply may simply be further down
                many = any(t["loaded"] >= 40 for t in tested)
                res["ghost"] = {"ban": None if many else True, "uncertain": many, **info}
                res["deboost"] = {"ban": None, **info}
            else:
                # only one reply could be tested and it was missing: not conclusive
                res["ghost"] = {"ban": None, "stage": "one reply missing, no second reply to confirm", **info}
                res["deboost"] = {"ban": None, **info}
            res["ok"] = True
            return res
        except Exception as e:  # noqa: BLE001
            res["error"] = f"{type(e).__name__}: {str(e)[:200]}"
            return res
        finally:
            res["posts"] = sorted(seen_posts.values(), key=lambda p: p["time"], reverse=True)
            browser.close()


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("handle")
    ap.add_argument("--cookies", required=True)
    ap.add_argument("--timeout", type=int, default=40)
    a = ap.parse_args()
    if not re.match(r"^[A-Za-z0-9_]{1,15}$", a.handle):
        print(json.dumps({"ok": False, "error": "bad handle"}))
        return
    print(json.dumps(run(a.handle, a.cookies, a.timeout), ensure_ascii=False))


if __name__ == "__main__":
    main()
    sys.exit(0)
