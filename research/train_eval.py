"""Reproducible experiment runner for the Covertype research.

Protocol (Blackard & Dean, 1999): the first 11,340 rows of covtype.data are the
training set, the next 3,780 rows the validation set and the remaining 565,892
rows the held-out test set. Every model is fitted on the training rows only.

Usage:
    python research/train_eval.py            # full run (baselines + ablation + export)
    python research/train_eval.py --quick    # 1 seed, fewer trees (CI smoke run)

Outputs:
    research/results/metrics.json, research/results/results_table.csv
    paper/figures/*.pdf|png
    ml-service/models/model_bundle.joblib  (production CFA-ExtraTrees pipeline)
"""
from __future__ import annotations

import argparse
import json
import platform
import sys
import time
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
import sklearn
from sklearn.discriminant_analysis import LinearDiscriminantAnalysis
from sklearn.ensemble import ExtraTreesClassifier, RandomForestClassifier
from sklearn.metrics import (accuracy_score, cohen_kappa_score, confusion_matrix,
                             f1_score, recall_score)
from sklearn.neural_network import MLPClassifier
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "ml-service"))
from covertype_features import (CLASS_NAMES, FEATURES, TARGET,  # noqa: E402
                                CartographicFeatureAugmenter)

DATA = ROOT / "dataset" / "raw" / "covtype.data.gz"
RESULTS = ROOT / "research" / "results"
FIGURES = ROOT / "paper" / "figures"
BUNDLE = ROOT / "ml-service" / "models" / "model_bundle.joblib"
N_TRAIN, N_VAL = 11_340, 3_780


def load():
    df = pd.read_csv(DATA, header=None, names=FEATURES + [TARGET])
    tr, va, te = df.iloc[:N_TRAIN], df.iloc[N_TRAIN:N_TRAIN + N_VAL], df.iloc[N_TRAIN + N_VAL:]
    return (tr[FEATURES], tr[TARGET]), (va[FEATURES], va[TARGET]), (te[FEATURES], te[TARGET])


def build(name: str, seed: int, trees: int) -> Pipeline:
    cfa = ("cfa", CartographicFeatureAugmenter())
    if name == "LDA (baseline)":
        return Pipeline([("scale", StandardScaler()), ("model", LinearDiscriminantAnalysis())])
    if name == "ANN 54-120-7 (baseline)":
        return Pipeline([("scale", StandardScaler()), ("model", MLPClassifier(
            hidden_layer_sizes=(120,), activation="logistic", solver="adam", alpha=1e-4,
            learning_rate_init=1e-3, max_iter=600, early_stopping=True,
            validation_fraction=0.1, n_iter_no_change=25, random_state=seed))])
    if name == "Random Forest":
        return Pipeline([("model", RandomForestClassifier(n_estimators=trees, random_state=seed, n_jobs=-1))])
    if name == "Random Forest + CFA":
        return Pipeline([cfa, ("model", RandomForestClassifier(n_estimators=trees, random_state=seed, n_jobs=-1))])
    if name == "Extra Trees":
        return Pipeline([("model", ExtraTreesClassifier(n_estimators=trees, random_state=seed, n_jobs=-1))])
    if name == "CFA-ExtraTrees (proposed)":
        return Pipeline([cfa, ("model", ExtraTreesClassifier(n_estimators=trees, random_state=seed, n_jobs=-1))])
    raise ValueError(name)


