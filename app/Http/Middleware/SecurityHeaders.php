<?php

namespace App\Http\Middleware;

use App\Support\AdPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        /** @var Response $response */
        $response = $next($request);

        $isGraphify = $request->routeIs('admin.graphify.*');
        $canEmbedInFrame = $this->canEmbedInSameOriginFrame($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', $canEmbedInFrame ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('Referrer-Policy', (string) config('security.referrer_policy'));
        $response->headers->set('Permissions-Policy', (string) config('security.permissions_policy'));
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // Prevent browsers and intermediate proxies from serving stale HTML/Inertia documents.
        // Hashed Vite assets (/build/assets/*) are immutable, but the HTML shell referencing them
        // must always revalidate with the server so deployments and fixes take effect immediately.
        if (! $request->is('build/*', 'images/*', 'fonts/*', 'favicon.*', 'brand/*')) {
            $contentType = (string) $response->headers->get('Content-Type');
            $isDownload = str_contains((string) $response->headers->get('Content-Disposition'), 'attachment');
            if (! $isDownload && (str_contains($contentType, 'text/html') || $request->header('X-Inertia') || $contentType === '')) {
                $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
                $response->headers->set('Pragma', 'no-cache');
                $response->headers->set('Expires', '0');
            }
        }

        if ($this->shouldSendHsts($request)) {
            $response->headers->set('Strict-Transport-Security', $this->hstsValue());
        }

        $mode = (string) config('security.csp_mode', 'report-only');
        if (in_array($mode, ['report-only', 'enforce'], true)) {
            $header = $mode === 'enforce'
                ? 'Content-Security-Policy'
                : 'Content-Security-Policy-Report-Only';
            $response->headers->set($header, $this->contentSecurityPolicy($request));
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        $nonce = Vite::cspNonce();
        $isGraphify = $request->routeIs('admin.graphify.*');
        $isFilamentAdmin = ! $isGraphify && $request->is('admin', 'admin/*', 'livewire*', 'filament/*');
        $canEmbedInFrame = $this->canEmbedInSameOriginFrame($request);

        $scriptSrc = match (true) {
            $isGraphify => "'self' 'unsafe-inline' https://unpkg.com",
            $isFilamentAdmin => "'self' 'unsafe-inline' 'unsafe-eval' https://js.pusher.com",
            default => "'self' 'nonce-{$nonce}' https://js.pusher.com",
        };

        // AdSense is only whitelisted on the pages that actually load it (see
        // App\Support\AdPolicy). Student pages keep a CSP with no ad origins,
        // so a stray ad frame there is blocked instead of silently served.
        $adsAllowed = AdPolicy::forPath($request->path()) !== null;

        if ($adsAllowed) {
            $scriptSrc .= ' https://pagead2.googlesyndication.com https://*.googlesyndication.com https://adservice.google.com https://*.google.com https://*.gstatic.com';
        }

        $frameSrc = 'https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com';

        if ($adsAllowed) {
            $frameSrc .= ' https://googleads.g.doubleclick.net https://*.doubleclick.net https://*.googlesyndication.com https://tpc.googlesyndication.com https://*.google.com';
        }

        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            'object-src '.($canEmbedInFrame ? "'self'" : "'none'"),
            'frame-ancestors '.($canEmbedInFrame ? "'self'" : "'none'"),
            "form-action 'self'",
            "script-src {$scriptSrc}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
            "font-src 'self' data: https://fonts.bunny.net",
            "img-src 'self' data: blob: https:",
            "media-src 'self' blob: https:",
            "connect-src 'self' https: wss:",
            "frame-src 'self' {$frameSrc}",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
        ];

        $reportUri = trim((string) config('security.csp_report_uri'));
        if ($reportUri !== '') {
            $directives[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $directives);
    }

    private function canEmbedInSameOriginFrame(Request $request): bool
    {
        if ($request->routeIs('admin.graphify.*', 'library.file')) {
            return true;
        }

        return $request->boolean('embed')
            && $request->routeIs('filament.admin.pages.ai-chat', 'filament.admin.pages.ai-assistant-app');
    }

    private function shouldSendHsts(Request $request): bool
    {
        return (bool) config('security.hsts.enabled', true)
            && ($request->isSecure() || app()->isProduction());
    }

    private function hstsValue(): string
    {
        $value = 'max-age='.max(0, (int) config('security.hsts.max_age', 31536000));
        if (config('security.hsts.include_subdomains', true)) {
            $value .= '; includeSubDomains';
        }
        if (config('security.hsts.preload', false)) {
            $value .= '; preload';
        }

        return $value;
    }
}
