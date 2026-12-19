import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { PredictionService } from './prediction.service';

describe('PredictionService (PHP API client)', () => {
  let service: PredictionService;
  let http: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(PredictionService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('stores the token on login and sends it as a Bearer header', () => {
    service.login('a@b.com', 'password1').subscribe();
    const login = http.expectOne('/api/auth/login');
    expect(login.request.method).toBe('POST');
    login.flush({ user: { id: 1, name: 'A', email: 'a@b.com', created_at: '' }, token: 'tok123' });
    expect(service.token).toBe('tok123');

    service.predict({ Elevation: 3000 }, 5).subscribe();
    const predict = http.expectOne('/api/predict');
    expect(predict.request.headers.get('Authorization')).toBe('Bearer tok123');
    expect(predict.request.body).toEqual({ record_id: 5, features: { Elevation: 3000 } });
    predict.flush({});
  });

  it('builds catalog query parameters', () => {
    service.records(2, 8, 7).subscribe();
    const req = http.expectOne(r => r.url === '/api/records');
    expect(req.request.params.get('page')).toBe('2');
    expect(req.request.params.get('cover_type')).toBe('7');
    req.flush({ data: [], page: 2, limit: 8, total: 0 });
  });

  it('clears the token on logout', () => {
    localStorage.setItem('covertype.token', 'x');
    service.logout();
    expect(service.token).toBeNull();
  });
});