def mcnemar(y, a, b):
    """Continuity-corrected McNemar chi-square between two prediction vectors."""
    from scipy.stats import chi2
    ca, cb = a == y, b == y
    n01, n10 = int(np.sum(ca & ~cb)), int(np.sum(~ca & cb))
    stat = (abs(n01 - n10) - 1) ** 2 / max(n01 + n10, 1)
    return {"a_right_b_wrong": n01, "a_wrong_b_right": n10, "chi2": stat, "p_value": float(chi2.sf(stat, 1))}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--quick", action="store_true")
    args = ap.parse_args()
    seeds = [42] if args.quick else [42, 7, 2026]
    trees = 60 if args.quick else 300

    RESULTS.mkdir(parents=True, exist_ok=True)
    FIGURES.mkdir(parents=True, exist_ok=True)
    (Xtr, ytr), (Xva, yva), (Xte, yte) = load()
    print(f"train={len(Xtr):,} val={len(Xva):,} test={len(Xte):,}")

    deterministic = {"LDA (baseline)"}
    names = ["LDA (baseline)", "ANN 54-120-7 (baseline)", "Random Forest", "Random Forest + CFA",
             "Extra Trees", "CFA-ExtraTrees (proposed)"]
    rows, preds = [], {}
    for name in names:
        runs = []
        for seed in ([42] if name in deterministic else seeds):
            model = build(name, seed, trees)
            t0 = time.perf_counter()
            model.fit(Xtr, ytr)
            fit_s = time.perf_counter() - t0
            t0 = time.perf_counter()
            p_te = model.predict(Xte)
            pred_s = time.perf_counter() - t0
            p_va = model.predict(Xva)
            runs.append({
                "seed": seed,
                "val_acc": accuracy_score(yva, p_va),
                "test_acc": accuracy_score(yte, p_te),
                "test_macro_f1": f1_score(yte, p_te, average="macro"),
                "test_kappa": cohen_kappa_score(yte, p_te),
                "per_class_recall": recall_score(yte, p_te, average=None, labels=list(CLASS_NAMES)).tolist(),
                "fit_seconds": fit_s,
                "test_predict_seconds": pred_s,
            })
            if seed == 42:
                preds[name] = p_te
            print(f"{name:28s} seed={seed:<5d} val={runs[-1]['val_acc']:.4f} test={runs[-1]['test_acc']:.4f} "
                  f"f1={runs[-1]['test_macro_f1']:.4f} fit={fit_s:.1f}s")
        agg = {"model": name, "runs": runs}
        for k in ["val_acc", "test_acc", "test_macro_f1", "test_kappa", "fit_seconds", "test_predict_seconds"]:
            vals = np.array([r[k] for r in runs])
            agg[k + "_mean"], agg[k + "_std"] = float(vals.mean()), float(vals.std())
        agg["per_class_recall_mean"] = np.mean([r["per_class_recall"] for r in runs], axis=0).tolist()
        rows.append(agg)

    proposed, rf = "CFA-ExtraTrees (proposed)", "Random Forest"
    stats = {
        "proposed_vs_random_forest": mcnemar(yte.values, preds[proposed], preds[rf]),
        "proposed_vs_ann": mcnemar(yte.values, preds[proposed], preds["ANN 54-120-7 (baseline)"]),
    }
    cm = confusion_matrix(yte, preds[proposed], labels=list(CLASS_NAMES))

    # Production bundle: proposed model refit on train+validation (15,120 rows).
    final = build(proposed, 42, 150 if not args.quick else 40)
    Xall, yall = pd.concat([Xtr, Xva]), pd.concat([ytr, yva])
    final.fit(Xall, yall)
    one = Xte.iloc[[0]]
    t0 = time.perf_counter()
    for _ in range(50):
        final.predict_proba(one)
    latency_ms = (time.perf_counter() - t0) / 50 * 1000
    BUNDLE.parent.mkdir(parents=True, exist_ok=True)
    joblib.dump({"pipeline": final, "features": FEATURES, "task": "classification",
                 "model_name": proposed, "model_version": "2.0.0",
                 "target_mapping": CLASS_NAMES, "trained_rows": len(Xall)}, BUNDLE, compress=3)

    meta = {
        "protocol": {"train": len(Xtr), "validation": len(Xva), "test": len(Xte), "seeds": seeds, "trees": trees},
        "environment": {"python": platform.python_version(), "sklearn": sklearn.__version__,
                        "numpy": np.__version__, "pandas": pd.__version__, "platform": platform.platform()},
        "class_names": CLASS_NAMES,
        "test_class_counts": yte.value_counts().sort_index().to_dict(),
        "models": rows,
        "significance": stats,
        "proposed_confusion_matrix": cm.tolist(),
        "production_bundle": {"path": str(BUNDLE.relative_to(ROOT)), "size_bytes": BUNDLE.stat().st_size,
                              "single_row_latency_ms": latency_ms, "trees": final[-1].n_estimators},
    }
    (RESULTS / "metrics.json").write_text(json.dumps(meta, indent=2, default=float), encoding="utf-8")
    pd.DataFrame([{k: v for k, v in r.items() if k not in ("runs", "per_class_recall_mean")} for r in rows]) \
        .to_csv(RESULTS / "results_table.csv", index=False)
    make_figures(rows, cm)
    print(json.dumps(stats, indent=2))
    print(f"bundle {BUNDLE.stat().st_size/1e6:.1f} MB, latency {latency_ms:.1f} ms")


