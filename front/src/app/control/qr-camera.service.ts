import { DOCUMENT, inject, Injectable } from '@angular/core';
import jsQR from 'jsqr';

const INTERVAL_MS = 200;

/**
 * Lit les QR codes depuis la caméra. Le décodage est fait en JavaScript (jsQR) :
 * Safari sur iPhone ne propose pas l'API native BarcodeDetector.
 */
@Injectable({ providedIn: 'root' })
export class QrCamera {
  private readonly document = inject(DOCUMENT);

  /** @returns une fonction qui éteint la caméra */
  async start(video: HTMLVideoElement, onCode: (code: string) => void): Promise<() => void> {
    const devices = this.document.defaultView?.navigator.mediaDevices;
    if (!devices) {
      throw new Error('insecure');
    }

    const stream = await devices.getUserMedia({ video: { facingMode: 'environment' } });
    const release = () => stream.getTracks().forEach((track) => track.stop());

    try {
      video.muted = true;
      video.srcObject = stream;
      await video.play();
    } catch (error) {
      release();
      throw error;
    }

    const canvas = this.document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    const timer = setInterval(() => {
      if (!context || video.videoWidth === 0) {
        return;
      }
      canvas.width = video.videoWidth;
      canvas.height = video.videoHeight;
      context.drawImage(video, 0, 0);
      const image = context.getImageData(0, 0, canvas.width, canvas.height);
      const found = jsQR(image.data, image.width, image.height);
      if (found?.data) {
        onCode(found.data);
      }
    }, INTERVAL_MS);

    return () => {
      clearInterval(timer);
      release();
      video.srcObject = null;
    };
  }
}
