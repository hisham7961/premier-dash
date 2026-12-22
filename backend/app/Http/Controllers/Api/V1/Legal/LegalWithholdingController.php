<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\WithholdingSchedule;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\TaxBalances;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What one set of books has to hold back from its suppliers, document by document, and what of it
 * is still to be handed to the authority.
 *
 * Three grants open three things. What was bought costs the tax grant, the tax on it the grant for
 * worked-out liabilities, and who was paid the grant for names. Whatever is not opened says so.
 */
final class LegalWithholdingController extends Controller
{
    /** Three years. Longer is a mistyped year, and every document in it would be walked. */
    private const LONGEST = 1096;

    private const PER_PAGE = 50;

    public function __invoke(Request $request, LegalEntity $entity, ReadableBooks $books, TaxBalances $balances): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $may = TaxDisclosure::visibleTo($reader);

        if (! $may->allowsAnything()) {
            return response()->json(['message' => __('legal.tax_position_needs_a_figure_permission')], 403);
        }

        $asked = $request->validate([
            'company_id' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.date('Y-m-d', (int) strtotime($request->string('from').' +'.self::LONGEST.' days'))],
            'state' => ['sometimes', 'string', Rule::in(WithholdingSchedule::STATES)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ], ['to.before_or_equal' => __('legal.tax_position_period_is_too_long')]);
        $book = $books->one($entity, (int) $asked['company_id']);

        abort_unless($book instanceof Company, 404);

        $schedule = WithholdingSchedule::of(new RulesInForce, $entity, [(int) $book->id], $asked['from'], $asked['to'], strtoupper((string) $book->currency_code));
        $lines = array_values(array_filter(
            $schedule->lines, static fn (array $line): bool => ! isset($asked['state']) || $line['state'] === $asked['state'],
        ));
        $page = (int) ($asked['page'] ?? 1);
        $mayReadNames = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $excluded = $schedule->excluded();

        return response()->json([
            'data' => [
                'company' => ['id' => (int) $book->id, 'name' => $book->displayName(), 'currency' => $book->currency_code],
                'period' => ['from' => $asked['from'], 'to' => $asked['to']],
                'figures' => [
                    'base' => $may->recorded ? $schedule->base() : TaxDisclosure::withheld(Permissions::FINANCE_VIEW_TAX),
                    'to_withhold' => $may->modelled ? self::withoutItsParts($schedule->estimated(), $may) : TaxDisclosure::withheld(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE),
                    'withheld_on_documents' => $may->recorded ? $schedule->withheldOnDocuments() : TaxDisclosure::withheld(Permissions::FINANCE_VIEW_TAX),
                    'left_out' => match (true) {
                        $excluded === null => null,
                        $may->recorded => $excluded['amount'],
                        default => TaxDisclosure::withheld(Permissions::FINANCE_VIEW_TAX),
                    },
                ],
                'states' => array_map(static fn (string $state, int $documents): array => [
                    'key' => $state, 'documents' => $documents, ...self::named('state', $state),
                ], array_keys($schedule->counts()), $schedule->counts()),
                // Documents of suppliers at home, where no rule reaches one. They are not listed.
                'at_home' => $schedule->atHome,
                // Which supplier's document came to how much is what was bought.
                'lines' => $may->recorded ? array_map(
                    static fn (array $line): array => self::line($line, $may, $mayReadNames),
                    array_slice($lines, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
                ) : null,
                'balances' => $may->modelled ? $balances->of($entity, $book, $asked['from'], $asked['to'], $reader, TaxType::WITHHOLDING) : null,
            ],
            'meta' => [
                'total' => count($lines), 'per_page' => self::PER_PAGE,
                'current_page' => $page, 'last_page' => max(1, (int) ceil(count($lines) / self::PER_PAGE)),
                'names_withheld' => ! $mayReadNames,
                'documents_withheld' => ! $may->recorded,
                'may_ask' => $reader->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS),
                'note' => __('legal.withholding.note', locale: 'en'),
                'note_ar' => __('legal.withholding.note', locale: 'ar'),
            ],
        ]);
    }

    /**
     * One document as it is shown.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private static function line(array $line, TaxDisclosure $may, bool $mayReadNames): array
    {
        $rule = $line['settled'];
        $why = $line['why'];
        $treaty = $line['treaty'];

        return [
            'document' => $line['document'],
            'supplier' => [
                'id' => $line['supplier']['id'],
                'name' => $mayReadNames ? $line['supplier']['name'] : null,
                'name_withheld' => ! $mayReadNames,
                'country' => $line['supplier']['country'],
            ],
            'paid_for' => $line['paid_for'] === null ? null : ['key' => $line['paid_for'], ...self::named('paid_for', $line['paid_for'])],
            'base' => $line['base'],
            'state' => $line['state'],
            ...self::named('state', $line['state']),
            'why' => $why === null ? null : ['en' => $why[0], 'ar' => $why[1]],
            'rate' => $treaty['rate'] ?? $line['domestic_rate'],
            'domestic_rate' => $line['domestic_rate'],
            'rule' => $rule === null ? null : [
                'key' => $rule['rule_key'], 'version_id' => $rule['rule_version_id'], 'pack_version' => $rule['pack_version'],
                'title' => $rule['title'], 'title_ar' => $rule['title_ar'],
            ],
            'treaty' => $treaty === null ? null : [...$treaty, ...self::named('treaty', $treaty['state'])],
            'tax' => match (true) {
                ! $may->modelled => TaxDisclosure::withheld(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE),
                $line['working'] instanceof Metric => $line['working'],
                $line['working'] === null => null,
                default => Metric::estimated($line['working']->tax, ...self::worked($line['working']->inWords())),
            },
            'withheld_on_document' => $line['withheld'],
            // The steps hold the tax itself.
            'working' => $may->modelled && ! $line['working'] instanceof Metric ? $line['working'] : null,
        ];
    }

    /** The parts of an estimate hold the base each was taken from. */
    private static function withoutItsParts(Metric $estimate, TaxDisclosure $may): Metric
    {
        return $may->recorded || ! isset($estimate->meta['parts']) ? $estimate : $estimate->withMeta(['parts' => array_map(
            static fn (array $part): array => array_diff_key($part, ['base' => true]), $estimate->meta['parts'],
        )]);
    }

    /**
     * @param  array{0: string, 1: string}  $words
     * @return array{basis: string, basisAr: string}
     */
    private static function worked(array $words): array
    {
        return ['basis' => $words[0], 'basisAr' => $words[1]];
    }

    /** @return array{label: string, label_ar: string} */
    private static function named(string $what, string $key): array
    {
        return [
            'label' => __('legal.withholding.'.$what.'.'.$key, locale: 'en'),
            'label_ar' => __('legal.withholding.'.$what.'.'.$key, locale: 'ar'),
        ];
    }
}
