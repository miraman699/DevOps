#!/usr/bin/env python3
"""Full-stack end-to-end quality gate (stdlib only, no extra deps).

Runs against the live Docker Compose stack:
    Browser-facing Nginx (frontend)  ->  PHP API (backend-php)  ->  Flask ML (ml-service)

Usage:  python e2e/test_e2e.py [--frontend http://localhost] [--backend http://localhost:8080]
Exit code is non-zero if any assertion fails, which blocks deployment in CI.
"""
from __future__ import annotations

import argparse
import json
import sys
import time
import urllib.error
import urllib.request
import uuid

RESULTS: list[tuple[str, bool, str]] = []


def http(method: str, url: str, body: dict | None = None, token: str | None = None,
         headers: dict | None = None) -> tuple[int, dict | str, dict]:
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(url, data=data, method=method)
    req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", f"Bearer {token}")
    for k, v in (headers or {}).items():
        req.add_header(k, v)
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            raw, status, hdrs = resp.read().decode(), resp.status, dict(resp.headers)
    except urllib.error.HTTPError as err:
        raw, status, hdrs = err.read().decode(), err.code, dict(err.headers)
    try:
        return status, json.loads(raw), hdrs
    except json.JSONDecodeError:
        return status, raw, hdrs


def check(name: str, cond: bool, detail: str = "") -> None:
    RESULTS.append((name, bool(cond), detail))
    print(f"[{'PASS' if cond else 'FAIL'}] {name}" + (f"  ({detail})" if detail and not cond else ""))


def wait_for(url: str, timeout: int = 120) -> None:
    deadline = time.time() + timeout
    while time.time() < deadline:
        try:
            status, body, _ = http("GET", url)
            if status == 200 and isinstance(body, dict) and body.get("ml_service", {}).get("status") == "ok":
                return
        except Exception:  # noqa: BLE001 - service still booting
            pass
        time.sleep(3)
    raise SystemExit(f"Stack not healthy at {url} after {timeout}s")


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--frontend", default="http://localhost")
    ap.add_argument("--backend", default="http://localhost:8080")
    args = ap.parse_args()
    fe, be = args.frontend.rstrip("/"), args.backend.rstrip("/")
    wait_for(f"{fe}/api/health")

    # 1. UI is served
    status, html, _ = http("GET", f"{fe}/")
    check("frontend serves Angular index.html", status == 200 and "<app-root" in str(html))
    status, envjs, _ = http("GET", f"{fe}/env.js")
    check("frontend serves runtime env.js", status == 200 and "__env" in str(envjs))

    # 2. Health through the Nginx proxy and directly on the PHP port
    status, h, hdrs = http("GET", f"{fe}/api/health")
    check("PHP health via frontend proxy", status == 200 and h["status"] == "ok", str(h))
    check("PHP orchestrates healthy ML service", h["ml_service"]["status"] == "ok", str(h["ml_service"]))
    check("response produced by PHP backend", hdrs.get("X-Backend", "").startswith("php/"), str(hdrs))
    status, h2, _ = http("GET", f"{be}/api/health")
    check("PHP health on published backend port", status == 200 and h2["features"] == 54)

    # 3. CORS across container/origin boundaries
    status, _, hdrs = http("OPTIONS", f"{be}/api/predict", headers={"Origin": "http://localhost:4200"})
    check("CORS preflight allowed for configured origin",
          status == 204 and hdrs.get("Access-Control-Allow-Origin") == "http://localhost:4200", str(hdrs))
    _, _, hdrs = http("GET", f"{be}/api/health", headers={"Origin": "http://evil.example"})
    check("CORS denies unknown origin", "Access-Control-Allow-Origin" not in hdrs)

    # 4. Registration / login
    email = f"e2e-{uuid.uuid4().hex[:8]}@example.com"
    status, reg, _ = http("POST", f"{fe}/api/auth/register", {"name": "E2E Bot", "email": email, "password": "e2e-password"})
    check("user registration returns 201 + token", status == 201 and len(reg.get("token", "")) == 64, str(reg))
    status, dup, _ = http("POST", f"{fe}/api/auth/register", {"name": "E2E Bot", "email": email, "password": "e2e-password"})
    check("duplicate registration rejected (409)", status == 409)
    status, bad, _ = http("POST", f"{fe}/api/auth/login", {"email": email, "password": "wrong-password"})
    check("wrong password rejected (401)", status == 401)
    status, login, _ = http("POST", f"{fe}/api/auth/login", {"email": email, "password": "e2e-password"})
    check("login returns token", status == 200 and "token" in login)
    token = login.get("token", "")
    status, me, _ = http("GET", f"{fe}/api/auth/me", token=token)
    check("session /me returns user", status == 200 and me["user"]["email"] == email)

    # 5. Record catalog listing + details
    status, page, _ = http("GET", f"{fe}/api/records?limit=5")
    check("catalog lists records", status == 200 and len(page["data"]) == 5 and page["total"] >= 200, str(page)[:200])
    status, k7, _ = http("GET", f"{fe}/api/records?cover_type=7&limit=50")
    check("catalog filter by cover type", status == 200 and all(r["cover_type"] == 7 for r in k7["data"]))
    rid = page["data"][0]["id"]
    status, rec, _ = http("GET", f"{fe}/api/records/{rid}")
    check("record detail has 54 features", status == 200 and len(rec["features"]) == 54)
    status, _, _ = http("GET", f"{fe}/api/records/99999999")
    check("missing record returns 404", status == 404)

    # 6. Research inference flow + result submission
    status, _, _ = http("POST", f"{fe}/api/predict", {"features": rec["features"]})
    check("prediction requires authentication (401)", status == 401)
    status, inv, _ = http("POST", f"{fe}/api/predict", {"features": {"Elevation": "x"}}, token=token)
    check("invalid features rejected (422)", status == 422)
    correct = 0
    for r in k7["data"][:10]:
        _, d, _ = http("GET", f"{fe}/api/records/{r['id']}")
        status, sub, _ = http("POST", f"{fe}/api/predict", {"record_id": r["id"], "features": d["features"]}, token=token)
        if status != 201:
            check("prediction submission returns 201", False, str(sub))
            break
        correct += int(bool(sub["correct"]))
    check("prediction submissions stored (201)", status == 201)
    if status != 201:
        return finish()
    res = sub["result"]
    check("ML result has 7 class probabilities summing to 1",
          len(res["class_probabilities"]) == 7 and abs(sum(res["probabilities"]) - 1) < 1e-6)
    check("ML model is the proposed CFA-ExtraTrees", "CFA-ExtraTrees" in res.get("model", ""), res.get("model", ""))
    check("Krummholz records mostly classified correctly (>=7/10)", correct >= 7, f"{correct}/10")

    # 7. Verify submitted results
    status, hist, _ = http("GET", f"{fe}/api/predictions", token=token)
    check("history lists submitted results", status == 200 and len(hist["data"]) == 10)
    pid = hist["data"][0]["id"]
    status, one, _ = http("GET", f"{fe}/api/predictions/{pid}", token=token)
    check("submitted result retrievable", status == 200 and one["result"]["predicted_class"] in range(1, 8))

    return finish()


def finish() -> int:
    failed = [n for n, ok, _ in RESULTS if not ok]
    print(f"\n{len(RESULTS) - len(failed)}/{len(RESULTS)} E2E assertions passed")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
