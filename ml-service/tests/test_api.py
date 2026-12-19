import json
import sys
from pathlib import Path

SERVICE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(SERVICE))
from app import FEATURES, app  # noqa: E402

PAYLOAD = json.loads((SERVICE / "test_payload.json").read_text(encoding="utf-8"))


def test_home():
    response = app.test_client().get("/")
    assert response.status_code == 200
    assert response.get_json()["status"] == "ok"


def test_health():
    response = app.test_client().get("/health")
    assert response.status_code == 200
    assert response.get_json()["features"] == len(FEATURES) == 54


def test_predict_valid():
    response = app.test_client().post("/predict", json=PAYLOAD)
    body = response.get_json()
    assert response.status_code == 200, body
    assert 1 <= body["predicted_class"] <= 7
    assert abs(sum(body["probabilities"]) - 1.0) < 1e-6
    assert len(body["class_probabilities"]) == 7


def test_predict_missing_feature():
    incomplete = dict(PAYLOAD)
    incomplete.pop(FEATURES[0])
    response = app.test_client().post("/predict", json=incomplete)
    assert response.status_code == 400


def test_predict_non_numeric():
    bad = dict(PAYLOAD)
    bad[FEATURES[0]] = "high"
    assert app.test_client().post("/predict", json=bad).status_code == 400


def test_predict_invalid_json():
    response = app.test_client().post("/predict", data="not-json", content_type="application/json")
    assert response.status_code == 400
