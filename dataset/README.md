# Dataset — UCI Covertype (Forest Cover Type)

| Item | Value |
|---|---|
| Source | Blackard, J. A. (1998). *Covertype*. UCI Machine Learning Repository. https://doi.org/10.24432/C50K5N — https://archive.ics.uci.edu/dataset/31/covertype |
| Licence | CC BY 4.0 |
| Study area | Roosevelt National Forest, northern Colorado (USFS Region 2) |
| Unit | 30 m × 30 m raster cell |
| Rows | 581,012 (no missing values) |
| Inputs | 54 (10 continuous, 4 wilderness one-hot, 40 soil one-hot) |
| Target | `Cover_Type` ∈ {1..7} |
| Protocol (Blackard & Dean, 1999) | rows 1–11,340 train · 11,341–15,120 validation · 15,121–581,012 test |

## Files

| File | Description |
|---|---|
| `raw/covtype.data.gz` | **Full official dataset** (11 MB gzip, 75 MB uncompressed; header-less CSV) |
| `covtype_with_header_sample.csv` | Stratified sample (≤1,000 per class, 6,587 rows) from the *test* partition, with header + `Row_Id` |
| `sample_inputs.csv` | 5 validation rows (54 features) used by UI presets |
| `dataset_summary.json` | Split sizes, class counts, descriptive statistics |
| `covtype.info`, `old_covtype.info` | Original UCI documentation |
| `download_data.py` | Re-downloads the official archive from UCI |
| `preprocess.py` | Validates the data and produces the sample, the summary and `backend-php/data/seed_records.csv` |
| `load_data.py` | Helper to load the CSV with column names |

## Data dictionary

| # | Column | Type | Unit / range | Description |
|---|---|---|---|---|
| 1 | Elevation | int | m (1859–3858) | Elevation above sea level |
| 2 | Aspect | int | degrees azimuth (0–360) | Compass direction the slope faces |
| 3 | Slope | int | degrees (0–66) | Slope steepness |
| 4 | Horizontal_Distance_To_Hydrology | int | m (0–1397) | Horizontal distance to nearest surface water |
| 5 | Vertical_Distance_To_Hydrology | int | m (−173–601) | Vertical distance to nearest surface water |
| 6 | Horizontal_Distance_To_Roadways | int | m (0–7117) | Distance to nearest roadway |
| 7 | Hillshade_9am | int | index 0–255 | Hillshade at 9 am, summer solstice |
| 8 | Hillshade_Noon | int | index 0–255 | Hillshade at noon, summer solstice |
| 9 | Hillshade_3pm | int | index 0–255 | Hillshade at 3 pm, summer solstice |
| 10 | Horizontal_Distance_To_Fire_Points | int | m (0–7173) | Distance to nearest wildfire ignition point |
| 11–14 | Wilderness_Area_1..4 | binary | one-hot (exactly one = 1) | 1 Rawah · 2 Neota · 3 Comanche Peak · 4 Cache la Poudre |
| 15–54 | Soil_Type_1..40 | binary | one-hot (exactly one = 1) | USFS ELU soil family (see `covtype.info`) |
| 55 | Cover_Type | int | 1–7 | 1 Spruce/Fir · 2 Lodgepole Pine · 3 Ponderosa Pine · 4 Cottonwood/Willow · 5 Aspen · 6 Douglas-fir · 7 Krummholz |

## Reproduce

```bash
python dataset/download_data.py      # optional: re-download from UCI (raw/ already contains the .gz)
python dataset/preprocess.py         # validation + sample + PHP catalog seed
python research/train_eval.py        # baselines, ablation, figures, production model
```
