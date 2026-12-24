<?php

declare(strict_types=1);

/*
 * Books a company keeps by hand, for the holding company of `legal.php`: a month in each state they can
 * be in, from the one two people have said to be complete to the one in which nothing is written; a
 * record in preparation, one waiting to be reviewed, one waiting to be approved and one that was sent
 * back; a gap somebody took on; and a person for each step, so that nobody passes their own work.
 *
 * Every name and amount here is made up.
 */

use App\Domain\Access\Permissions;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\PersonalAccessToken;

return static function (LegalDemoWorld $world): void {
    $world->section('k1');
    $holding = $world->entities['holding'];

    $somebody = static function (string $name, string $email, string ...$permissions) use ($world, $holding): User {
        $person = $world->person($name, $email, [Permissions::LEGAL_VIEW, Permissions::BOOKS_VIEW_STATEMENTS, Permissions::BOOKS_VIEW_SENSITIVE, Permissions::REPORTS_VIEW_COMBINED, ...$permissions]);
        $person->companies()->sync([]);
        $person->legalEntities()->sync([(int) $holding->id]);

        return $person->fresh() ?? $person;
    };
    $clerk = $somebody('Example Bookkeeper', 'bookkeeper@example.test', Permissions::BOOKS_PREPARE, Permissions::BOOKS_RECORD);
    $reviewer = $somebody('Example Chief Accountant', 'chief.accountant@example.test', Permissions::BOOKS_REVIEW);
    $approver = $somebody('Example Finance Director', 'finance.director@example.test', Permissions::BOOKS_APPROVE);

    $as = static function (User $who, string $path, array $body = [], string $method = 'POST') use ($world, $holding): array {
        $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
        $token?->forceFill(['reauth_confirmed_at' => now()])->save();

        return $world->call($who->withAccessToken($token), $method, "/legal/entities/{$holding->id}/books{$path}", $body)['data'];
    };
    $paper = static fn (string $title, string $titleAr): int => (int) LegalDocument::query()->withoutLegalEntityScope()->create([
        'legal_entity_id' => $holding->id, 'classification' => 'bank_document', 'title' => $title, 'title_ar' => $titleAr,
    ])->id;

    $wrote = static fn (string $on, string $amount, array $to, array $from, string $why, array $more = []): array => $as($clerk, '/entries', [
        'entry_date' => $on, 'amount' => $amount, 'currency' => 'KWD', 'description' => $why,
        'debit_code' => $to[0], 'debit_name' => $to[1], 'debit_type' => $to[2], 'credit_code' => $from[0], 'credit_name' => $from[1], 'credit_type' => $from[2], 'source_note' => 'From the bank’s own statement', ...$more,
    ]);
    $handedIn = static fn (array $record): array => $as($clerk, "/{$record['id']}/hand-in");
    $reviewed = static fn (array $record): array => $as($reviewer, "/{$record['id']}/review");
    $counted = static function (array $record) use ($as, $approver, $handedIn, $reviewed): void {
        $handedIn($record);
        $reviewed($record);
        $shown = array_column($as($approver, '/records', method: 'GET')['to_approve'], 'digest', 'id');
        $as($approver, "/{$record['id']}/approve", ['seen_digest' => $shown[$record['id']]]);
    };

    $file = (string) tempnam(sys_get_temp_dir(), 'books');
    $sheet = static function (string $name, array $lines) use ($file, $as, $clerk): array {
        file_put_contents($file, implode("\n", ['date,account code,account type,account name,debit,credit,currency', ...$lines]));

        return $as($clerk, '', ['file' => new UploadedFile($file, $name, 'text/csv', null, true), 'source_note' => 'Sent by the accountant']);
    };
    $bank = ['1000', 'Bank', 'asset'];
    $rent = ['5100', 'Office rent', 'expense'];

    // ── A quarter that came as a file, and one that was typed ───────────────────────────────
    $counted($wrote('2026-02-28', '1800.000', $rent, $bank, 'Rent for February', ['source_note' => null, 'evidence_document_id' => $paper('Rent receipt, February 2026', 'إيصال الإيجار، فبراير 2026')]));
    $counted($sheet('holding-2026-q1.csv', [
        '2026-01-31,4100,income,Management fees,,12500.000,KWD', '2026-01-31,1000,asset,Bank,12500.000,,KWD',
        '2026-03-31,5200,expense,Audit fee,2400.000,,KWD', '2026-03-31,1000,asset,Bank,,2400.000,KWD',
    ]));
    // One line of it has a day nobody can read, so none of it was taken.
    $sheet('holding-2026-q2.csv', ['2026-04-30,4100,income,Management fees,,12500.000,KWD', '30/04/2026,1000,asset,Bank,12500.000,,KWD']);
    $april = ['source_note' => 'The statement of April'];
    $counted($wrote('2026-04-28', '12500.000', $bank, ['4100', 'Management fees', 'income'], 'Fees of the second quarter', $april));
    $counted($wrote('2026-04-30', '1800.000', $rent, $bank, 'Rent for April', $april));

    // ── What the business leaves in its books, and what the papers say ──────────────────────
    $expects = static fn (array $said): int => (int) $as($reviewer, '/expectations', $said)['id'];
    $expects(['kind' => 'balance', 'name' => 'Bank', 'code' => '1000', 'from' => '2026-01']);
    $expects(['kind' => 'entry', 'name' => 'Office rent', 'code' => '5100', 'from' => '2026-02']);
    $shows = static fn (string $month, string $amount, string $title, string $titleAr): array => $as($clerk, '/balances', [
        'name' => 'Bank', 'code' => '1000', 'month' => $month, 'amount' => $amount, 'side' => 'debit', 'currency' => 'KWD', 'evidence_document_id' => $paper($title, $titleAr),
    ]);
    $shows('2026-01', '12500.000', 'Bank statement, January 2026', 'كشف حساب البنك، يناير 2026');
    $shows('2026-02', '10700.000', 'Bank statement, February 2026', 'كشف حساب البنك، فبراير 2026');
    $shows('2026-03', '6500.000', 'Bank statement, March 2026', 'كشف حساب البنك، مارس 2026');
    $shows('2026-04', '17200.000', 'Bank statement, April 2026', 'كشف حساب البنك، أبريل 2026');

    // January is said to be complete by two people. February agrees with its papers and waits for the second of them.
    // What April holds is all that is expected, and it rests on what somebody said.
    foreach (['2026-01', '2026-02'] as $month) {
        $as($reviewer, "/completeness/{$month}/put-forward");
    }
    $as($approver, '/completeness/2026-01/approve', ['seen_digest' => $as($approver, '/completeness/2026-01', method: 'GET')['digest']]);
    // The bank holds less in March than the books say, and the rent of that month is in none of them.
    $as($clerk, '/gaps', ['month' => '2026-03', 'what' => 'The rent for March was paid and is not written down. The receipt is with the landlord.']);

    // ── What is still in hand ───────────────────────────────────────────────────────────────
    $wrote('2026-06-30', '950.000', ['5300', 'Bank charges and card fees', 'expense'], $bank, 'Charges of the half year, to be split by card');
    $handedIn($wrote('2026-05-31', '1800.000', $rent, $bank, 'Rent for May'));
    $waits = $wrote('2026-05-20', '640.000', ['5400', 'Licences and government fees', 'expense'], $bank, 'Renewal of the commercial licence');
    $handedIn($waits);
    $reviewed($waits);
    $refused = $wrote('2026-05-12', '4200.000', ['5500', 'Furniture', 'expense'], $bank, 'Desks and chairs for the new office');
    $handedIn($refused);
    $as($reviewer, "/{$refused['id']}/return", ['reason' => 'Furniture stays with us for years. Write it as something we own, and add the invoice of the shop.']);

    $world->tokens += ['bookkeeper' => $world->token($clerk), 'approver' => $world->token($approver)];
};
