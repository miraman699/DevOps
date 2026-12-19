"""Domain feature engineering for the UCI Covertype dataset.

This module is the novel contribution of the research: a cartographic feature
augmentation layer (CFA) that is fitted inside the scikit-learn pipeline, so the
exact same transformation runs during training, evaluation and live inference.
"""
from __future__ import annotations

import numpy as np
import pandas as pd
from sklearn.base import BaseEstimator, TransformerMixin

CONTINUOUS = [
    "Elevation", "Aspect", "Slope",
    "Horizontal_Distance_To_Hydrology", "Vertical_Distance_To_Hydrology",
    "Horizontal_Distance_To_Roadways",
    "Hillshade_9am", "Hillshade_Noon", "Hillshade_3pm",
    "Horizontal_Distance_To_Fire_Points",
]
WILDERNESS = [f"Wilderness_Area_{i}" for i in range(1, 5)]
SOIL = [f"Soil_Type_{i}" for i in range(1, 41)]
FEATURES = CONTINUOUS + WILDERNESS + SOIL
TARGET = "Cover_Type"

CLASS_NAMES = {
    1: "Spruce/Fir",
    2: "Lodgepole Pine",
    3: "Ponderosa Pine",
    4: "Cottonwood/Willow",
    5: "Aspen",
    6: "Douglas-fir",
    7: "Krummholz",
}

ENGINEERED = [
    "Euclid_Dist_Hydrology", "Elevation_Minus_VDH", "Elevation_Minus_HDH",
    "Hydro_Fire_Sum", "Hydro_Fire_Diff", "Hydro_Road_Sum", "Hydro_Road_Diff",
    "Fire_Road_Sum", "Fire_Road_Diff", "Aspect_Sin", "Aspect_Cos",
    "Hillshade_Mean", "Hillshade_Range", "Slope_Hydrology",
    "Soil_Index", "Wilderness_Index",
]


def add_features(frame: pd.DataFrame) -> pd.DataFrame:
    """Return the 54 raw columns plus 16 engineered cartographic features."""
    X = frame[FEATURES].astype(float).copy()
    hdh = X["Horizontal_Distance_To_Hydrology"]
    vdh = X["Vertical_Distance_To_Hydrology"]
    hdr = X["Horizontal_Distance_To_Roadways"]
    hdf = X["Horizontal_Distance_To_Fire_Points"]
    aspect = np.deg2rad(X["Aspect"])
    shades = X[["Hillshade_9am", "Hillshade_Noon", "Hillshade_3pm"]]

    X["Euclid_Dist_Hydrology"] = np.sqrt(hdh ** 2 + vdh ** 2)
    X["Elevation_Minus_VDH"] = X["Elevation"] - vdh
    X["Elevation_Minus_HDH"] = X["Elevation"] - 0.2 * hdh
    X["Hydro_Fire_Sum"] = hdh + hdf
    X["Hydro_Fire_Diff"] = (hdh - hdf).abs()
    X["Hydro_Road_Sum"] = hdh + hdr
    X["Hydro_Road_Diff"] = (hdh - hdr).abs()
    X["Fire_Road_Sum"] = hdf + hdr
    X["Fire_Road_Diff"] = (hdf - hdr).abs()
    X["Aspect_Sin"] = np.sin(aspect)
    X["Aspect_Cos"] = np.cos(aspect)
    X["Hillshade_Mean"] = shades.mean(axis=1)
    X["Hillshade_Range"] = shades.max(axis=1) - shades.min(axis=1)
    X["Slope_Hydrology"] = vdh / (hdh + 1.0)
    X["Soil_Index"] = (X[SOIL].values * np.arange(1, 41)).sum(axis=1)
    X["Wilderness_Index"] = (X[WILDERNESS].values * np.arange(1, 5)).sum(axis=1)
    return X


class CartographicFeatureAugmenter(BaseEstimator, TransformerMixin):
    """Stateless sklearn transformer wrapping :func:`add_features`."""

    def fit(self, X, y=None):  # noqa: D401 - sklearn API
        return self

    def transform(self, X):
        if not isinstance(X, pd.DataFrame):
            X = pd.DataFrame(X, columns=FEATURES)
        return add_features(X)

    def get_feature_names_out(self, input_features=None):
        return np.array(FEATURES + ENGINEERED)
