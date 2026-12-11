import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

test('review reminder approval, isolated queue processing and a linked signup funnel', async ({ page, browser }, testInfo) => {
    test.setTimeout(180000);
    page.setDefaultTimeout(15000);
    test.skip(!process.env.ADMIN_BROWSER_EMAIL || !process.env.ADMIN_BROWSER_MAIL_LOG, 'Requires isolated staff fixtures and test mail logging.');
    expect(process.env.PLAYWRIGHT_BASE_URL).toBe('http://127.0.0.1:8100');
    expect(fs.existsSync('bootstrap/cache/config.php')).toBe(false);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/admin');
    await page.getByLabel('Email address').fill(process.env.ADMIN_BROWSER_EMAIL);
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await page.getByRole('button', { name: 'Send a new code' }).click();
    await expect(page.getByRole('status')).toContainText('A verification code has been sent', { timeout: 15000 });
    const code = [...fs.readFileSync(process.env.ADMIN_BROWSER_MAIL_LOG, 'utf8').matchAll(/^\s*(\d{6})\s*$/gm)].at(-1)?.[1];
    expect(code).toBeTruthy();
    await page.getByLabel('Six-digit verification code').fill(code);
    await page.getByRole('button', { name: 'Open admin' }).click();
    await page.getByRole('link', { name: 'Customer journey', exact: true }).click();
    await expect(page.getByRole('heading', { name: /Signup-to-payment funnel/ })).toBeVisible();
    const visitor = await browser.newContext();
    const signup = await visitor.newPage();
    signup.on('pageerror', error => errors.push(error.message));
    await signup.goto('http://127.0.0.1:8100/?utm_source=browser&utm_campaign=automation-test');
    await signup.goto('http://127.0.0.1:8100/start/register');
    await expect(signup).toHaveURL(/\/register$/);
    await signup.getByLabel('Your name', { exact: true }).fill('Browser Funnel Customer');
    await signup.getByLabel('Email address', { exact: true }).fill('browser-funnel@example.test');
    await signup.getByLabel('Password', { exact: true }).fill('BrowserPassword123!');
    await signup.getByLabel('Confirm password', { exact: true }).fill('BrowserPassword123!');
    await signup.getByRole('button', { name: 'Create account', exact: true }).click();
    await expect(signup).toHaveURL(/\/verify-email$/);
    await visitor.close();
    await page.reload();
    await expect(page.locator('.funnel-table').getByRole('row', { name: /^Tracked signups/ })).toContainText('1');
    await expect(page.locator('.visitor-metrics p').filter({ hasText: 'visitors linked to a signup' }).locator('strong')).toHaveText('1');
    await page.screenshot({ path: testInfo.outputPath('customer-funnel.png'), fullPage: true });
    await page.getByRole('link', { name: 'Manage automated reminders' }).click();
    await page.getByLabel('Reminder name', { exact: true }).fill('Renew your workspace');
    await page.getByRole('combobox', { name: 'Trigger', exact: true }).selectOption('expired');
    await page.getByLabel('Email subject', { exact: true }).fill('Your workspace is ready when you are');
    await page.getByLabel('Reminder body', { exact: true }).fill('Hello {{name}}, renew your subscription when you are ready for your next event.');
    await page.getByLabel('Reason for this change').fill('Review isolated renewal reminder');
    await page.getByRole('button', { name: 'Save paused reminder', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('saved paused');
    const preview = await page.getByRole('link', { name: 'Preview saved reminder' }).getAttribute('href');
    const html = await (await page.request.get(preview)).text();
    expect(html).toContain('Manage your subscription');
    expect(html).not.toContain('/mail/open/');
    await page.getByLabel('Reason for enabling or pausing').fill('Approve isolated automated renewal test');
    await page.getByRole('button', { name: 'Enable automatic sending', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Automation enabled');
    await expect(page.getByRole('button', { name: 'Enable automatic sending', exact: true })).toBeDisabled();
    const environment = {
        ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false',
        APP_URL: 'http://127.0.0.1:8100', PUBLIC_SITE_URL: 'http://127.0.0.1:8100', CUSTOMER_APP_URL: 'http://127.0.0.1:8100',
        DB_CONNECTION: 'mysql', DB_DATABASE: 'cuepath_test', DB_HOST: '127.0.0.1', DB_PORT: '3306', DB_USERNAME: 'root', DB_PASSWORD: '', DB_SOCKET: '', DB_URL: '',
        CUSTOMER_SEPARATE_HOSTS: 'false', MAIL_MAILER: 'log', CAMPAIGN_MAILER: 'log', LOG_CHANNEL: 'stderr', CACHE_STORE: 'database', CAMPAIGN_QUEUE_CONNECTION: 'database', BROADCAST_CONNECTION: 'null',
    };
    const log = fs.openSync('/tmp/cuepath-automation-worker.log', 'w');
    try {
        for (const arguments_ of [
            ['marketing:dispatch-automations'],
            ['schedule:run'],
            ['queue:work', 'database', '--queue=campaigns', '--stop-when-empty', '--tries=1', '--timeout=60'],
        ]) {
            execFileSync('php', ['artisan', ...arguments_, '--no-interaction'], { env: environment, stdio: ['ignore', log, log], timeout: 65000 });
        }
    } finally { fs.closeSync(log); }
    await page.reload();
    await expect(page.getByText('1 reviewed recipients · 1 campaign batches')).toBeVisible();
    await page.getByRole('link', { name: 'Latest report' }).click();
    await expect(page.getByRole('cell', { name: /^accepted Accepted/ })).toBeVisible();
    await page.getByRole('link', { name: 'Customer journey', exact: true }).click();
    await page.getByRole('link', { name: 'Manage automated reminders' }).click();
    await page.getByRole('button', { name: 'Edit Renew your workspace', exact: true }).click();
    await page.getByLabel('Reason for enabling or pausing').fill('End isolated automated sending test');
    await page.getByRole('button', { name: 'Pause reminder', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Automation paused');
    await page.screenshot({ path: testInfo.outputPath('automated-reminders.png'), fullPage: true });
    await page.getByRole('link', { name: 'Operations', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Email and scheduling readiness' })).toBeVisible();
    await expect(page.getByText('observed', { exact: true })).toHaveCount(2);
    await expect(page.getByText('sandbox', { exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('email-readiness.png'), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole('link', { name: 'Customer journey', exact: true }).click();
    await page.screenshot({ path: testInfo.outputPath('funnel-mobile.png'), fullPage: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect(errors).toEqual([]);
});
