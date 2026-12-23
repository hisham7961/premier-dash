<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Nothing in the correspondence module sends anything — V4 §23 R23.17.
 *
 * The owner's one hard prohibition in §23 is his own sentence: *"عدم إرسال الردود الرسمية دون
 * اعتماد"* — official replies do not go out without approval. The normative section goes further
 * and forbids promising an integration that does not exist. This platform has never sent an email:
 * there is no `Mailable` under `app/`, `config/mail.php` defaults to the log driver, and there is
 * no WhatsApp or SMS transport anywhere.
 *
 * So `sent` on a correspondence thread means *a person sent this and recorded that they did*,
 * against an approval of the exact payload. It does not mean the platform transmitted anything, and
 * this test is what keeps that true as the module grows: the day somebody adds an HTTP client here
 * to "just post the reply to the portal", the build goes red before the code goes anywhere.
 *
 * `LayeringTest::only_the_odoo_layer_makes_an_outbound_odoo_request` is the precedent shape. This
 * one is stricter, because that rule asks *where* a request may be made and this one says *not
 * here, at all* — a correspondence module that can reach the network is one credential away from
 * filing on an owner's behalf.
 */
final class NoOutboundCorrespondenceTest extends TestCase
{
    /**
     * The files that make up the correspondence and document module.
     *
     * Listed by path rather than discovered by namespace, because the controllers are not in the
     * domain namespace and the whole point is that *no part of the feature* transmits — including
     * the HTTP layer, which is where a "post it to the portal" button would actually be wired.
     *
     * @var list<string>
     */
    private const AREAS = [
        'app/Domain/Legal/Documents',
        'app/Http/Controllers/Api/V1/Legal/CompanyMailboxController.php',
        'app/Http/Controllers/Api/V1/Legal/LegalCorrespondenceController.php',
        'app/Http/Controllers/Api/V1/Legal/LegalCorrespondenceWorkController.php',
        'app/Http/Controllers/Api/V1/Legal/LegalReplyController.php',
        'app/Http/Controllers/Api/V1/Legal/LegalProductCaseLetterController.php',
        'app/Domain/Legal/Products/ProductCaseLetters.php',
        // A contract is written here and taken outside by a person.
        'app/Http/Controllers/Api/V1/Legal/LegalContractTextController.php',
        'app/Http/Support/ContractTextView.php',
        'app/Providers/Legal/ContractPapers.php',
        'app/Http/Controllers/Api/V1/Legal/LegalDocumentController.php',
        'app/Http/Controllers/Api/V1/Legal/LegalDocumentLinkController.php',
        'app/Http/Controllers/Api/V1/Legal/LegalDocumentReadingController.php',
        'app/Http/Support/LegalCorrespondenceView.php',
        'app/Http/Support/LegalDocumentDelivery.php',
        'app/Http/Support/LegalDocumentView.php',
        'app/Jobs/ReadLegalDocument.php',
        'app/Console/Commands/GradeCorrespondence.php',
        'app/Console/Commands/PruneLegalDocuments.php',
    ];

    /**
     * Every way this codebase could reach the outside world.
     *
     * Each pattern is one that exists somewhere in the tree today or is the obvious name somebody
     * would reach for: the HTTP facade and its injected factory, Laravel's mail and notification
     * surfaces, and the two raw escapes. `exec`-shaped calls are included because `curl` in a
     * `shell_exec` is an outbound request with extra steps.
     *
     * @var array<string, string>
     */
    private const FORBIDDEN = [
        'the HTTP facade' => '/\bHttp::(withHeaders|withToken|withOptions|withBasicAuth|post|get|put|patch|delete|send|acceptJson|baseUrl|timeout)\b/',
        'an injected HTTP client' => '/Http\\\\Client\\\\(Factory|PendingRequest)\b/',
        'the mailer' => '/\bMail::(to|send|queue|raw|later)\b|\bMailable\b|\bMailMessage\b/',
        'a notification' => '/\bNotification::(send|route|sendNow)\b|\bNotifiable\b/',
        'a raw socket or stream' => '/\b(fsockopen|stream_socket_client|curl_init|curl_setopt|curl_exec)\s*\(/',
        'a shell' => '/\b(exec|shell_exec|passthru|proc_open|popen|system)\s*\(/',
    ];

    #[Test]
    public function no_part_of_the_correspondence_module_can_reach_the_outside_world(): void
    {
        $files = $this->files();

        self::assertNotEmpty($files, 'no correspondence sources were found — this guard would be vacuous');

        $offenders = [];

        foreach ($files as $relative => $source) {
            // Comments are stripped first: this very file's neighbours explain at length what they
            // deliberately do *not* do, and a prose mention of `Mail::to` is not a call to it.
            $code = $this->withoutComments($source);

            foreach (self::FORBIDDEN as $what => $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $offenders[] = $relative.' uses '.$what;
                }
            }
        }

        self::assertSame(
            [],
            $offenders,
            "The correspondence module must not transmit anything.\n".implode("\n", $offenders)
            ."\nR23.17: a transmission step is surfaced to the user as explicitly unavailable, never "
            .'as a button that silently does nothing — and never as one that quietly works.',
        );
    }

    #[Test]
    public function the_correspondence_payload_tells_a_client_that_transmission_is_blocked(): void
    {
        /*
         * The other half of R23.17, which an absence test cannot cover: a module that sends nothing
         * and says nothing leaves a client free to draw a Send button. So every payload and both
         * catalogues carry `transmission => blocked`, and this holds the string to the file.
         */
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/Api/V1/Legal/LegalCorrespondenceController.php'));

        self::assertGreaterThanOrEqual(
            3,
            substr_count($controller, "'transmission' => 'blocked'"),
            'the index meta, the vocabulary meta and every thread payload each say it',
        );
    }

    /** @return array<string, string> relative path => source */
    private function files(): array
    {
        $found = [];

        foreach (self::AREAS as $area) {
            $path = base_path($area);

            if (is_file($path)) {
                $found[$area] = (string) file_get_contents($path);

                continue;
            }

            // A file that was moved would otherwise leave this guard without a word.
            self::assertDirectoryExists($path, $area.' is named here and is not in the tree');

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            ) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $found[substr($file->getPathname(), strlen(base_path()) + 1)] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $found;
    }

    private function withoutComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                $out .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1];

                continue;
            }

            $out .= $token;
        }

        return $out;
    }
}
