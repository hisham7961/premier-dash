<?php

declare(strict_types=1);

namespace App\Http\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * What an authenticator app scans, drawn here as an inline SVG, so that the client needs no library
 * for it and the secret never leaves our origin.
 */
final class AuthenticatorQr
{
    public static function of(string $uri): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd)))->writeString($uri);
    }
}
