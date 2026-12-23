<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\AccountInWords;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The insight that has to come first, because it decides what the others are worth.
 *
 * Every figure on every screen is as old as the last successful read from Odoo. An insight
 * list computed on a three-day-old mirror and presented without that fact is the most
 * expensive kind of wrong: confident, specific, and about last week.
 *
 * So this runs for every reader, needs no permission beyond being signed in, and when it fires
 * it is urgent. It reports the **oldest** dataset of an account rather than a list, because the
 * answer to "can I trust today's numbers" is decided by the worst one. Where the companies in scope
 * are kept in several accounts each of them is asked on its own, by its name.
 */
final class StaleData implements Detector
{
    /** A day. Beyond this, "today's figures" is not a description of what is on screen. */
    private const HOURS = 24;

    public function key(): string
    {
        return 'stale_data';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function detect(MetricContext $context, User $user): array|Unavailable
    {
        if ($context->companyIds === []) {
            return [];
        }

        $companies = Company::query()
            ->whereIn('id', $context->companyIds)
            ->pluck('odoo_connection_id', 'id');

        // One that somebody switched off stands still on purpose, and the pages say how old its
        // figures are. There is nothing for anybody to run.
        $accounts = OdooConnection::query()
            ->whereIn('id', $companies->unique())
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $found = [];

        foreach ($accounts as $account) {
            $insight = $this->about(
                $account,
                $companies->filter(static fn (int $of): bool => $of === $account->id)->keys()->all(),
                $companies->unique()->count() > 1,
            );

            if ($insight !== null) {
                $found[] = $insight;
            }
        }

        return $found;
    }

    /**
     * One account at a time. Each is read on its own, so one that is read every hour says nothing about
     * how old the figures of another are.
     *
     * @param  list<int>  $companies  those of the reader's companies that are kept in this account
     * @param  bool  $named  whether several accounts stand behind the figures, so that it has to be said which
     */
    private function about(OdooConnection $account, array $companies, bool $named): ?Insight
    {
        $checkpoints = SyncCheckpoint::query()
            ->where('odoo_connection_id', $account->id)
            ->where(static fn ($query) => $query
                ->whereIn('company_id', $companies)
                /*
                 * Most streams belong to no single company: the sync runs per connection,
                 * and a checkpoint carries a company only where the step is company-bound.
                 * Filtering on the scope alone therefore matched nothing at all, and this
                 * detector reported "no data has been synchronised yet" over a mirror that
                 * had just finished reading 24 datasets — the loudest possible sentence,
                 * about a system that was working.
                 */
                ->orWhereNull('company_id'))
            ->get(['step_key', 'company_id', 'last_success_at']);

        $name = "\u{2068}{$account->name}\u{2069}";

        if ($checkpoints->isEmpty()) {
            // Nothing has ever synchronised. Not stale — absent, which is a different sentence.
            return $this->insight(
                title: $named
                    ? ['en' => "No data of {$name} has been synchronised yet", 'ar' => "لم تُزامَن أي بيانات من {$name} بعد"]
                    : ['en' => 'No data has been synchronised yet', 'ar' => 'لم تُزامَن أي بيانات بعد'],
                body: [
                    'en' => 'Nothing has been read from Odoo for the companies in scope, so every figure '
                        .($named ? 'of theirs' : 'on every screen').' is empty rather than zero.',
                    'ar' => 'لم يُقرأ شيء من أودو للشركات ضمن النطاق، فكل رقم '
                        .($named ? 'يخصها' : 'على كل شاشة').' فارغ وليس صفراً.',
                ],
                figures: ['datasets' => 0],
                account: $account,
                companies: $companies,
                named: $named,
                weight: 1000.0,
                action: [
                    'en' => 'Open the synchronisation screen and run the first read. If it refuses, '
                        .'check the connection before reading anything into the empty screens.',
                    'ar' => 'افتح شاشة المزامنة وشغّل القراءة الأولى. وإن رُفضت، افحص الاتصال قبل أن '
                        .'تقرأ شيئاً في الشاشات الفارغة.',
                ],
                limitations: [[
                    'en' => 'Nothing can be measured yet. Every figure is empty because nothing has '
                        .'been read, which is not the same as nothing having happened.',
                    'ar' => 'لا شيء يمكن قياسه بعد. كل رقم فارغ لأن شيئاً لم يُقرأ، وهذا غير أن شيئاً '
                        .'لم يحدث.',
                ]],
            );
        }

        $never = $checkpoints->whereNull('last_success_at');
        $oldest = $checkpoints->whereNotNull('last_success_at')->sortBy('last_success_at')->first();

        if ($never->isNotEmpty()) {
            $datasets = $never->pluck('step_key')->unique()->values();
            $which = AccountInWords::datasets($datasets->all(), 4);
            $arriving = FirstReading::of($account)['state'] !== FirstReading::ENDED;

            return $this->insight(
                title: $named
                    ? ['en' => "Some data of {$name} has never been read from Odoo", 'ar' => "بعض بيانات {$name} لم تُقرأ من أودو قط"]
                    : ['en' => 'Some data has never been read from Odoo', 'ar' => 'بعض البيانات لم تُقرأ من أودو قط'],
                body: [
                    'en' => $datasets->count().' of '.$checkpoints->count().' datasets have never '
                        .'synchronised: '.$which['en'].'.',
                    'ar' => $datasets->count().' من '.$checkpoints->count().' مجموعة لم تُزامَن قط: '
                        .$which['ar'].'.',
                ],
                figures: ['never_synchronised' => $datasets->all(), 'datasets' => $checkpoints->count()],
                account: $account,
                companies: $companies,
                named: $named,
                weight: 900.0,
                action: $arriving ? [
                    'en' => 'Nothing to run: this account is being read for the first time, and the rest comes '
                        .'with the next readings. The synchronisation screen says what has arrived.',
                    'ar' => 'لا شيء تشغّله: يُقرأ هذا الحساب لأول مرة، ويأتي الباقي مع القراءات التالية. '
                        .'وشاشة المزامنة تقول ما وصل.',
                ] : null,
            );
        }

        $at = $oldest?->last_success_at;

        // Any date implementation: the cast may hand back an immutable one, and a check
        // against one concrete class silently turns this detector off.
        if (! $at instanceof DateTimeInterface) {
            return null;
        }

        $hours = (int) floor(abs(now()->getTimestamp() - $at->getTimestamp()) / 3600);

        if ($hours < self::HOURS) {
            return null;
        }

        $which = AccountInWords::dataset((string) $oldest->step_key);
        $read = CarbonImmutable::instance($at)->timezone(BusinessTime::zone());

        return $this->insight(
            title: $named
                ? ['en' => "Figures of {$name} are ".$this->age($hours, false).' old', 'ar' => "أرقام {$name} قديمة بمقدار ".$this->age($hours, true)]
                : ['en' => 'Figures are '.$this->age($hours, false).' old', 'ar' => 'الأرقام قديمة بمقدار '.$this->age($hours, true)],
            body: [
                'en' => $which['en'].' came last on '.PeriodName::day($read->toDateString(), 'en').' at '.$read->format('H:i')
                    .', earlier than everything else. Every figure '.($named ? 'of theirs' : 'shown').' is from then.',
                'ar' => 'أقدم مجموعة بيانات هي '.$which['ar'].'، وآخر قراءة لها في '.PeriodName::day($read->toDateString(), 'ar')
                    .' الساعة '.$read->format('H:i').'. '.($named ? 'كل رقم يخصها' : 'كل رقم معروض').' يعود إلى ذلك الوقت.',
            ],
            figures: [
                'dataset' => $oldest->step_key,
                'last_success_at' => $at->format(DATE_ATOM),
                'hours' => $hours,
            ],
            account: $account,
            companies: $companies,
            named: $named,
            weight: (float) $hours,
        );
    }

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $body
     * @param  array<string, mixed>  $figures
     * @param  list<int>  $companies
     * @param  array{en: string, ar: string}|null  $action
     * @param  list<array{en: string, ar: string}>|null  $limitations
     */
    private function insight(
        array $title,
        array $body,
        array $figures,
        OdooConnection $account,
        array $companies,
        bool $named,
        float $weight,
        ?array $action = null,
        ?array $limitations = null,
    ): Insight {
        return new Insight(
            kind: $this->key(),
            severity: Insight::URGENT,
            title: $title,
            body: $body,
            figures: $figures,
            // The account it is about. The page shows the first active one to whoever names none.
            where: ['route' => '/admin/sync', 'query' => ['connection' => $account->id]],
            method: [
                'en' => 'The oldest successful synchronisation across the datasets for the companies '
                    .'in scope, one Odoo account at a time. Reported beyond '.self::HOURS.' hours.',
                'ar' => 'أقدم مزامنة ناجحة عبر مجموعات بيانات الشركات ضمن النطاق، حساب أودو واحد في كل مرة. '
                    .'يُعرض بعد '.self::HOURS.' ساعة.',
            ],
            direction: Insight::FLAT,
            companyIds: $companies,
            weight: $weight,
            subject: $named ? (string) $account->id : null,
            action: $action ?? [
                'en' => 'Open the synchronisation screen and run a read for the datasets named '
                    .'above, then check the connection if it fails again.',
                'ar' => 'افتح شاشة المزامنة وشغّل قراءة لمجموعات البيانات المذكورة أعلاه، ثم افحص '
                    .'الاتصال إن أخفقت مرة أخرى.',
            ],
            limitations: $limitations ?? [
                [
                    'en' => 'Every figure '.($named ? 'of these companies' : 'on every screen').' is at most as fresh as the reading above: '
                        .'a period that looks quiet may simply be unread.',
                    'ar' => 'كل رقم '.($named ? 'لهذه الشركات' : 'في كل شاشة').' ليس أحدث من القراءة أعلاه: والفترة التي تبدو هادئة قد '
                        .'تكون غير مقروءة فحسب.',
                ],
                [
                    'en' => 'A checkpoint records the last successful read, not whether Odoo has '
                        .'changed since. Fresh does not mean complete.',
                    'ar' => 'نقطة التحقّق تسجّل آخر قراءة ناجحة، لا ما إذا كان أودو قد تغيّر بعدها. '
                        .'والحداثة ليست اكتمالاً.',
                ],
            ],
        );
    }

    private function age(int $hours, bool $arabic): string
    {
        $days = intdiv($hours, 24);

        if ($days < 1) {
            return $arabic ? $hours.' ساعة' : $hours.' hours';
        }

        return $arabic ? $days.' يوم' : $days.($days === 1 ? ' day' : ' days');
    }
}
