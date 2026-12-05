import { DatePipe } from '@angular/common';
import { Component, DestroyRef, ElementRef, inject, signal, viewChild } from '@angular/core';
import { QrCamera } from './qr-camera.service';
import { ScanResult, ScanService } from './scan.service';

/** Après « Suivant », le même QR code souvent encore devant la caméra est ignoré pendant ce délai. */
const SAME_CODE_PAUSE_MS = 3000;

@Component({
  selector: 'app-control-page',
  imports: [DatePipe],
  template: `
    <div class="control">
      <h1>Contrôle des billets</h1>
      <p class="muted">Placez le QR code du billet devant la caméra.</p>

      <video #video class="viewfinder" playsinline [hidden]="!cameraOn()"></video>

      @if (!cameraOn()) {
        <button type="button" (click)="startCamera()">Ouvrir la caméra</button>
      }
      @if (error(); as message) {
        <p class="error" role="alert">{{ message }}</p>
      }

      <div aria-live="assertive">
        @if (pending()) {
          <p>Vérification…</p>
        }
        @if (result(); as scan) {
          <section class="verdict" [class]="'verdict ' + scan.result">
            @switch (scan.result) {
              @case ('valid') {
                <h2>Billet valide</h2>
              }
              @case ('already_used') {
                <h2>Déjà utilisé</h2>
                <p>Premier passage : {{ scan.firstScanAt | date: 'd MMMM à HH:mm:ss' }}</p>
              }
              @default {
                <h2>Billet inconnu</h2>
              }
            }
            @if (scan.eventTitle) {
              <p>{{ scan.eventTitle }}</p>
              <p>{{ scan.holderEmail }}</p>
            }
            <button type="button" (click)="next()">Suivant</button>
          </section>
        }
      </div>

      <form class="card manual" (submit)="submitManual($event, code)">
        <label for="code">Caméra indisponible ? Saisir le code du billet</label>
        <input #code id="code" autocomplete="off" autocapitalize="none" spellcheck="false" />
        <button type="submit" [disabled]="pending()">Vérifier</button>
      </form>
    </div>
  `,
})
export class ControlPage {
  protected readonly cameraOn = signal(false);
  protected readonly pending = signal(false);
  protected readonly result = signal<ScanResult | null>(null);
  protected readonly error = signal<string | null>(null);

  private readonly video = viewChild.required<ElementRef<HTMLVideoElement>>('video');
  private readonly camera = inject(QrCamera);
  private readonly scans = inject(ScanService);
  private stop: (() => void) | null = null;
  private destroyed = false;
  private lastCode = '';
  private ignoreLastUntil = 0;

  constructor() {
    inject(DestroyRef).onDestroy(() => {
      this.destroyed = true;
      this.stop?.();
    });
  }

  protected async startCamera(): Promise<void> {
    this.error.set(null);
    this.cameraOn.set(true);
    try {
      const stop = await this.camera.start(this.video().nativeElement, (code) => this.seen(code));
      if (this.destroyed) {
        stop();
      } else {
        this.stop = stop;
      }
    } catch (error) {
      this.cameraOn.set(false);
      this.error.set(cameraMessage(error));
    }
  }

  protected submitManual(event: Event, input: HTMLInputElement): void {
    event.preventDefault();
    const code = input.value.trim();
    if (code && !this.pending()) {
      input.value = '';
      this.check(code);
    }
  }

  protected next(): void {
    this.result.set(null);
    this.ignoreLastUntil = Date.now() + SAME_CODE_PAUSE_MS;
  }

  /** Appelé plusieurs fois par seconde tant qu'un QR code est visible. */
  private seen(code: string): void {
    if (this.pending() || this.result()) {
      return;
    }
    if (code === this.lastCode && Date.now() < this.ignoreLastUntil) {
      return;
    }
    this.check(code);
  }

  private check(code: string): void {
    this.lastCode = code;
    this.pending.set(true);
    this.result.set(null);
    this.error.set(null);
    this.scans.validate(code).subscribe({
      next: (result) => {
        this.pending.set(false);
        this.result.set(result);
      },
      error: () => {
        this.pending.set(false);
        // Laisse un peu de temps avant de retenter automatiquement le même code
        this.ignoreLastUntil = Date.now() + SAME_CODE_PAUSE_MS;
        this.error.set('Billet NON vérifié : réseau ou serveur indisponible. Réessayez.');
      },
    });
  }
}

function cameraMessage(error: unknown): string {
  if (error instanceof Error && error.message === 'insecure') {
    return 'La caméra exige une adresse en https:// (ou localhost).';
  }
  if (error instanceof Error && error.name === 'NotAllowedError') {
    return 'Accès à la caméra refusé. Autorisez-le dans les réglages du navigateur, puis réessayez.';
  }
  return "Impossible d'ouvrir la caméra.";
}
