import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, map } from 'rxjs';

import { environment } from '../../environments/environment';
import { ItemEnvelope, User } from './api.types';

@Injectable({ providedIn: 'root' })
export class UserService {
  private readonly http = inject(HttpClient);

  getMe(): Observable<User> {
    return this.http.get<ItemEnvelope<User>>(`${environment.apiBaseUrl}/me`).pipe(map((res) => res.result));
  }
}
