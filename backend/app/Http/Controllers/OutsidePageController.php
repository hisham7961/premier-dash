<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The pages for somebody who holds a link and no session here.
 *
 * What is served is the page and nothing about the link: the page itself takes the word from behind
 * the `#`, and sends it in a header or in the body of what it asks for. Nothing in between keeps a
 * copy, no page after this one is told where the reader came from, and no script but ours runs.
 */
final class OutsidePageController extends Controller
{
    /** The pages that draw a paper in place, and so need a browser to be told that they may. */
    private const SHOWS_PAPERS = ['room'];

    public function __invoke(Request $request, string $page): Response
    {
        return response()->view('outside', ['boot' => [
            'appName' => config('premier.app_name', 'Premier Dashboard'),
            'page' => $page,
            'locale' => $this->language($request),
            'timezone' => config('premier.business_timezone', 'Asia/Kuwait'),
            'apiBase' => '/api/v1',
        ]])->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
            'Content-Security-Policy' => SecurityHeaders::contentSecurityPolicy(in_array($page, self::SHOWS_PAPERS, true)),
        ]);
    }

    /**
     * What the reader's browser asks for, since nothing else is known of them.
     *
     * English for a browser that asks for neither of the two: whoever reads French is likelier to
     * read English than Arabic. The language of this installation for one that asks for none.
     */
    private function language(Request $request): string
    {
        return $request->headers->has('Accept-Language')
            ? (string) $request->getPreferredLanguage(['en', 'ar'])
            : (string) config('app.locale', 'ar');
    }
}
