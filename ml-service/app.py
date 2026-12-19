"""Flask inference microservice for the CFA-ExtraTrees Covertype model.

Internal service: it is only reachable on the Docker bridge network and is
called by the PHP backend (backend-php), never directly by the browser.
"""
import os
import time
from pathlib import Path

import joblib
import pandas as pd
from flask import Flask, jsonify, request

import covertype_features  # noqa: F401  (needed to unpickle the CFA transformer)

BASE = Path(__file__).resolve().parent
MODEL_PATH = Path(os.environ.get("MODEL_PATH", BASE / "models" / "model_bundle.joblib"))
BUNDLE = joblib.load(MODEL_PATH)
MODEL = BUNDLE["pipeline"]
FEATURES = BUNDLE["features"]
TASK = BUNDLE.get("task", "classification")
TARGET_MAPPING = {int(k): v for k, v in BUNDLE["target_mapping"].items()}
MODEL_NAME = BUNDLE.get("model_name", "model")
MODEL_VERSION = BUNDLE.get("model_version", "unknown")
# Single-row inference: thread-pool start-up costs more than it saves, so run trees serially.
if hasattr(MODEL[-1], "n_jobs"):
    MODEL[-1].n_jobs = 1

app = Flask(__name__)


@app.get("/")
def home():
    return jsonify(message="Forest Cover Type ML inference service", status="ok",
                   endpoints=["/health", "/model-info", "/predict"])


@app.get("/health")
def health():
    return jsonify(status="ok", features=len(FEATURES), task=TASK, dataset="UCI Covertype",
                   model=MODEL_NAME, version=MODEL_VERSION, classes=TARGET_MAPPING)


@app.get("/model-info")
def model_info():
    return jsonify(model=MODEL_NAME, version=MODEL_VERSION, features=FEATURES,
                   trained_rows=BUNDLE.get("trained_rows"), classes=TARGET_MAPPING)


@app.post("/predict")
def predict():
    data = request.get_json(silent=True)
    if not isinstance(data, dict):
        return jsonify(error="Expected a JSON object"), 400
    missing = [f for f in FEATURES if f not in data]
    extra = [f for f in data if f not in FEATURES]
    if missing or extra:
        return jsonify(error="Input schema mismatch", missing=missing, extra=extra), 400
    try:
        frame = pd.DataFrame([[float(data[f]) for f in FEATURES]], columns=FEATURES)
    except (TypeError, ValueError) as exc:
        return jsonify(error="Invalid input", detail=str(exc)), 400
    started = time.perf_counter()
    probs = MODEL.predict_proba(frame)[0].tolist()
    classes = [int(c) for c in MODEL.classes_]
    raw = classes[max(range(len(probs)), key=probs.__getitem__)]
    name = TARGET_MAPPING.get(raw, f"Class {raw}")
    return jsonify(
        prediction=f"{name} (Class {raw})",
        predicted_class=raw,
        class_name=name,
        confidence=round(max(probs), 4),
        probabilities=probs,
        class_probabilities=[{"class_id": c, "label": TARGET_MAPPING.get(c, f"Class {c}"),
                              "probability": round(p, 4)} for c, p in zip(classes, probs)],
        model=MODEL_NAME,
        model_version=MODEL_VERSION,
        latency_ms=round((time.perf_counter() - started) * 1000, 2),
        task=TASK,
        disclaimer="Research/teaching prototype only. Based on USFS & USGS cartographic data.",
    )


if __name__ == "__main__":
    app.run(host=os.environ.get("HOST", "0.0.0.0"), port=int(os.environ.get("PORT", "5000")), debug=False)
