export async function copyProgrammeLink(page) {
    // Capture the private URL inside the test page, away from the OS clipboard.
    await page.evaluate(() => {
        window.copiedProgrammeLink = null;
        Object.defineProperty(navigator, "clipboard", {
            configurable: true,
            value: { writeText: async (url) => { window.copiedProgrammeLink = url; } },
        });
    });
    await page.getByRole("button", { name: /^Copy (output|new) link$/ }).click();
    await page.waitForFunction(() => Boolean(window.copiedProgrammeLink));
    return page.evaluate(() => window.copiedProgrammeLink);
}
