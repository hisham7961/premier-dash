<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

/**
 * Where Odoo tried to send us instead of answering — and what that means.
 *
 * A 3xx on `/json/2/{model}/{method}` is never a result, and until now this platform said so and
 * stopped there: "a redirect, so the key is probably not accepted; a proxy is the other cause".
 * True, and not actionable. The owner has two Odoo Online databases, one working and one answering
 * 303 to everything, and "probably the key" does not tell them whether to reissue a key, name a
 * database, or look at something in front of Odoo.
 *
 * The `Location` header does tell them, because Odoo redirects to different places for different
 * reasons:
 *
 * - **`/web/login`** — Odoo knows which database this is and will not authenticate the request.
 *   On Odoo Online with a Bearer key that means the key is not valid *for this database*: keys are
 *   per user per database, and one minted on another database authenticates nothing here.
 * - **`/web/database/selector`** or **`/web/database/manager`** — Odoo does not know which database
 *   to use. That is a multi-database server with no database named, and the fix is to name one
 *   rather than to touch the key.
 * - **another host entirely** — something in front of Odoo answered: an SSO portal, a CDN, a
 *   maintenance page. The key and the database are both irrelevant until that is dealt with.
 * - **anywhere else** — reported as it stands, because a guess here is worse than a URL.
 *
 * ## What is kept, and what is never kept
 *
 * The scheme, host and path. Never the query string, never a fragment, never userinfo: a redirect
 * to a login page routinely carries `?redirect=` with the original URL in it, Odoo's database
 * selector can carry a database name, and an SSO portal can carry a token. §24 keeps credentials
 * out of stored diagnostics, and a destination that round-trips a token into an error row shown on
 * a screen and written to a log would be the clearest possible way to break that.
 *
 * The host is kept because it is the one part that distinguishes "Odoo told us to log in" from
 * "something else answered", and it is a hostname the owner already configured.
 */
final class RedirectDestination
{
    /** Odoo knows the database and refuses to authenticate: on Odoo Online, the key. */
    public const LOGIN = 'redirect_to_login';

    /** Odoo does not know which database: name one. */
    public const DATABASE_SELECTOR = 'redirect_to_database_selector';

    /** Something in front of Odoo answered instead of Odoo. */
    public const ANOTHER_HOST = 'redirect_to_another_host';

    /** A redirect this platform cannot read a meaning into. Reported as it stands. */
    public const ELSEWHERE = 'redirect_elsewhere';

    /** No `Location` at all, which is itself a sign that Odoo is not what answered. */
    public const NOWHERE = 'redirect_without_a_destination';

    /** @var list<string> */
    public const ALL = [
        self::LOGIN, self::DATABASE_SELECTOR, self::ANOTHER_HOST, self::ELSEWHERE, self::NOWHERE,
    ];

    private function __construct(
        public readonly string $kind,
        /** The destination with its query, fragment and userinfo removed. Null where there is none. */
        public readonly ?string $sanitised,
        public readonly ?string $host,
        public readonly ?string $path,
    ) {}

    /**
     * Read a `Location` header against the host the request was sent to.
     *
     * `$requestedHost` is compared case-insensitively and without its port, because a redirect from
     * `example.odoo.com` to `example.odoo.com:443` is the same place and reporting it as another
     * host would send the owner looking for a proxy that is not there.
     */
    public static function read(?string $location, string $requestedHost): self
    {
        $location = is_string($location) ? trim($location) : '';

        if ($location === '') {
            return new self(self::NOWHERE, null, null, null);
        }

        $parts = parse_url($location);

        if ($parts === false) {
            // A header this platform cannot parse is not a destination it may quote: an unparsed
            // string could carry anything, including the credentials this class exists to drop.
            return new self(self::ELSEWHERE, null, null, null);
        }

        $host = isset($parts['host']) ? mb_strtolower((string) $parts['host']) : null;
        $path = isset($parts['path']) ? (string) $parts['path'] : '/';
        $scheme = isset($parts['scheme']) ? mb_strtolower((string) $parts['scheme']) : null;

        // Rebuilt from the parts rather than trimmed from the original, so nothing can survive by
        // being somewhere this platform did not look — a second `?`, an encoded fragment, userinfo.
        $sanitised = ($scheme !== null && $host !== null ? $scheme.'://'.$host : ($host !== null ? '//'.$host : '')).$path;

        $onAnotherHost = $host !== null && $host !== mb_strtolower(explode(':', $requestedHost)[0]);

        if ($onAnotherHost) {
            return new self(self::ANOTHER_HOST, $sanitised, $host, $path);
        }

        $kind = match (true) {
            str_starts_with($path, '/web/login') => self::LOGIN,
            str_contains($path, '/web/database/selector'),
            str_contains($path, '/web/database/manager'),
            str_contains($path, '/web/database/list') => self::DATABASE_SELECTOR,
            default => self::ELSEWHERE,
        };

        return new self($kind, $sanitised, $host, $path);
    }

