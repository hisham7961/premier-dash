<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\NoFileScanner;
use App\Domain\Ai\Attachments\Scanning\SetAside;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * Has the files of a request looked at for malware before anything reads them.
 *
 * On the routes that read a file once and do not keep it as a file: a set of books, a list, a file of
 * records, the schema of a form, a spoken question. A file that is kept can be held until the scanner
 * answers. Here there is nothing to hold, so no answer is a refusal like a finding, and either way nothing
 * was read.
 */
final readonly class ScanUploads
{
    public function __construct(private FileScanner $scanner, private SetAside $aside) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->scanner instanceof NoFileScanner) {
            return $next($request);
        }

        foreach (Arr::dot($request->allFiles()) as $field => $file) {
            // One that did not arrive whole is refused by the page, which says so.
            if (! $file->isValid()) {
                continue;
            }

            $path = (string) $file->getRealPath();
            $verdict = $this->scanner->scan($path);

            if ($verdict->isQuarantined()) {
                $by = $request->user();
                $this->aside->turnedAway($verdict, (string) hash_file('sha256', $path), (int) $file->getSize(), $by instanceof User ? $by : null);

                return self::refused(AttachmentRefused::infected(), (string) $field);
            }

            if ($verdict->isWaiting()) {
                return self::refused(AttachmentRefused::scannerSilent(), (string) $field);
            }
        }

        return $next($request);
    }

    /** In every shape the pages behind this read a refusal in: a sentence, a key, and the field it is about. */
    private static function refused(AttachmentRefused $why, string $field): JsonResponse
    {
        return response()->json([
            'message' => $why->said['en'],
            'message_ar' => $why->said['ar'],
            'problems' => [$why->reason.':file'],
            'details' => [['code' => $why->reason.':file', ...$why->said]],
            'errors' => [$field => [$why->said[app()->getLocale() === 'ar' ? 'ar' : 'en']]],
        ], 422);
    }
}
