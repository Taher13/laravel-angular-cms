import { HttpErrorResponse, HttpInterceptorFn, HttpRequest } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, switchMap, throwError } from 'rxjs';

import { environment } from '../../environments/environment';
import { JwtErrorEnvelope } from './api.types';
import { AuthService, SKIP_AUTH_HANDLING } from './auth.service';

const withToken = (req: HttpRequest<unknown>, token: string | null) =>
  token ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req;

export const authInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(environment.apiBaseUrl)) {
    return next(req);
  }

  const auth = inject(AuthService);
  const router = inject(Router);

  const signOut = () => {
    auth.clearToken();
    router.navigate(['/login']);
  };

  const authReq = withToken(req, auth.getToken());
  if (req.context.get(SKIP_AUTH_HANDLING)) {
    return next(authReq);
  }

  return next(authReq).pipe(
    catchError((err: unknown) => {
      if (!(err instanceof HttpErrorResponse)) {
        return throwError(() => err);
      }
      const message = (err.error as JwtErrorEnvelope | null)?.message;

      if (message === 'token_invalid') {
        signOut();
        return throwError(() => err);
      }

      if (err.status === 401 && message === 'token_expired') {
        return auth.refresh().pipe(
          catchError((refreshErr) => {
            signOut();
            return throwError(() => refreshErr);
          }),
          switchMap((token) => next(withToken(req, token))),
        );
      }

      return throwError(() => err);
    }),
  );
};
