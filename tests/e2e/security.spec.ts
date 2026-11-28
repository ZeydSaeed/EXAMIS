import { expect, test } from '@playwright/test';

test.describe('security boundaries', () => {
    for (const path of ['/apply/terms', '/register', '/dashboard']) {
        test(`${path} no longer exists`, async ({ page }) => {
            const response = await page.goto(path);

            expect(response?.status()).toBe(404);
        });
    }

    test('the data entry page is not cacheable and carries a strict CSP', async ({
        page,
    }) => {
        const response = await page.goto('/apply/specialization');

        expect(response?.headers()['cache-control']).toContain('no-store');
        expect(response?.headers()['content-security-policy']).toMatch(
            /script-src 'self' 'nonce-/,
        );
        expect(response?.headers()['x-frame-options']).toBe('DENY');
    });

    test('the service worker never stores the data entry page', async ({
        page,
    }) => {
        await page.goto('/');
        await page.evaluate(async () => navigator.serviceWorker?.ready);
        await page.reload();
        await page.goto('/apply/specialization');

        const cachedUrls = await page.evaluate(async () => {
            const urls: string[] = [];

            for (const name of await caches.keys()) {
                const cache = await caches.open(name);
                urls.push(
                    ...(await cache.keys()).map((request) => request.url),
                );
            }

            return urls;
        });

        // Only fingerprinted public build files and the static precache are allowed.
        const allowed =
            /\/build\/assets\/|\/(offline\.html|manifest\.webmanifest|favicon\.svg|icons\/icon-\d+\.png)$/;
        expect(cachedUrls.length).toBeGreaterThan(0);
        expect(cachedUrls.filter((url) => !allowed.test(url))).toEqual([]);
    });
});
