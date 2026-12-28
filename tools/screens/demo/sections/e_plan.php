<?php

declare(strict_types=1);

/*
 * Budgets in versions: what each company meant to earn and to spend, by month and by quarter, in the currency it
 * keeps its books in and in one it does not. Most of them hold; one waits for a second person and one is still a
 * draft. One of them carries a figure far larger than the rest, and one is told month by month rather than evenly.
 */

use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    /** @var list<array{0: string, 1: int, 2: array<string, mixed>, 3: string, 4: ?list<string>}> */
    $all = [
        // company, rung, what the version says, how far it got, the months of an outlook afterwards
        ['trading', 0, ['measure' => 'revenue', 'scope' => 'company', 'period_type' => 'month', 'currency' => 'KWD', 'spread' => 'even', 'total' => '186000',
            'why' => 'The year as the owner and the head of connections agreed it in the spring.', 'alert_at_percent' => 85], 'holds', ['171000', '174500', '178000']],
        ['trading', 0, ['measure' => 'operating_expenses', 'scope' => 'company', 'period_type' => 'month', 'currency' => 'KWD', 'spread' => 'even', 'total' => '96000',
            'why' => 'What it costs to keep the doors open, held to what it was last year.', 'alert_at_percent' => 90], 'holds', null],
        ['trading', 1, ['measure' => 'ad_spend', 'scope' => 'company', 'period_type' => 'month', 'currency' => 'KWD', 'spread' => 'by_hand',
            'amounts' => ['1800', '1800', '2600', '2600', '3400', '2200', '1500', '1500', '2100', '2800', '3900', '2400'],
            'why' => 'Advertising follows the seasons of the clinics, so it is said month by month and not spread evenly.', 'alert_at_percent' => 80], 'holds', null],
        ['trading', 2, ['measure' => 'gross_profit', 'scope' => 'company', 'period_type' => 'quarter', 'currency' => 'KWD', 'spread' => 'even', 'total' => '52000',
            'why' => 'What is left after the goods are paid for, by the quarter, which no month of this year was planned against.', 'alert_at_percent' => 70], 'waiting', null],
        // The one very large figure, and the one in a currency the company does not keep its books in.
        ['trading', 3, ['measure' => 'purchase_cost', 'scope' => 'company', 'period_type' => 'year', 'currency' => 'USD', 'spread' => 'even', 'total' => '2480000',
            'why' => 'Everything that is bought is bought in dollars, so it is planned in dollars and turned at the day of the rate.', 'alert_at_percent' => 95], 'holds', null],
        ['trading', 4, ['measure' => 'operating_expenses', 'scope' => 'company', 'period_type' => 'month', 'currency' => 'KWD', 'spread' => 'even', 'total' => '104000',
            'why' => 'A draft for the coming year, which nobody has yet been asked to say yes to.'], 'draft', null],

        ['service', 1, ['measure' => 'captured', 'scope' => 'company', 'period_type' => 'month', 'currency' => 'USD', 'spread' => 'even', 'total' => '420000',
            'why' => 'What the subscriptions are meant to be taken on cards for over the year.', 'alert_at_percent' => 85], 'holds', ['402000', '409000', '415500']],
        ['service', 2, ['measure' => 'service_cost', 'scope' => 'company', 'period_type' => 'month', 'currency' => 'USD', 'spread' => 'even', 'total' => '268000',
            'why' => 'The machines, the models and whoever answers at night.', 'alert_at_percent' => 88], 'holds', null],
        ['service', 3, ['measure' => 'ad_spend', 'scope' => 'company', 'period_type' => 'quarter', 'currency' => 'USD', 'spread' => 'even', 'total' => '36000',
            'why' => 'Advertising is bought by the quarter here and not by the month.'], 'holds', null],
        ['service', 5, ['measure' => 'received', 'scope' => 'company', 'period_type' => 'month', 'currency' => 'AED', 'spread' => 'even', 'total' => '96000',
            'why' => 'What the clinics of the emirates are meant to bring in, planned in the currency they pay in.', 'alert_at_percent' => 75], 'waiting', null],
    ];

    foreach ($all as [$company, $rung, $said, $far, $outlook]) {
        $center->on($center->rung($rung), static function () use ($center, $company, $said, $far, $outlook): void {
            $of = (int) $center->companies[$company]->id;

            if (DB::table('budget_versions')->where(['legal_entity_id' => $of, 'why' => $said['why']])->exists()) {
                return;
            }

            // A budget begins with a month, and this one begins where the world does.
            $its = $center->say('chief', 'POST', $company, 'budgets', $said + ['starts_on' => substr($center->day($center->spans()), 0, 7).'-01']);

            $asked = $far === 'draft' ? [] : $center->say('chief', 'POST', $company, 'budgets/'.$its['id'].'/ask', ['lock_version' => (int) $its['lock_version']]);

            if ($far === 'holds') {
                $center->approved('owner', (int) $asked['approval_id'], 'Read against what the months before it did.');
            }

            if ($outlook !== null) {
                $center->say('chief', 'POST', $company, 'budgets/'.$its['id'].'/outlooks', [
                    'amounts' => array_map(static fn (int $at, string $amount): array => ['start' => substr($center->day($center->spans() - 31 * $at), 0, 7).'-01', 'amount' => $amount], array_keys($outlook), $outlook),
                    'why' => 'What it now looks as though the months will do, read off what they have done so far.',
                ]);
            }
        });
    }
};
