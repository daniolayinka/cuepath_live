export async function copyProgrammeLink(page) {
    // Capture the private URL inside the test page, away from the OS clipboard.
    await page.evaluate(() => {
        window.copiedProgrammeLink = null;
        Object.defineProperty(navigator, "clipboard", {
            configurable: true,
            value: { writeText: async (url) => { window.copiedProgrammeLink = url; } },
        });
    });
    const copy = page.getByRole("button", { name: /^Copy (new )?programme link$/ });
    if (!await copy.isVisible()) await page.getByText("Programme link", { exact: true }).click();
    await copy.click();
    await page.waitForFunction(() => Boolean(window.copiedProgrammeLink));
    return page.evaluate(() => window.copiedProgrammeLink);
}

export async function readProgrammeState(page, link) {
    const response = await page.request.get(link, { headers: { "X-Inertia": "true", Accept: "text/html" } });
    const { props } = await response.json();
    return (await page.request.get("/output/" + props.token + "/state")).json();
}
