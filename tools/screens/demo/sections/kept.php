<?php

declare(strict_types=1);

/*
 * What people keep and what the platform does by itself: two tax workings somebody put away, a round
 * of the legal officer, a review of the year put together for the board, an auditor who may read the
 * reports of one company, and a colleague who is being let back into their account.
 *
 * It comes after `j1.php`, which writes the auditor.
 */

use App\Domain\Access\Permissions;
use App\Domain\Access\Recovery\IdentityCheck;
use App\Domain\Access\Recovery\Recoveries;
use App\Domain\Access\StrongReauthentication;
use App\Domain\Access\TwoFactor;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\VatReturn;
use App\Jobs\RunExecutiveReview;
use App\Jobs\RunLegalOfficer;
use App\Models\AccountRecovery;
use App\Models\Company;
use App\Models\LegalExecutiveRun;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalOfficerRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\PersonalAccessToken;

return static function (LegalDemoWorld $world): void {
    $world->afterwards[] = static function () use ($world): void {
        [$first] = Company::query()->orderBy('id')->get()->all();
        ['trading' => $trading, 'emirates' => $emirates] = $world->entities;
        $today = BusinessTime::today();
        /** Somebody who has just typed their password, and a code. */
        $session = static function (User $who): User {
            $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
            $token?->forceFill(['reauth_confirmed_at' => now()])->save();
            StrongReauthentication::stamp($token);

            return $who->withAccessToken($token);
        };
        $owner = static fn (string $path, array $body = [], string $method = 'POST'): array => $world->call($session($world->owner), $method, $path, $body);

        // ── Workings somebody put away ──────────────────────────────────────────────────────

        $quarter = CarbonImmutable::parse($today->toDateString())->subQuarterNoOverflow();
        $year = CarbonImmutable::parse($today->toDateString())->subYearNoOverflow();

        foreach ([[VatReturn::KIND, $quarter->startOfQuarter(), $quarter->endOfQuarter()], [CorporateTaxComputation::KIND, $year->startOfYear(), $year->endOfYear()]] as [$kind, $from, $to]) {
            $owner("/legal/entities/{$trading->id}/tax-workings", ['kind' => $kind, 'company_id' => $first->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
        }

        // ── How a file for an authority is laid out, written down and not yet approved ──────

        $form = LegalFormDefinition::query()->where('code', 'EXAMPLE-VAT-RETURN')->where('status', LegalFormDefinition::APPROVED)->orderBy('id')->first();
        $owner('/legal/filing-layouts', [
            'form_definition_id' => $form?->id, 'code' => 'EXAMPLE-FILE', 'version' => '1', 'kind' => LegalFormLayout::FIXED, 'test_only' => true,
            'title' => 'Example file of the return', 'title_ar' => 'ملف الإقرار المثال', 'published_at' => 'Page 9 of an invented gazette', 'effective_from' => '2026-01-01',
            'settings' => ['characters' => 'ascii', 'line_end' => 'crlf', 'records' => [['key' => 'return', 'name' => 'Return', 'type' => 'R']]],
            'places' => [
                ['key' => 'type', 'name' => 'Kind of line', 'source' => 'record_type', 'from' => null, 'record' => 'return', 'position' => 1, 'width' => 1],
                ['key' => 'number', 'name' => 'Tax number', 'source' => 'field', 'from' => 'A2', 'record' => 'return', 'position' => 2, 'width' => 15],
                ['key' => 'sales', 'name' => 'Taxable sales', 'source' => 'field', 'from' => 'B1', 'record' => 'return', 'position' => 17, 'width' => 14, 'align' => 'right', 'filling' => '0', 'decimals' => 3, 'mark' => 'none', 'sign' => 'none'],
            ],
        ]);

        // ── A round of the officer, and a review for the board ──────────────────────────────

        $owner("/legal/entities/{$trading->id}/officer/leave", [
            'operations' => [
                AutonomyCatalogue::WATCH_THE_LAW, AutonomyCatalogue::READ_THE_BOOKS, AutonomyCatalogue::FIND_DUTIES_AND_RISKS,
                AutonomyCatalogue::OPEN_WORK, AutonomyCatalogue::PREPARE_FILINGS, AutonomyCatalogue::PROPOSE_REMEDIES, AutonomyCatalogue::FOLLOW_DUTIES,
            ],
            'cadence' => 'daily', 'hour' => 6,
        ], 'PUT');
        app()->call([new RunLegalOfficer((int) $trading->id, 'asked:'.CarbonImmutable::now()->format('Y-m-d\TH:i'), LegalOfficerRun::ASKED, (int) $world->owner->id), 'handle']);

        // The officer asks for a review as well, and there is no worker to put either together.
        $owner("/legal/entities/{$trading->id}/executive-reviews", ['from' => $quarter->startOfQuarter()->toDateString(), 'to' => $quarter->endOfQuarter()->toDateString()]);
        $asked = LegalExecutiveRun::query()->withoutLegalEntityScope()->where('legal_entity_id', $trading->id)->where('state', LegalExecutiveRun::QUEUED)->orderBy('id')->pluck('id');

        foreach ($asked as $review) {
            app()->call([new RunExecutiveReview((int) $trading->id, (int) $review), 'handle']);
        }

        // ── An auditor who reads the reports of one company ─────────────────────────────────

        $auditor = User::query()->where('email', 'auditor@example.test')->firstOrFail();
        $owner("/legal/entities/{$emirates->id}/engagements", [
            'adviser_id' => $auditor->id, 'discipline' => 'audit', 'purpose' => 'The audit of the accounts of last year',
            'from' => $today->toDateString(), 'until' => $today->addDays(60)->toDateString(),
            'areas' => ['reports', 'corporate', 'documents'], 'opens' => ['accounting', 'owners'], 'copies' => true,
        ]);

        // ── A colleague who lost their telephone ────────────────────────────────────────────

        // Only somebody with a second factor of their own lets another person back in, and a second one agrees.
        $withPhone = static function (string $name, string $email, array $permissions) use ($world): User {
            $person = $world->person($name, $email, $permissions);
            $person->forceFill(['two_factor_secret' => app(TwoFactor::class)->generateSecret(), 'two_factor_confirmed_at' => now()])->save();

            return $person->refresh();
        };
        $may = [Permissions::ADMIN_VIEW, Permissions::ADMIN_RECOVER_ACCOUNTS];
        $administrator = $withPhone('Example administrator', 'administrator@example.test', $may);
        $withPhone('Example second administrator', 'administrator.second@example.test', $may);
        $colleague = $withPhone('Example storekeeper', 'storekeeper@example.test', [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW]);
        [, , $problems] = app(Recoveries::class)->open(
            $session($administrator),
            $colleague,
            new IdentityCheck(IdentityCheck::RECOGNISED, IdentityCheck::VIDEO, 'Seen on a call that I started myself', 'The telephone was lost on a journey'),
            AccountRecovery::CONFIRM,
        );
        LegalDemoWorld::assertSame([], $problems, 'nobody was let back in');
    };
};
