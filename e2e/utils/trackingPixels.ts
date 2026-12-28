import type { Page } from '@playwright/test';

export interface PixelCall {
  provider: 'facebook' | 'google';
  args: unknown[];
  url: string;
}

const FAKE_FACEBOOK_SCRIPT = `(() => {
  const pixel = window.fbq;
  const report = (...args) => window.reportPixelCall({ provider: 'facebook', args, url: window.location.href });
  pixel.queue.splice(0).forEach((args) => report(...args));
  pixel.callMethod = report;
  if (!pixel.disablePushState) {
    for (const method of ['pushState', 'replaceState']) {
      const original = history[method];
      history[method] = function (...args) {
        original.apply(this, args);
        report('track', 'PageView');
      };
    }
  }
})();`;

const FAKE_GOOGLE_SCRIPT = `(() => {
  const report = (entry) => window.reportPixelCall({
    provider: 'google', args: JSON.parse(JSON.stringify(Array.from(entry))), url: window.location.href,
  });
  const layer = window.dataLayer;
  if (layer.reported) return;
  layer.reported = true;
  layer.forEach(report);
  const push = layer.push;
  layer.push = function (entry) { report(entry); return push.call(this, entry); };
})();`;

export async function recordPixelCalls(page: Page): Promise<PixelCall[]> {
  const calls: PixelCall[] = [];
  await page.exposeFunction('reportPixelCall', (call: PixelCall) => {
    calls.push(call);
  });
  await page.route('https://connect.facebook.net/**', (route) =>
    route.fulfill({ contentType: 'text/javascript', body: FAKE_FACEBOOK_SCRIPT }));
  await page.route('https://www.googletagmanager.com/**', (route) =>
    route.fulfill({ contentType: 'text/javascript', body: FAKE_GOOGLE_SCRIPT }));
  return calls;
}

export const facebookEvents = (calls: PixelCall[], name: string): PixelCall[] =>
  calls.filter((call) => call.provider === 'facebook' && call.args[0] === 'track' && call.args[1] === name);

export const googleEvents = (calls: PixelCall[], name: string): PixelCall[] =>
  calls.filter((call) => call.provider === 'google' && call.args[0] === 'event' && call.args[1] === name);
