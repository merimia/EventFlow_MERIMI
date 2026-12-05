import { registerLocaleData } from '@angular/common';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import localeFr from '@angular/common/locales/fr';
import { LOCALE_ID } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { EventList } from './event-list';
import { EventItem } from './event.service';

registerLocaleData(localeFr);

function event(overrides: Partial<EventItem>): EventItem {
  return {
    id: 1,
    title: 'Atelier vélo',
    startsAt: '2099-01-01T14:00:00+00:00',
    location: 'Parking',
    capacity: 3,
    priceCents: 0,
    remainingPlaces: 3,
    ...overrides,
  };
}

describe('EventList', () => {
  let fixture: ComponentFixture<EventList>;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: LOCALE_ID, useValue: 'fr-FR' },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(EventList);
  });

  afterEach(() => http.verify());

  async function load(...events: EventItem[]): Promise<HTMLElement> {
    fixture.detectChanges();
    http.expectOne('/api/events').flush({ member: events, totalItems: events.length });
    await fixture.whenStable();
    return fixture.nativeElement as HTMLElement;
  }

  it('affiche « Complet » quand il ne reste aucune place', async () => {
    const page = await load(event({ remainingPlaces: 0 }));

    expect(page.textContent).toContain('Complet');
    expect(page.querySelector('button')).toBeNull();
  });

  it("affiche l'erreur de l'API quand l'inscription est refusée", async () => {
    const page = await load(event({}));

    page.querySelector('button')!.click();
    http
      .expectOne('/api/registrations')
      .flush({ detail: "L'événement est complet." }, { status: 409, statusText: 'Conflict' });
    http.expectOne('/api/events').flush({ member: [event({ remainingPlaces: 0 })], totalItems: 1 });
    await fixture.whenStable();

    expect(page.querySelector('[role="alert"]')?.textContent).toContain("L'événement est complet.");
  });

  it('met la liste à jour après une inscription, sans rechargement', async () => {
    const page = await load(event({}));

    page.querySelector('button')!.click();
    http.expectOne('/api/registrations').flush({ id: 7, status: 'confirmed', checkoutUrl: null });
    http.expectOne('/api/events').flush({
      member: [
        event({ remainingPlaces: 2, myRegistrationId: 7, myRegistrationStatus: 'confirmed' }),
      ],
      totalItems: 1,
    });
    await fixture.whenStable();

    expect(page.textContent).toContain('Inscrit');
    expect(page.textContent).toContain('2 place(s) restante(s)');
  });
});
