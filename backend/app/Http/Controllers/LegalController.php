<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The one page this installation serves without authentication.
 *
 * Both app stores require a privacy policy at a URL their reviewer can open, and a
 * reviewer has no account here. The text is the repository's own `docs/legal/`
 * documents rendered as a page, so there is a single copy to keep current rather than
 * one in the repository and another pasted into a store console.
 */
final class LegalController extends Controller
{
    /** The languages the policy exists in. The first is the fallback. */
    private const LANGUAGES = ['ar' => 'العربية', 'en' => 'English'];

    public function privacy(Request $request): View
    {
        $language = (string) $request->query('lang', '');

        // The browser's own language where it names one, as on every page that asks for no signing in.
        if ($language === '' && $request->headers->has('Accept-Language')) {
            $language = (string) $request->getPreferredLanguage(['en', 'ar']);
        }

        if (! array_key_exists($language, self::LANGUAGES)) {
            $language = in_array(app()->getLocale(), array_keys(self::LANGUAGES), true)
                ? app()->getLocale()
                : array_key_first(self::LANGUAGES);
        }

        return view('legal', [
            'title' => $language === 'ar' ? 'سياسة الخصوصية' : 'Privacy policy',
            'language' => $language,
            'direction' => $language === 'ar' ? 'rtl' : 'ltr',
            // The documents are written by hand and live in the repository, so there is
            // no untrusted input here and the renderer's HTML passes through as written.
            'body' => Str::markdown($this->document("privacy.{$language}.md")),
        ]);
    }

    private function document(string $name): string
    {
        $path = base_path('../docs/legal/'.$name);

        abort_unless(is_file($path), 404);

        return (string) file_get_contents($path);
    }
}