    /**
     * One sentence naming what to do about it, in English.
     *
     * Written here rather than in a language file because each sentence is a *diagnosis* — it says
     * which of three unrelated things is wrong — and a translator editing it could turn "name a
     * database" into "check your key" without anybody noticing. The Arabic is beside it, same rule.
     */
    public function explain(string $model, string $method, int $status): string
    {
        $where = $this->sanitised === null ? '' : " It pointed at {$this->sanitised}.";

        return match ($this->kind) {
            self::LOGIN => "Odoo answered {$model}.{$method} with a redirect ({$status}) to its login page instead of a "
                .'result, which is what it sends a request it will not authenticate. On Odoo Online an API key belongs '
                .'to one user in one database, so a key minted elsewhere authenticates nothing here: issue a key from '
                ."this database and paste it in.{$where} Nothing was read.",
            self::DATABASE_SELECTOR => "Odoo answered {$model}.{$method} with a redirect ({$status}) to its database "
                .'selector, which means the server hosts more than one database and this request named none. Put the '
                ."database name on this account's settings; the key is not the problem.{$where} Nothing was read.",
            self::ANOTHER_HOST => "Odoo answered {$model}.{$method} with a redirect ({$status}) to a different host, so "
                .'something in front of Odoo answered rather than Odoo itself — a sign-on portal, a CDN or a '
                ."maintenance page. The key and the database are both beside the point until that is dealt with.{$where} "
                .'Nothing was read. This platform does not follow a redirect off the host you authorised.',
            self::NOWHERE => "Odoo answered {$model}.{$method} with a redirect ({$status}) and no destination at all. A "
                .'well-formed Odoo response does not look like this, so something other than Odoo is answering on this '
                .'address. Nothing was read.',
            default => "Odoo answered {$model}.{$method} with a redirect ({$status}) instead of a result.{$where} A "
                .'redirect is not a field map and not a page of records, so nothing was read. The usual causes are an '
                .'API key this database does not accept and a proxy answering in front of Odoo.',
        };
    }

    /** The same sentence in Arabic, and the same rule about why it lives here. */
    public function explainAr(string $model, string $method, int $status): string
    {
        $where = $this->sanitised === null ? '' : " أشار إلى {$this->sanitised}.";

        return match ($this->kind) {
            self::LOGIN => "أجاب أودو {$model}.{$method} بإعادة توجيه ({$status}) إلى صفحة تسجيل الدخول بدل النتيجة، "
                .'وهذا ما يرسله لطلب لن يصادق عليه. في أودو أونلاين يخصّ مفتاح الواجهة مستخدماً واحداً في قاعدة واحدة، '
                ."فالمفتاح المُصدَر من قاعدة أخرى لا يصادق شيئاً هنا: أصدر مفتاحاً من هذه القاعدة والصقه.{$where} لم يُقرأ شيء.",
            self::DATABASE_SELECTOR => "أجاب أودو {$model}.{$method} بإعادة توجيه ({$status}) إلى منتقي قواعد البيانات، "
                .'أي أن الخادم يستضيف أكثر من قاعدة ولم يسمّ هذا الطلب أيّاً منها. اكتب اسم قاعدة البيانات في إعدادات هذا '
                ."الحساب؛ المفتاح ليس المشكلة.{$where} لم يُقرأ شيء.",
            self::ANOTHER_HOST => "أجاب أودو {$model}.{$method} بإعادة توجيه ({$status}) إلى مضيف آخر، أي أن شيئاً أمام "
                .'أودو هو من أجاب لا أودو نفسه — بوابة دخول موحّد أو شبكة توصيل أو صفحة صيانة. المفتاح وقاعدة البيانات '
                ."كلاهما خارج الموضوع حتى يُعالَج ذلك.{$where} لم يُقرأ شيء، ولا يتبع هذا النظام إعادة توجيه خارج المضيف الذي صرّحتَ به.",
            self::NOWHERE => "أجاب أودو {$model}.{$method} بإعادة توجيه ({$status}) بلا وجهة أصلاً. استجابة أودو السليمة "
                .'لا تبدو هكذا، فالذي يجيب على هذا العنوان شيء آخر غير أودو. لم يُقرأ شيء.',
            default => "أجاب أودو {$model}.{$method} بإعادة توجيه ({$status}) بدل النتيجة.{$where} إعادة التوجيه ليست "
                .'خريطة حقول ولا صفحة سجلات، فلم يُقرأ شيء. والسببان المعتادان: مفتاح واجهة لا تقبله هذه القاعدة، ووكيل '
                .'يجيب أمام أودو.',
        };
    }
}
