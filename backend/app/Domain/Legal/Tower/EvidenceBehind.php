<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use Illuminate\Database\Eloquent\Builder;

/** The evidence filed against some duties, and which of it rests on a paper this reader may not see. */
final class EvidenceBehind
{
    /** @var array<int, list<int>> the evidence on each duty, by duty, the latest first */
    private array $evidence = [];

    /** @var array<int, true> the duties with a paper this reader may not see */
    private array $hidden = [];

    /** @param Builder<LegalObligation> $duties */
    public function __construct(Builder $duties, TowerScope $scope)
    {
        $papers = [];

        $rows = LegalObligationEvidence::query()
            ->whereIn('legal_obligation_id', $duties->clone()->reorder()->select('id'))
            ->orderByDesc('id')
            ->toBase()
            ->get(['id', 'legal_obligation_id', 'legal_document_id']);

        foreach ($rows as $row) {
            $this->evidence[(int) $row->legal_obligation_id][] = (int) $row->id;

            if ($row->legal_document_id !== null) {
                $papers[(int) $row->legal_document_id][(int) $row->legal_obligation_id] = true;
            }
        }

        foreach (array_diff_key($papers, array_flip(self::readable(array_keys($papers), $scope))) as $behind) {
            $this->hidden += $behind;
        }
    }

    /**
     * Null where one of the papers is not this reader's to see, whichever of the reasons it is.
     *
     * @param  iterable<int>  $duties
     * @return list<int>|null
     */
    public function of(iterable $duties): ?array
    {
        $found = [];

        foreach ($duties as $id) {
            if (isset($this->hidden[(int) $id])) {
                return null;
            }

            array_push($found, ...$this->evidence[(int) $id] ?? []);
        }

        return $found;
    }

    /** @param  list<int>  $papers */
    public static function mayRead(array $papers, TowerScope $scope): bool
    {
        return array_diff($papers, self::readable($papers, $scope)) === [];
    }

    /**
     * Those of some papers whose words this reader may see. One kept privileged, or filed with a
     * company they do not reach, is not found.
     *
     * @param  list<int>  $papers
     * @return list<int>
     */
    private static function readable(array $papers, TowerScope $scope): array
    {
        if ($papers === [] || $scope->reader === null) {
            return [];
        }

        $all = $scope->may(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $disclosure = DocumentDisclosure::visibleTo($scope->reader);

        return LegalDocument::query()->whereKey($papers)->get(['id', 'legal_entity_id', 'classification', 'classification_method'])
            ->filter(static fn (LegalDocument $paper): bool => $all || $disclosure->showsWordsOf($paper))
            ->map(static fn (LegalDocument $paper): int => (int) $paper->id)->values()->all();
    }
}
