import { ChangeDetectorRef, Component, OnInit, ViewChild, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import {
  FEATURES,
  CONTINUOUS_FEATURES,
  WILDERNESS_FEATURES,
  SOIL_FEATURES,
  WILDERNESS_NAMES,
  SOIL_DESCRIPTIONS,
  PRESET_PROFILES,
  PresetProfile
} from './feature-schema';
import {
  PredictionService,
  PredictionResponse,
  HealthResponse,
  RecordDetail,
  SubmissionResponse,
  User
} from './prediction.service';
import { Workspace, COVER_NAMES } from './workspace';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, FormsModule, Workspace],
  templateUrl: './app.html',
  styleUrl: './app.css'
})
export class App implements OnInit {
  readonly fields = FEATURES;
  readonly continuousFields = CONTINUOUS_FEATURES;
  readonly wildernessFields = WILDERNESS_FEATURES;
  readonly soilFields = SOIL_FEATURES;
  readonly wildernessNames = WILDERNESS_NAMES;
  readonly soilDescriptions = SOIL_DESCRIPTIONS;
  readonly presets = PRESET_PROFILES;

  readonly coverNames = COVER_NAMES;
  readonly deployedStatic = typeof window !== 'undefined'
    ? window.location.hostname.endsWith('github.io')
    : false;

  @ViewChild(Workspace) workspace?: Workspace;
  user: User | null = null;
  recordId: number | null = null;
  submission: SubmissionResponse | null = null;

  // Form values (all 54 features)
  values: Record<string, number | null> = {};

  // Form state
  selectedWilderness = 1; // 1 to 4
  selectedSoil = 29; // 1 to 40
  loading = false;
  error = '';
  serverConnected: boolean | null = null;
  serverInfo: HealthResponse | null = null;
  result: PredictionResponse | null = null;
  activePresetName = 'Validation Sample #1';

  private api = inject(PredictionService);
  private cdr = inject(ChangeDetectorRef);

  ngOnInit() {
    this.applyPreset(this.presets[0]);
    if (!this.deployedStatic) {
      this.checkServerHealth();
    }
  }

  checkServerHealth() {
    this.api.checkHealth().subscribe({
      next: res => {
        this.serverConnected = true;
        this.serverInfo = res;
        this.cdr.markForCheck();
      },
      error: () => {
        this.serverConnected = false;
        this.cdr.markForCheck();
      }
    });
  }

  onUserChanged(user: User | null) {
    this.user = user;
  }

  loadRecord(rec: RecordDetail) {
    this.cdr.markForCheck();
    this.activePresetName = `Catalog record #${rec.id}`;
    this.recordId = rec.id;
    this.error = '';
    this.result = null;
    this.submission = null;
    for (const [k, v] of Object.entries(rec.features)) {
      this.values[k] = v;
    }
    this.selectedWilderness = rec.wilderness_area;
    this.selectedSoil = rec.soil_type;
    if (typeof document !== 'undefined') {
      document.querySelector('form.app-layout')?.scrollIntoView?.({ behavior: 'smooth' });
    }
  }

  applyPreset(preset: PresetProfile) {
    this.recordId = null;
    this.submission = null;
    this.activePresetName = preset.name;
    this.error = '';
    this.result = null;

    // Set continuous values
    this.values['Elevation'] = preset.elevation;
    this.values['Aspect'] = preset.aspect;
    this.values['Slope'] = preset.slope;
    this.values['Horizontal_Distance_To_Hydrology'] = preset.hHydro;
    this.values['Vertical_Distance_To_Hydrology'] = preset.vHydro;
    this.values['Horizontal_Distance_To_Roadways'] = preset.roadways;
    this.values['Hillshade_9am'] = preset.shade9;
    this.values['Hillshade_Noon'] = preset.shade12;
    this.values['Hillshade_3pm'] = preset.shade3;
    this.values['Horizontal_Distance_To_Fire_Points'] = preset.fire;

    // Set wilderness
    this.selectedWilderness = preset.wildernessIndex;
    this.syncWildernessAreas();

    // Set soil
    this.selectedSoil = preset.soilIndex;
    this.syncSoilTypes();
  }

  onWildernessChange(index: number) {
    this.selectedWilderness = index;
    this.syncWildernessAreas();
  }

  onSoilChange(index: number) {
    this.selectedSoil = Number(index);
    this.syncSoilTypes();
  }

  private syncWildernessAreas() {
    for (let i = 1; i <= 4; i++) {
      this.values[`Wilderness_Area_${i}`] = i === this.selectedWilderness ? 1 : 0;
    }
  }

  private syncSoilTypes() {
    for (let i = 1; i <= 40; i++) {
      this.values[`Soil_Type_${i}`] = i === this.selectedSoil ? 1 : 0;
    }
  }

  get computedEuclideanWaterDistance(): number {
    const h = Number(this.values['Horizontal_Distance_To_Hydrology'] || 0);
    const v = Number(this.values['Vertical_Distance_To_Hydrology'] || 0);
    return Math.round(Math.sqrt(h * h + v * v));
  }

  get aspectCompassDirection(): string {
    const deg = Number(this.values['Aspect'] || 0);
    const dirs = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
    const idx = Math.round(deg / 45) % 8;
    return `${dirs[idx]} (${deg}°)`;
  }

  getSoilKeys(): number[] {
    return Array.from({ length: 40 }, (_, i) => i + 1);
  }

  submit() {
    this.error = '';
    this.result = null;

    if (this.deployedStatic) {
      this.error = 'Static GitHub Pages demonstration: run the Docker Compose stack for live predictions.';
      return;
    }
    if (!this.user) {
      this.error = 'Please log in or register (Account panel above) to submit predictions.';
      return;
    }

    // Build payload ensuring all 54 features are present
    const payload: Record<string, number> = {};
    for (const field of this.fields) {
      const val = this.values[field.name];
      if (val === null || val === undefined || isNaN(Number(val))) {
        this.error = `Please provide a valid value for ${field.label}`;
        return;
      }
      payload[field.name] = Number(val);
    }

    this.loading = true;
    this.api.predict(payload, this.recordId).subscribe({
      next: res => {
        this.submission = res;
        this.result = res.result;
        this.loading = false;
        this.serverConnected = true;
        this.workspace?.refreshHistory();
        this.cdr.markForCheck();
      },
      error: err => {
        this.loading = false;
        this.serverConnected = err.status !== 0;
        this.error = `Inference API Error (${err.status || 'Offline'}): ${
          [err.error?.error, Array.isArray(err.error?.detail) ? err.error.detail.join('; ') : err.error?.detail]
            .filter(Boolean).join(' — ') || err.message || 'PHP API unreachable'
        }`;
        this.cdr.markForCheck();
      }
    });
  }
}
