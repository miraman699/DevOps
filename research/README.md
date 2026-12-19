# Research — CFA-ExtraTrees

* `train_eval.py` — single entry point reproducing every number/figure in the paper
  (LDA, ANN 54-120-7, Random Forest, Extra Trees, + CFA ablations; 3 seeds; McNemar tests)
  and exporting the production pipeline to `ml-service/models/model_bundle.joblib`.
* `results/metrics.json`, `results/results_table.csv` — raw results of the last run.
* `Forest_Cover_Type_Advanced_Benchmark.ipynb` (+ `create_advanced_notebook.py`) — semester EDA notebook.
* `legacy_prepare_pipeline.py` — earlier v1 RandomForest pipeline (kept for history).
* The feature-engineering layer lives in `ml-service/covertype_features.py` so training and serving share code.

```bash
pip install -r ml-service/requirements.txt matplotlib
python research/train_eval.py          # full run (~3 min on a laptop)
python research/train_eval.py --quick  # 1 seed / fewer trees
```
