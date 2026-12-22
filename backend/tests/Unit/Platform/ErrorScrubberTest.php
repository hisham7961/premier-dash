<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Domain\Platform\ErrorScrubber;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an error report may say about a business.
 *
 * An exception message carries whatever was in scope when it was raised. On this platform that is
 * customer names, invoice numbers, commercial quantities, prices and the hostname of a production
 * Odoo — the exact list the owner has ruled out of anything leaving the system. A monitoring
 * integration that forwarded messages verbatim would carry all of it out on the first database
 * timeout.
 *
 * These cases use SYNTHETIC values throughout. The repository is public, and a test that proved the
 * scrubber works by naming a real customer would have published the thing it was protecting.
 */
final class ErrorScrubberTest extends TestCase
{
    #[Test]
    public function a_document_reference_never_travels(): void
    {
        // The reference is how somebody outside correlates a report with a real transaction.
        $out = $this->scrubber()->text('No line found for invoice INV/2099/00017 on move BILL/2026/0012');

        self::assertStringNotContainsString('INV/2099/00017', $out);
        self::assertStringNotContainsString('BILL/2026/0012', $out);

        // And the fault is still readable, which is the point of scrubbing rather than dropping.
        self::assertStringContainsString('No line found for invoice', $out);
    }

    #[Test]
    public function a_production_hostname_never_travels(): void
    {
        /*
         * The owner asked, in as many words, that owner-specific Odoo hostnames be kept out of
         * public places. A connection error naming one is exactly how it gets out.
         */
        $out = $this->scrubber()->text('cURL error 28: connect to erp.synthetic-example.test timed out');

        self::assertStringNotContainsString('erp.synthetic-example.test', $out);
        self::assertStringContainsString('cURL error', $out);
        self::assertStringContainsString('timed out', $out);

        // A full URL too, before anything eats its dots.
        $withUrl = $this->scrubber()->text('POST https://erp.synthetic-example.test/jsonrpc returned 303');

        self::assertStringNotContainsString('synthetic-example', $withUrl);
        self::assertStringContainsString('303', $withUrl, 'a status code is not an identifier');
    }

    #[Test]
    public function money_and_quantities_never_travel(): void
    {
        // A commercial quantity and a price are the figures the owner has repeatedly said must not
        // appear outside, and a report saying a total did not balance carries both.
        $out = $this->scrubber()->text('Totals disagree: 665,756.004 KWD against 12,000.00 for 1,200 units');

        self::assertStringNotContainsString('665,756.004', $out);
        self::assertStringNotContainsString('12,000.00', $out);
        self::assertStringNotContainsString('1,200', $out);
        self::assertStringContainsString('Totals disagree', $out);
        self::assertStringContainsString('KWD', $out, 'the currency is not the figure');
    }

    #[Test]
    public function an_address_never_travels(): void
    {
        $out = $this->scrubber()->text('No user matches somebody@synthetic-example.test');

        self::assertStringNotContainsString('somebody@', $out);
        self::assertStringNotContainsString('synthetic-example', $out);
    }

    #[Test]
    public function a_quoted_name_never_travels(): void
    {
        // A quoted run of letters is very often a name, and this platform's exceptions quote them
        // constantly: no company named "...", no partner "...".
        $out = $this->scrubber()->text('No partner named "Synthetic Trading Company" in company \'Synthetic Holding\'');

        self::assertStringNotContainsString('Synthetic Trading', $out);
        self::assertStringNotContainsString('Synthetic Holding', $out);
        self::assertStringContainsString('No partner named', $out);
    }

    #[Test]
    public function a_long_identifier_never_travels_and_a_status_code_does(): void
    {
        /*
         * Four digits or more is an id, a phone number, a civil id, an account number. Two and three
         * digit numbers are overwhelmingly counts, status codes and years — and a trace that
         * redacted "404" would be a trace nobody could read.
         */
        $out = $this->scrubber()->text('Row 48219 missing; retried 3 times; HTTP 503 after 30 seconds');

        self::assertStringNotContainsString('48219', $out);
        self::assertStringContainsString('3 times', $out);
        self::assertStringContainsString('503', $out);
        self::assertStringContainsString('30 seconds', $out);
    }

