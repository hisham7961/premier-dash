<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\ProductAdverseEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * A recall is decided here and announced by people, and what is written about somebody who was hurt
 * is read on one screen and nowhere else.
 *
 * Both are promises about code that does not exist, so this reads the code that does.
 */
final class ProductCasesStayInsideTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> what it would be => how it would be written */
    private const WAYS_OUT = [
        'an HTTP client' => '/\bHttp::|Illuminate\\\\Http\\\\Client|GuzzleHttp|\bcurl_\w+\s*\(|\bfsockopen\s*\(|\bstream_socket_client\s*\(/',
        'the mailer' => '/\bMail::|\bMailable\b|\bMailMessage\b/',
        'a notification to somebody' => '/\bNotification::|->notify\s*\(|Domain\\\\Notifications/',
        'a job that would do it later' => '/::dispatch\w*\s*\(|\bdispatch\s*\(|\bBus::|\bQueue::/',
        'a shell' => '/\b(exec|shell_exec|passthru|proc_open|popen|system)\s*\(/',
        'Odoo' => '/Domain\\\\Odoo|OdooProvider|ProviderFactory/',
    ];

    #[Test]
    public function nothing_in_the_product_code_can_reach_anybody_outside_this_business(): void
    {
        $sources = $this->sources([
            'app/Domain/Legal/Products',
            ...array_map(
                static fn (string $path): string => str_replace(base_path().'/', '', $path),
                glob(base_path('app/Http/Controllers/Api/V1/Legal/LegalProduct*Controller.php')) ?: [],
            ),
        ]);

        self::assertGreaterThan(15, count($sources), 'this guard found next to nothing to read');

        $found = [];

        foreach ($sources as $file => $code) {
            foreach (self::WAYS_OUT as $what => $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $found[] = "{$file} uses {$what}";
                }
            }
        }

        self::assertSame([], $found, implode("\n", $found));
    }

    #[Test]
    public function no_text_can_be_recorded_as_sent(): void
    {
        self::assertSame(['draft', 'approved', 'withdrawn'], ProductSafetyVocabulary::TEXT_STATES);
    }

    #[Test]
    public function what_is_written_about_a_person_reaches_no_report_no_export_and_no_assistant(): void
    {
        $sources = $this->sources([
            'app/Domain/Reporting', 'app/Domain/Ai', 'app/Domain/Intelligence', 'app/Domain/Analytics',
            'app/Domain/Notifications', 'app/Jobs', 'app/Http/Controllers/Api/V1/ExportController.php',
        ]);

        self::assertGreaterThan(100, count($sources), 'this guard found next to nothing to read');

        // `assessment` and `narrative` are ordinary words, so the table and the model stand for them.
        $names = ['ProductAdverseEvent', 'product_adverse_events', 'patient_description', 'reporter_contact', 'reporter_name'];
        self::assertSame([], array_diff(['patient_description', 'reporter_contact', 'reporter_name'], ProductAdverseEvent::PERSONAL));

        $found = [];

        foreach ($sources as $file => $code) {
            foreach ($names as $name) {
                if (str_contains($code, $name)) {
                    $found[] = "{$file} reads {$name}";
                }
            }
        }

        self::assertSame([], $found, implode("\n", $found));
    }

    /** The second line, if somebody ever does hand these words to an assistant. */
    #[Test]
    public function words_about_a_person_are_refused_to_a_hosted_model_however_far_it_is_approved(): void
    {
        $classification = Classification::RESTRICTED;

        foreach (Classification::ceilings() as $approvedFor) {
            self::assertFalse(
                OutboundPolicy::decide($classification, $this->hosted($approvedFor))->allowed,
                "a hosted model approved for {$approvedFor} was given a person's details in protected mode",
            );
        }

        // With protection switched off, everything short of an approval for exactly this still refuses.
        AiSettings::put(AiSettings::PRIVACY_MODE, AiSettings::PRIVACY_APPROVED);
        self::assertFalse(OutboundPolicy::decide($classification, $this->hosted(Classification::CONFIDENTIAL))->allowed);
    }

    /**
     * Every reason these writers give, and every finding, has a sentence in both languages, and no
     * sentence is kept for a reason nobody gives.
     */
    #[Test]
    public function every_reason_has_a_sentence_and_every_sentence_a_reason(): void
    {
        $code = implode("\n", $this->sources(['app/Domain/Legal/Products']));
        $english = require lang_path('en/legal_products.php');
        $arabic = require lang_path('ar/legal_products.php');

        foreach (['problems', 'findings', 'batches'] as $group) {
            self::assertSame([], array_diff_key($english[$group], $arabic[$group]), "{$group} missing in Arabic");
            self::assertSame([], array_diff_key($arabic[$group], $english[$group]), "{$group} missing in English");

            foreach (array_keys($english[$group]) as $key) {
                self::assertStringContainsString("'{$key}'", $code, "nothing gives the reason {$group}.{$key}");
            }
        }

        // The other way round: a reason is a list handed back beside a null, or added to `$problems`.
        preg_match_all("/\\\$problems\[\] = '([a-z_]+)'|\[null, \['([a-z_]+)'\]\]/", $code, $given);
        $given = array_values(array_unique(array_filter([...$given[1], ...$given[2]])));

        self::assertGreaterThan(50, count($given));
        self::assertSame([], array_values(array_diff($given, array_keys($english['problems']))), 'a reason has no sentence');
    }

    private function hosted(string $approvedFor): AiModel
    {
        static $sequence = 0;
        $sequence++;

        $provider = AiProvider::query()->create([
            'key' => 'hosted-'.$sequence, 'name' => 'A hosted provider', 'name_ar' => 'مزوّد مستضاف', 'kind' => 'openai',
            'is_local' => false, 'max_classification' => $approvedFor, 'approved_at' => now(), 'is_enabled' => true,
        ]);

        return AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'model-'.$sequence, 'name' => 'A model', 'name_ar' => 'نموذج', 'is_enabled' => true,
        ]);
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, string> file => its code, without its comments
     */
    private function sources(array $paths): array
    {
        $found = [];

        foreach ($paths as $path) {
            $full = base_path($path);

            if (is_file($full)) {
                $found[$path] = $this->withoutComments((string) file_get_contents($full));

                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $name = str_replace(base_path().'/', '', $file->getPathname());
                    $found[$name] = $this->withoutComments((string) file_get_contents($file->getPathname()));
                }
            }
        }

        return $found;
    }

    private function withoutComments(string $source): string
    {
        return implode('', array_map(
            static fn (array|string $token): string => match (true) {
                is_string($token) => $token,
                in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) => ' ',
                default => $token[1],
            },
            token_get_all($source),
        ));
    }
}
