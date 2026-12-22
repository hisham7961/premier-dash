<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Legal\Workspace\ObligationReading;
use App\Domain\Legal\Workspace\RemediationReading;
use App\Domain\Legal\Workspace\StandingReading;
use App\Models\Jurisdiction;

/**
 * The gaps in the entity's file, as the readings the assistant answers from see them.
 *
 * A duty nobody could decide is one gap for its rule, and not one for every month it comes round.
 */
final class GapsOnFile
{
    public const DUTY_LATE = 'obligation_overdue';

    public const REGISTRATION_LAPSED = 'registration_lapsed';

    public const NOT_REGISTERED = 'duty_applies_with_no_registration_on_record';

    public function __construct(
        private readonly StandingReading $standing,
        private readonly ObligationReading $duties,
        private readonly RemediationReading $remedies,
    ) {}

    /**
     * @return list<array{gap: string, key: string, needs_permission: string, obligation_id: ?int, rule_version_id: ?int, jurisdiction: ?string, topic: ?string, detail: ?string}>
     */
    public function of(OfficerTurn $turn): array
    {
        $standing = $this->standing->read($turn->today);
        $found = [];

        // The remedies carry neither the place without law nor the kind of registration that ended.
        foreach ($standing['coverage_unknown'] as $uncovered) {
            $found['no_law:'.$uncovered['jurisdiction_id']] = [
                'gap' => 'no_legal_coverage', 'needs_permission' => null, 'obligation_id' => null, 'rule_version_id' => null,
                'jurisdiction' => self::codeOf((int) $uncovered['jurisdiction_id']), 'topic' => null, 'detail' => null,
            ];
        }

        foreach ($standing['gaps'] as $gap) {
            $found[mb_substr($gap['gap'].':'.$gap['jurisdiction'].':'.($gap['topic'] ?? $gap['detail']), 0, 160)] = [
                'gap' => (string) $gap['gap'], 'needs_permission' => null, 'obligation_id' => null, 'rule_version_id' => null,
                'jurisdiction' => $gap['jurisdiction'], 'topic' => $gap['topic'], 'detail' => $gap['detail'],
            ];
        }

        $needs = [];

        foreach ($this->remedies->propose($standing, $this->duties->read(0, $turn->today), $turn->today)['proposals'] as $remedy) {
            $needs[$remedy['gap']] = (string) $remedy['approving_permission'];
            $answers = $remedy['answers_to'];

            if ($answers === null) {
                continue;
            }

            $key = $remedy['gap'] === self::DUTY_LATE
                ? 'late:'.$answers['obligation_id']
                : mb_substr('undecided:'.$remedy['jurisdiction'].':'.$answers['obligation_key'], 0, 160);

            $found[$key] ??= [
                'gap' => (string) $remedy['gap'], 'needs_permission' => null,
                'obligation_id' => $answers['obligation_id'], 'rule_version_id' => $answers['rule_version_id'],
                'jurisdiction' => $remedy['jurisdiction'], 'topic' => $remedy['topic'], 'detail' => null,
            ];
        }

        $said = [];

        foreach ($found as $key => $gap) {
            if (isset($needs[$gap['gap']])) {
                $said[] = ['key' => (string) $key, ...$gap, 'needs_permission' => $needs[$gap['gap']]];
            } else {
                $turn->couldNot('no_remedy_known_for_it');
            }
        }

        return $said;
    }

    private static function codeOf(int $jurisdiction): ?string
    {
        $code = Jurisdiction::query()->whereKey($jurisdiction)->value('code');

        return is_string($code) ? $code : null;
    }
}
