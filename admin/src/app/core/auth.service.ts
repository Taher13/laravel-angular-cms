import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpContext, HttpContextToken } from '@angular/common/http';
import { Observable, finalize, map, shareReplay, tap } from 'rxjs';

import { environment } from '../../environments/environment';
import { ActionEnvelope } from './api.types';
import { TokenStorageService } from './token-storage.service';

/** Requests flagged with this skip the interceptor's refresh/redirect handling. */
export const SKIP_AUTH_HANDLING = new HttpContextToken<boolean>(() => false);

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly tokens = inject(TokenStorageService);
  private refreshInFlight$: Observable<string> | null = null;

  login(email: string, password: string): Observable<string> {
    return this.http
      .post<ActionEnvelope<{ token: string }>>(
        `${environment.apiBaseUrl}/auth/login`,
        { email, password },
        { context: new HttpContext().set(SKIP_AUTH_HANDLING, true) },
      )
      .pipe(
        map((res) => res.result.token),
        tap((token) => this.tokens.set(token)),
      );
  }

  logout(): Observable<unknown> {
    return this.http
      .post(`${environment.apiBaseUrl}/auth/logout`, {}, { context: new HttpContext().set(SKIP_AUTH_HANDLING, true) })
      .pipe(finalize(() => this.tokens.clear()));
  }

  /** Single shared refresh so concurrent 401s trigger only one refresh call. */
  refresh(): Observable<string> {
    if (!this.refreshInFlight$) {
      this.refreshInFlight$ = this.http
        .post<ActionEnvelope<{ token: string }>>(
          `${environment.apiBaseUrl}/auth/refresh-token`,
          {},
          { context: new HttpContext().set(SKIP_AUTH_HANDLING, true) },
        )
        .pipe(
          map((res) => res.result.token),
          tap((token) => this.tokens.set(token)),
          finalize(() => (this.refreshInFlight$ = null)),
          shareReplay(1),
        );
    }
    return this.refreshInFlight$;
  }

  getToken(): string | null {
    return this.tokens.get();
  }

  isAuthenticated(): boolean {
    return !!this.tokens.get();
  }

  clearToken(): void {
    this.tokens.clear();
  }
}
