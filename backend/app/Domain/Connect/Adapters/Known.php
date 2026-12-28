<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Contracts\MakesAReport;
use App\Domain\Connect\Contracts\ReadsAFile;
use App\Domain\Connect\Contracts\ShapesARow;
use App\Domain\Connect\Contracts\SignsARequest;
use App\Domain\Connect\Way\Signers;

/**
 * The few classes for what no manifest can say as data, by the key a manifest names them with. A manifest can choose
 * among these and can name no class. None of them holds a way out.
 *
 * What signs stands here, because a right passes through it. The others are named by the piece that needs them, in its
 * own service provider: `$this->app->bind(Known::REPORT.'amazon', AmazonReports::class)`.
 */
final class Known
{
    /** Followed by the key: a class that {@see MakesAReport}. */
    public const REPORT = 'connect.report.';

    /** Followed by the key: a class that {@see ReadsAFile}. */
    public const FORMAT = 'connect.format.';

    /** Followed by the key: a class that {@see ShapesARow}. */
    public const SHAPE = 'connect.shape.';

    /** @var array<string, class-string<SignsARequest>> */
    private const SIGNERS = [
        'sigv4' => Signers\SigV4::class,
        'jwt_es256' => Signers\JwtEs256::class,
        'jwt_rs256' => Signers\JwtRs256::class,
        'hmac' => Signers\Hmac::class,
    ];

    public static function signs(mixed $key): bool
    {
        return is_string($key) && isset(self::SIGNERS[$key]);
    }

    /** Whether there is such a class, for a key out of a manifest. */
    public static function has(string $of, mixed $key): bool
    {
        return is_string($key) && preg_match('/^[a-z][a-z0-9_]{0,38}$/D', $key) === 1 && app()->bound($of.$key);
    }

    public static function signer(string $key): SignsARequest
    {
        return app(self::SIGNERS[$key]);
    }

    public static function report(string $key): MakesAReport
    {
        return app(self::REPORT.$key);
    }

    public static function format(string $key): ReadsAFile
    {
        return app(self::FORMAT.$key);
    }

    public static function shape(string $key): ShapesARow
    {
        return app(self::SHAPE.$key);
    }
}
