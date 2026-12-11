import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

test('manage plans and accounts, then review and send an isolated campaign', async ({ page, context }, testInfo) => {
    test.setTimeout(240000);
    page.setDefaultTimeout(15000);
    test.skip(!process.env.ADMIN_BROWSER_EMAIL || !process.env.ADMIN_BROWSER_MAIL_LOG, 'Requires isolated staff fixtures.');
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
    await page.getByRole('link', { name: 'Plans', exact: true }).click();
    await page.getByLabel('Plan identifier').fill('browser-events');
    await page.getByLabel('Plan name').fill('Browser Event');
    await page.getByLabel('Monthly price').fill('12000');
    await page.getByLabel('Annual price').fill('120000');
    await page.getByLabel('Reason for this plan change').fill('Isolated browser verification');
    await page.getByRole('button', { name: 'Create plan', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('saved');
    await page.getByRole('link', { name: 'Accounts', exact: true }).click();
    await page.getByRole('link', { name: 'Campaign Browser Customer', exact: true }).click();
    await page.getByRole('combobox', { name: 'Action', exact: true }).selectOption('grant_access');
    await page.getByLabel('Complimentary plan').selectOption('browser-events');
    await page.getByLabel('Access expiry').fill('2027-01-11T10:00');
    await page.getByLabel('Reason', { exact: true }).fill('Isolated complimentary access verification');
    await page.getByRole('button', { name: 'Apply account action' }).click();
    await expect(page.getByRole('status')).toContainText('completed and audited');
        await expect(page.getByLabel('Reason', { exact: true })).toHaveValue('');
    for (const action of ['tags', 'role', 'role', 'suspend', 'reactivate']) {
        await page.getByRole('combobox', { name: 'Action', exact: true }).selectOption(action);
        if (action === 'tags') await page.getByRole('textbox', { name: /^Customer tags/ }).fill('events, education');
        if (action === 'role') {
            const role = await page.getByRole('combobox', { name: 'Platform role', exact: true }).inputValue();
            await page.getByRole('combobox', { name: 'Platform role', exact: true }).selectOption(role === 'editor' ? 'customer' : 'editor');
        }
        await page.getByLabel('Reason', { exact: true }).fill('Isolated account management verification');
        await page.getByRole('button', { name: 'Apply account action' }).click();
        await expect(page.getByRole('status')).toContainText('completed and audited');
        await expect(page.getByLabel('Reason', { exact: true })).toHaveValue('');
    }
    await page.screenshot({ path: testInfo.outputPath('account-management.png'), fullPage: true });
    await page.getByRole('link', { name: 'Operations', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Operations', exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Customer journey', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Customer journey', exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Campaigns', exact: true }).click();
    await page.getByRole('link', { name: 'Saved segments' }).click();
    await page.getByLabel('Segment name').fill('Renewal education');
    await page.getByLabel('Subscription segment').selectOption('expired_8_30');
    await page.getByLabel('Match any customer tag').fill('education');
    await page.getByRole('button', { name: 'Save segment', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('saved');
    await page.getByRole('link', { name: 'Campaigns', exact: true }).click();
    await page.getByRole('link', { name: 'Create campaign', exact: true }).click();
    await page.getByLabel('Internal campaign name').fill('Isolated renewal campaign');
    await page.getByLabel('Email subject').fill('Prepare your next service');
    await page.getByLabel('Email preview text').fill('A reminder for your workspace');
    const paragraph = page.getByRole('textbox', { name: 'Paragraph text 1', exact: true });
    await paragraph.fill('Continue your subscription');
    await paragraph.focus();
    await page.keyboard.press('ControlOrMeta+A');
    await page.getByRole('button', { name: 'Link', exact: true }).click();
    await page.getByLabel('Link URL').fill('/billing');
    await page.getByRole('button', { name: 'Insert link', exact: true }).click();
    await page.getByLabel('Copy a saved segment').selectOption({ label: 'Renewal education' });
    await page.getByRole('button', { name: 'Create campaign draft', exact: true }).first().click();
    await expect(page.getByRole('status')).toContainText('draft created');
    await page.getByRole('button', { name: 'Review and freeze recipients' }).click();
    await expect(page.getByText('1 reviewed recipients.', { exact: true })).toBeVisible();
    await expect(page.getByRole('cell', { name: /^renewal-customer@example.test/ })).toBeVisible();
    await page.getByRole('button', { name: 'Send reviewed campaign' }).click();
    await expect(page.getByRole('status')).toContainText('queued');
    const workerEnv = {
        ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false',
        APP_URL: 'http://127.0.0.1:8100', PUBLIC_SITE_URL: 'http://127.0.0.1:8100', CUSTOMER_APP_URL: 'http://127.0.0.1:8100',
        DB_CONNECTION: 'mysql', DB_DATABASE: 'cuepath_test', DB_HOST: '127.0.0.1', DB_PORT: '3306', DB_USERNAME: 'root', DB_PASSWORD: '', DB_SOCKET: '', DB_URL: '',
        CUSTOMER_SEPARATE_HOSTS: 'false', MAIL_MAILER: 'log', CAMPAIGN_MAILER: 'log', LOG_CHANNEL: 'stderr', CACHE_STORE: 'database',
        CAMPAIGN_QUEUE_CONNECTION: 'database', BROADCAST_CONNECTION: 'null',
    };
    const mailLog = '/tmp/cuepath-campaign-worker.log';
    const fd = fs.openSync(mailLog, 'w');
    try {
        execFileSync('php', ['artisan', 'queue:work', 'database', '--queue=campaigns', '--once', '--no-interaction'], { env: workerEnv, stdio: ['ignore', fd, fd], timeout: 60000 });
    } finally { fs.closeSync(fd); }
    await page.getByRole('button', { name: 'Refresh report', exact: true }).click();
    await expect(page.getByRole('cell', { name: /^accepted Accepted/i })).toBeVisible();
    const mail = fs.readFileSync(mailLog, 'utf8').replaceAll('=3D', '=').replaceAll('=\r\n', '').replaceAll('=\n', '');
    const pixel = mail.match(/http:\/\/127\.0\.0\.1:8100\/mail\/open\/[a-zA-Z0-9]+/);
    const click = mail.match(/http:\/\/127\.0\.0\.1:8100\/mail\/click\/[a-zA-Z0-9]+\/\d+/);
    expect(Boolean(pixel)).toBe(true); expect(Boolean(click)).toBe(true);
    await context.request.get(pixel[0]); await context.request.get(pixel[0]);
    await context.request.get(click[0]);
    await page.getByRole('button', { name: 'Refresh report', exact: true }).click();
    await expect(page.locator('.report-metrics article').filter({ hasText: 'Total recorded opens' }).locator('strong')).toHaveText('2');
    await expect(page.locator('.report-metrics article').filter({ hasText: 'Total recorded clicks' }).locator('strong')).toHaveText('1');
    await page.screenshot({ path: testInfo.outputPath('campaign-report.png'), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({ path: testInfo.outputPath('campaign-mobile.png'), fullPage: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.setViewportSize({ width: 1512, height: 1000 });
    await page.getByRole('link', { name: 'Campaigns', exact: true }).click();
    await page.getByRole('link', { name: 'Create campaign', exact: true }).click();
    await page.getByLabel('Internal campaign name').fill('Isolated blog campaign');
    await page.getByLabel('Campaign type').selectOption('blog_and_email');
    await page.getByLabel('Blog title').fill('A browser event guide');
    await page.getByLabel('Blog URL slug').fill('browser-event-guide');
    await page.getByLabel('Blog excerpt').fill('Preparing an event in CuePath.');
    await page.getByLabel('Email subject').fill('Your event guide');
    await page.getByRole('textbox', { name: 'Paragraph text 1', exact: true }).fill('Prepare the cues before the event.');
    await page.getByRole('button', { name: 'Create campaign draft', exact: true }).first().click();
    await expect(page.getByRole('status')).toContainText('draft created');
    const combinedUrl = page.url();
    const blogUrl = await page.getByRole('link', { name: 'Open linked blog editor' }).getAttribute('href');
    await page.getByRole('button', { name: 'Review and freeze recipients' }).click();
    await expect(page.getByRole('alert')).toContainText('Publish the linked blog');
    const blogPage = await context.newPage();
    await blogPage.goto(blogUrl);
    await blogPage.getByRole('button', { name: 'Publish saved draft', exact: true }).click();
    await expect(blogPage.getByRole('status')).toContainText('Published.');
    const publicResponse = await context.request.get('/blog/browser-event-guide');
    expect(publicResponse.status()).toBe(200);
    expect(await publicResponse.text()).toContain('Prepare the cues before the event.');
    await page.goto(combinedUrl);
    await page.getByRole('button', { name: 'Review and freeze recipients' }).click();
    await expect(page.getByText('1 reviewed recipients.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Cancel remaining sends', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('cancelled');
    await blogPage.getByRole('link', { name: 'Create email campaign' }).click();
    await expect(blogPage.getByLabel('Email subject')).toHaveValue('A browser event guide');
    await expect(blogPage.getByRole('textbox', { name: 'Paragraph text 1', exact: true })).toContainText('Prepare the cues before the event.');
    expect(errors).toEqual([]);
});
