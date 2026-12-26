<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * The law of a country that does not exist, enacted the way every rule here is: cited, read by one person and set in
 * force by another. Its tax on sales is 5 of a hundred and from the first day of last month 7 of a hundred, and soap may
 * hold half a part of a hundred of an invented preservative. Only what the platform calls approved law answers for it.
 */
final readonly class LawOfInvention
{
    /** The two letters the standards leave to whoever needs a country that is none. */
    public const PLACE = 'ZZ';

    /** And another of theirs, for which nobody approves anything. What the owner approves for a real country changes no exercise. */
    public const WITHOUT_LAW = 'XZ';

    public const BEFORE = '5';

    public const SINCE = '7';

    public function __construct(private PlaceOfPractice $people, private CountryPackRegistry $packs, private LegalRuleRegistry $rules, private PackDryRuns $dry, private ApprovalGate $gate, private LegalEntityContext $entities) {}

    public function aPlaceWithoutLaw(): void
    {
        Jurisdiction::query()->create(['code' => self::WITHOUT_LAW, 'country_code' => self::WITHOUT_LAW, 'level' => 'country', 'name' => 'Utopia', 'name_ar' => 'يوتوبيا']);
    }

    /** @param  string  $change  the first day of the newer rate */
    public function enact(string $change): void
    {
        $place = Jurisdiction::query()->create(['code' => self::PLACE, 'country_code' => self::PLACE, 'level' => 'country', 'name' => 'Inventia', 'name_ar' => 'إنفنتيا']);
        $writes = $this->people->person('Practice Curator', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $agrees = $this->people->person('Practice Approver', [Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $first = '2020-01-01';
        $eve = CarbonImmutable::parse($change)->subDay()->toDateString();
        $tax = ['unit' => 'percent', 'tax' => 'vat'];

        $this->pack($place, 'value_added_tax', 'PRC.vat', $first, $writes, $agrees, [
            ['practice.vat', RuleOutcome::RATE, 'Tax on sales', 'الضريبة على المبيعات', [[['rate' => self::BEFORE] + $tax, $first, $eve], [['rate' => self::SINCE] + $tax, $change, null]]],
        ]);
        $this->pack($place, 'sector_specific', 'PRC.soap', $first, $writes, $agrees, [
            ['practice.soap', RuleOutcome::PRODUCT_REQUIREMENT, 'Preservative in soap', 'المادة الحافظة في الصابون', [[['subject' => 'ingredient', 'requirement' => 'restricted', 'names' => 'Invented preservative', 'limit' => '0.5', 'unit' => 'percent'], $first, null]]],
        ]);
    }

    /** @param  list<array{0: string, 1: string, 2: string, 3: string, 4: list<array{0: array<string, mixed>, 1: string, 2: string|null}>}>  $rules */
    private function pack(Jurisdiction $place, string $topic, string $code, string $from, User $writes, User $agrees, array $rules): void
    {
        /** @var CountryPack $pack */
        $pack = self::well($this->packs->createPack(['jurisdiction_id' => $place->id, 'topic' => $topic, 'code' => $code, 'title' => 'Practice', 'title_ar' => 'تدريب'], $writes));
        /** @var CountryPackVersion $edition */
        $edition = self::well($this->packs->recordVersion($pack, ['version_label' => '1', 'effective_from' => $from], $writes));

        foreach ($rules as [$key, $kind, $title, $arabic, $versions]) {
            $rule = self::well($this->rules->createRule($pack, ['key' => $key, 'kind' => $kind, 'title' => $title, 'title_ar' => $arabic], $writes));

            $last = null;

            foreach ($versions as $number => [$outcome, $since, $until]) {
                /** @var LegalRuleVersion $version */
                $version = self::well($this->rules->recordVersion($rule, $edition, [
                    'version_label' => (string) ($number + 1), 'expression' => ['always' => true], 'inputs' => [], 'outcome' => $outcome, 'effective_from' => $since, 'effective_to' => $until, 'supersedes_id' => $last,
                    'cases' => [['name' => 'Nothing on record', 'name_ar' => 'لا شيء مسجَّل', 'evidence' => [], 'expects' => RuleEvaluator::evaluate(['always' => true], [], [])->answer]],
                ], $writes));
                $this->rules->cite($version, (int) $this->text($key.' '.$since, $from, $writes)->id, 'Article 1');
                $this->rules->markVersion($version, LegalRuleVersion::REVIEWED, $writes);
                $version->refresh();
                $last = (int) $version->id;
                self::well($this->rules->activate($version, $agrees, $this->yes($this->rules->requestActivation($version, $writes), $agrees)));
            }
        }

        $this->packs->markVersion($edition, CountryPackVersion::REVIEWED, $writes);
        $edition->refresh();
        self::well($this->dry->run($edition, $writes));
        self::well($this->packs->publish($edition, $agrees, $this->yes($this->packs->requestPublication($edition, $writes), $agrees)));
    }

    /** @param  array{0: Approval|null, 1: list<string>}  $asked */
    private function yes(array $asked, User $agrees): int
    {
        /** @var Approval $request */
        $request = self::well($asked);

        return $this->entities->runOverGranted($agrees, fn (): int => (int) self::well($this->gate->approve((int) $request->id, $agrees, (string) $request->payload_digest, null, 'practice'))->id);
    }

    private function text(string $says, string $from, User $by): LegalSourceVersion
    {
        $source = LegalSource::query()->create([
            'country_code' => self::PLACE, 'kind' => 'tax_authority', 'name' => 'Practice gazette, '.$says, 'url' => 'https://gazette.example.test/'.rawurlencode($says), 'original_language' => 'en',
            'trust_tier' => 'official', 'created_by' => $by->id,
        ]);

        return LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id, 'version_label' => '1', 'status' => LegalSourceVersion::ACCEPTED, 'content_digest' => hash('sha256', $says), 'normalised_digest' => hash('sha256', $says),
            'original_text' => $says, 'original_language' => 'en', 'effective_from' => $from, 'verification_state' => LegalSourceVersion::HUMAN_VERIFIED,
            'reviewed_by' => $by->id, 'reviewed_at' => now(), 'recorded_by' => $by->id, 'recorded_at' => now(),
        ]);
    }

    /**
     * @template T
     *
     * @param  array{0: T|null, 1: list<string>, ...}  $did
     * @return T
     */
    private static function well(array $did): mixed
    {
        return $did[1] === [] && $did[0] !== null ? $did[0] : throw new LogicException('The law of invention could not be enacted: '.implode(', ', $did[1]));
    }
}
