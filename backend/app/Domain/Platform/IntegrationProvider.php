<?php

declare(strict_types=1);

namespace App\Domain\Platform;

/**
 * The outside services this platform can be connected to, and what each one needs.
 *
 * A closed vocabulary rather than a free string, for the reason every closed vocabulary here
 * exists: a provider key the owner can type is a provider key that can be typed wrong, and a row
 * naming a provider no client knows about is a row that looks configured and sends nothing.
 *
 * ## Each provider declares its own shape
 *
 * What is public, what is secret, and what the form must ask for — because one screen has to
 * collect a Sentry DSN, a Google client secret and an Apple signing key without knowing anything
 * about any of them. The declaration is also what stops a secret being collected into the public
 * half by a form written in a hurry: the saver REFUSES a public field this list does not name.
 */
final class IntegrationProvider
{
    /** Error and performance monitoring for the web app, the API and the handset. */
    public const SENTRY = 'sentry';

    /** Sign in with Google, for staff who already have an account here. */
    public const GOOGLE_SIGN_IN = 'google_sign_in';

    /** Sign in with Apple, same. */
    public const APPLE_SIGN_IN = 'apple_sign_in';

    public const ALL = [self::SENTRY, self::GOOGLE_SIGN_IN, self::APPLE_SIGN_IN];

    /**
     * The subset that is a way to SIGN IN.
     *
     * Kept apart from `ALL` because the difference matters at a route: `sentry` is an
     * integration the owner configures, and a sign-in endpoint that accepted it as a provider
     * would be asking a monitoring service who somebody is. The same list is a CHECK constraint
     * on `federated_identities`, so the database refuses what this would have to remember to.
     *
     * @var list<string>
     */
    public const SIGN_IN_PROVIDERS = [self::GOOGLE_SIGN_IN, self::APPLE_SIGN_IN];

    /**
     * What each provider is, what it needs, and what it must never be sent.
     *
     * `public_fields` go in `public_config` and are readable without a decrypt. `secret_field` is
     * the ONE value that is encrypted — one, because a provider needing two secrets would need a
     * nested encrypted blob, and a blob is how a secret ends up printed by a dumper that did not
     * know what it was holding.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalogue(): array
    {
        return [
            self::SENTRY => [
                'provider' => self::SENTRY,
                'label' => 'Sentry',
                'label_ar' => 'سنتري',
                'what_it_does' => 'Collects errors and performance traces from the web app, the API '
                    .'and the handset, so a fault only one person hits is still seen.',
                'what_it_does_ar' => 'يجمع الأخطاء وقياسات الأداء من تطبيق الويب وواجهة الخدمة '
                    .'والتطبيق، حتى يُرى العطل الذي يصيب شخصاً واحداً.',

                /*
                 * The DSN is embedded in the browser bundle and the app binary, so it is not a
                 * secret and encrypting it would mean hiding what a reader can take off the wire —
                 * besides forcing a decrypt on every page load.
                 */
                'public_fields' => [
                    'dsn' => ['label' => 'DSN', 'label_ar' => 'عنوان الإرسال (DSN)', 'required' => true],
                    'environment' => ['label' => 'Environment', 'label_ar' => 'البيئة', 'required' => false],
                    'traces_sample_rate' => ['label' => 'Trace sample rate', 'label_ar' => 'نسبة عينة التتبع', 'required' => false],
                ],

                // The API token, for reading issues back into the dashboard's own explorer.
                'secret_field' => [
                    'key' => 'auth_token',
                    'label' => 'Auth token (optional, for reading issues back)',
                    'label_ar' => 'رمز الوصول (اختياري، لقراءة الأعطال داخل الداشبورد)',
                    'required' => false,
                ],

