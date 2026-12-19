# 🌲 Forest Cover Type Intelligence — End-to-End DevOps & Reproducible Research Platform

[![Backend CI (PHP)](https://github.com/miraman699/DevOps/actions/workflows/backend-ci.yml/badge.svg)](https://github.com/miraman699/DevOps/actions/workflows/backend-ci.yml)
[![Frontend CI (Angular)](https://github.com/miraman699/DevOps/actions/workflows/frontend-ci.yml/badge.svg)](https://github.com/miraman699/DevOps/actions/workflows/frontend-ci.yml)
[![Integration & E2E Quality Gate](https://github.com/miraman699/DevOps/actions/workflows/integration-e2e.yml/badge.svg)](https://github.com/miraman699/DevOps/actions/workflows/integration-e2e.yml)
[![ML Service CI](https://github.com/miraman699/DevOps/actions/workflows/ml-service-ci.yml/badge.svg)](https://github.com/miraman699/DevOps/actions/workflows/ml-service-ci.yml)

> **Author:** Aman Mir (`233002@students.au.edu.pk`) — BSSE Semester VII, Department of Creative Technologies  
> **Course:** DevOps Lab — End-to-End Multi-Technology DevOps & Reproducible Research Capstone (Fall 2026)  
> **Repository:** https://github.com/miraman699/DevOps  
> **Manuscript (PDF):** [`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf) · LaTeX source: [`paper/main.tex`](paper/main.tex)  
> **Live AWS deployment:** `http://<EC2-PUBLIC-IP>/` — see [§5](#5-aws-ec2--ansible-proof-of-work)

**Stack:** Angular 22 (TypeScript) → **PHP 8.3 REST API** (Composer · PHPUnit · PHPStan) → Python 3.12 Flask ML microservice · Docker Compose · GitHub Actions (3 + 1 pipelines) · AWS EC2 · Ansible · LaTeX (IEEEtran)

---

## Table of contents
1. [Research contribution & dataset](#1-research-contribution--dataset)
2. [Multi-technology architecture](#2-multi-technology-architecture)
3. [Local & Docker Compose guide](#3-local--docker-compose-guide)
4. [Decoupled & combined CI/CD evidence](#4-decoupled--combined-cicd-evidence)
5. [AWS EC2 & Ansible proof-of-work](#5-aws-ec2--ansible-proof-of-work)
6. [Research manuscript & citation](#6-research-manuscript--citation)
7. [Repository layout](#7-repository-layout)

---

## 1. Research contribution & dataset

**Title:** *Cartographic Feature Augmentation for Extremely Randomized Trees in Forest Cover Type Mapping: A Reproducible, Containerized Multi-Technology Deployment*

**Problem statement.** Predict the dominant tree species of a 30 m × 30 m forest cell using **only cartographic variables** (DEM-derived topography, distances to water/roads/fire points, hillshade, wilderness area and soil type), under the **data-scarce protocol** of the original study: 11,340 training cells, 565,892 test cells.

**Baseline paper.** J. A. Blackard and D. J. Dean, "Comparative accuracies of artificial neural networks and discriminant analysis in predicting forest cover types from cartographic variables," *Computers and Electronics in Agriculture*, 24(3):131–151, 1999. doi:10.1016/S0168-1699(99)00046-0 — reported **ANN 70.58 %**, **discriminant analysis 58.38 %**.

**Novel contribution — CFA-ExtraTrees.** A *Cartographic Feature Augmentation* (CFA) layer ([`ml-service/covertype_features.py`](ml-service/covertype_features.py)) that adds 16 physically-motivated features: 3-D Euclidean water distance, elevation of the nearest water surface, pairwise water/road/fire distance sums and differences, circular aspect (sin/cos), hillshade mean and range, slope-to-water, and compacted soil/wilderness indices. It is fitted inside a scikit-learn pipeline with Extremely Randomized Trees, so training and serving share the exact same transformation.

**Dataset.** UCI Covertype — 581,012 cells, 54 inputs, 7 classes, no missing values ([`dataset/`](dataset/README.md): full official `covtype.data.gz`, data dictionary, preprocessing scripts, stratified sample).

**Empirical evaluation** (Blackard–Dean split, mean ± std over 3 seeds, reproduced by `python research/train_eval.py`):

| Model | Val acc. | **Test acc.** (565,892 cells) | Macro-F1 | Cohen's κ |
|---|---|---|---|---|
| LDA (baseline) | 65.37 % | **58.38 %** (= paper, exact reproduction) | 43.73 % | 0.400 |
| ANN 54-120-7 (baseline) | 79.37 ± 0.64 % | **67.39 ± 0.51 %** (paper: 70.58 %) | 53.87 % | 0.514 |
| Random Forest | 85.13 ± 0.17 % | **73.40 ± 0.02 %** | 61.04 % | 0.598 |
| Extra Trees | 85.24 ± 0.09 % | **73.90 ± 0.01 %** | 61.55 % | 0.604 |
| Random Forest + CFA | 87.43 ± 0.14 % | **75.81 ± 0.02 %** | 64.67 % | 0.631 |
| **CFA-ExtraTrees (proposed)** | **88.99 ± 0.05 %** | **78.51 ± 0.06 %** | **67.43 %** | **0.669** |

* CFA adds **+4.61 pts** to Extra Trees and **+2.41 pts** to Random Forest (ablation).
* McNemar test vs. Random Forest: 41,605 vs 12,552 discordant cells, χ² = 15,585, p < 10⁻³⁰⁰.
* Raw metrics: [`research/results/metrics.json`](research/results/metrics.json) · Figures: [`paper/figures/`](paper/figures/)

<p align="center"><img src="paper/figures/accuracy_comparison.png" width="80%" alt="Accuracy comparison"></p>

---

## 2. Multi-technology architecture

```
                         ┌──────────────── Docker bridge network: covertype-net ────────────────┐
 Browser ──HTTP :80──►   │  frontend  (Angular 22 + Nginx 1.27)                                  │
                         │     • serves SPA + runtime env.js                                     │
                         │     • reverse-proxies /api/* ─────────────┐                           │
 Browser ──HTTP :8080──► │                                           ▼                           │
  (CORS mode)            │  backend-php  (PHP 8.3 + Apache, Composer)                            │
                         │     • /api/auth/register|login|me  (password_hash, bearer tokens)     │
                         │     • /api/records, /api/records/{id}  (210-plot catalog)             │
                         │     • /api/predict → validate 54 features → call ML → store result    │
                         │     • /api/predictions[/{id}], /api/health, /api/stats                │
                         │     • CORS from CORS_ALLOWED_ORIGINS · SQLite (volume php-data)       │
                         │                                           │ HTTP :5000 (internal only)│
                         │                                           ▼                           │
                         │  ml-service  (Python 3.12, Flask + Gunicorn)                          │
                         │     • /health, /model-info, /predict → CFA-ExtraTrees pipeline        │
                         └───────────────────────────────────────────────────────────────────────┘
```

**Communication.** The Angular app calls `/api/*` on its own origin; Nginx proxies those calls to `backend-php:80`. Alternatively, set `API_BASE_URL=http://<host>:8080` and the browser calls PHP directly, with CORS enforced by PHP. PHP is the only tier that talks to the ML service: it validates input (numeric ranges, exactly one wilderness flag and one soil flag), forwards the 54-feature vector to `ml-service:5000/predict` over the Docker network, and persists the prediction together with the record's ground truth.

| REST endpoint (PHP) | Auth | Purpose |
|---|---|---|
| `GET /api/health` | – | PHP status + ML service status/model |
| `POST /api/auth/register` · `POST /api/auth/login` · `GET /api/auth/me` | – / – / Bearer | User & session workflow |
| `GET /api/records?page=&limit=&cover_type=` · `GET /api/records/{id}` | – | Record catalog listing & detail |
| `POST /api/predict` `{record_id?, features{54}}` | Bearer | Research inference + result submission |
| `GET /api/predictions` · `GET /api/predictions/{id}` | Bearer | Verify submitted results |
| `GET /api/features` · `GET /api/stats` | – | Schema / counters |

---

## 3. Local & Docker Compose guide

### Prerequisites
Docker Desktop / Docker Engine 24+ with the Compose plugin. For development without Docker: PHP 8.2+ & Composer 2, Node 24, Python 3.12.

### One command (recommended)
```bash
git clone https://github.com/miraman699/DevOps.git && cd DevOps
cp .env.example .env            # all runtime config lives here (ports, CORS, ML URL, tags…)
docker compose up -d --build    # builds & starts ml-service → backend-php → frontend (health-gated)
docker compose ps
```
* UI: http://localhost/ · PHP API: http://localhost:8080/api/health
* Run the E2E suite: `python e2e/test_e2e.py` · latency benchmark: `python e2e/benchmark.py`
* Stop: `docker compose down` (add `-v` to wipe the SQLite volume)

Images are tagged semantically (`covertype/<service>:v1.0.0`; CI also pushes `:v1.0.0` and `:latest` to GHCR). Change `IMAGE_TAG` in `.env` to release a new version.

### Environment variables (`.env.example`)
| Variable | Default | Used by |
|---|---|---|
| `IMAGE_REGISTRY`, `IMAGE_TAG` | `covertype`, `v1.0.0` | compose image names/tags |
| `FRONTEND_PORT`, `BACKEND_PORT` | `80`, `8080` | published host ports |
| `API_BASE_URL` | *(empty = same origin)* | Angular runtime `env.js` |
| `ML_SERVICE_URL` | `http://ml-service:5000` | PHP → ML |
| `CORS_ALLOWED_ORIGINS` | `http://localhost,http://localhost:4200` | PHP CORS |
| `DB_PATH`, `TOKEN_TTL_SECONDS` | `/var/www/html/var/app.sqlite`, `86400` | PHP |
| `MODEL_PATH` | `/app/models/model_bundle.joblib` | ML service |

### Running tiers individually (development)
```bash
# ML service
cd ml-service && pip install -r requirements-dev.txt && pytest -q && python app.py        # :5000
# PHP API
cd backend-php && composer install && composer lint && composer stan && composer test
ML_SERVICE_URL=http://127.0.0.1:5000 php -S 127.0.0.1:8080 -t public                          # :8080
# Angular
cd frontend && npm ci && npm run lint && npm test -- --watch=false && npm start                # :4200 (proxies /api → :8080)
# Research
python research/train_eval.py
```

### Docker artefacts
| Service | Dockerfile | Base images (multi-stage) | `.dockerignore` excludes |
|---|---|---|---|
| backend-php | [`backend-php/Dockerfile`](backend-php/Dockerfile) | `composer:2` → `php:8.3-apache` | vendor, tests, var, caches, .env |
| frontend | [`frontend/Dockerfile`](frontend/Dockerfile) | `node:24-alpine` → `nginx:1.27-alpine` | node_modules, dist, .angular, .env |
| ml-service | [`ml-service/Dockerfile`](ml-service/Dockerfile) | `python:3.12-slim` (wheel builder) → `python:3.12-slim`, non-root | venv, \_\_pycache\_\_, tests, .env |

`docker compose ps` (local run, [`docs/evidence/docker_compose_ps.txt`](docs/evidence/docker_compose_ps.txt)):
```
NAME                    IMAGE                          SERVICE       STATUS          PORTS
covertype-backend-php   covertype/backend-php:v1.0.0   backend-php   Up (healthy)    0.0.0.0:8080->80/tcp
covertype-frontend      covertype/frontend:v1.0.0      frontend      Up (healthy)    0.0.0.0:80->80/tcp
covertype-ml-service    covertype/ml-service:v1.0.0    ml-service    Up (healthy)    5000/tcp
```

### UI with live PHP + research responses
| Account & catalog (PHP) | Prediction via PHP → ML, saved with ground truth |
|---|---|
| ![catalog](docs/evidence/ui_account_catalog.jpg) | ![prediction](docs/evidence/ui_prediction_result.jpg) |

---

## 4. Decoupled & combined CI/CD evidence

Branching: `main` (release) ← `develop` (integration) ← `feature/*` (work). The repo is a monorepo with **path-filtered** workflows:

| # | Workflow | Triggers on | Steps |
|---|---|---|---|
| 1 | [`backend-ci.yml`](.github/workflows/backend-ci.yml) | `backend-php/**` only | checkout → setup PHP 8.3 → `composer validate` → `composer install` → `php -l` → **PHPStan L6** → **PHPUnit** (17 tests / 83 assertions, JUnit) → archive tarball + report |
| 2 | [`frontend-ci.yml`](.github/workflows/frontend-ci.yml) | `frontend/**` only | checkout → setup Node 24 → `npm ci` → **ESLint (angular-eslint)** → `tsc --noEmit` → **Vitest** (10 tests) → production build → archive `dist/` |
| 3 | [`integration-e2e.yml`](.github/workflows/integration-e2e.yml) | push/PR on `main`/`develop` | `docker compose up --build --wait` → curl smoke → **25 E2E assertions** ([`e2e/test_e2e.py`](e2e/test_e2e.py)) → **Ansible ×2 (idempotency check)** → *then* `publish-images` (GHCR v1.0.0 + latest) and `deploy-ec2` — both `needs: e2e`, so **any failed assertion blocks deployment** |
| + | [`ml-service-ci.yml`](.github/workflows/ml-service-ci.yml) | `ml-service/**` only | pytest (8 tests) |

**Failure isolation.** Pipelines 1 and 2 have disjoint path filters and jobs. A backend failure produces a red *Backend CI* run only; *Frontend CI* is neither triggered nor marked by it.

**E2E coverage:** UI served · runtime env · PHP health via proxy and direct · ML health through PHP · `X-Backend: php/*` header · CORS preflight allow + unknown-origin deny · register (201) · duplicate (409) · wrong password (401) · login · `/me` · catalog list/filter/detail/404 · predict without token (401) · invalid features (422) · 10 Krummholz predictions stored (201) · 7 probabilities summing to 1 · model = CFA-ExtraTrees · ≥7/10 correct · history list · result retrieval. Local run: **25/25 passed** ([`docs/evidence/e2e_local_output.txt`](docs/evidence/e2e_local_output.txt)). On its first run the E2E gate caught a real bug (Apache stripped the `Authorization` header), which is now fixed in `backend-php/public/.htaccess`.

**Green-check screenshots** (live runs: https://github.com/miraman699/DevOps/actions):

| Pipeline 1 — Backend CI (PHP) ✅ | Pipeline 2 — Frontend CI (Angular) ✅ |
|---|---|
| ![backend-ci](docs/evidence/ci_backend_green.jpg) | ![frontend-ci](docs/evidence/ci_frontend_green.jpg) |
| **Pipeline 3 — Integration & E2E gate on `main`** ✅ (E2E → GHCR publish → EC2 deploy) | **Pipeline 3 on `develop`** ✅ (publish/deploy correctly skipped off `main`) |
| ![integration-e2e main](docs/evidence/ci_integration_e2e_main_green.jpg) | ![integration-e2e develop](docs/evidence/ci_integration_e2e_develop_green.jpg) |
| **ML Service CI** ✅ | **All workflow runs** |
| ![ml-service-ci](docs/evidence/ci_ml_service_green.jpg) | ![all](docs/evidence/ci_all_workflows.jpg) |

**The gate blocking deployment, seen live.** The first `main` run of the integration workflow was red: GHCR denied `backend-php:latest` because the new package wasn't linked to the repo yet. The fix (an `org.opencontainers.image.source` label plus push retries) went green on the next run. Published images: `ghcr.io/miraman699/covertype/{ml-service,backend-php,frontend}:v1.0.0` and `:latest`. The `deploy-ec2` job succeeds without deploying until the `EC2_HOST`/`EC2_SSH_KEY` secrets are set.

---

## 5. AWS EC2 & Ansible proof-of-work

### EC2 specification
| Item | Value |
|---|---|
| AMI | Ubuntu Server 24.04 LTS (x86_64) |
| Instance type | `t3.small` (2 vCPU, 2 GiB RAM) + 2 GiB swap created by bootstrap |
| Storage | 20 GB gp3 |
| Access | SSH key pair (ed25519), IMDSv2 required |
| Software | Docker Engine + Compose plugin, Ansible core + `community.docker` (installed by [`infra/aws/ec2-bootstrap.sh`](infra/aws/ec2-bootstrap.sh)) |

### Security Group inbound rules (least privilege) — [`infra/aws/security-group-rules.md`](infra/aws/security-group-rules.md)
| Port | Source | Purpose |
|---|---|---|
| 22/tcp | *your IP*/32 | SSH (admin only) |
| 80/tcp | 0.0.0.0/0 | Angular UI + `/api` proxy |
| 443/tcp | 0.0.0.0/0 | HTTPS (reserved for TLS) |
| 8080/tcp | 0.0.0.0/0 | PHP REST API (CORS mode) |
| 5000 | **not exposed** | ML service is internal to the Docker network |

### Deploy (≈ 8 minutes)
1. In the AWS console, **launch an instance**: Ubuntu 24.04, `t3.small`, 20 GB gp3, a new key pair, and a new Security Group with the rules above.
2. *(Optional)* under **Advanced details → User data**, paste [`infra/aws/ec2-bootstrap.sh`](infra/aws/ec2-bootstrap.sh). That deploys everything automatically at boot.
3. Or SSH in and run it yourself:
   ```bash
   ssh -i covertype-key.pem ubuntu@<EC2-PUBLIC-IP>
   curl -fsSL https://raw.githubusercontent.com/miraman699/DevOps/main/infra/aws/ec2-bootstrap.sh | sudo bash
   ```
   The script installs Docker + Compose + Ansible, clones this repo, writes `.env` (adding the public IP to CORS), runs `docker compose up -d --build`, applies the Ansible playbook and runs the E2E suite against the public IP. It saves `~/compose_ps.txt`, `~/ansible_output.txt` and `~/e2e_public.txt`.
4. Open `http://<EC2-PUBLIC-IP>/` (UI) and `http://<EC2-PUBLIC-IP>:8080/api/health` (API).
5. *(Continuous deployment)* add repository secrets `EC2_HOST`, `EC2_USER` (`ubuntu`) and `EC2_SSH_KEY`. Each push to `main` that passes the E2E gate then redeploys automatically.

AWS CLI alternative: `MY_IP=$(curl -s https://checkip.amazonaws.com) ./infra/aws/provision.sh` creates the key pair, Security Group and instance.

**Live deployment record** (fill in after launch):
| Field | Value |
|---|---|
| Public URL | `http://<EC2-PUBLIC-IP>/` |
| API health | `http://<EC2-PUBLIC-IP>:8080/api/health` |
| Screenshots | `docs/evidence/aws_instance.png`, `docs/evidence/aws_security_group.png`, `docs/evidence/aws_live_ui.png` |

### Ansible — install & verify monitoring tools in every container
* Inventory: [`ansible/inventory.ini`](ansible/inventory.ini). It targets `covertype-frontend`, `covertype-backend-php` and `covertype-ml-service` through the `community.docker.docker` connection plugin.
* Playbook: [`ansible/install_monitoring.yml`](ansible/install_monitoring.yml). It detects apk or apt, installs `htop`, `curl` and `net-tools` only when missing, then verifies each binary. It is idempotent and needs no Python inside the containers.
* Run it from the Docker host (EC2): `cd ansible && ansible-playbook -i inventory.ini install_monitoring.yml`. On Windows/macOS, run `./ansible/run.sh` (a containerised control node).

Run 1 → `changed=1` per container · Run 2 → `changed=0` (idempotent). Full logs: [`docs/evidence/ansible_run1.txt`](docs/evidence/ansible_run1.txt), [`docs/evidence/ansible_run2_idempotent.txt`](docs/evidence/ansible_run2_idempotent.txt)
```
TASK [Report installed versions]
ok: [covertype-frontend]    => "covertype-frontend → ['htop 3.3.0', 'curl 8.12.1 (x86_64-alpine-linux-musl) …', 'net-tools 2.10']"
ok: [covertype-backend-php] => "covertype-backend-php → ['htop 3.4.1', 'curl 8.14.1 (x86_64-pc-linux-gnu) …', 'net-tools 2.10']"
ok: [covertype-ml-service]  => "covertype-ml-service → ['htop 3.4.1', 'curl 8.14.1 (x86_64-pc-linux-gnu) …', 'net-tools 2.10']"

PLAY RECAP (second run)
covertype-backend-php : ok=5  changed=0  unreachable=0  failed=0  skipped=2
covertype-frontend    : ok=5  changed=0  unreachable=0  failed=0  skipped=2
covertype-ml-service  : ok=5  changed=0  unreachable=0  failed=0  skipped=2
```

### Runtime metrics (local stack, 100 requests each — `e2e/benchmark.py`)
| Endpoint | p50 | p95 |
|---|---|---|
| `GET /api/health` | 11.7 ms | 25.4 ms |
| `GET /api/records` | 8.2 ms | 22.4 ms |
| `POST /api/predict` (Nginx → PHP → ML → SQLite) | 51.5 ms | 72.5 ms |

---

## 6. Research manuscript & citation

* **Compiled PDF:** [`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf) (6 pages)
* **Source:** [`paper/main.tex`](paper/main.tex) and [`paper/references.bib`](paper/references.bib), with figures in [`paper/figures/`](paper/figures/). It uses the official **IEEEtran journal** class and uploads to Overleaf unchanged. To compile locally: `sh paper/build.sh` (TeX Live 2026 in Docker).
* **Target journal:** *IEEE Journal of Selected Topics in Applied Earth Observations and Remote Sensing (JSTARS)*, IEEE Geoscience and Remote Sensing Society.
* Includes the mandatory section **"System Architecture, DevOps Pipeline & Reproducibility"**.

```bibtex
@article{mir2026cfa,
  author  = {Mir, Aman},
  title   = {Cartographic Feature Augmentation for Extremely Randomized Trees in Forest Cover Type
             Mapping: A Reproducible, Containerized Multi-Technology Deployment},
  journal = {IEEE Journal of Selected Topics in Applied Earth Observations and Remote Sensing},
  note    = {Manuscript in preparation. Code: https://github.com/miraman699/DevOps},
  year    = {2026}
}
```

---

## 7. Repository layout

```
DevOps/
├── backend-php/            # Mandatory PHP 8.3 API — Composer, PHPUnit, PHPStan, Dockerfile, .dockerignore
│   ├── public/             #   front controller (index.php, .htaccess)
│   ├── src/                #   Kernel (routes), Http/ (Request, Response, Router, Cors), Service/, Repository/
│   ├── tests/              #   PHPUnit: API, validator, router (17 tests)
│   └── data/seed_records.csv
├── ml-service/             # Python/Flask inference microservice (CFA-ExtraTrees), Dockerfile, pytest
├── frontend/               # Angular 22 UI — ESLint, Vitest, Dockerfile (Nginx), .dockerignore
├── dataset/                # Full UCI dataset (.gz), data dictionary, preprocessing, stratified sample
├── research/               # Experiment runner, results/metrics.json, semester notebook
├── e2e/                    # Full-stack E2E suite + latency benchmark
├── ansible/                # inventory.ini, install_monitoring.yml, ansible.cfg, containerised control node
├── infra/aws/              # EC2 bootstrap (user-data), AWS CLI provisioning, Security Group rules
├── .github/workflows/      # backend-ci.yml · frontend-ci.yml · integration-e2e.yml · ml-service-ci.yml · pages.yml
├── paper/                  # IEEEtran LaTeX source, figures, Journal_Manuscript.pdf
├── docs/evidence/          # compose ps, E2E, Ansible, benchmark logs, UI screenshots
├── compose.yaml            # Single-command multi-container orchestration
├── .env.example            # Documented environment template (no secrets)
└── README.md
```

## ⚖️ Disclaimer
Research and teaching prototype based on public USFS/USGS data (CC BY 4.0). Predictions are not for operational forestry or regulatory decisions.
