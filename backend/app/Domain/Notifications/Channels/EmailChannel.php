<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\Redactor;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A plain message to the person's own address, once the owner has connected a mail service.
 *
 * Two things have to be true, and neither is true in a fresh installation: the switch is on, and
 * the mailer behind it is one that sends. Laravel's `log` and `array` mailers accept everything
 * and deliver nothing, so counting one of them as a mail service would let a person choose a
 * channel that has never reached anybody.
 */
final class EmailChannel implements Channel
{
    /** @var list<string> */
    private const MAILERS_THAT_SEND_NOTHING = ['log', 'array', ''];

    public function key(): string
    {
        return Channels::EMAIL;
    }

    public function name(): string
    {
        return $this->mailer();
    }

    public function isConfigured(): bool
    {
        return (bool) config('premier.notifications.email_enabled', false)
            && ! in_array($this->transport(), self::MAILERS_THAT_SEND_NOTHING, true)
            && filter_var((string) config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false;
    }

    public function unavailableBecause(): ?array
    {
        return $this->isConfigured() ? null : [
            'en' => 'No mail service is connected to this installation, so an alert cannot be e-mailed.',
            'ar' => 'لا توجد خدمة بريد موصولة بهذه النسخة، فلا يمكن إرسال التنبيه بالبريد.',
        ];
    }

    public function hasAnAddressFor(Notification $notification, User $recipient): bool
    {
        return (string) $recipient->email !== '';
    }

    public function send(Notification $notification, User $recipient): array
    {
        if (! $this->isConfigured()) {
            return [DeliveryAttempt::notConfigured()];
        }

        if (! $this->hasAnAddressFor($notification, $recipient)) {
            return [DeliveryAttempt::noAddress()];
        }

        $address = (string) $recipient->email;
        // The sentence of the type, as a push carries it. A mailbox is read on a lock screen, is
        // forwarded, and is searched by people who hold none of this platform's permissions.
        $locale = $this->localeFor($recipient);
        $text = NotificationTypes::pushTextFor((string) $notification->type, $locale);
        // The same words laid out, for whoever reads mail that way. The way in it leads to the door.
        $laidOut = view('letters.notice', [...$text, 'locale' => $locale, 'address' => (string) config('app.url')])->render();

        try {
            $sent = Mail::raw($text['body'], static function (Message $message) use ($address, $text, $laidOut): void {
                $message->to($address)->subject($text['title'])->html($laidOut);
            });
        } catch (Throwable $e) {
            return [DeliveryAttempt::failed(Redactor::string($e->getMessage()), retryable: true)];
        }

        return [DeliveryAttempt::accepted($sent?->getMessageId())];
    }

    private function mailer(): string
    {
        return (string) config('mail.default', '');
    }

    private function transport(): string
    {
        return (string) config('mail.mailers.'.$this->mailer().'.transport', '');
    }

    private function localeFor(User $user): string
    {
        $locale = substr((string) ($user->locale ?? ''), 0, 2);

        return in_array($locale, (array) config('premier.supported_locales', ['ar', 'en']), true)
            ? $locale
            : (string) config('app.locale', 'ar');
    }
}
