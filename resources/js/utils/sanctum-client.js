/**
 * Sanctum SPA Cookie 認証用の fetch ラッパー（CSRF の二段防御）。
 *
 * 1. `GET /sanctum/csrf-cookie` で `XSRF-TOKEN` Cookie を発行してもらう（初回 / 419 のとき）
 * 2. Cookie から値を読み、`X-XSRF-TOKEN` ヘッダに載せて送る（URL デコード必須）
 *
 * セッション Cookie を伴う認証なので `credentials: 'include'` を指定する。
 * 同一オリジンでは `same-origin` と同じ挙動で、将来 BE-FE を別オリジンにしても変更なしで動く
 * （その場合は stateful ドメイン / CORS の設定が別途必要）。
 */

const CSRF_COOKIE_URL = '/sanctum/csrf-cookie';

function readXsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : null;
}

async function ensureCsrfCookie({ force = false } = {}) {
    if (!force && readXsrfToken()) return;
    await fetch(CSRF_COOKIE_URL, {
        method: 'GET',
        credentials: 'include',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
}

async function request(method, url, retried = false) {
    const isWrite = method !== 'GET';
    if (isWrite) await ensureCsrfCookie();

    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    if (isWrite) {
        const token = readXsrfToken();
        if (token) headers['X-XSRF-TOKEN'] = token;
    }

    const response = await fetch(url, { method, headers, credentials: 'include' });

    // CSRF トークン失効(419)は Cookie を取り直して 1 回だけ再試行する
    if (response.status === 419 && isWrite && !retried) {
        await ensureCsrfCookie({ force: true });
        return request(method, url, true);
    }

    const isJson = (response.headers.get('content-type') ?? '').includes('application/json');
    const payload = isJson ? await response.json() : null;

    if (!response.ok) {
        const error = new Error(`HTTP ${response.status}`);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

export const sanctumGet = (url) => request('GET', url);
export const sanctumPost = (url) => request('POST', url);
