import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';

@Component({
  selector: 'app-not-found',
  standalone: true,
  imports: [RouterLink],
  template: `
    <section class="content-header"><h1>404 Not Found</h1></section>
    <h3>Oops! Page not found.</h3>
    <p>The page you’re looking for could not be found. <a routerLink="/">Return to dashboard</a>.</p>
  `,
})
export class NotFoundComponent {}
