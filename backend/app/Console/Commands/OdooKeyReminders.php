<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Warns before the Odoo API key expires.
 *
 * Odoo 19 caps API key lifetime at three months, so an unattended platform silently stops
 * synchronising every quarter. Reminders go out at the configured thresholds, and the
 * expiry itself raises a danger-level alert that stays until a new key is installed.
 *
 * This command never rotates a key: rotation needs a login to Odoo, and automating it would
 * mean holding credentials that can create keys. The owner does it; the platform reminds.
 */
class OdooKeyReminders extends Command
{
    protected $signature = 'odoo:key-reminders {--dry-run : Report what would be sent without creating notifications}';

    protected $description = 'Notify the owner before the Odoo API key expires';

    public function handle(): int
    {
        $thresholds = (array) config('odoo.key_expiry_reminder_days', [30, 14, 7, 1]);
        rsort($thresholds);

        $sent = 0;

        foreach (OdooConnection::query()->where('is_active', true)->get() as $connection) {
            if ($connection->api_key_expires_at === null) {
                if ($connection->api_key_encrypted !== null) {
                    $this->warn("Connection '{$connection->name}' has a key with no recorded expiry date — reminders cannot be scheduled for it.");
                }

                continue;
            }

            $days = $connection->keyDaysRemaining();

            if ($connection->keyIsExpired()) {
                $sent += $this->raise(
                    $connection,
                    'odoo_key_expired',
                    'danger',
                    'Odoo API key has expired',
                    'انتهت صلاحية مفتاح أودو',
                    "Synchronisation has stopped. Generate a new API key for the integration user in Odoo and install it under Admin → Odoo connection. The key ending …{$connection->api_key_last_four} expired on {$connection->api_key_expires_at->toDateString()}.",
                    'توقفت المزامنة. أنشئ مفتاح API جديدًا لمستخدم التكامل في أودو وثبّته من الإدارة ← اتصال أودو.',
                    "expired:{$connection->api_key_expires_at->toDateString()}",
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
                "Odoo API key expires in {$days} day(s)",
                "ينتهي مفتاح أودو خلال {$days} يوم",
                "The key ending …{$connection->api_key_last_four} expires on {$connection->api_key_expires_at->toDateString()}. "
                    .'Generate a replacement for the integration user in Odoo and install it before that date, or synchronisation will stop.',
                "ينتهي المفتاح المنتهي بـ …{$connection->api_key_last_four} بتاريخ {$connection->api_key_expires_at->toDateString()}. أنشئ مفتاحًا بديلًا قبل ذلك التاريخ وإلا ستتوقف المزامنة.",
                "t{$threshold}:{$connection->api_key_expires_at->toDateString()}",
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
        $recipients = User::query()
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->where('is_owner', true)
                    ->orWhereHas('role', fn ($r) => $r->where('key', 'owner'));
            })
            ->get();

        if ($recipients->isEmpty()) {
            $this->warn('No owner account exists yet, so there is nobody to notify.');

            return 0;
        }

        if ($this->option('dry-run')) {
            $this->line("[dry-run] {$title} → {$recipients->count()} recipient(s)");

            return $recipients->count();
        }

        $count = 0;

        foreach ($recipients as $user) {
            $notification = Notification::firstOrCreate(
                [
                    'user_id' => $user->id,
                    'dedupe_key' => "odoo_key:{$connection->id}:{$dedupeSuffix}",
                ],
                [
                    'type' => $type,
                    'severity' => $severity,
                    'title' => $title,
                    'title_ar' => $titleAr,
                    'body' => $body,
                    'body_ar' => $bodyAr,
                    // No key material here — only the last four characters, which are
                    // already stored in readable form so the owner can identify the key.
                    'data' => [
                        'connection_id' => $connection->id,
                        'last_four' => $connection->api_key_last_four,
                        'expires_at' => $connection->api_key_expires_at?->toDateString(),
                    ],
                    'deep_link' => '/admin/odoo',
                ],
            );

            if ($notification->wasRecentlyCreated) {
                $count++;
            }
        }

        if ($count > 0) {
            $connection->forceFill(['api_key_reminder_sent_at' => CarbonImmutable::now()])->save();

            Log::channel('security')->notice('odoo.key_reminder', [
                'connection_id' => $connection->id,
                'type' => $type,
                'recipients' => $count,
            ]);
        }

        return $count;
    }
}
