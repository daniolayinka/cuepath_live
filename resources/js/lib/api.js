import { trackedRequest } from "./save-tracking";
export function csrfHeaders() {
    const tokenCookie = document.cookie
        .split("; ")
        .find((cookie) => cookie.startsWith("XSRF-TOKEN="));
    // Inertia navigation keeps the original document after login renews CSRF.
    return tokenCookie
        ? { "X-XSRF-TOKEN": decodeURIComponent(tokenCookie.slice(11)) }
        : {
              "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')
                  ?.content,
          };
}
export async function api(url, method = "GET", body, options = {}) {
    return trackedRequest(url, method, body, (receipt) =>
        request(url, method, body, options, receipt),
    );
}
async function request(url, method, body, options, receipt) {
    const multipart = body instanceof FormData;
    const response = await fetch(url, {
        method,
        signal:
            options.signal ??
            (receipt || /\/live(?:\/|$)/.test(url)
                ? AbortSignal.timeout(15000)
                : undefined),
        credentials: "same-origin",
        headers: {
            Accept: "application/json",
            ...csrfHeaders(),
            ...(receipt ? { "X-Studio-Save": receipt } : {}),
            ...(!multipart && body
                ? { "Content-Type": "application/json" }
                : {}),
        },
        body: body ? (multipart ? body : JSON.stringify(body)) : undefined,
    });
    const data = await response.json().catch((error) => {
        if (
            response.ok &&
            (receipt ||
                error.name === "AbortError" ||
                /\/live(?:\/|$)/.test(url))
        )
            throw error;
        return {};
    });
    if (!response.ok) {
        const error = new Error(
            Object.values(data.errors || {})
                .flat()
                .join(" ") ||
                data.message ||
                "Could not complete the request.",
        );
        error.status = response.status;
        throw error;
    }
    return data;
}
