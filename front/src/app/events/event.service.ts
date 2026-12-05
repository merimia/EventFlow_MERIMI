import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

export type RegistrationStatus = 'pending_payment' | 'confirmed' | 'paid' | 'cancelled';

/** Forme d'un Event renvoyé par l'API (voir api/src/Entity/Event.php). */
export interface EventItem {
  id: number;
  title: string;
  description?: string | null;
  startsAt: string;
  location: string;
  capacity: number;
  priceCents: number;
  remainingPlaces: number;
  /** Absents (ou null) si le membre connecté n'est pas inscrit. */
  myRegistrationId?: number | null;
  myRegistrationStatus?: RegistrationStatus | null;
  myCheckoutUrl?: string | null;
}

export interface Registration {
  id: number;
  eventId: number;
  status: RegistrationStatus;
  checkoutUrl: string | null;
}

/** Collection au format JSON-LD / Hydra renvoyée par API Platform. */
interface HydraCollection<T> {
  member: T[];
  totalItems: number;
}

@Injectable({ providedIn: 'root' })
export class EventService {
  private readonly http = inject(HttpClient);

  list(): Observable<EventItem[]> {
    return this.http
      .get<HydraCollection<EventItem>>('/api/events')
      .pipe(map((collection) => collection.member));
  }

  register(eventId: number): Observable<Registration> {
    return this.http.post<Registration>(
      '/api/registrations',
      { eventId },
      { headers: { 'Content-Type': 'application/ld+json' } },
    );
  }

  cancel(registrationId: number): Observable<void> {
    return this.http.delete<void>(`/api/registrations/${registrationId}`);
  }

  downloadTicket(registrationId: number): Observable<Blob> {
    return this.http.get(`/api/registrations/${registrationId}/ticket`, { responseType: 'blob' });
  }
}
