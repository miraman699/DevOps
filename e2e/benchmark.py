#!/usr/bin/env python3
"""Latency benchmark of the full request path (Nginx -> PHP -> Flask ML) for the paper.
Usage: python e2e/benchmark.py [--base http://localhost] [--n 100]"""
import argparse, json, statistics, time, urllib.request, uuid


def call(method, url, body=None, token=None):
    req = urllib.request.Request(url, data=json.dumps(body).encode() if body else None, method=method)
    req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", f"Bearer {token}")
    with urllib.request.urlopen(req, timeout=30) as r:
        return json.loads(r.read())


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", default="http://localhost")
    ap.add_argument("--n", type=int, default=100)
    a = ap.parse_args()
    tok = call("POST", f"{a.base}/api/auth/register", {"name": "bench", "email": f"b{uuid.uuid4().hex[:6]}@example.com", "password": "bench-pass"})["token"]
    recs = call("GET", f"{a.base}/api/records?limit=100")["data"]
    feats = [call("GET", f"{a.base}/api/records/{r['id']}")["features"] for r in recs[:20]]
    out = {}
    for name, fn in {
        "GET /api/health": lambda i: call("GET", f"{a.base}/api/health"),
        "GET /api/records": lambda i: call("GET", f"{a.base}/api/records?limit=20"),
        "POST /api/predict": lambda i: call("POST", f"{a.base}/api/predict", {"features": feats[i % len(feats)]}, tok),
    }.items():
        fn(0)
        lat = []
        for i in range(a.n):
            t = time.perf_counter(); fn(i); lat.append((time.perf_counter() - t) * 1000)
        lat.sort()
        out[name] = {"n": a.n, "p50_ms": round(statistics.median(lat), 1), "p95_ms": round(lat[int(0.95 * a.n) - 1], 1), "mean_ms": round(statistics.mean(lat), 1)}
        print(name, out[name])
    print(json.dumps(out))


if __name__ == "__main__":
    main()
