import { readFile } from "node:fs/promises";
import { chromium } from "playwright";

const origin = new URL(process.argv[2]).origin;
const budget = 2_000_000;
const browser = await chromium.launch({ channel: "chrome" });
try {
    const inventory = await browser.newContext({ ignoreHTTPSErrors: true });
    const sitemap = await inventory.request.get(origin + "/sitemap.xml");
    if (!sitemap.ok()) throw new Error("The public sitemap could not be loaded");
    const paths = new Set(Array.from((await sitemap.text()).matchAll(/<loc>([^<]+)<\/loc>/g), m => new URL(m[1].replaceAll("&amp;", "&")).pathname));
    if (!paths.has("/")) throw new Error("Homepage missing from sitemap");
    const catalogue = JSON.parse(await readFile(new URL("../../resources/content/public-destinations.json", import.meta.url)));
    for (const [path, item] of Object.entries(catalogue)) {
        if (item.group === "Use cases") paths.add("/" + path);
    }
    await inventory.close();
    for (const width of [355, 390, 1440]) {
        const pending = [...paths];
        async function worker() {
            while (pending.length) {
                const path = pending.shift();
                const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width, height: 808 }, deviceScaleFactor: width < 500 ? 2 : 1, isMobile: width < 500 });
                try {
                    const page = await context.newPage();
                    const session = await context.newCDPSession(page);
                    await session.send("Network.enable");
                    await session.send("Network.setCacheDisabled", { cacheDisabled: true });
                    let bytes = 0;
                    session.on("Network.requestWillBeSent", e => { bytes += e.redirectResponse?.encodedDataLength || 0; });
                    session.on("Network.loadingFinished", e => { bytes += e.encodedDataLength; });
                    await page.addInitScript(() => {
                        window.paintMetrics = { lcp: 0, cls: 0 };
                        new PerformanceObserver(list => {
                            for (const entry of list.getEntries()) window.paintMetrics.lcp = entry.startTime;
                        }).observe({ type: "largest-contentful-paint", buffered: true });
                        let start = 0, previous = 0, shift = 0;
                        new PerformanceObserver(list => {
                            for (const entry of list.getEntries()) {
                                if (entry.hadRecentInput) continue;
                                if (entry.startTime - previous >= 1000 || entry.startTime - start >= 5000) {
                                    start = entry.startTime;
                                    shift = 0;
                                }
                                previous = entry.startTime;
                                shift += entry.value;
                                window.paintMetrics.cls = Math.max(window.paintMetrics.cls, shift);
                            }
                        }).observe({ type: "layout-shift", buffered: true });
                    });
                    const response = await page.goto(origin + path, { timeout: 90000 });
                    await page.locator("h1").first().waitFor();
                    await page.evaluate(() => document.fonts.ready);
                    await page.waitForLoadState("networkidle");
                    await page.waitForTimeout(1000);
                    const metrics = await page.evaluate(() => ({ lcpMs: Math.round(window.paintMetrics.lcp), cls: Number(window.paintMetrics.cls.toFixed(3)), overflow: document.documentElement.scrollWidth - innerWidth }));
                    console.log(JSON.stringify({ width, path, status: response.status(), bytes, ...metrics }));
                    if (!response.ok() || bytes > budget || metrics.overflow > 0) process.exitCode = 1;
                } catch (error) {
                    console.error(JSON.stringify({ width, path, error: error.message }));
                    process.exitCode = 1;
                } finally {
                    await context.close();
                }
            }
        }
        await Promise.all([worker(), worker()]);
    }
} finally {
    await browser.close();
}
