import { Component, OnInit, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';

import { AuthService } from '../core/auth.service';
import { User } from '../core/api.types';
import { UserService } from '../core/user.service';

interface MenuItem {
  label: string;
  link: string;
}

@Component({
  selector: 'app-admin-layout',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  templateUrl: './admin-layout.component.html',
  styleUrl: './admin-layout.component.css',
})
export class AdminLayoutComponent implements OnInit {
  private readonly auth = inject(AuthService);
  private readonly users = inject(UserService);
  private readonly router = inject(Router);

  me: User | null = null;
  readonly year = new Date().getFullYear();
  readonly menu: MenuItem[] = [
    { label: 'Dashboard', link: '/' },
    { label: 'Settings', link: '/settings' },
  ];

  ngOnInit(): void {
    this.users.getMe().subscribe({ next: (me) => (this.me = me), error: () => {} });
  }

  fullName(): string {
    return this.me ? `${this.me.firstname} ${this.me.lastname}` : '';
  }

  logout(): void {
    this.auth.logout().subscribe({
      complete: () => this.router.navigate(['/login']),
      error: () => this.router.navigate(['/login']),
    });
  }
}
