import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';

/** Page réservée aux bénévoles contrôleurs et aux administrateurs. À placer après authGuard. */
export const scannerGuard: CanActivateFn = () =>
  inject(AuthService).canScan() || inject(Router).createUrlTree(['/events']);
