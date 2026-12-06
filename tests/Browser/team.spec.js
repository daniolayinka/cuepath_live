import { test, expect } from "@playwright/test";
async function mockSpeech(page, available = "available") {
    await page.addInitScript(
        ({ available }) => {
            window.speechTest = { starts: 0, stopped: 0, inputs: [] };
            class LocalRecognition {
                processLocally = false;
                static async available() {
                    return available;
                }
                static async install() {
                    return true;
                }
                constructor() {
                    window.speechTest.latest = this;
                }
                start(track) {
                    if (!this.processLocally)
                        throw new Error("Online recognition is forbidden");
                    window.speechTest.starts++;
                    window.speechTest.inputs.push(track.label);
                    queueMicrotask(() => this.onstart?.());
                }
                stop() {
                    window.speechTest.stopped++;
                    queueMicrotask(() => this.onend?.());
                }
                abort() {
                    queueMicrotask(() => this.onend?.());
                }
            }
            LocalRecognition.prototype.processLocally = false;
            window.SpeechRecognition = LocalRecognition;
            const getUserMedia = async () => {
                const context = new AudioContext();
                const destination = context.createMediaStreamDestination();
                window.speechTest.context = context;
                window.speechTest.track =
                    destination.stream.getAudioTracks()[0];
                return destination.stream;
            };
            Object.defineProperty(navigator.mediaDevices, "getUserMedia", {
                value: getUserMedia,
            });
            Object.defineProperty(navigator.mediaDevices, "enumerateDevices", {
                value: async () => [
                    {
                        kind: "audioinput",
                        deviceId: "fake-mixer",
                        label: "Test mixer",
                    },
                ],
            });
        },
        { available },
    );
}
async function emit(page, body = "The Lord is my shepherd.", final = true) {
    await page.evaluate(
        ({ body, final }) => {
            const result = [{ transcript: body }];
            result.isFinal = final;
            const recognition = window.speechTest.latest;
            const results = recognition.results || [];
            const previous = results.at(-1);
            if (
                !previous ||
                (previous.isFinal && previous[0].transcript !== body)
            )
                results.push(result);
            else if (!previous.isFinal) results[results.length - 1] = result;
            recognition.results = results;
            recognition.onresult({ results });
        },
        { body, final },
    );
}
const tab = (page, name) =>
    page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name, exact: true });
