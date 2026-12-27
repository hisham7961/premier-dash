<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Everything kept in the shared cache, and what its key is made of.
 *
 * The cache has no scope of its own. An answer that depends on who asked is handed to the next reader
 * unless their access is part of the key, and nothing about the code that reads it back looks wrong.
 */
final class CachedAnswersNameTheirReaderTest extends TestCase
{
    /**
     * An answer worked out for somebody, and what its key says about them.
     *
     * @var array<string, list<string>>
     */
    private const DEPENDS_ON_THE_READER = [
        // What a page was given last, as digests: by the office, the reader, and the house and every right the answer rests on.
        'Domain/Workforce/Office/Projection.php' => ['{$office->id}', '{$reader->id}', '{$standsOn}'],
        'Domain/Analytics/KpiService.php' => ['$context->fingerprint(', '$permissions'],
        'Domain/Intelligence/Insights/InsightCache.php' => ['$context->fingerprint(', '$permissions'],
        'Domain/Intelligence/Abc/KeptRanking.php' => ['$context->fingerprint(', '$permissions'],
        // Its scope is a snapshot with no fingerprint of its own, so the key writes the parts out.
        'Domain/Quality/QualityCache.php' => ["':c'.implode('.', \$companies)", "':n'.implode('.', \$connections)", '$permissions'],
        // Whoever keeps an answer says what it rests on through `Legal\Tower\RestsOn::behind()`, which names the
        // reader with their rights and view, or for a figure of a company through the fingerprint of its scope with
        // every right on record: `KeptCashFlowTest` holds each caller to its own.
        // The brief, who asked, for whom and the words of it, so that one request sent twice is one task.
        'Domain/Strategy/Office/BriefWork.php' => ['[$brief->id, $by->id, $for?->id, $ask->title, $ask->detail, $ask->targetOn]'],
        // The reader with every permission and company of theirs, beside the company, its day, its profile and what was written of it last.
        'Domain/Strategy/Office/Tower.php' => ['$company, $days->key()', '(int) $reader->id', '$reader->grantedPermissionKeys()', '$reader->companyPermissions()', 'CompanyAuthority::standingAtEntities($reader)'],
        'Domain/Support/KeptAnswer.php' => ['hash(\'sha256\', $rests)'],
    ];

    /**
     * The same for everybody, or known only to one person by an unguessable key.
     *
     * @var array<string, string>
     */
    private const THE_SAME_FOR_EVERYBODY = [
        'Domain/Access/FederatedToken.php' => 'the public keys of an outside sign-in',
        'Domain/Access/LoginChallenge.php' => 'half of a sign-in, under the hash of a token only that browser has',
        'Domain/Access/SecondFactorCheck.php' => 'that a code of a second factor was used, for as long as the code lives, and no answer',
        'Domain/Access/TimingDigest.php' => 'a made-up password hash, so that an unknown name takes as long as a known one',
        'Domain/Ai/Attachments/Scanning/ScannerStanding.php' => 'when the malware scanner was first missed, which is the same for everybody',
        'Domain/Ai/Gateway/AiSettings.php' => 'forgets a platform setting it has changed',
        'Domain/Ai/Gateway/Breaker.php' => 'how often the assistant has failed lately',
        'Domain/Analytics/KpiCacheVersion.php' => 'a number that moves when new figures arrive',
        'Domain/Legal/Capabilities/CapabilityStates.php' => 'which parts of the centre are off, for everybody, a place or an entity by its number; it is only asked about one the reader holds',
        'Domain/Legal/DataRooms/RoomGuests.php' => 'that a link nobody made was already written down this hour, and no answer',
        'Domain/Legal/Tower/KeptParts.php' => 'the taxes and the readiness of one company for one reader: their view and rights, the version of every record, rule, rate and book behind them, and the day',
        'Domain/Money/CurrencyConverter.php' => 'the currency a company keeps its books in',
        'Domain/Money/CurrencyPrecision.php' => 'how many decimals each currency has',
        'Domain/Notifications/Push/GoogleServiceAccount.php' => 'the platform\'s own key for sending to phones',
        'Domain/Support/Breaker.php' => 'how often one account has failed lately, under a key with its number',
        'Domain/Connect/Life/OrderedReport.php' => 'where a report stands that was ordered when an account was tried, under its account, its source, its version and its right, and nothing of the report',
        'Domain/Connect/Way/Breakers.php' => 'the breaker of one account, under a key with its number, and no answer',
        'Domain/Connect/Way/Gate.php' => 'the breaker of one account, under a key with its number, and no answer',
        'Domain/Connect/Way/Pace.php' => 'when one account was asked last, how much is left to it and how often it was asked today, and no answer',
        'Domain/Connect/Way/Consent.php' => 'that somebody began to give a right, for ten minutes and to be used once',
        'Domain/Odoo/CircuitBreaker.php' => 'how often a connection has failed lately',
        'Domain/Platform/PlatformState.php' => 'whether the platform is set up',
        'Domain/Platform/Restore/KeptInRedis.php' => 'keeps nothing: it empties the cache after a restore',
        'Domain/Reporting/Definition/ReportAvailability.php' => 'whether the books hold what a report needs, and never a figure',
        'Domain/Sync/AccountCheck.php' => 'that an account carried over was asked how it is doing within the quarter hour, and no answer',
        'Domain/Sync/DataSource.php' => 'whether a connection holds demo rows beside live ones',
        'Domain/Workforce/Academy/Place/TakenBack.php' => 'keeps nothing: it puts the cache of everybody aside while a trial lasts',
        'Domain/Workforce/Quality/Auditing.php' => 'up to which moment the finished work of an office was gone over, and no answer',
        'Domain/Workforce/Tower/HealthOfRunning.php' => 'when a command of the clock looked last, the same for everybody who may read the health of the running, and no answer',
        'Domain/Workforce/Office/Seats.php' => 'that the house of an office was tried to be brought up to date a moment ago, and no answer',
        'Http/Middleware/KeepAdvisersToTheirEngagement.php' => 'that a page an adviser opened was already written down this hour, and no answer',
        'Http/Middleware/RecordRefusedRecoveries.php' => 'that somebody met the limit of a recovery was already written down this hour, and no answer',
        'Jobs/Strategy/WriteABrief.php' => 'the company, the kind and the days of a brief somebody asked for: how far it is, which everybody who reads its list is told',
        'Models/AppSetting.php' => 'platform settings',
        'Models/Currency.php' => 'which currencies are in use',
    ];

