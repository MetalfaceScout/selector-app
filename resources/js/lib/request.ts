import { router } from '@inertiajs/react';

type RouteTarget = {
    url: string;
    method: string;
};

/**
 * A failed JSON request. For a 422, `errors` holds Laravel's validation
 * messages keyed by field.
 */
export class RequestError extends Error {
    readonly status: number;
    readonly errors: Record<string, string[]>;

    constructor(status: number, errors: Record<string, string[]> = {}) {
        super(`Request failed with status ${status}.`);
        this.status = status;
        this.errors = errors;
    }

    /** The first validation message for a field, if there is one. */
    firstError(field: string): string | undefined {
        return this.errors[field]?.[0];
    }
}

/**
 * Send JSON to a Laravel route (a Wayfinder route object) and return the
 * decoded response, or undefined for 204 No Content.
 *
 * `keepalive` lets the request finish after the page has been closed.
 * `signal` cancels it, for example when a newer search replaces it.
 * After any write, Inertia's prefetch cache is flushed, because the pages it
 * holds may now be out of date.
 */
export async function sendJson<TResponse = unknown>(
    route: RouteTarget,
    body?: unknown,
    {
        keepalive = false,
        signal,
    }: { keepalive?: boolean; signal?: AbortSignal } = {},
): Promise<TResponse | undefined> {
    try {
        const response = await fetch(route.url, {
            method: route.method.toUpperCase(),
            body: body === undefined ? undefined : JSON.stringify(body),
            keepalive,
            signal,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...xsrfHeader(),
            },
        });

        if (response.status === 422) {
            const data = (await response.json()) as {
                errors?: Record<string, string[]>;
            };

            throw new RequestError(422, data.errors);
        }

        if (!response.ok) {
            throw new RequestError(response.status);
        }

        return response.status === 204
            ? undefined
            : ((await response.json()) as TResponse);
    } finally {
        if (route.method.toLowerCase() !== 'get') {
            router.flushAll();
        }
    }
}

/**
 * Laravel accepts same-origin requests from modern browsers by their
 * Sec-Fetch-Site header; the XSRF token covers browsers that do not send it.
 */
function xsrfHeader(): Record<string, string> {
    const cookie = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    return cookie === undefined
        ? {}
        : {
              'X-XSRF-TOKEN': decodeURIComponent(
                  cookie.slice('XSRF-TOKEN='.length),
              ),
          };
}
