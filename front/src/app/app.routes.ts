import { Routes } from '@angular/router';
import { authGuard } from './core/auth.guard';
import { scannerGuard } from './core/scanner.guard';
import { EventList } from './events/event-list';
import { Login } from './login/login';

export const routes: Routes = [
  { path: 'login', component: Login, title: 'Connexion · EventFlow' },
  {
    path: 'events',
    component: EventList,
    canActivate: [authGuard],
    title: 'Événements · EventFlow',
  },
  {
    path: 'control',
    // Chargée à la demande : le décodeur de QR code n'alourdit pas l'application des membres
    loadComponent: () => import('./control/control-page').then((m) => m.ControlPage),
    canActivate: [authGuard, scannerGuard],
    title: 'Contrôle · EventFlow',
  },
  { path: '', pathMatch: 'full', redirectTo: 'events' },
  { path: '**', redirectTo: 'events' },
];
