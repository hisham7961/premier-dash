<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Crew;

use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Domain\Workforce\Knowledge\Words;
use App\Models\LegalEntity;

/**
 * Which page of the connectivity center answers something, so that an employee knows where a thing is told and what whoever
 * wrote it says it holds. No figure of it: those move, and are asked for on the page.
 */
final readonly class ViewsForEmployees implements Source
{
    public function __construct(private Views $views) {}

    public function key(): string
    {
        return 'connected_view';
    }

    public function find(SourceAsk $ask): array
    {
        $found = [];

        foreach ($ask->companies as $company) {
            foreach ($this->open($company, $ask) as $view) {
                $name = max(array_map(static fn (string $language): int => self::isNamed($view->title->in($language), $ask->words), ['en', 'ar']));

                if ($name > 0) {
                    $id = $company->id.':'.$view->key;
                    $found[] = [$name, new Known('company', $view->about->in('en'), ['kind' => $this->key(), 'id' => $id, 'title' => $view->title->in('en')], Standing::VERIFIED_INTERNAL, null, Views::permissionsOf($view),
                        key: 'view:'.$id, about: $view->title->in('en'), aboutAr: $view->title->in('ar'), textAr: $view->about->in('ar'), companyId: (int) $company->id, link: self::link($view, $company))];
                }
            }
        }

        usort($found, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_column(array_slice($found, 0, $ask->atMost), 1);
    }

    /** Another version of a page counts otherwise, so whatever was learned from the one before is out of date. */
    public function stands(SourceAsk $ask, array $ids): array
    {
        $stands = [];

        foreach ($ask->companies as $company) {
            $of = array_filter($ids, static fn (string $one): bool => str_starts_with($one, $company->id.':'));

            foreach ($of === [] ? [] : $this->open($company, $ask) as $view) {
                $id = $company->id.':'.$view->key;
                in_array($id, $of, true) && $stands[$id] = new AtSource(AtSource::markOf($view->key, $view->version), $view->title->in('en'), (string) $view->version, null, Views::permissionsOf($view), self::link($view, $company));
            }
        }

        return $stands;
    }

    /** @return list<ViewDefinition> those of a company where the center is on, for this reader */
    private function open(LegalEntity $company, SourceAsk $ask): array
    {
        return OpenCompanies::whyNot($ask->acting->user, (int) $company->id) !== null ? [] : array_map(static fn (array $one): ViewDefinition => $one['view'], $this->views->offered($ask->acting->user, [(int) $company->id]));
    }

    /**
     * How many words of its name stand in the question, where all of them do. What a page says of itself is made of words
     * so common that by them it would stand beside every answer.
     *
     * @param  list<string>  $asked
     */
    private static function isNamed(string $name, array $asked): int
    {
        $words = Words::in($name);

        return array_diff($words, $asked) === [] ? count($words) : 0;
    }

    private static function link(ViewDefinition $view, LegalEntity $company): string
    {
        return "/enterprise/{$view->area}?view={$view->key}&entity={$company->id}";
    }
}
