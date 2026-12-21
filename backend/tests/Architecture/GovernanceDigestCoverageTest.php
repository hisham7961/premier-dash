<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Governance\GovernanceActKind;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An approval signs the whole of what gets frozen, or it signs nothing.
 *
 * `premier_governance_act_is_frozen` protects twenty columns of a recorded act, and
 * `premier_governance_act_approval_is_real` lets a recording through on one comparison:
 * `payload->>'content_digest' = new.content_digest`. So every frozen column a person writes has to
 * be inside that digest, or there is a sequence that gets a different decision past both triggers
 * — draft, raise the approval, move `decided_on` and `decided_by_body`, record. The digest covered
 * three of the twenty when this test was written, and those two columns were among the seventeen
 * it did not.
 *
 * This reads the trigger out of the migration rather than restating it, because a column added to
 * the freeze and not to {@see GovernanceActKind::SIGNED_COLUMNS} is exactly the regression worth
 * failing on, and a hand-written copy of the list here would be the second place to forget.
 */
final class GovernanceDigestCoverageTest extends TestCase
{
    /**
     * Written by the recording itself, so they cannot be signed before it.
     *
     * The approval's own id, and who recorded it when. A digest that included them could never
     * match: they do not exist when the second person decides.
     *
     * @var list<string>
     */
    private const WRITTEN_BY_THE_RECORDING = ['approval_id', 'recorded_by', 'recorded_at'];

    /**
     * The digest cannot be inside itself.
     *
     * `content_digest` is frozen too, and it is what the other seventeen columns hash TO. Listed
     * separately rather than lumped in above, because the reason it is outside the signature is a
     * different one and a reader of this test has to be able to tell them apart.
     *
     * @var list<string>
     */
    private const THE_DIGEST_ITSELF = ['content_digest'];

    #[Test]
    public function the_digest_covers_every_frozen_column_a_person_writes(): void
    {
        $frozen = $this->frozenColumns();

        self::assertGreaterThan(
            15,
            count($frozen),
            'the freeze trigger could not be read out of the migration, so this test checked nothing',
        );

        $signed = GovernanceActKind::SIGNED_COLUMNS;

        sort($frozen);
        $covered = [...$signed, ...self::WRITTEN_BY_THE_RECORDING, ...self::THE_DIGEST_ITSELF];
        sort($covered);

        self::assertSame(
            $frozen,
            $covered,
            'the columns the freeze protects and the columns the approval signs have drifted apart. '
            .'A frozen column outside the digest can be changed between the approval and the '
            .'recording, which is the one thing this table exists to prevent.',
        );
    }

    /** A column written by the recording is not in the signed set, which would make it unmatchable. */
    #[Test]
    public function nothing_the_recording_writes_is_in_the_signed_set(): void
    {
        foreach (self::WRITTEN_BY_THE_RECORDING as $column) {
            self::assertNotContains(
                $column,
                GovernanceActKind::SIGNED_COLUMNS,
                $column.' does not exist when the approval is decided, so a digest over it never matches',
            );
        }
    }

    /**
     * The same act digests the same however its columns arrive.
     *
     * A date comes off a `Model` as `CarbonImmutable` and out of a request body as a string, and a
     * flag as a bool or as `'1'`. If those digested differently, an approval raised from the stored
     * row would never match the recording that reads the same row through its casts — which fails
     * closed, and so would have been found, but only after the owner met it.
     */
    #[Test]
    public function a_date_digests_the_same_from_a_cast_as_from_a_request_body(): void
    {
        $fromBody = GovernanceActKind::digestOf([
            'legal_entity_id' => 7,
            'kind' => GovernanceActKind::SHARE_TRANSFER,
            'title' => 'Transfer of 400 shares',
            'particulars' => ['shares_transferred' => '400', 'consideration' => '1000000'],
            'decided_on' => '2026-03-04',
            'decided_on_is_unknown' => false,
        ]);

        $fromCasts = GovernanceActKind::digestOf([
            'legal_entity_id' => '7',
            'kind' => GovernanceActKind::SHARE_TRANSFER,
            'title' => 'Transfer of 400 shares',
            // Key order reversed, as a re-encoding would have it.
            'particulars' => ['consideration' => '1000000', 'shares_transferred' => '400'],
            'decided_on' => CarbonImmutable::parse('2026-03-04 00:00:00'),
            'decided_on_is_unknown' => false,
        ]);

        self::assertSame($fromBody, $fromCasts);
    }

    /** And a changed envelope column changes it, which is the whole point. */
    #[Test]
    public function moving_the_decision_date_changes_the_digest(): void
    {
        $act = [
            'legal_entity_id' => 7,
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'title' => 'A resolution',
            'particulars' => ['business' => 'A decision of the board'],
            'decided_by_body' => 'board',
            'decided_on' => '2026-03-04',
        ];

        $moved = [...$act, 'decided_on' => '2025-03-04'];
        $otherBody = [...$act, 'decided_by_body' => 'shareholders_extraordinary'];

        self::assertNotSame(GovernanceActKind::digestOf($act), GovernanceActKind::digestOf($moved));
        self::assertNotSame(GovernanceActKind::digestOf($act), GovernanceActKind::digestOf($otherBody));
    }

    /**
     * The columns `premier_governance_act_is_frozen` compares, read out of the migration.
     *
     * @return list<string>
     */
    private function frozenColumns(): array
    {
        $sql = (string) file_get_contents($this->migrationPath());

        $start = strpos($sql, 'function premier_governance_act_is_frozen()');
        self::assertNotFalse($start, 'the freeze function is not in the migration under that name');

        $body = substr($sql, $start, (int) strpos($sql, '$$ language plpgsql', $start) - $start);

        // The cast is part of one comparison — `new.particulars::text` — so the pattern admits
        // one, and `::text` was how `particulars` escaped the first form of this test.
        preg_match_all('/new\.(\w+)(?:::\w+)? is distinct from old\.\1(?:::\w+)?/', $body, $matches);

        return array_values(array_unique($matches[1]));
    }

    private function migrationPath(): string
    {
        $found = glob(base_path('database/migrations/*governance*.php')) ?: [];

        foreach ($found as $path) {
            if (str_contains((string) file_get_contents($path), 'premier_governance_act_is_frozen')) {
                return $path;
            }
        }

        self::fail('no migration declares premier_governance_act_is_frozen');
    }
}
