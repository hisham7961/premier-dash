<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesDownADocument;
use App\Domain\Legal\Capabilities\Capability;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\PlaceSupport;
use App\Domain\Legal\Capabilities\Prerequisite;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\ServerIdentity;
use App\Models\LegalSource;
use Illuminate\Console\Command;

/**
 * Write down what each part of the legal centre stands on, out of the registers the screens read.
 *
 * A list kept by hand would come to say more than the software does. With `--check` it says whether
 * the document is still what the registers say, and writes nothing.
 */
final class GenerateCapabilityDoc extends Command
{
    use WritesDownADocument;

    private const WHERE = 'docs/LEGAL_CAPABILITIES.md';

    /** What earns each word about a place, for whoever reads the document and not the class. */
    private const EARNED_BY = [
        PlaceSupport::NOTHING_HELD => 'Adding the place and nothing more',
        PlaceSupport::SOFTWARE_TESTED => 'A pack of invented rules, marked as invented. It can earn no higher word, however many of its tests pass',
        PlaceSupport::TEXTS_HELD => 'An official text a second person accepted',
        PlaceSupport::RULES_APPROVED => 'A rule from a pack that is not invented, approved and in force today',
        PlaceSupport::CERTIFIED => 'All three at once: such a rule, a qualified person’s signature that still covers the texts and rules as they are, and a filing the authority accepted, with its own paper on record. One made on an invented form or in an invented taxonomy does not count',
    ];

    protected $signature = 'premier:capabilities-doc {--output=} {--check : Say whether the document is up to date, and write nothing}';

    protected $description = 'Write what each part of the legal centre needs from outside, how far a place is supported, and which Odoo it was run against';

    public function handle(): int
    {
        return $this->writtenDown(self::WHERE, implode("\n", [
            ...$this->opening(), ...$this->parts(), ...$this->prerequisites(), ...$this->places(), ...$this->odoo(), ...$this->waysIn(),
        ])."\n");
    }

    /** @return list<string> */
    private function opening(): array
    {
        return [
            '# What the legal centre stands on',
            '',
            '*Written by `php artisan premier:capabilities-doc` from the registers the screens read. Change those',
            'and write it again; an edit here is lost.*',
            '',
            'A page that works is not a finished capability. Most parts of the centre say nothing until something',
            'arrives from outside that no software can supply: an official text, a rule somebody qualified',
            'approved, a paper an authority issued. This says, for each part, what that is, who has to supply it,',
            'and what the part does not say until then. The same register tells the web and the phone, so a page',
            'with something missing says so where it is read, and the whole list stands under Legal, Center',
            'settings, with what this installation has.',
            '',
            '**No law ships with the platform.** Not one country, rule, rate, deadline or form. On a new',
            'installation every place is held at the lowest word of section 3, and it rises only by what people',
            'put on record.',
            '',
        ];
    }

    /** @return list<string> */
    private function parts(): array
    {
        $out = [
            '## 1. What each part stands on',
            '',
            'Without what is in the second column the part has nothing to say, and says that. With what is in the',
            'third it says more. A part in bold can be turned off, for the installation, a place or one company.',
            '',
            '| Part | Says nothing without | Says more with |',
            '|---|---|---|',
        ];
        $names = static fn (array $needs): string => $needs === [] ? 'nothing' : implode(', ', array_map(
            static fn (string $need): string => lcfirst(Prerequisite::worded($need)['name']['en']), $needs,
        ));

        foreach (CapabilityRegister::all() as $part) {
            /** @var Capability $part */
            $name = (string) __('legal_modules.name.'.$part->key, locale: 'en');
            $out[] = sprintf('| %s (%s) | %s | %s |', $part->mayRest ? '**'.$name.'**' : $name, __('legal_modules.name.'.$part->key, locale: 'ar'), $names($part->waitsFor), $names($part->betterWith));
        }

        return [...$out, ''];
    }

    /** @return list<string> */
    private function prerequisites(): array
    {
        $out = [
            '## 2. Who supplies it, and what is not said until then',
            '',
            '| What | Kind | Who supplies it | Until then |',
            '|---|---|---|---|',
        ];

        foreach (Prerequisite::KINDS as $kind) {
            foreach (Prerequisite::all() as $key) {
                if (Prerequisite::kindOf($key) !== $kind) {
                    continue;
                }

                $said = Prerequisite::worded($key);
                $out[] = sprintf('| %s (%s) | %s | %s | %s |', $said['name']['en'], $said['name']['ar'], $said['kind']['en'], $said['who']['en'], $said['until_then']['en']);
            }
        }

        $each = array_map(
            static fn (string $key): string => lcfirst(Prerequisite::worded($key)['name']['en']),
            array_values(array_filter(Prerequisite::all(), Prerequisite::isGivenEachTime(...))),
        );

        return [
            ...$out, '',
            'Two of these are asked for again with every matter, so no installation ever simply has them: '.implode(' and ', $each).'.',
            '',
        ];
    }

    /** @return list<string> */
    private function places(): array
    {
        $out = [
            '## 3. How far a place is supported',
            '',
            'Two things are kept apart. What the software can do is section 1, and it is the same for every',
            'place. What is held about the law of one place is one of the five words below. The word is worked out',
            'each time from what is on record and is stored nowhere, so nobody can write a higher one down, and a',
            'place never reads as supported because there is a page about it.',
            '',
            '| Word | What it says | What earns it |',
            '|---|---|---|',
        ];

        foreach (PlaceSupport::LEVELS as $level) {
            $said = PlaceSupport::worded($level);
            $out[] = sprintf('| %s (%s) | %s | %s |', $said['en'], $said['ar'], $said['means']['en'], self::EARNED_BY[$level]);
        }

        return [
            ...$out, '',
            'Each place and its word is on the page Official sources, with the rules and the accepted filings',
            'behind it. That is where an installation’s own coverage is read. It is not listed here, because this',
            'repository holds none.',
            '',
        ];
    }

