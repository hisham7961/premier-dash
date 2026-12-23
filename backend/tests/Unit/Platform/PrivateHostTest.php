<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Domain\Ai\Attachments\Scanning\ClamAvScanner;
use App\Domain\Support\PrivateHost;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * What is sent without encryption, and what holds every provider key, stays where nobody outside can
 * stand in front of it.
 */
final class PrivateHostTest extends TestCase
{
    #[Test]
    #[TestWith(['litellm', true])]
    #[TestWith(['LOCALHOST', true])]
    #[TestWith(['127.0.0.1', true])]
    #[TestWith(['[::1]', true])]
    #[TestWith(['10.1.2.3', true])]
    #[TestWith(['172.16.0.4', true])]
    #[TestWith(['192.168.1.9', true])]
    #[TestWith(['[fd00::1]', true])]
    #[TestWith(['clamav.internal', true])]
    #[TestWith(['scanner.example.com', false])]
    #[TestWith(['203.0.113.7', false])]
    #[TestWith(['169.254.169.254', false])]
    #[TestWith(['2001:4860:4860::8888', false])]
    #[TestWith(['', false])]
    public function a_host_is_private_where_only_a_private_network_can_reach_it(string $host, bool $private): void
    {
        self::assertSame($private, PrivateHost::is($host));
    }

    #[Test]
    #[TestWith(['203.0.113.7:3310'])]
    #[TestWith(['scanner.example.com'])]
    public function a_file_is_not_sent_to_a_scanner_outside_a_private_network(string $address): void
    {
        Log::spy();

        self::assertTrue((new ClamAvScanner($address, 1))->scan(__FILE__)->isWaiting());
        Log::shouldHaveReceived('warning')->with('The malware scanner is not on a private network, so no file is sent to it and every file is held.')->once();
    }
}