    #[Test]
    public function the_owner_can_let_money_and_hostnames_through_and_nothing_else(): void
    {
        /*
         * The two the owner may genuinely want: a developer debugging a rate conversion needs the
         * figure, and one debugging a connection needs the host. They are switches on the row
         * because the answer is the owner's. The rest are not switches at all.
         */
        $out = $this->scrubber()->text(
            'Totals disagree: 12,000.00 at erp.synthetic-example.test for INV/2099/00017 by somebody@synthetic-example.test',
            scrubMoney: false,
            scrubHostnames: false,
        );

        self::assertStringContainsString('12,000.00', $out);
        self::assertStringContainsString('erp.synthetic-example.test', $out);

        // Still gone, with the switches off: the reference and the address have no switch.
        self::assertStringNotContainsString('INV/2099/00017', $out);
        self::assertStringNotContainsString('somebody@', $out);
    }

    #[Test]
    public function a_key_whose_name_says_it_holds_a_secret_is_dropped_whole(): void
    {
        /*
         * A partial redaction of a token is still a leak: a scrubber that kept the first four
         * characters would have published four characters of a token. Matched on the key's NAME,
         * because a token's value looks like any other string and the name is the only signal
         * available before it is too late.
         */
        $out = $this->scrubber()->payload([
            'api_key' => 'abcdefghijklmnop',
            'Authorization' => 'Bearer abcdefghijklmnop',
            'odoo_password' => 'hunter2',
            'db_name' => 'synthetic_db',
            'nested' => ['client_secret' => 'GOCSPX-synthetic', 'count' => 3],
        ]);

        $rendered = json_encode($out) ?: '';

        self::assertStringNotContainsString('abcdefghijklmnop', $rendered);
        self::assertStringNotContainsString('hunter2', $rendered);
        self::assertStringNotContainsString('GOCSPX', $rendered);

        // What is not a secret survives, so the payload is still worth having.
        self::assertSame('synthetic_db', $out['db_name']);
        self::assertSame(3, $out['nested']['count']);
    }

    #[Test]
    public function the_trace_keeps_this_applications_frames_and_drops_the_vendors(): void
    {
        /*
         * Forty frames of framework internals are forty chances for a bound parameter to appear in
         * an argument list, and they tell a reader nothing the application's own frames do not.
         */
        $frames = [
            ['file' => base_path('vendor/laravel/framework/src/Illuminate/Database/Connection.php'), 'line' => 100, 'function' => 'runQueryCallback'],
            ['file' => base_path('app/Domain/Analytics/KpiService.php'), 'line' => 42, 'class' => 'App\Domain\Analytics\KpiService', 'function' => 'revenueFor'],
            ['file' => base_path('vendor/laravel/framework/src/Illuminate/Routing/Route.php'), 'line' => 7, 'function' => 'run'],
            ['file' => base_path('app/Http/Controllers/Api/V1/KpiController.php'), 'line' => 18, 'function' => 'index'],
        ];

        $trace = $this->scrubber()->trace($frames);

        self::assertCount(2, $trace);
        self::assertStringContainsString('app/Domain/Analytics/KpiService.php:42', $trace[0]);
        self::assertStringNotContainsString('vendor/', implode("\n", $trace));

        // Relative to the application root, so a deploy path does not travel and two machines'
        // traces for one fault are the same string.
        self::assertStringNotContainsString(base_path(), implode("\n", $trace));

        // The first application frame is what a fingerprint is built on: the top frame overall is
        // usually a framework internal shared by a hundred different faults.
        self::assertStringContainsString('KpiService.php:42', (string) $this->scrubber()->topApplicationFrame($frames));
    }

    #[Test]
    public function two_occurrences_of_one_fault_share_a_fingerprint_and_two_faults_do_not(): void
    {
        /*
         * This is what makes a group a group. `no row for id 4821` and `... id 5190` are one fault,
         * and grouping on the raw message would file a deploy's worth of them as thousands.
         */
        $scrubber = $this->scrubber();
        $frame = 'app/Domain/Analytics/KpiService.php:42';

        $a = $scrubber->fingerprint('api', 'QueryException', 'No row in orders for id 4821', $frame);
        $b = $scrubber->fingerprint('api', 'QueryException', 'No row in orders for id 5190', $frame);

        self::assertSame($a, $b);

        // A different line, a different fault — even with the same message.
        self::assertNotSame($a, $scrubber->fingerprint('api', 'QueryException', 'No row in orders for id 4821', 'app/Domain/Analytics/Other.php:7'));

        // A different surface, a different fault: the same message from the handset and from the
        // API are different problems, and merging them would hide which one regressed.
        self::assertNotSame($a, $scrubber->fingerprint('mobile', 'QueryException', 'No row in orders for id 4821', $frame));
    }

    private function scrubber(): ErrorScrubber
    {
        return new ErrorScrubber;
    }
}