def make_figures(rows, cm):
    import matplotlib
    matplotlib.use("Agg")
    import matplotlib.pyplot as plt
    plt.rcParams.update({"font.size": 9, "font.family": "serif"})
    labels = [r["model"].replace(" (baseline)", "\n(baseline)").replace(" (proposed)", "\n(proposed)") for r in rows]

    fig, ax = plt.subplots(figsize=(7, 3))
    means = [r["test_acc_mean"] * 100 for r in rows]
    errs = [r["test_acc_std"] * 100 for r in rows]
    colors = ["#9aa5b1"] * (len(rows) - 1) + ["#1f6f8b"]
    bars = ax.bar(range(len(rows)), means, yerr=errs, color=colors, capsize=3)
    for b, m in zip(bars, means):
        ax.text(b.get_x() + b.get_width() / 2, m + 0.8, f"{m:.2f}", ha="center", fontsize=8)
    ax.set_xticks(range(len(rows)), labels, fontsize=7)
    ax.set_ylabel("Test accuracy (%)")
    ax.set_ylim(40, 95)
    ax.spines[["top", "right"]].set_visible(False)
    fig.tight_layout()
    fig.savefig(FIGURES / "accuracy_comparison.pdf")
    fig.savefig(FIGURES / "accuracy_comparison.png", dpi=200)
    plt.close(fig)

    norm = cm / cm.sum(axis=1, keepdims=True)
    fig, ax = plt.subplots(figsize=(4.2, 3.6))
    im = ax.imshow(norm, cmap="Blues", vmin=0, vmax=1)
    names = [CLASS_NAMES[i] for i in CLASS_NAMES]
    ax.set_xticks(range(7), names, rotation=45, ha="right", fontsize=7)
    ax.set_yticks(range(7), names, fontsize=7)
    for i in range(7):
        for j in range(7):
            ax.text(j, i, f"{norm[i, j]:.2f}", ha="center", va="center", fontsize=6,
                    color="white" if norm[i, j] > 0.5 else "black")
    ax.set_xlabel("Predicted")
    ax.set_ylabel("True")
    fig.colorbar(im, fraction=0.046)
    fig.tight_layout()
    fig.savefig(FIGURES / "confusion_matrix.pdf")
    fig.savefig(FIGURES / "confusion_matrix.png", dpi=200)
    plt.close(fig)

    fig, ax = plt.subplots(figsize=(7, 2.8))
    pick = [r for r in rows if r["model"] in ("ANN 54-120-7 (baseline)", "Random Forest", "CFA-ExtraTrees (proposed)")]
    w = 0.27
    for k, r in enumerate(pick):
        ax.bar(np.arange(7) + (k - 1) * w, np.array(r["per_class_recall_mean"]) * 100, w, label=r["model"])
    ax.set_xticks(range(7), names, fontsize=7)
    ax.set_ylabel("Recall (%)")
    ax.legend(fontsize=7, frameon=False, ncol=3, loc="lower center", bbox_to_anchor=(0.5, 1.0))
    ax.spines[["top", "right"]].set_visible(False)
    fig.tight_layout()
    fig.savefig(FIGURES / "per_class_recall.pdf")
    fig.savefig(FIGURES / "per_class_recall.png", dpi=200)
    plt.close(fig)


if __name__ == "__main__":
    main()
