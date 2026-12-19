import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Observable, tap } from 'rxjs';

declare global {
  interface Window {
    __env?: { API_BASE_URL?: string };
  }
}

export interface ClassProbability {
  class_id: number;
  label: string;
  probability: number;
}

export interface PredictionResponse {
  prediction: string | number;
  predicted_class?: number;
  class_name?: string;
  confidence?: number;
  task: string;
  model?: string;
  model_version?: string;
  latency_ms?: number;
  probabilities?: number[];
  class_probabilities?: ClassProbability[];
  disclaimer?: string;
}

export interface SubmissionResponse {
  prediction_id: number;
  record_id: number | null;
  true_class: number | null;
  correct: boolean | null;
  result: PredictionResponse;
}

export interface HealthResponse {
  status: string;
  service: string;
  version: string;
  php: string;
  records: number;
  features: number;
  ml_service: { status: string; model?: string; version?: string; error?: string };
}

export interface User {
  id: number;
  name: string;
  email: string;
  created_at: string;
}

export interface AuthResponse {
  user: User;
  token: string;
}

export interface RecordSummary {
  id: number;
  elevation: number;
  wilderness_area: number;
  wilderness_name: string;
  soil_type: number;
  cover_type: number;
  cover_name: string;
}

export interface RecordDetail extends RecordSummary {
  features: Record<string, number>;
}

export interface RecordPage {
  data: RecordSummary[];
  page: number;
  limit: number;
  total: number;
}

export interface HistoryItem {
  id: number;
  record_id: number | null;
  predicted_class: number;
  class_name: string;
  confidence: number;
  true_class: number | null;
  correct: boolean | null;
  created_at: string;
}

const TOKEN_KEY = 'covertype.token';

/** REST client for the PHP backend (backend-php). The PHP API orchestrates the ML microservice. */
@Injectable({ providedIn: 'root' })
export class PredictionService {
  private http = inject(HttpClient);
  readonly baseUrl = (typeof window !== 'undefined' && window.__env?.API_BASE_URL) || '';

  get token(): string | null {
    return typeof localStorage !== 'undefined' ? localStorage.getItem(TOKEN_KEY) : null;
  }

  private set token(value: string | null) {
    if (typeof localStorage === 'undefined') return;
    if (value) localStorage.setItem(TOKEN_KEY, value);
    else localStorage.removeItem(TOKEN_KEY);
  }

  private authHeaders(): HttpHeaders {
    const t = this.token;
    return t ? new HttpHeaders({ Authorization: `Bearer ${t}` }) : new HttpHeaders();
  }

  checkHealth(): Observable<HealthResponse> {
    return this.http.get<HealthResponse>(`${this.baseUrl}/api/health`);
  }

  register(name: string, email: string, password: string): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.baseUrl}/api/auth/register`, { name, email, password })
      .pipe(tap(res => (this.token = res.token)));
  }

  login(email: string, password: string): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.baseUrl}/api/auth/login`, { email, password })
      .pipe(tap(res => (this.token = res.token)));
  }

  me(): Observable<{ user: User }> {
    return this.http.get<{ user: User }>(`${this.baseUrl}/api/auth/me`, { headers: this.authHeaders() });
  }

  logout(): void {
    this.token = null;
  }

  records(page = 1, limit = 10, coverType: number | null = null): Observable<RecordPage> {
    const params: Record<string, string> = { page: String(page), limit: String(limit) };
    if (coverType) params['cover_type'] = String(coverType);
    return this.http.get<RecordPage>(`${this.baseUrl}/api/records`, { params });
  }

  record(id: number): Observable<RecordDetail> {
    return this.http.get<RecordDetail>(`${this.baseUrl}/api/records/${id}`);
  }

  predict(features: Record<string, number>, recordId: number | null = null): Observable<SubmissionResponse> {
    return this.http.post<SubmissionResponse>(
      `${this.baseUrl}/api/predict`,
      { record_id: recordId, features },
      { headers: this.authHeaders() }
    );
  }

  history(): Observable<{ data: HistoryItem[] }> {
    return this.http.get<{ data: HistoryItem[] }>(`${this.baseUrl}/api/predictions`, { headers: this.authHeaders() });
  }
}
