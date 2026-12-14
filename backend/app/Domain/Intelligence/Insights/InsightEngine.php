<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Support\Redactor;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every detector, run for one reader over one period, ranked.
 *
 * Four properties hold, and each is the answer to a way this goes wrong:
 *
 * **Permission first.** A detector whose permission the reader lacks is not run at all, and is
 * reported in `withheld` by name — not by what it would have found. A reader who cannot see
 * margins learns that a margin check exists, which is public knowledge, and nothing about
 * their margins.
 *
 * **One failure is not all failures.** A detector that throws is caught, logged through the
 * redactor, and reported as unavailable. Five insights and one broken detector is a useful
 * screen; a stack trace is not.
 *
 * **Silence is explained.** `unavailable` carries, per detector, why it could not answer — too
 * little history, nothing synchronised, a missing metric. Without that list an empty screen
 * reads as "all is well", and the brief separates *verified zero* from *insufficient history*
 * for exactly this reason.
 *
 * **The order is arithmetic.** Urgent before notable before informational, and within each,
 * the bigger effect first. Not a model's sense of importance and not the order the detectors
 * happen to be registered in.
 */
final class InsightEngine
{
    /** @var list<Detector> */
    private array $detectors;

    /** @param iterable<Detector> $detectors */
    public function __construct(iterable $detectors = [])
    {
        $this->detectors = [];

        foreach ($detectors as $detector) {
            $this->detectors[] = $detector;
        }
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(static fn (Detector $d): string => $d->key(), $this->detectors);
    }

    /**
     * Run everything this reader may run.
     *
     * @return array{
     *     insights: list<Insight>,
     *     unavailable: array<string, Unavailable>,
     *     withheld: list<string>,
     *     ran: list<string>
     * }
     */
    public function detect(MetricContext $context, User $user): array
    {
        $insights = [];
        $unavailable = [];
        $withheld = [];
        $ran = [];

        foreach ($this->detectors as $detector) {
            $permission = $detector->permission();

            if ($permission !== null && ! $user->hasPermission($permission)) {
                $withheld[] = $detector->key();

                continue;
            }

            try {
                $outcome = $detector->detect($context, $user);
            } catch (InvalidAnalyticsQuery $e) {
                // A detector asking the engine for something it will not answer is a bug in the
                // detector, not a state of the business. It is reported as unavailable rather
                // than silently dropped, so it shows up instead of looking like "nothing found".
                $unavailable[$detector->key()] = new Unavailable(
                    Unavailable::METRIC_UNAVAILABLE,
                    [
                        'en' => 'This check could not be run for the selected period.',
                        'ar' => 'تعذّر إجراء هذا الفحص للفترة المحددة.',
                    ],
                );
                Log::warning('insight detector rejected', [
                    'detector' => $detector->key(),
                    'reason' => Redactor::string($e->getMessage()),
                ]);

                continue;
            } catch (Throwable $e) {
                $unavailable[$detector->key()] = new Unavailable(
                    Unavailable::METRIC_UNAVAILABLE,
                    [
                        'en' => 'This check failed to run. The figures it would have used are unaffected.',
                        'ar' => 'فشل تشغيل هذا الفحص. الأرقام التي كان سيستخدمها غير متأثرة.',
                    ],
                );
                Log::error('insight detector failed', [
                    'detector' => $detector->key(),
                    'reason' => Redactor::string($e->getMessage()),
                ]);

                continue;
            }

            $ran[] = $detector->key();

            if ($outcome instanceof Unavailable) {
                $unavailable[$detector->key()] = $outcome;

                continue;
            }

            foreach ($outcome as $insight) {
                $insights[] = $insight;
            }
        }

        usort($insights, static function (Insight $a, Insight $b): int {
            return [$a->rank(), -$a->weight, $a->kind] <=> [$b->rank(), -$b->weight, $b->kind];
        });

        return [
            'insights' => $insights,
            'unavailable' => $unavailable,
            'withheld' => $withheld,
            'ran' => $ran,
        ];
    }
}