async function outputUrl(page) {
    await page
        .getByRole("button", { name: "OBS output link", exact: true })
        .click();
    const url = await page
        .getByLabel("OBS output URL", { exact: true })
        .inputValue();
    await page
        .getByRole("button", { name: "Close dialog", exact: true })
        .click();
    return url;
}
async function signIn(page) {
    await page.goto("/login");
    if (await page.getByLabel("Your name", { exact: true }).isVisible()) {
        await page
            .getByLabel("Your name", { exact: true })
            .fill("Workspace owner");
        await page.getByLabel("Confirm password").fill("Team-owner-password!");
    }
    await page.getByLabel("Email address").fill("team-owner@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Team-owner-password!");
    await page
        .getByRole("button", { name: /Create studio|Open studio/ })
        .click();
    await expect(tab(page, "Transcribe")).toBeVisible();
}
test("two browsers share ongoing transcription, capture independently and keep separate outputs", async ({
    page: owner,
    browser,
}) => {
    await mockSpeech(owner);
    await signIn(owner);
    const ownerOutput = await outputUrl(owner);
    await owner.getByLabel("Profile menu", { exact: true }).click();
    await owner
        .getByRole("button", { name: "Team members", exact: true })
        .click();
    const email = `member-${Date.now()}@example.test`;
    await owner.getByLabel("Member email").fill(email);
    await owner
        .getByRole("button", { name: "Create invitation", exact: true })
        .click();
    const invitation = await owner.getByLabel("Invitation link").inputValue();
    expect(invitation).toContain("/join/");
    await owner.screenshot({
        path: "/tmp/stream-assets-team-invitations.png",
        fullPage: true,
    });
    await owner.getByRole("button", { name: "Close team members" }).click();
    const memberContext = await browser.newContext({
        baseURL: "http://127.0.0.1:8095",
        viewport: { width: 1456, height: 806 },
    });
    const member = await memberContext.newPage();
    await mockSpeech(member);
    await member.goto(invitation);
    await member.getByLabel("Your name", { exact: true }).fill("Team operator");
    await member
        .getByLabel("Password", { exact: true })
        .fill("Team-member-password!");
    await member.getByLabel("Confirm password").fill("Team-member-password!");
    await member
        .getByRole("button", { name: "Join workspace", exact: true })
        .click();
    await expect(tab(member, "Transcribe")).toBeVisible();
    await expect(
        member.getByRole("button", { name: "Team members", exact: true }),
    ).toHaveCount(0);
    const memberOutput = await outputUrl(member);
    expect(memberOutput).not.toBe(ownerOutput);
    await tab(member, "Transcribe").click();
    await tab(owner, "Transcribe").click();
    const meeting = `Shared meeting ${Date.now()}`;
    await owner.getByLabel("New group name").fill(meeting);
    await owner
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await owner
        .getByRole("button", { name: "Start listening", exact: true })
        .click();
    await expect
        .poll(() => owner.evaluate(() => window.speechTest.starts))
        .toBe(1);
    await emit(owner, "The owner is sharing confirmed words.");
    await owner
        .getByRole("button", { name: "New paragraph", exact: true })
        .click();
    await expect(
        member.getByRole("button", { name: new RegExp(meeting) }),
    ).toBeVisible({ timeout: 10000 });
    await member.getByRole("button", { name: new RegExp(meeting) }).click();
    await expect(
        member
            .getByText("The owner is sharing confirmed words.", { exact: true })
            .first(),
    ).toBeVisible();
    await expect(
        member.getByText(/Workspace owner is transcribing into this group/),
    ).toBeVisible();
    await expect(
        member.getByRole("button", { name: "Start listening", exact: true }),
    ).toBeDisabled();
    await member
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
    const remoteMember = await memberContext.newPage();
    await remoteMember.goto(memberOutput);
    await expect(remoteMember.locator(".card-body")).toHaveText(
        "The owner is sharing confirmed words.",
    );
    const remoteOwner = await owner.context().newPage();
    await remoteOwner.goto(ownerOutput);
    await expect(remoteOwner.locator(".card-body")).toHaveCount(0);
    const memberMeeting = `Member meeting ${Date.now()}`;
    await member.getByLabel("New group name").fill(memberMeeting);
    await member
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await member
        .getByRole("button", { name: "Start listening", exact: true })
        .click();
    await expect
        .poll(() => member.evaluate(() => window.speechTest.starts))
        .toBe(1);
    await emit(member, "A different conversation from the member.");
    await member
        .getByRole("button", { name: "New paragraph", exact: true })
        .click();
    await expect(
        owner.getByRole("button", {
            name: new RegExp(`${memberMeeting} 1 paragraphs`),
        }),
    ).toBeVisible({ timeout: 10000 });
    await expect
        .poll(() => owner.evaluate(() => window.speechTest.track.readyState))
        .toBe("live");
    await owner.screenshot({
        path: "/tmp/stream-assets-team-owner.png",
        fullPage: true,
    });
    await member.screenshot({
        path: "/tmp/stream-assets-team-member.png",
        fullPage: true,
    });
    await member.getByRole("button", { name: "Stop", exact: true }).click();
    await owner.getByRole("button", { name: "Stop", exact: true }).click();
    await expect
        .poll(() => member.evaluate(() => window.speechTest.track.readyState))
        .toBe("ended");
    await tab(owner, "Excerpts").click();
    const sharedTitle = `Member excerpts ${Date.now()}`;
    const created = await member.evaluate(async (title) => {
        const token = document.cookie
            .split("; ")
            .find((c) => c.startsWith("XSRF-TOKEN="));
        return (
            await fetch("/studio/items", {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-XSRF-TOKEN": decodeURIComponent(token.slice(11)),
                },
                body: JSON.stringify({
                    kind: "excerpt",
                    title,
                    config: {
                        body: "Team library words",
                        reference: "",
                        template: "plain",
                        layout: "full",
                        background: "#172239",
                        foreground: "#FFFFFF",
                        accent: "#B89A5A",
                        logo_id: null,
                        font_size: 86,
                    },
                    excerpts: [
                        {
                            id: crypto.randomUUID(),
                            body: "Team library words",
                            reference: "",
                        },
                    ],
                    sections: [],
                }),
            })
        ).status;
    }, sharedTitle);
    expect(created).toBe(201);
    await expect(
        owner.locator(".library-item").filter({ hasText: sharedTitle }),
    ).toBeVisible({ timeout: 10000 });
    await owner.getByLabel("Profile menu", { exact: true }).click();
    await owner
        .getByRole("button", { name: "Team members", exact: true })
        .click();
    const memberRow = owner.locator(".team-row").filter({ hasText: email });
    await memberRow
        .getByRole("button", { name: "Remove access", exact: true })
        .click();
    await expect(memberRow.getByText(/Access removed/)).toBeVisible();
    await expect
        .poll(async () =>
            [401, 403].includes(
                (
                    await member.request.get("/studio/library", {
                        headers: { Accept: "application/json" },
                    })
                ).status(),
            ),
        )
        .toBe(true);
    await expect
        .poll(async () =>
            (
                await owner.request.get(
                    new URL(memberOutput).pathname + "/state",
                )
            ).status(),
        )
        .toBe(404);
    await expect
        .poll(async () =>
            (
                await owner.request.get(
                    new URL(ownerOutput).pathname + "/state",
                )
            ).status(),
        )
        .toBe(200);
    await memberContext.close();
});