    /** @return list<string> */
    private function odoo(): array
    {
        $real = ServerIdentity::READ_FOR_REAL;
        $series = array_values(array_unique([...OdooProtocol::SERIES, ...array_merge(...array_values(ServerIdentity::VERIFIED))]));
        $out = [
            '## 4. Which Odoo this has been run against',
            '',
            '“Tried end to end” means that a test in this repository reads it from the first request to the last',
            'mirrored row, with replies in the shape that series gives them. No test here ever contacts a server.',
            sprintf(
                'One real server has been read, by the owner’s own installation: Odoo %s, %s, on %s, over %s.',
                $real['series'], self::named($real['edition']), self::named($real['hosting_type']), self::named($real['transport']),
            ),
            '',
            '| Protocol | In Odoo since | Tried end to end | Offered, and not tried end to end |',
            '|---|---|---|---|',
        ];

        foreach (OdooProtocol::ALL as $protocol) {
            $tried = ServerIdentity::VERIFIED[$protocol] ?? [];
            $rest = array_diff(array_filter($series, static fn (string $one): bool => OdooProtocol::existsIn($protocol, $one)), $tried);
            $out[] = sprintf(
                '| %s | %s | %s | %s |', self::named($protocol), number_format(OdooProtocol::SINCE[$protocol], 1),
                $tried === [] ? 'none: its requests and replies were tried with invented answers' : implode(', ', $tried), implode(', ', $rest) ?: 'none',
            );
        }

        $kinds = static fn (array $all, string $which): string => implode(', ', array_map(
            static fn (string $one): string => self::named($one).($one === $real[$which] ? ' (read)' : ' (not tried)'), $all,
        ));
        $tiers = array_count_values(array_column(ModelRegistry::all(), 'tier'));

        return [
            ...$out, '',
            'How the rest was tried, what each release calls its models and fields, and what it does not have, is in',
            '[v3/ODOO_COMPATIBILITY_MATRIX.md](v3/ODOO_COMPATIBILITY_MATRIX.md) §1 and §3.',
            '',
            '| | |',
            '|---|---|',
            '| Edition | '.$kinds(ServerIdentity::EDITIONS, 'edition').' |',
            '| Where it runs | '.$kinds(ServerIdentity::HOSTING_TYPES, 'hosting_type').' |',
            '| An address of the owner’s own | Allowed once somebody has authorised the host, with its port where that is not 443, and approved it for the account. Not tried with a server |',
            sprintf('| What is read | %d kinds of record, by name: %s. No other can be asked for |', array_sum($tiers), implode(', ', array_map(static fn (string $tier, int $count): string => "{$count} {$tier}", array_keys($tiers), $tiers))),
            '| What is written | Nothing. Only methods that read are on the list of those that may be called |',
            '',
            'Where it runs is what the owner says, and so is the edition. An Enterprise server says so itself, and the',
            'account’s page shows that beside it. A series or a protocol that was not tried end to end is let through',
            'after a warning, and the page goes on saying that nothing here claims it works.',
            '',
        ];
    }

    /** @return list<string> */
    private function waysIn(): array
    {
        $texts = array_map(static fn (string $way): string => match ($way) {
            LegalSource::BY_HAND => 'a person brings it',
            LegalSource::OVER_THE_NETWORK => 'it is read at its published address, where somebody permitted that',
            LegalSource::WITH_CREDENTIALS => 'it is read with an authority’s key, which none has given yet',
        }, LegalSource::ACCESS);
        $waiting = array_map(
            static fn (Capability $part): string => (string) __('legal_modules.name.'.$part->key, locale: 'en'),
            array_values(array_filter(CapabilityRegister::all(), static fn (Capability $part): bool => in_array(Prerequisite::ODOO_ACCOUNT, $part->waitsFor, true))),
        );

        return [
            '## 5. How each thing comes in, and what of it depends on Odoo',
            '',
            '| What | Ways in | Depends on Odoo |',
            '|---|---|---|',
            '| Official texts | '.ucfirst(implode('; ', $texts)).' | No, over any protocol |',
            '| A company’s facts, places and registrations | Typed, or from a table in a file | No. What Odoo holds about a company is offered beside them and never taken as a legal fact |',
            '| Papers | Added as files | No |',
            '| Figures from the books | An Odoo account, over any of the three protocols alike; or the entries of a company that is not on Odoo, typed or from a file | Income, expenses, profit, a limit of turnover, the statements, the checks of the books and a close come from either. The tax on a line, customers, products, payments and bank lines need the account |',
            '',
            'Nothing here depends on which protocol an account speaks: what is mirrored from it is the same. These',
            'parts say nothing about a company whose books are in no Odoo account that has been read: '.implode(', ', $waiting).'.',
        ];
    }

    private static function named(string $key): string
    {
        return [
            OdooProtocol::JSON2 => 'JSON-2', OdooProtocol::JSONRPC => 'JSON-RPC', OdooProtocol::XMLRPC => 'XML-RPC',
            'enterprise' => 'Enterprise', 'community' => 'Community',
            'odoo_online' => 'Odoo Online', 'odoo_sh' => 'Odoo.sh', 'self_hosted' => 'a server of one’s own', 'other' => 'somewhere else',
        ][$key];
    }
}
