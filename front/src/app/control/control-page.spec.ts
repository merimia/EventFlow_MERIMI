import { registerLocaleData } from '@angular/common';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import localeFr from '@angular/common/locales/fr';
import { LOCALE_ID } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ControlPage } from './control-page';
import { QrCamera } from './qr-camera.service';

registerLocaleData(localeFr);

describe('ControlPage', () => {
  let fixture: ComponentFixture<ControlPage>;
  let http: HttpTestingController;
  let page: HTMLElement;
  let showQrCode: (code: string) => void;

  beforeEach(async () => {
    // Fausse caméra : le test « montre » lui-même les QR codes
    const camera: Pick<QrCamera, 'start'> = {
      start: (_video, onCode) => {
        showQrCode = onCode;
        return Promise.resolve(() => undefined);
      },
    };
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: QrCamera, useValue: camera },
        { provide: LOCALE_ID, useValue: 'fr-FR' },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ControlPage);
    page = fixture.nativeElement as HTMLElement;
    await fixture.whenStable();
    page.querySelector('button')!.click();
    await fixture.whenStable();
  });

  afterEach(() => http.verify());

  it("n'envoie qu'une vérification tant que le même QR code reste visible", async () => {
    showQrCode('abc');
    showQrCode('abc');

    http.expectOne('/api/tickets/scan').flush({ result: 'valid', eventTitle: 'Atelier' });
    await fixture.whenStable();
    showQrCode('abc');

    expect(page.textContent).toContain('Billet valide');
  });

  it('signale un billet déjà utilisé avec la date du premier passage', async () => {
    showQrCode('abc');
    http
      .expectOne('/api/tickets/scan')
      .flush({ result: 'already_used', firstScanAt: '2030-03-05T18:30:00+00:00' });
    await fixture.whenStable();

    expect(page.textContent).toContain('Déjà utilisé');
    expect(page.textContent).toContain('5 mars');
  });

  it("ne présente jamais comme valide un billet que le serveur n'a pas vérifié", async () => {
    showQrCode('abc');
    http.expectOne('/api/tickets/scan').error(new ProgressEvent('error'));
    await fixture.whenStable();

    expect(page.textContent).toContain('NON vérifié');
    expect(page.textContent).not.toContain('Billet valide');
  });
});
