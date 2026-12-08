import { Component, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';

import { SettingService, Settings } from './setting.service';

@Component({
  selector: 'app-settings',
  standalone: true,
  imports: [FormsModule],
  templateUrl: './settings.component.html',
  styleUrl: './settings.component.css',
})
export class SettingsComponent {
  private readonly settingService = inject(SettingService);

  form: Settings = this.settingService.get();
  saved = false;

  save(): void {
    this.settingService.update(this.form);
    this.form = this.settingService.get();
    this.saved = true;
  }
}
