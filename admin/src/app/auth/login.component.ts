import { Component, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { Router } from '@angular/router';

import { AuthService } from '../core/auth.service';
import { AppErrorEnvelope, JwtErrorEnvelope } from '../core/api.types';

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [FormsModule],
  templateUrl: './login.component.html',
  styleUrl: './login.component.css',
})
export class LoginComponent {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  form = { email: '', password: '', remember: false };
  loading = false;
  error = '';

  login(): void {
    this.loading = true;
    this.error = '';
    this.auth.login(this.form.email, this.form.password).subscribe({
      next: () => this.router.navigateByUrl('/'),
      error: (err: HttpErrorResponse) => {
        const body = err.error as Partial<AppErrorEnvelope & JwtErrorEnvelope> | null;
        this.error = body?.result?.message ?? body?.message ?? 'Login failed';
        this.loading = false;
      },
    });
  }
}
