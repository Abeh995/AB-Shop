/**
 * Cloudflare Worker Reverse Proxy for Google Gemini API (Iran Hosting Bypass)
 *
 * Why this exists:
 * Shared PHP hosts located inside Iran are geo-blocked (HTTP 403 / timeout) when
 * connecting directly to generativelanguage.googleapis.com. Deploying this tiny
 * Worker on Cloudflare's free tier gives your AB-Socks admin panel a clean HTTPS
 * endpoint that relays requests to Google's official v1beta models API.
 *
 * Quick Deployment (Cloudflare Free Tier):
 * 1. Log in to https://dash.cloudflare.com -> Workers & Pages -> Create -> Create Worker.
 * 2. Paste this entire file into the Worker editor and click "Deploy".
 * 3. (Optional) Bind a custom subdomain (e.g. gemini-proxy.yourdomain.ir) under
 *    Worker Settings -> Domains & Routes if *.workers.dev is throttled on your host.
 * 4. Copy the Worker base URL (without trailing slash, e.g. https://my-gemini.workers.dev)
 *    into Admin Panel -> Settings -> SEO & Social -> Gemini Endpoint URL.
 *
 * Security notes:
 * - Only paths matching ^/v1beta/models/ are forwarded; all other paths return 403.
 * - Your Gemini API key is NEVER stored in this script; it is forwarded per-request
 *   from PHP via the `x-goog-api-key` header.
 */

const UPSTREAM_ORIGIN = 'https://generativelanguage.googleapis.com';
const ALLOWED_PATH_PATTERN = /^\/v1beta\/models(\/[a-zA-Z0-9._:-]+)?$/;

const CORS_HEADERS = {
  'Access-Control-Allow-Origin': '*',
  'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
  'Access-Control-Allow-Headers': 'Content-Type, Accept, x-goog-api-key',
  'Access-Control-Max-Age': '86400',
};

function withCors(headers = {}) {
  return { ...CORS_HEADERS, ...headers };
}

export default {
  async fetch(request) {
    if (request.method === 'OPTIONS') {
      return new Response(null, { status: 204, headers: withCors() });
    }

    const url = new URL(request.url);
    if (!ALLOWED_PATH_PATTERN.test(url.pathname)) {
      return new Response(
        JSON.stringify({ error: { code: 403, message: 'Forbidden path' } }),
        {
          status: 403,
          headers: withCors({ 'Content-Type': 'application/json; charset=utf-8' }),
        }
      );
    }

    if (request.method !== 'POST' && request.method !== 'GET') {
      return new Response(
        JSON.stringify({ error: { code: 405, message: 'Method not allowed' } }),
        {
          status: 405,
          headers: withCors({ 'Content-Type': 'application/json; charset=utf-8' }),
        }
      );
    }

    const upstreamUrl = `${UPSTREAM_ORIGIN}${url.pathname}${url.search}`;
    const forwardHeaders = new Headers();

    const contentType = request.headers.get('Content-Type');
    if (contentType) {
      forwardHeaders.set('Content-Type', contentType);
    }

    const accept = request.headers.get('Accept');
    if (accept) {
      forwardHeaders.set('Accept', accept);
    }

    const apiKey = request.headers.get('x-goog-api-key');
    if (apiKey) {
      forwardHeaders.set('x-goog-api-key', apiKey);
    }

    const init = {
      method: request.method,
      headers: forwardHeaders,
    };

    if (request.method !== 'GET' && request.method !== 'HEAD') {
      init.body = request.body;
    }

    const upstreamResponse = await fetch(upstreamUrl, init);
    const responseHeaders = new Headers(upstreamResponse.headers);
    for (const [key, value] of Object.entries(CORS_HEADERS)) {
      responseHeaders.set(key, value);
    }

    return new Response(upstreamResponse.body, {
      status: upstreamResponse.status,
      statusText: upstreamResponse.statusText,
      headers: responseHeaders,
    });
  },
};
