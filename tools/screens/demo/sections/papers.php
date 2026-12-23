<?php

declare(strict_types=1);

/*
 * Contracts, on the companies of `legal.php`: words the business keeps, in every state they can be in,
 * drafts made from them, and what a contract's paper says beside its entry in the register. With them a
 * letter that gives working days, a paper filed as what shows that a duty was met, and somebody a list
 * of sanctions does name.
 *
 * Every party, amount and clause here is made up, and the clauses say nothing a contract would. No model
 * is asked: the clause in a model's words comes from a stand-in.
 *
 * It comes after `d1.php`, `f1.php` and `h1.php`, which write the registers, the papers and the calendar.
 */

use App\Domain\Access\StrongReauthentication;
use App\Domain\Ai\Research\ClauseWriter;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\Contracts\ClauseAsked;
use App\Domain\Legal\Documents\Contracts\ClauseWorded;
use App\Domain\Legal\Documents\Contracts\WordsAClause;
use App\Models\LegalAuthority;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\SanctionsPotentialMatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\PersonalAccessToken;

return static function (LegalDemoWorld $world): void {
    $today = BusinessTime::today();
    $day = static fn (int $from): string => $today->addDays($from)->toDateString();
    $trading = '/legal/entities/'.$world->entities['trading']->id;
    $ask = static fn (string $path, array $body = [], string $method = 'POST', ?User $by = null): array => $world->call($by ?? $world->owner, $method, $trading.$path, $body)['data'];
    $file = static function (string $text, string $name, array $said) use ($ask): array {
        $path = tempnam(sys_get_temp_dir(), 'papers');
        file_put_contents($path, $text);

        return $ask('/documents', ['file' => new UploadedFile($path, $name, null, null, true)] + $said);
    };

    // ── Words that are kept ─────────────────────────────────────────────────────────────────

    $approve = static fn (int $text): array => $world->call($world->second(), 'POST', '/legal/approvals/'.($asked = $ask("/contract-texts/{$text}/approval-request")['approval'])['id'].'/approval', ['seen_digest' => $asked['payload_digest']]);
    $clause = static fn (string $heading, string $headingAr, string $text, string $textAr): array => ['heading' => $heading, 'heading_ar' => $headingAr, 'text' => $text, 'text_ar' => $textAr];
    $template = static fn (string $type, string $title, string $titleAr, array $clauses): array => $ask('/contract-texts', [
        'kind' => 'template', 'contract_type' => $type, 'language' => 'both', 'title' => $title, 'title_ar' => $titleAr, 'clauses' => $clauses,
    ]);
    $parties = $clause('Parties', 'الطرفان', 'This is an example agreement between [Our name], registered under [Our registration number], and [The other party].', 'هذه اتفاقية تجريبية بين [اسم شركتنا]، المسجلة برقم [رقم تسجيل شركتنا]، و[الطرف الآخر].');

    $services = $template('service', 'Services, our own terms', 'خدمات، بشروطنا', [
        $parties,
        $clause('What is done', 'العمل المطلوب', '[What is to be done]', '[العمل المطلوب إنجازه]'),
        $clause('Price', 'المقابل', 'The price is [Contract value], [What the value covers].', 'المقابل [قيمة العقد]، [ما تشمله القيمة].'),
        $clause('From when until when', 'المدة', 'The work begins on [Start date] and ends on [End date].', 'يبدأ العمل في [تاريخ البداية] وينتهي في [تاريخ النهاية].'),
        $clause('Whom to call', 'التواصل', 'Each side names one person, and says so when that changes.', 'يسمي كل طرف شخصاً للتواصل، ويخبر الآخر إذا تغيّر.'),
    ]);
    $approve($services['id']);

    // Changed since, so that the words in use are not the last ones.
    $changed = $services['clauses'];
    $changed[4]['text'] = 'Each side names two people, and says so when that changes.';
    $changed[4]['text_ar'] = 'يسمي كل طرف شخصين للتواصل، ويخبر الآخر إذا تغيّر أحدهما.';

    $supply = $template('supply', 'Supply of goods', 'توريد بضاعة', [$parties, $clause('Goods', 'البضاعة', '[The goods]', '[البضاعة]')]);
    $ask("/contract-texts/{$supply['id']}/approval-request", ['note' => 'Read by the warehouse.']);
    $template('confidentiality', 'Keeping what we are told to ourselves', 'المحافظة على سرية ما نُطلَع عليه', [$parties]);
    $old = $template('distribution', 'Distribution, the terms of two years ago', 'توزيع، شروط ما قبل عامين', [$parties]);
    $ask("/contract-texts/{$old['id']}/ending", ['because' => 'Nobody uses these terms any more.']);

    // ── Drafts, each of a contract that is on the register and has not begun ────────────────

    $contract = static fn (string $label, string $labelAr, string $with, string $amount): int => $ask('/compliance-records', [
        'kind' => 'contract', 'label' => $label, 'label_ar' => $labelAr, 'owner_user_id' => $world->owner->id, 'retain_until' => $day(2500),
        'fields' => ['contract_type' => 'service', 'parties' => [$with], 'value' => ['amount' => $amount, 'currency' => 'KWD'], 'value_basis' => 'yearly', 'starts_on' => $day(45), 'ends_on' => $day(410)],
    ])['id'];
    $draft = static fn (int $entry, ?string $done = null, ?string $doneAr = null): array => $ask('/contract-texts', [
        'kind' => 'draft', 'template_id' => $services['id'], 'record_id' => $entry,
        'places' => $done === null ? [] : array_map(static fn (string $name): array => ['name' => $name, 'value' => $done, 'value_ar' => $doneAr], ['What is to be done', 'العمل المطلوب إنجازه']),
    ]);

    $written = $draft($contract('Upkeep of the laboratory equipment', 'صيانة أجهزة المختبر', 'Example Upkeep Company', '5400.000'));
    app()->bind(WordsAClause::class, static fn (): WordsAClause => new class implements WordsAClause
    {
        public function whyNot(): ?array
        {
            return null;
        }

        public function word(ClauseAsked $asked, User $payer): ClauseWorded
        {
            return ClauseWorded::said(
                'The other side looks after the equipment on the days that [Days of the visits] says. This sentence was made up for a demonstration.',
                'يتولى الطرف الآخر صيانة الأجهزة في الأيام الواردة في [أيام الزيارات]. هذه جملة كُتبت لغرض العرض.',
                'example-model',
            );
        }
    });
    $ask("/contract-texts/{$written['id']}/wording", ['based_on_version' => $written['version'], 'clause' => $written['clauses'][1]['key'], 'says' => 'Say that the other side looks after the equipment']);
    app()->bind(WordsAClause::class, ClauseWriter::class);

    $waits = $draft($contract('Cleaning of the two warehouses', 'تنظيف المستودعين', 'Example Cleaning Company', '2160.000'), 'Both warehouses are cleaned.', 'يُنظَّف المستودعان.');
    $ask("/contract-texts/{$waits['id']}/approval-request");

    $agreed = $draft($contract('Deliveries in the south', 'التوصيل في الجنوب', 'Example Couriers', '3880.500'), 'Parcels are taken to the south.', 'تُنقل الطرود إلى الجنوب.');
    $approve($agreed['id']);

    $signed = $draft($contract('Guarding the main office', 'حراسة المكتب الرئيسي', 'Example Guards Company', '7200.000'), 'The main office is guarded.', 'يُحرس المكتب الرئيسي.');
    $approve($signed['id']);
    $ask("/contract-texts/{$signed['id']}/ending", ['document_id' => $file("Example paper. Nothing in it is real.\nGuarding the main office\nSigned by both sides.\n", 'guarding-signed.txt', [
        'classification' => 'contract', 'title' => 'Guarding the main office, signed', 'title_ar' => 'حراسة المكتب الرئيسي، العقد الموقَّع',
    ])['id']]);

    $ask("/contract-texts/{$services['id']}/versions", ['based_on_version' => 1, 'clauses' => $changed]);

    // ── What a contract's paper says, beside its entry ──────────────────────────────────────

    $paper = static fn (string $title): int => (int) LegalDocument::query()->withoutLegalEntityScope()
        ->where('legal_entity_id', $world->entities['trading']->id)->where('title', 'like', $title.'%')->orderByDesc('id')->firstOrFail()->id;

    $entry = $ask('/compliance-records', [
        'kind' => 'contract', 'label' => 'Distribution by Example Diagnostics', 'label_ar' => 'التوزيع عن طريق المثال للتشخيص', 'owner_user_id' => $world->owner->id,
        'legal_document_id' => $paper('Distribution agreement with Example Diagnostics'), 'retain_until' => $day(2500),
        'fields' => ['contract_type' => 'distribution', 'parties' => ['Example Diagnostics and Laboratory Equipment Distribution Company'], 'renewal' => 'by_agreement'],
    ]);
    $read = array_column($entry['from_its_paper']['readings'], null, 'about');
    $ask("/compliance-records/{$entry['id']}/readings", ['about' => 'starts_on', 'reading' => $read['starts_on']['reading'], 'outcome' => 'taken']);

    // ── A letter that gives working days and names a sum ────────────────────────────────────

    $holidays = "/legal/jurisdictions/{$world->kuwait->id}/holidays";

    foreach (array_diff([$today->format('Y'), $today->addDays(30)->format('Y')], $world->call($world->owner, 'GET', $holidays)['meta']['years']) as $year) {
        $world->call($world->owner, 'PUT', "{$holidays}/{$year}", [
            'is_complete' => true, 'source_reference' => 'Example cabinet notice', 'days' => [['on' => $year.'-01-01', 'name' => 'Example holiday', 'name_ar' => 'عطلة تجريبية']],
        ]);
    }

    $letter = $file("EXAMPLE COMMERCIAL REGISTRY\nLetter No: EX/P/91\nDate: {$today->addDays(-3)->format('j F Y')}\nSubject: Sign of the main office\n\nA fine of KWD 120.000 is payable.\nPlease reply within 10 working days of receipt.\n", 'EX-P-91.txt', [
        'classification' => 'government_correspondence', 'title' => 'Sign of the main office', 'title_ar' => 'لوحة المكتب الرئيسي',
    ]);
    $ask('/correspondence', [
        'direction' => 'incoming', 'classification' => 'penalty_notice', 'subject' => 'Sign of the main office', 'subject_ar' => 'لوحة المكتب الرئيسي',
        'authority_id' => LegalAuthority::query()->where('jurisdiction_id', $world->kuwait->id)->where('code', 'EXAMPLE-TRADE')->firstOrFail()->id,
        'authority_reference' => 'EX/P/91', 'issued_on' => $day(-3), 'received_on' => $day(-1), 'legal_document_id' => $letter['id'], 'proof_document_id' => $letter['id'],
    ]);

    // ── What shows that a duty was met: a paper on file, and an entry in the books ───────────

    $accounts = '/legal/obligations/'.LegalObligation::query()->withoutLegalEntityScope()->where('legal_entity_id', $world->entities['trading']->id)
        ->where('obligation_key', 'like', '%:audited.accounts')->orderByDesc('id')->firstOrFail()->id;
    $signed = $file("Example paper. Nothing in it is real.\nAccounts for 2025\nSigned by the auditor.\n", 'accounts-2025.txt', [
        'classification' => 'financial_statement', 'title' => 'Accounts for 2025, signed', 'title_ar' => 'حسابات عام 2025 بعد التوقيع',
    ]);
    $world->call($world->owner, 'POST', $accounts.'/evidence', ['kind' => 'document', 'legal_document_id' => $signed['id'], 'description' => 'The accounts themselves.', 'occurred_on' => $day(-2)]);
    $paid = $world->call($world->owner, 'GET', $accounts.'/transactions')['data'];

    if ($paid !== []) {
        $world->call($world->owner, 'POST', $accounts.'/evidence', ['kind' => 'transaction', 'transaction' => ['what' => $paid[0]['what'], 'id' => $paid[0]['id']], 'description' => 'The payment that goes with them.', 'occurred_on' => $day(-2)]);
    }

    // ── Somebody a list does name ───────────────────────────────────────────────────────────

    $decides = PersonalAccessToken::findToken($world->owner->createToken('demo', ['*'])->plainTextToken);
    $decides?->forceFill(['reauth_confirmed_at' => now()])->save();
    StrongReauthentication::stamp($decides);
    $named = SanctionsPotentialMatch::query()->withoutGlobalScopes()->whereHas('run', static fn (Builder $run): Builder => $run->withoutGlobalScopes()->where('subject_kind', 'counterparty'))->orderByDesc('id')->firstOrFail();
    $ask("/sanctions-matches/{$named->id}", [
        'adjudication' => 'confirmed', 'reason' => 'Their own letters give the address that the list gives.', 'severity' => 'critical', 'likelihood' => 'likely',
    ], 'PATCH', (clone $world->owner)->withAccessToken($decides));
};
