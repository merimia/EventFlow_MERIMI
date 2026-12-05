import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';

/** Réponse de POST /api/tickets/scan (voir api/src/Controller/TicketScanController.php). */
export interface ScanResult {
  result: 'valid' | 'already_used' | 'unknown';
  firstScanAt?: string;
  eventTitle?: string;
  holderEmail?: string;
}

@Injectable({ providedIn: 'root' })
export class ScanService {
  private readonly http = inject(HttpClient);

  validate(code: string): Observable<ScanResult> {
    return this.http.post<ScanResult>('/api/tickets/scan', { code });
  }
}
