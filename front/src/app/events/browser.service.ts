import { DOCUMENT, inject, Injectable } from '@angular/core';

/** Les effets de bord du navigateur, isolés pour pouvoir les remplacer dans les tests. */
@Injectable({ providedIn: 'root' })
export class BrowserService {
  private readonly document = inject(DOCUMENT);

  redirect(url: string): void {
    this.document.location.assign(url);
  }

  saveFile(content: Blob, filename: string): void {
    const url = URL.createObjectURL(content);
    const link = this.document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
  }
}
