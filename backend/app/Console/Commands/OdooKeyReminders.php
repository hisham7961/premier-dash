<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Odoo\KeyLife;
use App\Domain\Support\PeriodName;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Warns before the Odoo API key expires.
 *
 * From 18.0 on Odoo gives an ordinary user's key at most three months unless somebody has allowed
 * more, so an unattended platform silently stops synchronising every quarter. Reminders go out at
 * the configured thresholds, and the expiry itself raises a danger-level alert that stays until a
 * new key is installed. A key that has no end is not spoken of.
 *
 * This command never rotates a key: rotation needs a login to Odoo, and automating it would
 * mean holding credentials that can create keys. The owner does it; the platform reminds.
 *
 * The reminders go through the same dispatcher as every other alert. They used to write
 * Notification rows straight to the table, which meant they reached the in-app list and
 * nothing else: no push was ever queued for them. The one alert whose whole point is to
 * arrive before a deadline was the one alert that only showed up if somebody happened to
 * open the app. Going through the dispatcher also means the recipients are whoever holds
 * admin.manage_odoo rather than whoever is flagged an owner, and the daily cap, the quiet
 * hours and the dedupe behave the way they do everywhere else.
 */
class OdooKeyReminders extends Command
{
    protected $signature = 'odoo:key-reminders {--dry-run : Report what would be sent without creating notifications}';

    protected $description = 'Notify the owner before the Odoo API key expires';

    public function __construct(private readonly NotificationDispatcher $dispatcher)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $thresholds = (array) config('odoo.key_expiry_reminder_days', [30, 14, 7, 1]);
        rsort($thresholds);

        $sent = 0;

        foreach (OdooConnection::query()->where('is_active', true)->get() as $connection) {
            $end = KeyLife::endsAt($connection);

            if ($end === null) {
                match (KeyLife::state($connection)) {
                    KeyLife::NOT_RECORDED => $this->warn("Connection '{$connection->name}' has a key with no recorded expiry date — reminders cannot be scheduled for it."),
                    KeyLife::NEVER => $this->line("Connection '{$connection->name}': the key has no end date. No reminder due."),
                    default => null,
                };

                continue;
            }

            $days = (int) KeyLife::daysLeft($connection);
            $on = $end->toDateString();
            $expires = ['en' => PeriodName::day($on, 'en'), 'ar' => PeriodName::day($on, 'ar')];

            if (KeyLife::isOver($connection)) {
                $sent += $this->raise(
                    $connection,
                    'odoo_key_expired',
                    'danger',
                    "Odoo API key has expired — {$connection->name}",
                    'انتهت صلاحية مفتاح أودو — '.$connection->name,
                    "Synchronisation has stopped. Generate a new API key for the integration user in Odoo and install it on the Odoo connection page. The key ending {$connection->api_key_last_four} expired on {$expires['en']}.",
                    "توقفت المزامنة. أنشئ مفتاح API جديدًا لمستخدم التكامل في أودو وثبّته في صفحة الاتصال بأودو. انتهى المفتاح المنتهي بـ {$connection->api_key_last_four} في {$expires['ar']}.",
                    "expired:{$on}",
                );

                continue;
            }

            $threshold = null;

            foreach ($thresholds as $t) {
                if ($days <= (int) $t) {
                    $threshold = (int) $t;
                }
            }

            if ($threshold === null) {
                $this->line("Connection '{$connection->name}': key valid for {$days} more day(s). No reminder due.");

                continue;
            }

            $sent += $this->raise(
                $connection,
                'odoo_key_expiring',
                $threshold <= 7 ? 'danger' : 'warning',
                "Odoo API key for {$connection->name} expires in {$days} day(s)",
                "ينتهي مفتاح أودو لحساب {$connection->name} خلال {$days} يوم",
                "The key ending {$connection->api_key_last_four} expires on {$expires['en']}. "
                    .'Generate a replacement for the integration user in Odoo and install it before that date, or synchronisation will stop.',
                "ينتهي المفتاح المنتهي بـ {$connection->api_key_last_four} في {$expires['ar']}. أنشئ مفتاحًا بديلًا قبل ذلك التاريخ وإلا ستتوقف المزامنة.",
                "t{$threshold}:{$on}",
            );
        }

        $this->info($this->option('dry-run')
            ? "{$sent} reminder(s) would be sent."
            : "{$sent} reminder(s) sent.");

        return self::SUCCESS;
    }

    /**
     * One notification per recipient per logical event: the dedupe key carries the expiry
     * date, so a reinstalled key with a new date starts a fresh reminder series while a
     * repeated daily run does not nag.
     *
     * Returns how many notifications the dispatcher actually created.
     */
    private function raise(
        OdooConnection $connection,
        string $type,
        string $severity,
        string $title,
        string $titleAr,
        string $body,
        string $bodyAr,
        string $dedupeSuffix,
    ): int {
        $candidate = new Candidate(
            type: $type,
            companyId: null,
            dedupeKey: "odoo_key:{$connection->id}:{$dedupeSuffix}",
            severity: $severity,
            title: $title,
            titleAr: $titleAr,
            body: $body,
            bodyAr: $bodyAr,
            // No key material here — only the last four characters, which are already stored
            // in readable form so the owner can identify the key.
            data: [
                'connection_id' => $connection->id,
                'last_four' => $connection->api_key_last_four,
                'expires_at' => KeyLife::endsAt($connection)?->toDateString(),
            ],
            // The account, not the screen. The Integration Center settles on the account named
            // in `?connection=<id>`, so a reminder about one account's key opens that account
            // rather than whichever sorts first — which, with several connected, was usually the
            // wrong one. The id is the owner's own row id, not a credential or a host.
            deepLink: "/admin/odoo?connection={$connection->id}",
            // A date on the calendar, not something that happened at a moment: it must not
            // be held back as "old news" or as part of a first-run backlog.
            ageExempt: true,
            announceOnFirstRun: true,
        );

        $before = $this->dispatcher->outcomes()['created'];

        if ($this->option('dry-run')) {
            $this->line("[dry-run] {$title}");

            return 0;
        }

        $this->dispatcher->dispatch(
            $candidate,
            new DetectionWindow(since: null, now: CarbonImmutable::now(), isFirstRun: false),
        );

        $created = $this->dispatcher->outcomes()['created'] - $before;

        if ($created > 0) {
            $connection->forceFill(['api_key_reminder_sent_at' => CarbonImmutable::now()])->save();

            Log::channel('security')->notice('odoo.key_reminder', [
                'connection_id' => $connection->id,
                'type' => $type,
                'recipients' => $created,
            ]);
        }

        return $created;
    }
}
