<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\Steps;
use App\Domain\Connect\Build\WrittenManifests;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Models\ConnectAccount;
use App\Models\ConnectManifest;
use App\Models\ConnectProposal;
use App\Models\ConnectSource;
use App\Models\FabricDrift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a source says that its connector has no word for: a state nobody described, a field that is gone. The reading goes
 * on with what is sure. Here stands what the word could mean, by plain rules, and where the connector was written here a
 * person can take it into the next version, which somebody else approves. No description changes by itself.
 */
final readonly class WordsNobodyDescribed
{
    /** So much alike two words have to be, out of a hundred, before one is proposed for the other. */
    private const ALIKE = 75;

    public function __construct(private LegalEntityContext $entities, private AccountDesk $desk, private WrittenManifests $written, private Builder $builder) {}

    /** @return list<array{id: int, source: int, dataset: string, kind: string, field: string, word: string, since: string, may_be: ?string, choices: list<string>, can_be_taken: bool}> of the companies in scope */
    public function of(ConnectAccount $account): array
    {
        $described = $this->described($account);
        $sources = ConnectSource::query()->where('connect_account_id', $account->id)->pluck('id')->all();

        return FabricDrift::query()->whereIn('connect_source_id', $sources)->whereIn('kind', [FabricDrift::STATE, FabricDrift::WORD, FabricDrift::FIELD])->where('state', '<>', FabricDrift::MENDED)->orderByDesc('id')->limit(100)->get()
            ->map(function (FabricDrift $one) use ($account, $described): array {
                $field = $one->kind === FabricDrift::STATE ? self::fieldOf($one) : null;
                $known = $field === null ? [] : self::known($described, $one);

                return [
                    'id' => (int) $one->id, 'source' => (int) $one->connect_source_id, 'dataset' => $one->dataset, 'kind' => $one->kind, 'field' => $one->field, 'word' => $one->word, 'since' => (string) $one->from_day->toDateString(),
                    'may_be' => $field === null ? null : self::mayBe($one->word, $known, $field->words), 'choices' => array_values($field?->words ?? []),
                    'can_be_taken' => $field !== null && $known !== [] && $account->origin === ConnectAccount::WRITTEN && $this->versionOf($account) !== null,
                ];
            })->values()->all();
    }

    /** The word goes into the next version of a connector written here, as a proposal somebody hands in and somebody else approves. */
    public function take(ConnectAccount $account, FabricDrift $drift, string $means, User $by): ConnectProposal
    {
        $field = $drift->kind === FabricDrift::STATE ? self::fieldOf($drift) : null;
        $field !== null && in_array($means, $field->words, true) || throw NotSo::because('no_such_meaning');
        $version = $this->versionOf($account) ?? throw NotSo::because('connector_not_written_here');
        $known = self::known($version->told, $drift);
        $known !== [] || throw NotSo::because('no_such_meaning');

        return DB::transaction(function () use ($version, $drift, $means, $by): ConnectProposal {
            $proposal = ConnectProposal::query()->where('key', $version->key)->where('state', ConnectProposal::OPEN)->first() ?? $this->builder->goOnFrom($version, $by);
            $part = Steps::part($proposal->told, Steps::FIELDS);
            $at = ['datasets', $drift->dataset, ...self::placeOf($drift), 'one_of', $drift->word];
            $place = &$part;

            foreach ($at as $step) {
                $place = &$place[$step];
            }

            $place = $means;

            return $this->builder->put($proposal, Steps::FIELDS, $part, $proposal->lock_version, $by);
        });
    }

    /** @return array<string, mixed> what its connector describes. Where that version is not here any more, what the source said stands all the same, and nothing is described */
    private function described(ConnectAccount $account): array
    {
        try {
            return $this->desk->manifestOf($account)->told;
        } catch (NotSo) {
            return [];
        }
    }

    /** The version it runs on, where this company wrote it. */
    private function versionOf(ConnectAccount $account): ?ConnectManifest
    {
        return $account->origin !== ConnectAccount::WRITTEN ? null : $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectManifest => ConnectManifest::query()->where('key', $account->provider)->where('version', $account->manifest_version)->whereIn('state', ConnectManifest::USED)->first());
    }

    private static function fieldOf(FabricDrift $drift): ?Field
    {
        $set = Datasets::all()[$drift->dataset] ?? null;
        [$child, $field] = str_contains($drift->field, '.') ? explode('.', $drift->field, 2) : [null, $drift->field];
        $one = $child === null ? ($set?->fields[$field] ?? null) : ($set?->children[$child]->fields[$field] ?? null);

        return $one?->type === 'one_of' ? $one : null;
    }

    /** @return list<string> where the field stands in the manifest of its dataset */
    private static function placeOf(FabricDrift $drift): array
    {
        [$child, $field] = str_contains($drift->field, '.') ? explode('.', $drift->field, 2) : [null, $drift->field];

        return $child === null ? ['map', $field] : ['with', $child, 'map', $field];
    }

    /** @param  array<string, mixed>  $told  @return array<string, string> the words that are described, with what each means here */
    private static function known(array $told, FabricDrift $drift): array
    {
        return array_filter((array) data_get($told, ['datasets', $drift->dataset, ...self::placeOf($drift), 'one_of'], []), is_string(...));
    }

    /**
     * A word that is nearly one we know: first one of the connector itself, then one of ours.
     *
     * @param  array<string, string>  $known
     * @param  list<string>  $ours
     */
    private static function mayBe(string $word, array $known, array $ours): ?string
    {
        $plain = static fn (string $one): string => (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($one));
        [$found, $most] = [null, self::ALIKE];

        foreach ([...$known, ...array_combine($ours, $ours)] as $theirs => $means) {
            similar_text($plain($word), $plain((string) $theirs), $alike);
            [$found, $most] = $plain($word) !== '' && $alike > $most ? [$means, $alike] : [$found, $most];
        }

        return $found;
    }
}
