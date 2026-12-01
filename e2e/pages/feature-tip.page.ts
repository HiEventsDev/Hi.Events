import type { Locator, Page } from '@playwright/test';

export class FeatureTipCard {
  constructor(private readonly page: Page) {}

  async openEventDashboard(eventId: number): Promise<void> {
    await this.page.goto(`/manage/event/${eventId}/dashboard`);
    await this.page.waitForLoadState('networkidle');
  }

  card(): Locator {
    return this.page.getByTestId('feature-tip');
  }

  async dismiss(): Promise<void> {
    await this.page.getByTestId('feature-tip-dismiss').click();
  }

  async openFeature(): Promise<void> {
    await this.page.getByTestId('feature-tip-action').click();
  }

  acknowledgement(): Locator {
    return this.page.getByTestId('feature-tip-acknowledged');
  }

  async turnOffTips(): Promise<void> {
    await this.page.getByTestId('feature-tip-turn-off').click();
  }

  status(): Locator {
    return this.page.getByRole('status');
  }
}
