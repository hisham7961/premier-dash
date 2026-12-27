<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Treasury\WhatStandsOut;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Models\ConnectSource;
use App\Models\LegalEntity;

/** What came of every payment customers tried: taken, only held, failed and why, given back, and what the payment companies kept. */
final class GatewaysView implements View
{
    use OfMoney;

    public const KEY = 'treasury.gateways';

    private const FIGURES = ['captured', 'payments_only_held', 'payment_failure_rate', 'payments_refunded', 'payment_fees', 'payment_fee_rate'];

    public function __construct(private readonly WhatStandsOut $standsOut) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('gateways.title'), self::say('gateways.about'), [P::ENTERPRISE_VIEW_TREASURY], ['D05.02', 'S8.1.4'], ['charges', 'refunds', 'disputes']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures|Table => self::glance($ask, $companies, self::FIGURES, 'gateways', ['captured']))
            ->block('questions', self::say('blocks.questions'), fn (): ?Sentences => $this->questions($ask, $companies))
            ->block('payer', self::say('blocks.payer'), static fn (): ?Table => self::divided($ask, $companies, 'payer', ['payments_tried', 'payment_failure_rate', 'captured', 'payment_fees', 'payment_fee_rate'], 'source'))
            ->block('way', self::say('blocks.way'), static fn (): ?Table => self::divided($ask, $companies, 'way', ['payments_tried', 'payment_failure_rate', 'captured', 'payment_fees', 'payment_fee_rate'], 'payment_method'))
            ->block('stands', self::say('blocks.stands'), static fn (): ?Table => self::divided($ask, $companies, 'stands', ['payments_tried'], 'told_state'))
            ->block('failure', self::say('blocks.failure'), static fn (): ?Table => self::divided($ask, $companies, 'failure', ['payments_failed'], 'payment_failure'))
            ->answer(self::coverage($ask, ['charges', 'refunds', 'disputes']), method: self::say('gateways.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function questions(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        // Of several companies each is looked at on its own page.
        foreach ($ask->isAboutOne() ? $companies : [] as $id => $company) {
            $names = ConnectSource::query()->where('legal_entity_id', $id)->pluck('name', 'id');

            foreach ($this->standsOut->atThePayers($company, $ask->days, now()->toDateString()) as $one) {
                $said[] = ['said' => WhatStandsOut::said($one, $company, (string) ($names[$one->source] ?? '')), 'tone' => Block::WATCH, 'link' => self::view('fees', $id)];
            }
        }

        return $said === [] ? null : new Sentences('questions', self::say('blocks.questions'), array_slice($said, 0, 8));
    }
}
