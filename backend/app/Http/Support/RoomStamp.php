<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\Pdf\StampedPdf;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * What a copy that leaves a room says on every page: who it was given to, what for and when.
 *
 * Two square pages, as {@see StampedPdf} lays them: a line for the foot of a page in both languages,
 * and the recipient's name across its middle. Both are words and not a picture of words, so they are
 * still there when somebody copies the text out.
 */
final readonly class RoomStamp
{
    private const SIDE = 842;

    /** Most of a purpose that fits along the foot. The whole of it is on the room. */
    private const PURPOSE = 160;

    private function __construct(
        private string $holder,
        private string $recipient,
        private string $purpose,
        private string $time,
    ) {}

    public static function on(LegalDataRoomLink $link, LegalDataRoom $room, string $zone): self
    {
        return new self(
            (string) $link->holder,
            (string) $room->recipient,
            Str::limit((string) preg_replace('/\s+/u', ' ', (string) $room->purpose), self::PURPOSE),
            CarbonImmutable::now($zone)->format('Y-m-d H:i').' ('.$zone.')',
        );
    }

    /** The two pages of the stamp, as {@see ReportWriter::printed()} is given them. */
    public function html(): string
    {
        $side = self::SIDE;
        // A long name is set smaller, so that all of it stays on the page.
        $across = match (true) {
            mb_strlen($this->recipient) <= 24 => 46,
            mb_strlen($this->recipient) <= 48 => 32,
            default => 20,
        };
        $arabic = $this->line('ar');
        $english = $this->line('en');
        $recipient = e($this->recipient);
        $time = e($this->time);
        $letters = view('paper.letters')->render();

        return <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8"><style>
            @page{size:{$side}pt {$side}pt;margin:0}
            {$letters}
            section{width:{$side}pt;height:{$side}pt;position:relative;overflow:hidden;break-after:page}
            section:last-child{break-after:auto}
            .foot{position:absolute;left:0;right:0;bottom:0;padding:5pt 18pt;font-size:10pt;line-height:1.4;color:#333;background:rgba(255,255,255,.75)}
            .time{white-space:nowrap}
            .across{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;transform:rotate(-32deg);font-size:{$across}pt;color:rgba(60,60,60,.13);font-weight:600;text-align:center}
            </style></head><body>
            <section><div class="foot"><div dir="rtl">{$arabic}</div><div dir="ltr">{$english}</div></div></section>
            <section><div class="across"><div><bdi>{$recipient}</bdi><br><bdi>{$time}</bdi></div></div></section>
            </body></html>
            HTML;
    }

    /** One line of the foot. What was typed is written out as it stands, whatever is in it. */
    private function line(string $language): string
    {
        $typed = static fn (string $said): string => '<bdi>'.e($said).'</bdi>';

        return strtr(e((string) __('legal_data_rooms.stamp', locale: $language)), [
            ':holder' => $typed($this->holder),
            ':recipient' => $typed($this->recipient),
            ':purpose' => $typed($this->purpose),
            // A moment stands on one line: its clock alone in the next says nothing.
            ':time' => '<bdi class="time">'.e($this->time).'</bdi>',
        ]);
    }
}
