from pathlib import Path

import pandas as pd

SERVICE = Path(__file__).resolve().parents[1]


def test_source_files_exist():
    assert (SERVICE / "app.py").exists()
    assert (SERVICE / "covertype_features.py").exists()
    assert (SERVICE / "models" / "model_bundle.joblib").exists()


def test_feature_augmenter_adds_16_columns():
    import sys
    sys.path.insert(0, str(SERVICE))
    from covertype_features import FEATURES, CartographicFeatureAugmenter
    row = pd.DataFrame([[1] * len(FEATURES)], columns=FEATURES)
    out = CartographicFeatureAugmenter().fit_transform(row)
    assert out.shape == (1, 70)
