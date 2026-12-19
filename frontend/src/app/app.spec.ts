import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { App } from './app';

describe('App', () => {
  let http: HttpTestingController;

  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    http = TestBed.inject(HttpTestingController);
  });

  it('should create the app', () => {
    const fixture = TestBed.createComponent(App);
    expect(fixture.componentInstance).toBeTruthy();
  });

  it('should render title', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const compiled = fixture.nativeElement as HTMLElement;
    expect(compiled.querySelector('h1')?.textContent).toContain('Forest Cover Type Classification');
  });

  it('applies a preset with exactly one wilderness and one soil flag', () => {
    const app = TestBed.createComponent(App).componentInstance;
    app.applyPreset(app.presets[0]);
    const wild = [1, 2, 3, 4].map(i => app.values[`Wilderness_Area_${i}`]).reduce((a, b) => (a ?? 0) + (b ?? 0), 0);
    const soil = Array.from({ length: 40 }, (_, i) => app.values[`Soil_Type_${i + 1}`]).reduce((a, b) => (a ?? 0) + (b ?? 0), 0);
    expect(wild).toBe(1);
    expect(soil).toBe(1);
  });

  it('requires login before submitting a prediction', () => {
    const app = TestBed.createComponent(App).componentInstance;
    app.applyPreset(app.presets[0]);
    app.submit();
    expect(app.error).toContain('log in');
    http.expectNone('/api/predict');
  });

  it('loads a catalog record into the form', () => {
    const app = TestBed.createComponent(App).componentInstance;
    const features: Record<string, number> = { Elevation: 3333, Wilderness_Area_3: 1, Soil_Type_38: 1 };
    app.loadRecord({ id: 9, elevation: 3333, wilderness_area: 3, wilderness_name: 'Comanche Peak', soil_type: 38,
      cover_type: 7, cover_name: 'Krummholz', features });
    expect(app.recordId).toBe(9);
    expect(app.values['Elevation']).toBe(3333);
    expect(app.selectedSoil).toBe(38);
  });
});
