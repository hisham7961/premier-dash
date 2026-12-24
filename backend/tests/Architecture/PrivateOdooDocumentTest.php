<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\PrivateNetwork\PrivateNetwork;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** The gateway for an Odoo inside a private network is an example: whole, narrow, and started by nothing. */
final class PrivateOdooDocumentTest extends TestCase
{
    private const EXAMPLE = 'docker-compose.private-odoo.yml';

    /** The table of requirements names the files that prove each one, and starts none of them. */
    private const EVIDENCE = 'REQUIREMENT_COMPLETION_MATRIX.md';

    #[Test]
    public function nothing_starts_the_gateway(): void
    {
        $example = $this->file('infrastructure/'.self::EXAMPLE);
        self::assertSame(2, substr_count($example, 'profiles: [private-odoo]'), 'the gateway and its worker each stand behind the profile');
        self::assertDoesNotMatchRegularExpression('/^\s+ports:/m', $example);
        self::assertStringNotContainsString('odoo-gateway', $this->file('infrastructure/docker-compose.prod.yml'));

        $named = [];

        $places = array_filter(array_map(static fn (string $one): string => base_path('../'.$one), ['.github', 'scripts', 'infrastructure', 'docs']), is_dir(...));

        foreach (Finder::create()->files()->ignoreDotFiles(false)->in($places)->notName([self::EXAMPLE, self::EVIDENCE])->size('< 1M') as $file) {
            if (str_contains($file->getContents(), self::EXAMPLE)) {
                $named[] = $file->getFilename();
            }
        }

        self::assertSame(['PRIVATE_ODOO.md'], $named);
    }

    #[Test]
    public function the_server_ships_with_it_off_and_hands_the_two_settings_over(): void
    {
        $compose = $this->file('infrastructure/docker-compose.prod.yml');
        self::assertStringContainsString('ODOO_PRIVATE_NETWORK: ${ODOO_PRIVATE_NETWORK:-false}', $compose);
        self::assertStringContainsString('ODOO_PRIVATE_RANGES: ${ODOO_PRIVATE_RANGES:-}', $compose);

        foreach (['infrastructure/.env.prod.example', 'backend/.env.example'] as $file) {
            self::assertMatchesRegularExpression('/^ODOO_PRIVATE_NETWORK=false\nODOO_PRIVATE_RANGES=$/m', $this->file($file));
        }

        foreach (PrivateNetwork::SETTINGS as $setting) {
            self::assertStringContainsString($setting, $this->file('docs/PRIVATE_ODOO.md'));
        }
    }

    #[Test]
    public function the_worker_that_reads_odoo_reads_nothing_else_and_the_other_reads_everything_else(): void
    {
        $all = (require config_path('horizon.php'))['defaults'];
        $of = function (string $which): array {
            putenv('HORIZON_WORKS='.$which);
            $_ENV['HORIZON_WORKS'] = $_SERVER['HORIZON_WORKS'] = $which;

            try {
                $settings = require config_path('horizon.php');
            } finally {
                putenv('HORIZON_WORKS');
                unset($_ENV['HORIZON_WORKS'], $_SERVER['HORIZON_WORKS']);
            }

            self::assertSame(array_keys($settings['defaults']), array_keys($settings['environments']['production']));

            return array_keys($settings['defaults']);
        };

        self::assertSame(['supervisor-sync'], $of('odoo'));
        self::assertSame(array_keys($all), [...$of('odoo'), ...$of('everything-but-odoo')]);

        $example = $this->file('infrastructure/'.self::EXAMPLE);
        self::assertMatchesRegularExpression('/^  worker:\n    environment:\n      HORIZON_WORKS: everything-but-odoo\n\n/m', $example, 'the other worker is not on that network');
        self::assertStringNotContainsString('scheduler:', $example);
    }

    #[Test]
    public function the_gateway_passes_on_what_programs_ask_odoo_and_nothing_people_open(): void
    {
        $rules = $this->file('infrastructure/odoo-gateway/templates/default.conf.template');
        preg_match_all('#^    location (?:= )?(/\S*) \{ include#m', $rules, $passed);

        self::assertSame(['/json/2/', '/jsonrpc', '/xmlrpc/2/common', '/xmlrpc/2/object', '/web/version', '/web/webclient/version_info'], $passed[1]);
        self::assertStringContainsString('location / { return 404; }', $rules);

        $upstream = $this->file('infrastructure/odoo-gateway/templates/upstream/odoo.conf.template');
        self::assertStringContainsString('limit_except GET POST { deny all; }', $upstream);
        self::assertMatchesRegularExpression('/^proxy_ssl_verify +on;$/m', $upstream);
        self::assertSame("*\n!.gitignore", trim((string) preg_replace('/^#.*\n/m', '', $this->file('infrastructure/odoo-gateway/certificates/.gitignore'))));
    }

    private function file(string $relative): string
    {
        return (string) file_get_contents(base_path('../'.$relative));
    }
}