                /*
                 * This platform holds customer names, invoice numbers, commercial figures and the
                 * hostname of a production Odoo. An error report carries whatever was in scope when
                 * it was raised, so the default is to send the fault and nothing around it. Each of
                 * these is the owner's decision to change, which is why they are stored on the row
                 * rather than compiled in.
                 */
                'privacy_defaults' => [
                    'send_request_body' => false,
                    'send_query_string' => false,
                    'send_headers' => false,
                    'send_cookies' => false,
                    'send_user_identity' => false,
                    'send_sql' => false,
                    'scrub_money' => true,
                    'scrub_hostnames' => true,
                ],
            ],

            self::GOOGLE_SIGN_IN => [
                'provider' => self::GOOGLE_SIGN_IN,
                'label' => 'Sign in with Google',
                'label_ar' => 'تسجيل الدخول بجوجل',
                'what_it_does' => 'Lets staff who already have an account here sign in with their '
                    .'Google account. It never creates an account and never replaces this '
                    .'platform\'s own second factor.',
                'what_it_does_ar' => 'يتيح للموظفين الذين لديهم حساب هنا الدخول بحساب جوجل. لا '
                    .'يُنشئ حساباً أبداً ولا يحل محل العامل الثاني الخاص بالمنصة.',
                'public_fields' => [
                    'client_id' => ['label' => 'Client ID', 'label_ar' => 'معرِّف العميل', 'required' => true],
                    'redirect_uri' => ['label' => 'Redirect URI', 'label_ar' => 'عنوان العودة', 'required' => true],
                    'hosted_domain' => ['label' => 'Restrict to one domain (optional)', 'label_ar' => 'قصره على نطاق واحد (اختياري)', 'required' => false],
                ],
                'secret_field' => [
                    'key' => 'client_secret',
                    'label' => 'Client secret',
                    'label_ar' => 'السر',
                    'required' => true,
                ],
                'privacy_defaults' => [],
            ],

            self::APPLE_SIGN_IN => [
                'provider' => self::APPLE_SIGN_IN,
                'label' => 'Sign in with Apple',
                'label_ar' => 'تسجيل الدخول بآبل',
                'what_it_does' => 'The same, for Apple accounts. Apple hides the real address behind '
                    .'a relay for some users, so a sign-in only matches an account whose address is '
                    .'already known here.',
                'what_it_does_ar' => 'المثل، لحسابات آبل. تُخفي آبل العنوان الحقيقي خلف عنوان وسيط '
                    .'لبعض المستخدمين، فلا يُطابَق الدخول إلا مع حساب عنوانه معروف هنا مسبقاً.',
                'public_fields' => [
                    'client_id' => ['label' => 'Services ID', 'label_ar' => 'معرِّف الخدمة', 'required' => true],
                    'team_id' => ['label' => 'Team ID', 'label_ar' => 'معرِّف الفريق', 'required' => true],
                    'key_id' => ['label' => 'Key ID', 'label_ar' => 'معرِّف المفتاح', 'required' => true],
                    'redirect_uri' => ['label' => 'Redirect URI', 'label_ar' => 'عنوان العودة', 'required' => true],
                ],
                'secret_field' => [
                    'key' => 'private_key',
                    'label' => 'Private key (.p8 contents)',
                    'label_ar' => 'المفتاح الخاص (محتوى ملف p8)',
                    'required' => true,
                ],
                'privacy_defaults' => [],
            ],
        ];
    }

    public static function known(string $provider): bool
    {
        return in_array($provider, self::ALL, true);
    }

    /** @return array<string, mixed> */
    public static function specFor(string $provider): array
    {
        /** @var array<string, mixed> $spec */
        $spec = self::catalogue()[$provider] ?? [];

        return $spec;
    }

    /**
     * The public field names a provider declares.
     *
     * Used to REFUSE anything else rather than to accept these: a form posting an extra field may
     * be posting a secret into the half that is not encrypted, and the shape of the mistake is the
     * same whether it was a typo or a paste into the wrong box.
     *
     * @return list<string>
     */
    public static function publicFieldsOf(string $provider): array
    {
        /** @var array<string, mixed> $fields */
        $fields = self::specFor($provider)['public_fields'] ?? [];

        return array_keys($fields);
    }

    /** @return list<string> */
    public static function requiredPublicFieldsOf(string $provider): array
    {
        /** @var array<string, array<string, mixed>> $fields */
        $fields = self::specFor($provider)['public_fields'] ?? [];

        $required = [];

        foreach ($fields as $name => $field) {
            if (($field['required'] ?? false) === true) {
                $required[] = (string) $name;
            }
        }

        return $required;
    }

    public static function secretFieldOf(string $provider): ?string
    {
        /** @var array<string, mixed>|null $secret */
        $secret = self::specFor($provider)['secret_field'] ?? null;

        return is_array($secret) && is_string($secret['key'] ?? null) ? $secret['key'] : null;
    }

    public static function secretIsRequiredFor(string $provider): bool
    {
        /** @var array<string, mixed>|null $secret */
        $secret = self::specFor($provider)['secret_field'] ?? null;

        return is_array($secret) && ($secret['required'] ?? false) === true;
    }

    /** @return array<string, bool> */
    public static function privacyDefaultsOf(string $provider): array
    {
        /** @var array<string, bool> $defaults */
        $defaults = self::specFor($provider)['privacy_defaults'] ?? [];

        return $defaults;
    }
}
