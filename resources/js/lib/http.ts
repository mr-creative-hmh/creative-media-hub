import type { RouteDefinition } from '@/wayfinder';

/**
 * Single JSON HTTP layer for the app's `/api/*` endpoints.
 *
 * - Accepts a Wayfinder route (`store()`, `show.url(id)` …) or a plain URL.
 * - Always sends the CSRF token and `Accept: application/json`, so validation (422) and
 *   auth (401/403) failures come back as JSON instead of redirects/HTML.
 * - Throws {@link HttpError} for non-2xx responses with the server message and errors.
 */

type HttpMethod = 'get' | 'post' | 'put' | 'patch' | 'delete';

export type HttpTarget = string | RouteDefinition<any>;

export interface HttpOptions {
    method?: HttpMethod;
    /** JSON-serialisable body, or FormData for uploads. */
    data?: unknown;
    /** Appended to the URL as a query string (null/undefined values are skipped). */
    query?: Record<string, string | number | boolean | null | undefined>;
    headers?: Record<string, string>;
    signal?: AbortSignal;
    /** Use keepalive for requests that must survive page unload (e.g. saving progress). */
    keepalive?: boolean;
}

export class HttpError<TData = any> extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly data: TData | null,
    ) {
        super(message);
        this.name = 'HttpError';
    }

    /** Laravel validation errors keyed by field (422 responses). */
    get errors(): Record<string, string[]> {
        const errors = (this.data as any)?.errors;

        return errors && typeof errors === 'object' ? errors : {};
    }

    /** First validation error message, if any. */
    get firstError(): string | null {
        const first = Object.values(this.errors)[0];

        return Array.isArray(first) && first.length > 0 ? first[0] : null;
    }
}

export const isHttpError = (error: unknown): error is HttpError =>
    error instanceof HttpError;

/** Whether the error was caused by an aborted request (AbortController). */
export const isAbortError = (error: unknown): boolean =>
    error instanceof DOMException && error.name === 'AbortError';

export function csrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

const resolveTarget = (
    target: HttpTarget,
    method?: HttpMethod,
): { url: string; method: HttpMethod } => {
    if (typeof target === 'string') {
        return { url: target, method: method ?? 'get' };
    }

    const routeMethod = (
        'method' in target ? target.method : target.methods?.[0]
    ) as HttpMethod | undefined;

    return { url: target.url, method: method ?? routeMethod ?? 'get' };
};

const appendQuery = (url: string, query?: HttpOptions['query']): string => {
    if (!query) {
        return url;
    }

    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query)) {
        if (value !== null && value !== undefined) {
            params.append(key, String(value));
        }
    }

    const queryString = params.toString();
    if (queryString === '') {
        return url;
    }

    return `${url}${url.includes('?') ? '&' : '?'}${queryString}`;
};

export async function http<T = any>(
    target: HttpTarget,
    options: HttpOptions = {},
): Promise<T> {
    const { url, method } = resolveTarget(target, options.method);
    const isFormData =
        typeof FormData !== 'undefined' && options.data instanceof FormData;

    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...options.headers,
    };

    if (method !== 'get') {
        headers['X-CSRF-TOKEN'] = csrfToken();
    }

    let body: BodyInit | undefined;
    if (options.data !== undefined && method !== 'get') {
        if (isFormData) {
            body = options.data as FormData;
        } else {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(options.data);
        }
    }

    const response = await fetch(appendQuery(url, options.query), {
        method: method.toUpperCase(),
        headers,
        body,
        credentials: 'same-origin',
        signal: options.signal,
        keepalive: options.keepalive,
    });

    const isJson = (response.headers.get('content-type') ?? '').includes(
        'application/json',
    );
    const payload = isJson
        ? await response.json().catch(() => null)
        : await response.text().catch(() => null);

    if (!response.ok) {
        const message =
            (isJson && (payload as any)?.message) ||
            (isJson && (payload as any)?.error) ||
            `Request failed with status ${response.status}`;

        throw new HttpError(message, response.status, isJson ? payload : null);
    }

    return payload as T;
}

type BodylessOptions = Omit<HttpOptions, 'method' | 'data'>;
type BodyOptions = Omit<HttpOptions, 'method'>;

export const api = {
    get: <T = any>(target: HttpTarget, options: BodylessOptions = {}) =>
        http<T>(target, { ...options, method: 'get' }),
    post: <T = any>(
        target: HttpTarget,
        data?: unknown,
        options: BodyOptions = {},
    ) => http<T>(target, { ...options, data, method: 'post' }),
    put: <T = any>(
        target: HttpTarget,
        data?: unknown,
        options: BodyOptions = {},
    ) => http<T>(target, { ...options, data, method: 'put' }),
    patch: <T = any>(
        target: HttpTarget,
        data?: unknown,
        options: BodyOptions = {},
    ) => http<T>(target, { ...options, data, method: 'patch' }),
    delete: <T = any>(
        target: HttpTarget,
        data?: unknown,
        options: BodyOptions = {},
    ) => http<T>(target, { ...options, data, method: 'delete' }),
};
