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
 */
final class Known
{
    /** @var array<string, class-string<SignsARequest>> */
    private const SIGNERS = [
        'sigv4' => Signers\SigV4::class,
        'jwt_es256' => Signers\JwtEs256::class,
        'jwt_rs256' => Signers\JwtRs256::class,
        'hmac' => Signers\Hmac::class,
    ];

    /** @var array<string, class-string<MakesAReport>> */
    private const REPORTS = [];

    /** @var array<string, class-string<ReadsAFile>> */
    private const FORMATS = [];

    /** @var array<string, class-string<ShapesARow>> */
    private const SHAPES = [];

    /** @return list<string> */
    public static function signers(): array
    {
        return array_keys(self::SIGNERS);
    }

    /** @return list<string> */
    public static function reports(): array
    {
        return array_keys(self::REPORTS);
    }

    /** @return list<string> */
    public static function formats(): array
    {
        return array_keys(self::FORMATS);
    }

    /** @return list<string> */
    public static function shapes(): array
    {
        return array_keys(self::SHAPES);
    }

    public static function signer(string $key): SignsARequest
    {
        return app(self::SIGNERS[$key]);
    }

    public static function report(string $key): MakesAReport
    {
        return app(self::REPORTS[$key]);
    }

    public static function format(string $key): ReadsAFile
    {
        return app(self::FORMATS[$key]);
    }

    public static function shape(string $key): ShapesARow
    {
        return app(self::SHAPES[$key]);
    }
}
