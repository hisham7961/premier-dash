<?php

declare(strict_types=1);

/*
 * People from outside who work for the companies of `legal.php`, and papers shared by a link.
 *
 * One adviser whose engagement stands, with a question in every state and requests both ways; one who
 * is engaged for one company, will be for another and no longer is for a third; one who waits for
 * somebody to agree, one who has not opened their invitation and one whose link ran out. Four rooms:
 * open and in use, waiting to be agreed to, being put together, and ended.
 *
 * The tax adviser was given pages, papers, a room and a report by name. The lawyer's engagement for the
 * lease stands and nothing has been given under it yet, so that it can be seen as they see it.
 *
 * It is written in the order it happened, oldest first, so that the logs read as they would.
 * Every person, number and paper here is made up.
 */

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\AppSetting;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

return static function (LegalDemoWorld $world): void {
    // They are asked about duties, returns, rules and papers, and the other sections write those.
    $world->afterwards[] = static function () use ($world): void {
        $today = BusinessTime::today();
        $day = static fn (int $from): string => $today->addDays($from)->toDateString();
        ['trading' => $trading, 'emirates' => $emirates, 'holding' => $holding] = $world->entities;

        /** What somebody did on a day before this one, in working hours. */
        $on = static function (int $daysAgo, callable $do, int $hour = 10): mixed {
            $moment = CarbonImmutable::now('Asia/Kuwait')->subDays($daysAgo)->setTime($hour, 20);
            Carbon::setTestNow($moment);
            CarbonImmutable::setTestNow($moment);

            try {
                return $do();
            } finally {
                Carbon::setTestNow();
                CarbonImmutable::setTestNow();
            }
        };
        /** A call by somebody who has just typed their password. */
        $as = static fn (User $who): Closure => static function (string $path, array $body = [], string $method = 'POST') use ($world, $who): array {
            $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
            $token?->forceFill(['reauth_confirmed_at' => now()])->save();

            return $world->call($who->withAccessToken($token), $method, '/'.$path, $body);
        };
        $owner = $as($world->owner);

        $invite = static fn (string $name, string $email, string $role): array => $owner('legal/advisors', ['name' => $name, 'email' => $email, 'role' => $role, 'locale' => 'ar'])['data'];
        $opened = static function (array $invited) use ($world): User {
            $world->call($world->owner, 'POST', '/auth/invitation', [
                'token' => Str::after($invited['link'], '#'), 'password' => $word = 'Example-'.bin2hex(random_bytes(9)), 'password_confirmation' => $word,
            ]);

            return User::query()->findOrFail($invited['id']);
        };
        $licence = static fn (User $of, array $said): array => $owner("legal/advisors/{$of->id}/credentials", ['jurisdiction_id' => (int) $world->kuwait->id, ...$said]);
        $engage = static fn (LegalEntity $for, User $whom, array $terms): ?int => $owner("legal/entities/{$for->id}/engagements", ['adviser_id' => $whom->id, ...$terms])['data']['id'] ?? null;
        // Without its own: whoever called last may be an adviser, to whom little of it is open.
        $held = static fn (string $title): int => (int) LegalDocument::query()->withoutGlobalScopes()->where('legal_entity_id', $trading->id)
            ->where('title', 'like', $title.'%')->where('state', 'active')->orderByDesc('id')->value('id');
        $rooms = "legal/entities/{$trading->id}/data-rooms";

        // ── A lawyer, and a room that is over ───────────────────────────────────────────────

        $lawyer = $on(75, static fn (): User => $opened($invite('Example Law Office, Partner in Charge of Commercial Disputes', 'law.office@example.test', 'external_lawyer')));
        $dispute = $on(70, static fn (): ?int => $engage($trading, $lawyer, [
            'discipline' => 'law', 'purpose' => 'The objection to the penalty for the second quarter',
            'from' => $day(-70), 'until' => $day(60), 'areas' => ['cases', 'documents'], 'opens' => ['privileged'], 'copies' => true,
        ]));
        $on(60, static fn (): array => $licence($lawyer, [
            'discipline' => 'law', 'body' => 'Example Bar', 'body_ar' => 'نقابة محامين (مثال)', 'number' => 'EXAMPLE-BAR-61',
            'valid_from' => $day(-900), 'valid_until' => $day(9), 'attested_on' => 'The practising card',
        ]));

        $done = $on(50, static fn (): int => (int) $owner($rooms, [
            'name' => 'Insurance of the main warehouse', 'recipient' => 'Example Insurance Broker', 'purpose' => 'To quote for the insurance of the main warehouse',
            'from' => $day(-50), 'until' => $day(-25), 'documents' => [['document_id' => $held('Warehouse all-risks policy'), 'allows' => 'view']],
        ])['data']['id']);
        $on(50, static fn (): array => $owner("{$rooms}/{$done}/release"), 11);
        $on(35, static fn (): array => $owner("{$rooms}/{$done}/end", ['reason' => 'The quote has arrived.']));

        // ── A tax adviser: what they are asked, ask for, write and bring ────────────────────

        $tax = $on(30, static fn (): User => $opened($invite('Example Tax Adviser', 'tax.adviser@example.test', 'external_accountant')));
        $on(29, static fn (): array => $licence($tax, [
            'discipline' => 'tax', 'body' => 'Example Institute of Tax Practitioners', 'body_ar' => 'معهد ممارسي الضرائب (مثال)', 'number' => 'EXAMPLE-TP-2204',
            'valid_from' => $day(-400), 'valid_until' => $day(150), 'attested_on' => 'The membership card and a letter from the institute',
        ]));
        $taxes = $on(24, static fn (): ?int => $engage($trading, $tax, [
            'discipline' => 'tax', 'purpose' => 'The sales tax returns of this year, and whether we have to register in the Emirates',
            'from' => $day(-24), 'until' => $day(41), 'areas' => ['obligations', 'filings', 'tax', 'documents', 'rules', 'reports'], 'opens' => ['accounting', 'owners'], 'copies' => true,
        ]));

        // Whoever made the link cannot say whose account it opened, so the office manager asked them.
        $manages = $on(23, static fn (): User => $world->person('Example office manager', 'office.manager@example.test', [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::REPORTS_VIEW_COMBINED,
        ]));
        $office = $as($manages);
        $on(23, static fn (): array => $office("legal/advisors/{$tax->id}/vouching", ['how' => 'Rang their office on the number the institute lists. They chose the password themselves and told nobody.']), 12);

        $theirs = $as($tax);
        $desk = "legal/portal/entities/{$trading->id}";
        $work = "legal/entities/{$trading->id}/engagements/{$taxes}";
        $duty = static fn (string $key, string $period): int => (int) LegalObligation::query()->withoutGlobalScopes()->where('legal_entity_id', $trading->id)
            ->where('obligation_key', $key)->where('period_key', $period)->orderBy('id')->value('id');
        $ask = static fn (string $kind, int $id, ?string $question, ?string $by = null): int => (int) $owner("{$work}/reviews", ['kind' => $kind, 'subject_id' => $id, 'question' => $question, 'wanted_by' => $by])['data']['id'];
        $say = static fn (int $review, string $verdict, ?string $remarks): array => $theirs("{$desk}/reviews/{$review}/verdict", [
            'verdict' => $verdict, 'remarks' => $remarks, 'seen' => $theirs("{$desk}/reviews/{$review}", method: 'GET')['data']['versions']['now'],
        ]);
        $want = static fn (string $kind, string $title, ?string $detail, ?string $by, ?int $for = null): int => (int) $theirs("{$desk}/requests", [
            'kind' => $kind, 'title' => $title, 'detail' => $detail, 'needed_on' => $by, 'closing_period_id' => $for,
        ])['data']['id'];

        $give = static fn (string $kind, array $said): array => $owner("{$work}/assignments", ['kind' => $kind, ...$said]);
        $on(22, static fn (): array => $give('register', ['pages' => ['compliance_standing', 'tax_position', 'tax_registrations'], 'purpose' => 'To judge whether we have to register in the Emirates']));
        $on(22, static fn (): array => $give('document', ['subject_ids' => [$held('Tax registration certificate')], 'purpose' => 'The number the returns are filed under', 'copies' => true]), 11);
        $third = $on(20, static fn (): int => $ask('filing', (int) LegalFiling::query()->withoutGlobalScopes()->where('legal_entity_id', $trading->id)->where('status', 'approved')->orderByDesc('id')->value('id'),
            'Is anything missing before it goes to the authority?', $day(-15)));
        $receipt = $on(19, static fn (): int => $want('missing_data', 'The receipt for the first-quarter return', null, $day(-16)));
        $on(18, static fn (): array => $owner("legal/entities/{$trading->id}/engagements/{$dispute}/end", ['reason' => 'The objection was refused, and the appeal is with another office.']));
        $on(18, static fn (): array => $owner("{$work}/requests/{$receipt}/answer", ['answer' => 'Here it is.', 'document_id' => $held('Receipt for return')]), 14);
        $on(17, static fn (): array => $theirs("{$desk}/requests/{$receipt}/closure"), 9);
        $on(17, static fn (): array => $say($third, 'queried', "Two sales abroad stand in it with no proof that the goods left the country.\nEither the customs papers are added, or they are taxed like the others."));
        $on(16, static fn (): array => $theirs("{$desk}/notes", ['body' => 'Sales to hospitals abroad are the only thing I am not sure of. Everything else in the third quarter agrees with the ledger.']));
        $on(15, static fn (): array => $owner("{$work}/notes", ['body' => 'Thank you. The logistics manager is looking for the customs papers.']), 9);
        $on(15, static fn (): array => $owner("{$work}/notes", ['body' => 'Keep the penalty out of this until the appeal is decided.', 'privileged' => true]), 11);
        $lease = $on(15, static fn (): ?int => $engage($emirates, $lawyer, [
            'discipline' => 'law', 'purpose' => 'Renewing the lease of the office in the free zone',
            'from' => $day(-15), 'until' => $day(12), 'areas' => ['documents', 'corporate'], 'opens' => [], 'copies' => false,
        ]), 12);
        $second = $on(14, static fn (): int => $ask('obligation', $duty('value_added_tax:vat.return', '2026-Q2'), null));
        $on(13, static fn (): array => $say($second, 'accepted', null), 15);
        $on(12, static fn (): array => $invite('Example Payroll Adviser', 'payroll.adviser@example.test', 'external_advisor'));
        $permit = $on(12, static fn (): int => $ask('obligation', $duty('licensing:warehouse.permit', '2026'), 'Who renews this, the owner of the building or us?'));
        $on(11, static fn (): array => $owner("{$work}/reviews/{$permit}/withdrawal"));
        $customs = $on(9, static fn (): int => $want('missing_data', 'Customs papers for the two sales abroad', 'The orders are of July and August. A copy from the carrier is enough.', $day(-3)));

        // They looked around, tried a page that is not part of it, and brought a paper of their own.
        $on(8, static function () use ($theirs, $trading): void {
            foreach (["legal/status?entities={$trading->id}", "legal/entities/{$trading->id}/documents", "legal/filings?entities={$trading->id}"] as $page) {
                $theirs($page, method: 'GET');
            }

            try {
                $theirs("legal/entities/{$trading->id}/risks", method: 'GET');
            } catch (RuntimeException) {
                // Refused, and written down as refused, which is what the log is to show.
            }
        }, 9);
        $on(8, static function () use ($theirs, $desk): void {
            $path = (string) tempnam(sys_get_temp_dir(), 'j1');
            file_put_contents($path, "Third quarter, worked again from the ledger\nAn example. Nothing in it is real.");
            $theirs("{$desk}/documents", ['title' => 'Working paper for the third quarter', 'file' => new UploadedFile($path, 'working-paper-q3.txt', 'text/plain', null, true)]);
        });

        // ── A room that is open and in use ──────────────────────────────────────────────────

        $landlord = $on(8, static fn (): int => (int) $owner($rooms, [
            'name' => 'Lease of the new warehouse', 'recipient' => 'Example Property Company', 'purpose' => 'To check who we are before the lease of the new warehouse is signed',
            'from' => $day(-8), 'until' => $day(13), 'documents' => [
                ['document_id' => $held('Trade licence 2026'), 'allows' => 'view'],
                ['document_id' => $held('Address of the main office'), 'allows' => 'print'],
                ['document_id' => $held('Audit report for 2024'), 'allows' => 'download', 'download_limit' => 3],
            ],
        ])['data']['id'], 12);
        $on(8, static fn (): array => $owner("{$rooms}/{$landlord}/release"), 12);
        $link = static fn (string $for, ?string $until = null): array => $owner("{$rooms}/{$landlord}/links", ['holder' => $for, 'until' => $until])['data'];
        $manager = $on(8, static fn (): array => $link('Example Leasing Manager'), 13);
        $broker = $on(7, static fn (): array => $link('Example Broker', $day(5)));

        $auditor = $on(6, static fn (): User => $opened($invite('Example Auditor', 'auditor@example.test', 'external_auditor')));
        $on(7, static fn (): array => $give('data_room', ['subject_ids' => [$landlord], 'purpose' => 'To see what the landlord is shown', 'until' => $day(10)]), 14);
        $on(7, static function () use ($world, $trading, $owner, $give): void {
            $write = static fn (): int => (int) $owner("legal/entities/{$trading->id}/compliance-reports/exports", ['dataset' => 'requirements', 'format' => 'xlsx'])['data']['id'];

            try {
                $file = $write();
            } catch (RuntimeException) {
                // A policy of `g1.php` holds the files of this company, and somebody else lets one of them go.
                $held = LegalGuardrailDecision::query()->withoutGlobalScopes()->where('effect', 'held')->max('id');
                $world->call($world->second(), 'POST', "/legal/guardrails/decisions/{$held}/override", ['reason' => 'The adviser needs the list of what was due, and it names no amount.', 'hours' => 48]);
                $file = $write();
            }
            $give('report', ['subject_ids' => [$file], 'purpose' => 'What was due this year, in one list']);
        }, 15);

        $on(6, static fn (): array => $as($lawyer)("legal/portal/entities/{$emirates->id}/requests", ['kind' => 'missing_data', 'title' => 'The signed lease, with its annexes', 'needed_on' => $day(-1)]), 11);
        $on(6, static function () use ($world, $manager, $rooms, $landlord): void {
            $world->callAsGuest($manager['link'], 'GET');

            foreach ($world->call($world->owner, 'GET', "/{$rooms}/{$landlord}")['data']['documents'] as $paper) {
                $world->callAsGuest($manager['link'], 'GET', "/documents/{$paper['id']}");

                if ($paper['allows'] === 'download') {
                    $world->callAsGuest($manager['link'], 'POST', "/documents/{$paper['id']}/copy");
                }
            }
        }, 13);
        $on(5, static fn (): array => $owner("{$work}/requests/{$customs}/answer", ['answer' => 'The carrier has sent one of them. We are still asking for the August one.']));
        $on(5, static fn (): array => $owner("{$rooms}/{$landlord}/links/{$broker['id']}/revocation"), 11);
        $on(4, static fn (): int => $world->callAsGuest($broker['link'], 'GET'));

        // ── What waits now ──────────────────────────────────────────────────────────────────

        $on(4, static fn (): int => $ask('obligation', $duty('value_added_tax:vat.return', '2026-Q3'), 'The return went in late. What do we still owe, and what has to be written to the authority?', $day(2)));
        $on(3, static fn (): int => $ask('rule_version', (int) LegalRuleVersion::query()->where('version_label', '2027')
            ->whereHas('rule', static fn ($rule) => $rule->where('title', 'like', 'Rate on goods sold%'))->value('id'), 'We want to use this rate from January.', $day(6)));
        $on(2, static fn (): int => $want('task', 'Cancel the three draft invoices of September in Odoo', 'They are counted nowhere, and the return cannot be closed while they stand there.', $day(4)));
        // The latest of the periods whose books are being closed waits for this one.
        $books = $theirs($desk, method: 'GET')['data']['closings'][0]['id'] ?? null;
        $on(1, static fn (): int => $want('missing_data', 'The signed stock count of the end of the month', 'Without it I cannot say what the goods sold have cost.', $day(5), $books));

        $waiting = $invite('Example Customs Adviser', 'customs.adviser@example.test', 'external_advisor');
        $engage($holding, $lawyer, [
            'discipline' => 'law', 'purpose' => 'The resolutions of the coming general meeting',
            'from' => $day(9), 'until' => $day(100), 'areas' => ['corporate', 'documents'], 'opens' => ['owners'], 'copies' => false,
        ]);

        // The business can ask that a second person agrees to every engagement. While it does, one waits.
        $asksForTwo = AppSetting::get(ApprovalOperation::SECOND_PERSON_SETTING, []);
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [...$asksForTwo, ApprovalOperation::ADVISER_ENGAGE], 'legal');
        $engage($trading, $auditor, [
            'discipline' => 'audit', 'purpose' => 'The audit of the accounts of this year',
            'from' => $day(5), 'until' => $day(90), 'areas' => ['documents', 'reports', 'corporate'], 'opens' => ['accounting', 'owners'], 'copies' => true,
        ]);
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, $asksForTwo, 'legal');

        // A paper that leaves without the name of somebody who has nothing to do with the lease.
        $copy = (int) $owner("legal/entities/{$trading->id}/documents/{$held('Distribution agreement')}/redacted-copies", [
            'passages' => [['text' => 'Example Diagnostics and Laboratory Equipment Distribution Company', 'kind' => 'commercial'], ['text' => '2% per week', 'kind' => 'amount']],
            'reason' => 'The landlord asks whether we have a distributor, and not who it is.',
            'title' => 'Distribution agreement, for the landlord', 'title_ar' => 'اتفاقية التوزيع، للمؤجر',
        ])['data']['id'];
        $owner("{$rooms}/{$landlord}/documents", ['document_id' => $copy, 'allows' => 'view']);
        $owner($rooms, ['name' => 'Tender of the example hospital', 'recipient' => 'Example Hospital, purchasing', 'purpose' => 'The papers the tender asks every bidder for', 'from' => $day(2), 'until' => $day(20)]);

        // The office manager puts a room together and may not agree to it.
        $bank = (int) $office($rooms, [
            'name' => 'Papers for the example bank', 'recipient' => 'Example Bank, corporate accounts', 'purpose' => 'To open a second current account',
            'from' => $day(0), 'until' => $day(14), 'documents' => [['document_id' => $held('Trade licence 2026'), 'allows' => 'view'], ['document_id' => $held('Tax registration certificate'), 'allows' => 'print']],
        ])['data']['id'];
        $office("{$rooms}/{$bank}/release");

        $world->tokens += [
            'adviser' => $world->token($tax), 'lawyer' => $world->token($lawyer), 'auditor' => $world->token($auditor), 'office' => $world->token($manages),
            'links' => ['room' => '#'.Str::after($link('Example Landlord, for these pictures')['link'], '#'), 'invitation' => '#'.Str::after($waiting['link'], '#')],
            'engagements' => ['tax' => $taxes, 'dispute' => $dispute, 'lease' => $lease], 'rooms' => ['landlord' => $landlord, 'bank' => $bank, 'done' => $done],
        ];
    };
};
