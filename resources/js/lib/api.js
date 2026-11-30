export async function api(url, method = "GET", body, options = {}) {
    const multipart = body instanceof FormData;
    const tokenCookie = document.cookie
        .split("; ")
        .find((cookie) => cookie.startsWith("XSRF-TOKEN="));
    // Inertia navigation keeps the original document after login renews CSRF.
    const csrfHeaders = tokenCookie
        ? { "X-XSRF-TOKEN": decodeURIComponent(tokenCookie.slice(11)) }
        : {
              "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')
                  ?.content,
          };
    const response = await fetch(url, {
        method,
        signal: options.signal,
        credentials: "same-origin",
        headers: {
            Accept: "application/json",
            ...csrfHeaders,
            ...(!multipart && body
                ? { "Content-Type": "application/json" }
                : {}),
        },
        body: body ? (multipart ? body : JSON.stringify(body)) : undefined,
    });
    const data = await response.json().catch((error) => {
        if (error.name === "AbortError") throw error;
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
