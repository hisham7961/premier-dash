<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Domain\Support\PublicAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The one list of what is not the open internet, and how a request is tied to what was judged. */
final class PublicAddressTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function notPublic(): iterable
    {
        foreach ([
            // As IPv4.
            '0.0.0.0', '10.0.0.5', '100.64.0.1', '100.100.100.200', '127.0.0.1', '168.63.129.16', '169.254.169.254', '172.16.0.1', '172.31.255.255',
            '192.0.0.8', '192.0.2.1', '192.88.99.1', '192.168.1.1', '198.18.0.1', '198.19.255.255', '198.51.100.7', '203.0.113.9',
            '224.0.0.1', '240.0.0.1', '255.255.255.255',
            // An IPv4 address inside an IPv6 one: mapped, in both spellings, translated, NAT64, compatible.
            '::ffff:127.0.0.1', '::ffff:7f00:1', '::ffff:10.0.0.5', '::ffff:169.254.169.254', '::ffff:0:10.0.0.5',
            '64:ff9b::a9fe:a9fe', '64:ff9b::10.0.0.1', '::10.0.0.1',
            // Tunnels, whatever they carry: 6to4, Teredo, local NAT64, and ISATAP below a public network.
            '2002:7f00:1::1', '2002:808:808::1', '2001:0:808:808::f5ff:fffe', '64:ff9b:1::a9fe:a9fe', '2606:4700::5efe:10.0.0.1',
            '2606:4700::200:5efe:192.168.1.1',
            // As IPv6.
            '::', '::1', '100::1', '2001:db8::1', '2001:2::1', '3fff::1', 'fc00::1', 'fd00:ec2::254', 'fe80::1', 'fec0::1', 'ff02::1',
            // Space nobody handed out for the internet.
            '4000::1', '5f00::1', '1::1',
            // Not an address at all.
            '', 'odoo.example.test', '127.1', '0x7f000001', '2130706433', '10.0.0.1/8', 'fe80::1%eth0',
        ] as $address) {
            yield "'{$address}'" => [$address];
        }
    }

    #[Test]
    #[DataProvider('notPublic')]
    public function an_address_that_is_not_of_the_open_internet_is_refused_however_it_is_written(string $address): void
    {
        self::assertFalse(PublicAddress::is($address));
        self::assertNotSame('', PublicAddress::whyNot($address)['why'] ?? '');
    }

    /** @return iterable<string, array{string}> */
    public static function ofTheInternet(): iterable
    {
        foreach (['93.184.216.34', '8.8.8.8', '11.0.0.1', '100.63.255.255', '100.128.0.1', '172.15.0.1', '172.32.0.1', '192.0.1.1',
            '223.255.255.255', '2606:4700::1111', '2a00:1450::1', '::ffff:8.8.8.8', '64:ff9b::808:808', '[2606:4700::1111]',
            '2606:4700::5efe:8.8.8.8'] as $address) {
            yield $address => [$address];
        }
    }

    #[Test]
    #[DataProvider('ofTheInternet')]
    public function an_address_of_the_open_internet_is_accepted(string $address): void
    {
        self::assertTrue(PublicAddress::is($address));
    }

    #[Test]
    public function an_address_has_one_spelling_whichever_way_it_arrived(): void
    {
        self::assertSame('10.0.0.5', PublicAddress::plain('::ffff:a00:5'));
        self::assertSame('10.0.0.5', PublicAddress::plain('10.0.0.5'));
        self::assertSame('fd00::5', PublicAddress::plain('[FD00:0:0::0005]'));
        self::assertSame('::1', PublicAddress::plain('::1'));
        self::assertNull(PublicAddress::plain('erp.example.test'));
    }

    #[Test]
    public function a_range_ends_where_its_length_says(): void
    {
        self::assertTrue(PublicAddress::isWithin('10.20.31.255', '10.20.16.0/20'));
        self::assertFalse(PublicAddress::isWithin('10.20.32.0', '10.20.16.0/20'));
        self::assertTrue(PublicAddress::isWithin('fd00::ff', 'fd00::/120'));
        self::assertFalse(PublicAddress::isWithin('fd00::1:0', 'fd00::/120'));
        self::assertFalse(PublicAddress::isWithin('10.0.0.1', 'fd00::/8'));
        self::assertFalse(PublicAddress::isWithin('10.0.0.1', '10.0.0.0'));
        self::assertFalse(PublicAddress::isWithin('10.0.0.1', '10.0.0.0/64'));
    }

    #[Test]
    public function a_request_carries_the_judged_addresses_follows_nothing_and_asks_no_proxy(): void
    {
        self::assertSame([
            'allow_redirects' => false,
            'proxy' => '',
            'curl' => [CURLOPT_RESOLVE => ['law.example.test:443:93.184.216.34,[2606:4700::1111]']],
        ], PublicAddress::pinnedTo('https://Law.example.test/vat', ['93.184.216.34', '2606:4700::1111']));
    }
}
