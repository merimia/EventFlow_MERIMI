import { CurrencyPipe, DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, DestroyRef, inject, input, OnInit, signal } from '@angular/core';
import { BrowserService } from './browser.service';
import { EventItem, EventService } from './event.service';

@Component({
  selector: 'app-event-list',
  imports: [CurrencyPipe, DatePipe],
  template: `
    <h1>Événements à venir</h1>

    @if (paymentMessage(); as message) {
      <p class="notice" role="status">{{ message }}</p>
    }
    @if (error()) {
      <p class="error" role="alert">{{ error() }}</p>
    }

    @if (events() === null) {
      @if (!error()) {
        <p>Chargement…</p>
      }
    } @else {
      <ul class="cards">
        @for (event of events(); track event.id) {
          <li class="card ticket" [class.past]="isPast(event)">
            <p class="ticket-date" aria-hidden="true">
              <span class="date-day">{{ event.startsAt | date: 'd' }}</span>
              <span class="date-month">{{ event.startsAt | date: 'MMM y' }}</span>
            </p>

            <div class="ticket-info">
              <h2>{{ event.title }}</h2>
              <p>{{ event.startsAt | date: 'EEEE d MMMM, HH:mm' }} · {{ event.location }}</p>
              <p class="muted">
                {{ event.remainingPlaces }} place(s) restante(s) sur {{ event.capacity }}
              </p>
            </div>

            <div class="ticket-side">
              <p class="price">
                @if (event.priceCents > 0) {
                  {{ event.priceCents / 100 | currency: 'EUR' }}
                } @else {
                  Gratuit
                }
              </p>

              @if (isPast(event)) {
                <p class="badge">Terminé</p>
              } @else if (event.myRegistrationId) {
                @if (event.myRegistrationStatus === 'pending_payment') {
                  <p class="badge waiting">En attente de paiement</p>
                  <div class="actions">
                    @if (event.myCheckoutUrl) {
                      <button type="button" (click)="pay(event.myCheckoutUrl)">Payer</button>
                    }
                    <button type="button" [disabled]="busy()" (click)="cancel(event)">
                      Annuler
                    </button>
                  </div>
                } @else {
                  <p class="badge success">Inscrit</p>
                  <div class="actions">
                    <button type="button" (click)="download(event)">Télécharger le billet</button>
                    @if (event.myRegistrationStatus === 'confirmed') {
                      <button type="button" [disabled]="busy()" (click)="cancel(event)">
                        Annuler
                      </button>
                    }
                  </div>
                }
              } @else if (event.remainingPlaces === 0) {
                <p class="badge">Complet</p>
              } @else {
                <button type="button" [disabled]="busy()" (click)="register(event)">
                  S'inscrire
                </button>
              }
            </div>
          </li>
        } @empty {
          <li class="card empty">Aucun événement pour le moment.</li>
        }
      </ul>
    }
  `,
})
export class EventList implements OnInit {
  /** Paramètre « ?payment=success|cancel » posé par Stripe au retour (withComponentInputBinding). */
  readonly payment = input<string>();

  protected readonly events = signal<EventItem[] | null>(null);
  protected readonly error = signal<string | null>(null);
  protected readonly busy = signal(false);

  // Le retour sur cette page ne prouve rien : seul le statut renvoyé par l'API (webhook) fait foi
  protected readonly paymentMessage = computed(() => {
    switch (this.payment()) {
      case 'success':
        return 'Merci ! Votre inscription sera confirmée dès réception du paiement. Le billet arrive par mail.';
      case 'cancel':
        return 'Paiement annulé. Votre place reste réservée un moment : vous pouvez payer ou annuler.';
      default:
        return null;
    }
  });

  private readonly service = inject(EventService);
  private readonly browser = inject(BrowserService);
  private refreshTimers: ReturnType<typeof setTimeout>[] = [];

  constructor() {
    inject(DestroyRef).onDestroy(() => this.refreshTimers.forEach(clearTimeout));
  }

  ngOnInit(): void {
    this.load();
    if (this.payment() === 'success') {
      // Le webhook peut arriver quelques secondes après le navigateur
      this.refreshTimers = [3000, 8000].map((delay) => setTimeout(() => this.load(), delay));
    }
  }

  protected isPast(event: EventItem): boolean {
    return new Date(event.startsAt).getTime() <= Date.now();
  }

  protected register(event: EventItem): void {
    this.start();
    this.service.register(event.id).subscribe({
      next: (registration) => {
        if (registration.checkoutUrl) {
          this.browser.redirect(registration.checkoutUrl);
        } else {
          this.done();
        }
      },
      error: (err: HttpErrorResponse) => this.fail(err),
    });
  }

  protected cancel(event: EventItem): void {
    this.start();
    this.service.cancel(event.myRegistrationId!).subscribe({
      next: () => this.done(),
      error: (err: HttpErrorResponse) => this.fail(err),
    });
  }

  protected pay(url: string): void {
    this.browser.redirect(url);
  }

  protected download(event: EventItem): void {
    this.error.set(null);
    this.service.downloadTicket(event.myRegistrationId!).subscribe({
      next: (pdf) => this.browser.saveFile(pdf, `billet-${event.myRegistrationId}.pdf`),
      error: () => this.error.set('Impossible de télécharger le billet. Réessayez plus tard.'),
    });
  }

  private start(): void {
    this.busy.set(true);
    this.error.set(null);
  }

  private done(): void {
    this.busy.set(false);
    this.load();
  }

  private fail(err: HttpErrorResponse): void {
    this.busy.set(false);
    this.error.set(err.error?.detail ?? "L'opération a échoué. Réessayez plus tard.");
    // La jauge a pu changer entre-temps
    this.load(true);
  }

  private load(keepError = false): void {
    this.service.list().subscribe({
      next: (events) => {
        this.events.set(events);
        if (!keepError) {
          this.error.set(null);
        }
      },
      error: () =>
        this.error.set("Impossible de charger les événements. L'API est-elle démarrée ?"),
    });
  }
}
