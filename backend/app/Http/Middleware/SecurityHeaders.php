<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The response headers that narrow what a browser will do with this page.
 *
 * Set here rather than only in nginx so they hold wherever the app is served from — a local
 * `artisan serve`, a different reverse proxy, a container behind something else. A header
 * that exists only in one deployment's web-server configuration is a header that is missing
 * the first time someone deploys it differently.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            // No sniffing a response into a different type than it was served as.
            'X-Content-Type-Options' => 'nosniff',

            // Clickjacking. The CSP's frame-ancestors says the same thing to newer browsers;
            // this is for the older ones that only understand the header.
            'X-Frame-Options' => 'DENY',

            // A referrer carries the path, and a path here can name a company or an invoice.
            'Referrer-Policy' => 'strict-origin-when-cross-origin',

            /*
             * The microphone is permitted to this origin and to nothing else, because the
             * assistant records spoken questions. Everything else stays forbidden outright.
             *
             * `microphone=(self)` rather than `microphone=*`: a page embedded here could
             * otherwise record through us, and the whole point of recording server-side is
             * that the audio goes only where the owner approved. The dashboard is not
             * embeddable anyway — `frame-ancestors 'none'` — so this is the second lock on a
             * door that is already shut, which is the right number of locks for a microphone.
             */
            'Permissions-Policy' => 'camera=(), microphone=(self), geolocation=(), payment=(), usb=(), interest-cohort=()',

            // A private dashboard has no business in a search index or a web archive.
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ];

        // HSTS is only meaningful over HTTPS, and setting it on a plain-HTTP development
        // request would pin localhost to HTTPS in the developer's browser for a year.
        if ($request->secure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if (! $request->is('api/*')) {
            $headers['Content-Security-Policy'] = self::contentSecurityPolicy();
        }

        foreach ($headers as $name => $value) {
            // Never overwrite a header a response set deliberately — a download's own
            // Content-Disposition handling, for instance.
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    /**
     * The policy for the dashboard page itself.
     *
     * Scripts are first-party only: the build is self-hosted, there is no CDN and no tag
     * manager, so a policy that admits a third-party script would admit it for nothing.
     * Styles allow inline because Vue writes `style` attributes for the few values that are
     * computed — a progress bar's width — and an inline style attribute cannot carry script.
     *
     * A page that shows a paper in place holds it as a `blob:` it fetched itself, and a browser
     * draws a PDF with a viewer that both the frame and the object rule can stop. Only that page
     * asks for the two to be opened, and only to its own.
     */
    public static function contentSecurityPolicy(bool $showsPapers = false): string
    {
        $fontHosts = 'https://fonts.googleapis.com https://fonts.gstatic.com';

        // Vite's dev server injects an inline module preamble and a hot-reload client, and
        // neither is first-party in the browser's sense. Production serves a built bundle
        // with no inline script at all, so the policy that matters stays strict.
        $scriptSrc = app()->environment('local')
            ? "script-src 'self' 'unsafe-inline' http://localhost:* http://127.0.0.1:*"
            : "script-src 'self'";

        return implode('; ', [
            "default-src 'self'",
            $scriptSrc,
            "style-src 'self' 'unsafe-inline' {$fontHosts}",
            "font-src 'self' data: {$fontHosts}",
            "img-src 'self' data: blob:",
            "connect-src 'self'",
            ...($showsPapers ? ["frame-src 'self' blob:", "object-src 'self' blob:"] : ["object-src 'none'"]),
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            'upgrade-insecure-requests',
        ]);
    }
}