    /** Keeps only that something was done: a mark that says yes, with no answer in it. */
    private const ONLY_A_MARK = [
        'Domain/Access/SecondFactorCheck.php', 'Domain/Legal/DataRooms/RoomGuests.php', 'Domain/Workforce/Office/Seats.php',
        'Http/Middleware/KeepAdvisersToTheirEngagement.php', 'Http/Middleware/RecordRefusedRecoveries.php',
    ];

    /** Of the centre, and keeps switches: tables with nothing in them but a part, a number and whether it is on. */
    private const ONLY_SWITCHES = ['Domain/Legal/Capabilities/CapabilityStates.php'];

    #[Test]
    public function every_use_of_the_cache_is_listed_with_what_its_key_is_made_of(): void
    {
        $found = array_keys($this->uses());
        $listed = [...array_keys(self::DEPENDS_ON_THE_READER), ...array_keys(self::THE_SAME_FOR_EVERYBODY)];
        sort($found);
        sort($listed);

        self::assertSame($listed, $found, 'Say what each key is made of. An answer that depends on who asked carries the fingerprint of their scope.');
    }

    #[Test]
    public function what_depends_on_the_reader_says_in_its_key_what_they_may_reach(): void
    {
        foreach (self::DEPENDS_ON_THE_READER as $file => $parts) {
            foreach ($parts as $part) {
                self::assertStringContainsString($part, $this->uses()[$file] ?? '', "{$file} keeps an answer under a key that does not say for whom it was worked out");
            }
        }
    }

    /** Legal records have readers of their own, so nothing read from them is the same for everybody. */
    #[Test]
    public function nothing_read_from_a_legal_record_is_kept_without_the_legal_scope_in_its_key(): void
    {
        $unnamed = [];

        foreach ($this->uses() as $file => $source) {
            $legal = str_starts_with($file, 'Domain/Legal/') || preg_match('/^use App\\\\(Models\\\\Legal|Domain\\\\Legal\\\\)/m', $source) === 1;

            if (in_array($file, self::ONLY_A_MARK, true)) {
                self::assertDoesNotMatchRegularExpression('/\bCache::(?!add\([^;]*, true, )/', $source, $file.' keeps something other than a mark');
            } elseif (in_array($file, self::ONLY_SWITCHES, true)) {
                self::assertSame(1, preg_match('/Cache::remember\((.*?)\n        \}\);/s', $source, $kept), $file);
                preg_match_all('/::table\(\'(\w+)\'\)|\b(\w+)::query\(/', $kept[1], $read);
                self::assertSame(['legal_module_switches', 'legal_entity_module_switches'], $read[1], $file.' keeps something other than switches');
            } elseif ($legal && ! str_contains($source, 'cacheFingerprint(')) {
                $unnamed[] = $file;
            }
        }

        self::assertSame([], $unnamed, 'Put LegalEntityContext::cacheFingerprint() in the key of whatever is kept from a legal record.');
    }

    /** @return array<string, string> file under `app/` => what it says, for each that puts anything in the cache or takes it out */
    private function uses(): array
    {
        static $uses = null;

        if ($uses !== null) {
            return $uses;
        }

        $uses = [];
        $root = realpath(__DIR__.'/../../app').'/';

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = str_ends_with((string) $file, '.php') ? (string) file_get_contents((string) $file) : '';
            // A lock keeps nothing: it has no answer in it to hand to anybody.
            $kept = preg_match('/\bCache::(?!lock\(|getStore\()\w+\(|\bcache\(|\bCache\\\\(?:Repository|Factory)\b/', $source) === 1;

            // The provider that builds a service hands it the cache and keeps nothing itself.
            if ($kept && ! str_ends_with((string) $file, 'ProviderFactory.php') && ! str_contains((string) $file, '/Providers/')) {
                $uses[str_replace($root, '', (string) $file)] = $source;
            }
        }

        self::assertNotSame([], $uses);

        return $uses;
    }
}
