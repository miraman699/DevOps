"""Preprocess the UCI Covertype data into the artefacts used by the platform.

Inputs : dataset/raw/covtype.data.gz  (run dataset/download_data.py first)
Outputs: dataset/covtype_with_header_sample.csv  stratified ~6,600-row research sample (<=1,000 per class)
         backend-php/data/seed_records.csv         210-row catalog seeded into the PHP API
         dataset/dataset_summary.json              class distribution & split sizes

All sampled rows come from the held-out *test* partition (rows 15,121+) so the
catalog shown in the UI never overlaps the model's training data.
"""
from __future__ import annotations

import json
from pathlib import Path

import pandas as pd

ROOT = Path(__file__).resolve().parents[1]
RAW = ROOT / "dataset" / "raw" / "covtype.data.gz"
CONT = ["Elevation", "Aspect", "Slope", "Horizontal_Distance_To_Hydrology",
        "Vertical_Distance_To_Hydrology", "Horizontal_Distance_To_Roadways",
        "Hillshade_9am", "Hillshade_Noon", "Hillshade_3pm", "Horizontal_Distance_To_Fire_Points"]
COLS = CONT + [f"Wilderness_Area_{i}" for i in range(1, 5)] + [f"Soil_Type_{i}" for i in range(1, 41)] + ["Cover_Type"]
N_TRAIN, N_VAL = 11_340, 3_780


def main() -> None:
    df = pd.read_csv(RAW, header=None, names=COLS)
    df.insert(0, "Row_Id", range(1, len(df) + 1))
    assert df.isna().sum().sum() == 0, "dataset contains missing values"
    assert (df[[f"Wilderness_Area_{i}" for i in range(1, 5)]].sum(axis=1) == 1).all()
    assert (df[[f"Soil_Type_{i}" for i in range(1, 41)]].sum(axis=1) == 1).all()

    test = df.iloc[N_TRAIN + N_VAL:]
    sample = pd.concat([g.sample(min(len(g), 1000), random_state=42) for _, g in test.groupby("Cover_Type")])
    sample.sort_values("Row_Id").to_csv(ROOT / "dataset" / "covtype_with_header_sample.csv", index=False)

    seed = pd.concat([g.sample(30, random_state=7) for _, g in test.groupby("Cover_Type")])
    out = ROOT / "backend-php" / "data" / "seed_records.csv"
    out.parent.mkdir(parents=True, exist_ok=True)
    seed.sort_values("Row_Id").to_csv(out, index=False)

    summary = {
        "rows": len(df), "features": 54, "classes": 7,
        "splits": {"train": N_TRAIN, "validation": N_VAL, "test": len(test)},
        "class_counts_full": df["Cover_Type"].value_counts().sort_index().to_dict(),
        "class_counts_train": df.iloc[:N_TRAIN]["Cover_Type"].value_counts().sort_index().to_dict(),
        "continuous_stats": df[CONT].describe().round(2).to_dict(),
    }
    (ROOT / "dataset" / "dataset_summary.json").write_text(json.dumps(summary, indent=2), encoding="utf-8")
    print(f"sample={len(sample)} seed={len(seed)} total={len(df)}")


if __name__ == "__main__":
    main()
