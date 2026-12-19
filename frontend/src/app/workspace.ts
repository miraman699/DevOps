import { ChangeDetectorRef, Component, EventEmitter, OnInit, Output, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { HistoryItem, PredictionService, RecordDetail, RecordSummary, User } from './prediction.service';

export const COVER_NAMES: Record<number, string> = {
  1: 'Spruce/Fir', 2: 'Lodgepole Pine', 3: 'Ponderosa Pine', 4: 'Cottonwood/Willow',
  5: 'Aspen', 6: 'Douglas-fir', 7: 'Krummholz'
};

/** Account (register/login), record catalog and submitted-result history, all served by the PHP API. */
@Component({
  selector: 'app-workspace',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './workspace.html',
  styleUrl: './workspace.css'
})
export class Workspace implements OnInit {
  @Output() recordSelected = new EventEmitter<RecordDetail>();
  @Output() userChanged = new EventEmitter<User | null>();

  private api = inject(PredictionService);
  private cdr = inject(ChangeDetectorRef);
  readonly coverNames = COVER_NAMES;
  readonly coverIds = [1, 2, 3, 4, 5, 6, 7];

  mode: 'login' | 'register' = 'login';
  name = '';
  email = '';
  password = '';
  authError = '';
  user: User | null = null;

  records: RecordSummary[] = [];
  page = 1;
  total = 0;
  readonly limit = 8;
  coverFilter: number | null = null;
  catalogError = '';

  history: HistoryItem[] = [];

  ngOnInit() {
    if (this.api.token) {
      this.api.me().subscribe({
        next: res => this.setUser(res.user),
        error: () => this.api.logout()
      });
    }
    this.loadRecords();
  }

  get pages(): number {
    return Math.max(1, Math.ceil(this.total / this.limit));
  }

  get accuracy(): string {
    const judged = this.history.filter(h => h.correct !== null);
    if (!judged.length) return '—';
    return `${Math.round((judged.filter(h => h.correct).length / judged.length) * 100)}%`;
  }

  submitAuth() {
    this.authError = '';
    const req = this.mode === 'register'
      ? this.api.register(this.name, this.email, this.password)
      : this.api.login(this.email, this.password);
    req.subscribe({
      next: res => {
        this.password = '';
        this.setUser(res.user);
      },
      error: err => {
        this.authError = err.error?.error || 'Authentication failed';
        this.cdr.markForCheck();
      }
    });
  }

  logout() {
    this.api.logout();
    this.user = null;
    this.history = [];
    this.userChanged.emit(null);
  }

  loadRecords(page = this.page) {
    this.page = page;
    this.api.records(page, this.limit, this.coverFilter).subscribe({
      next: res => {
        this.records = res.data;
        this.total = res.total;
        this.catalogError = '';
        this.cdr.markForCheck();
      },
      error: () => {
        this.catalogError = 'PHP API unreachable — start the stack with docker compose up -d --build';
        this.cdr.markForCheck();
      }
    });
  }

  filter(cover: number | null) {
    this.coverFilter = cover;
    this.loadRecords(1);
  }

  select(rec: RecordSummary) {
    this.api.record(rec.id).subscribe(detail => this.recordSelected.emit(detail));
  }

  refreshHistory() {
    if (!this.user) return;
    this.api.history().subscribe(res => {
      this.history = res.data;
      this.cdr.markForCheck();
    });
  }

  private setUser(user: User) {
    this.user = user;
    this.userChanged.emit(user);
    this.refreshHistory();
    this.cdr.markForCheck();
  }
}
