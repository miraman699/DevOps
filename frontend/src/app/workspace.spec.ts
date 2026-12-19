import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Workspace } from './workspace';

describe('Workspace', () => {
  let http: HttpTestingController;

  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [Workspace],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    http = TestBed.inject(HttpTestingController);
  });

  it('renders catalog rows returned by the PHP API', async () => {
    const fixture = TestBed.createComponent(Workspace);
    fixture.detectChanges();
    http.expectOne(r => r.url === '/api/records').flush({
      data: [{ id: 42, elevation: 3300, wilderness_area: 3, wilderness_name: 'Comanche Peak', soil_type: 38, cover_type: 7, cover_name: 'Krummholz' }],
      page: 1, limit: 8, total: 1,
    });
    fixture.detectChanges();
    await fixture.whenStable();
    const text = (fixture.nativeElement as HTMLElement).textContent ?? '';
    expect(text).toContain('Krummholz');
    expect(text).toContain('3300 m');
  });

  it('computes agreement accuracy from history', () => {
    const ws = TestBed.createComponent(Workspace).componentInstance;
    ws.history = [
      { id: 1, record_id: 1, predicted_class: 7, class_name: 'Krummholz', confidence: 0.9, true_class: 7, correct: true, created_at: '' },
      { id: 2, record_id: 2, predicted_class: 1, class_name: 'Spruce/Fir', confidence: 0.6, true_class: 2, correct: false, created_at: '' },
    ];
    expect(ws.accuracy).toBe('50%');
  });
});
