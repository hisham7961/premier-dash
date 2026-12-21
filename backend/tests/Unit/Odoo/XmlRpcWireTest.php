<?php

declare(strict_types=1);

namespace Tests\Unit\Odoo;

use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\Wire\XmlRpcWire;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * XML on the wire, read and written by hand.
 *
 * `ext-xmlrpc` left PHP in 8.0, and its encoder coerced what it could not represent — which for an
 * accounting integration is worse than a refusal: a domain that arrives as the string "Array" is
 * a malformed domain, and one that arrives empty reads every record in the model.
 *
 * A unit test with no HTTP and no database: encoding and decoding are pure, and the properties
 * that matter are about the bytes.
 */
final class XmlRpcWireTest extends TestCase
{
    #[Test]
    public function a_call_carries_its_method_and_its_arguments_in_order(): void
    {
        $xml = XmlRpcWire::request('execute_kw', ['db', 2, 'key', 'res.partner', 'search_read']);

        self::assertStringContainsString('<methodName>execute_kw</methodName>', $xml);

        // Order is the whole of a positional protocol. `read(ids, fields)` with its arguments
        // reversed reads the wrong records and answers cheerfully.
        self::assertSame(
            ['db', 'key', 'res.partner', 'search_read'],
            array_map(static fn (array $m): string => $m[1], (function (string $xml): array {
                preg_match_all('#<string>([^<]*)</string>#', $xml, $all, PREG_SET_ORDER);

                return $all;
            })($xml)),
        );
    }

    #[Test]
    public function every_type_this_platform_sends_round_trips(): void
    {
        $values = [
            'a string',
            42,
            true,
            false,
            1.5,
            ['a', 'list', 1],
            ['domain' => [['active', '=', true]], 'limit' => 80],
        ];

        foreach ($values as $value) {
            $xml = XmlRpcWire::request('x', [$value]);
            $reply = str_replace(['<methodCall>', '</methodCall>', '<methodName>x</methodName>'], '', $xml);
            $reply = '<?xml version="1.0"?><methodResponse>'
                .str_replace(['<param>', '</param>'], ['<param>', '</param>'], substr($reply, strpos($reply, '<params>')))
                .'</methodResponse>';

            self::assertSame($value, XmlRpcWire::readResponse($reply), var_export($value, true));
        }
    }

    #[Test]
    public function a_value_this_platform_cannot_represent_is_refused_rather_than_coerced(): void
    {
        // The reason this is hand-written. `xmlrpc_encode` turned an unrepresentable value into
        // *something*, and something sent to an accounting system is worse than a refusal.
        $this->expectException(OdooRequestException::class);
        $this->expectExceptionMessageMatches('/will not send a value of type/');

        XmlRpcWire::request('x', [fopen('php://memory', 'r')]);
    }

    #[Test]
    public function a_fault_is_a_refusal_and_never_an_empty_answer(): void
    {
        // Both a fault and a result arrive at HTTP 200. This is the trap that cost the owner a
        // week on JSON-2, in angle brackets.
        $this->expectException(OdooException::class);

        XmlRpcWire::readResponse(<<<'XML'
            <?xml version="1.0"?>
            <methodResponse><fault><value><struct>
                <member><name>faultCode</name><value><int>1</int></value></member>
                <member><name>faultString</name><value><string>Record does not exist</string></value></member>
            </struct></value></fault></methodResponse>
            XML);
    }

    #[Test]
    public function an_access_fault_is_a_permission_refusal_by_name(): void
    {
        $this->expectException(OdooPermissionException::class);

        XmlRpcWire::readResponse(<<<'XML'
            <?xml version="1.0"?>
            <methodResponse><fault><value><struct>
                <member><name>faultCode</name><value><int>3</int></value></member>
                <member><name>faultString</name><value><string>Access Denied</string></value></member>
            </struct></value></fault></methodResponse>
            XML);
    }

    #[Test]
    public function a_reply_that_is_not_xml_rpc_is_not_an_empty_result(): void
    {
        /*
         * A maintenance page parses perfectly well as XML, so "it parsed" is not "it is an
         * XML-RPC reply" — and inventing an empty result for one is how a connection reads
         * nothing and reports no reason. The root element is checked by name.
         */
        $this->expectException(OdooRequestException::class);
        $this->expectExceptionMessageMatches('/not XML-RPC/');

        XmlRpcWire::readResponse('<html><body>Maintenance</body></html>');
    }

    #[Test]
    public function a_reply_that_is_not_xml_at_all_is_refused_too(): void
    {
        $this->expectException(OdooRequestException::class);
        $this->expectExceptionMessageMatches('/not XML/');

        XmlRpcWire::readResponse('{"jsonrpc": "2.0", "result": []}');
    }

    #[Test]
    public function a_reply_with_neither_a_result_nor_a_fault_is_refused(): void
    {
        $this->expectException(OdooRequestException::class);
        $this->expectExceptionMessageMatches('/neither a result nor a fault/');

        XmlRpcWire::readResponse('<?xml version="1.0"?><methodResponse></methodResponse>');
    }

    #[Test]
    public function the_document_never_resolves_an_external_entity(): void
    {
        /*
         * A reply from a server this platform does not control, parsed by an XML parser. The
         * classic XXE: an entity pointing at a local file, which a parser that resolved entities
         * would read and return as a value — into a mirror, onto a screen, into a log.
         */
        $xxe = <<<'XML'
            <?xml version="1.0"?>
            <!DOCTYPE foo [<!ENTITY secret SYSTEM "file:///etc/hostname">]>
            <methodResponse><params><param><value><string>&secret;</string></value></param></params></methodResponse>
            XML;

        $read = null;

        try {
            $read = XmlRpcWire::readResponse($xxe);
        } catch (OdooException) {
            // Refusing it outright is also correct, and is what libxml does with entities off.
            $read = '';
        }

        self::assertIsString($read);
        self::assertSame('', trim((string) $read), 'an external entity must not be resolved into a value');
    }

    #[Test]
    public function a_float_never_goes_out_in_exponent_notation(): void
    {
        // `1.0E-5` is not a valid XML-RPC double and Odoo reads it as zero — a price or a quantity
        // silently becoming nothing.
        $xml = XmlRpcWire::request('x', [0.00001]);

        self::assertStringContainsString('<double>0.00001</double>', $xml);
        self::assertStringNotContainsString('E-', $xml);
    }

    #[Test]
    public function a_string_with_markup_in_it_cannot_break_out_of_its_element(): void
    {
        $xml = XmlRpcWire::request('x', ['</string></value></param><param><value><string>injected']);

        self::assertSame(1, substr_count($xml, '<param>'), 'one argument went in, one argument came out');
    }
}
