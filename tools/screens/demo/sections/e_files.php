<?php

declare(strict_types=1);

/*
 * What no provider answers for, brought in by hand: statements, counts and price lists as tables, each read once,
 * shaped once and then taken in. The rows carry two currencies and months that are far apart, and not every file
 * was taken: one was looked at and let go again, and one was taken and then undone.
 */

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    $table = static function (string $name, array $headings, array $rows): UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'e_files');
        $line = static fn (array $one): string => implode(',', array_map(static fn (mixed $cell): string => str_contains((string) $cell, ',') ? '"'.$cell.'"' : (string) $cell, $one));
        file_put_contents($path, implode("\n", [$line($headings), ...array_map($line, $rows)])."\n");

        return new UploadedFile($path, $name, null, null, true);
    };

    /** A day of the world so many days back, as a table writes it. */
    $day = static fn (int $back): string => $center->day(min($back, $center->spans()));

    /** @var list<array{0: string, 1: int, 2: string, 3: string, 4: ?string, 5: string, 6: string, 7: list<string>, 8: list<list<string>>, 9: string, 10?: string}> */
    $all = [
        // company, rung, kind of source, name of the source, its currency, kind of file, name of the file, headings,
        // rows, what became of it, and the heading that numbers a row where the reader of the shape cannot see it
        ['trading', 0, 'bank_account', 'Rimal Bank example, the second account, by statement', 'KWD', 'bank', 'statement-of-the-second-account.csv',
            ['booked_on', 'value_on', 'about', 'reference', 'amount', 'currency', 'balance_after', 'state'],
            [
                ['@40', '@40', 'Transfer from the shop example', 'RB-9001', '1250.500', 'KWD', '18420.250', 'booked'],
                ['@37', '@37', 'Card settlement example', 'RB-9002', '880.250', 'KWD', '19300.500', 'booked'],
                ['@33', '@33', 'Monthly account fee example', 'RB-9003', '-12.500', 'KWD', '19288.000', 'booked'],
                ['@28', '@27', 'Payout of the marketplace example', 'RB-9004', '3140.000', 'KWD', '22428.000', 'booked'],
                ['@21', '@21', 'Cash handed over at the counter example', 'RB-9005', '-640.000', 'KWD', '21788.000', 'booked'],
                ['@15', '@15', 'Transfer to the wholesale example', 'RB-9006', '-4870.750', 'KWD', '16917.250', 'booked'],
                ['@9', '@9', 'Interest on the account example', 'RB-9007', '24.125', 'KWD', '16941.375', 'booked'],
                ['@4', '@4', 'Tax set aside example', 'RB-9008', '-2500.000', 'KWD', '14441.375', 'booked'],
            ], 'taken'],
        ['trading', 1, 'warehouse', 'Rafid Warehouse example, the shelf count typed by hand', 'KWD', 'stock_count', 'count-of-the-north-shelf.csv',
            ['on_day', 'product_key', 'sku', 'name', 'on_hand', 'place_key', 'place_name'],
            [
                ['@45', 'DRS-100', 'DRS-100', 'Dressing pack, small example', '412', 'north-shelf', 'North shelf'],
                ['@45', 'DRS-200', 'DRS-200', 'Dressing pack, large example', '168', 'north-shelf', 'North shelf'],
                ['@45', 'GLV-050', 'GLV-050', 'Examination gloves example', '2940', 'north-shelf', 'North shelf'],
                ['@45', 'SYR-010', 'SYR-010', 'Syringe, ten millilitre example', '7150', 'north-shelf', 'North shelf'],
                ['@45', 'THR-002', 'THR-002', 'Suture thread example', '64', 'north-shelf', 'North shelf'],
                ['@45', 'BND-030', 'BND-030', 'Bandage roll example', '880', 'north-shelf', 'North shelf'],
            ], 'taken'],
        ['trading', 2, 'system', 'Mina Imports example, the orders of the wholesale by file', 'USD', 'purchase_orders', 'orders-of-the-wholesale.csv',
            ['number', 'ordered_on', 'supplier_name', 'state', 'promised_on', 'received_on', 'currency', 'total', 'terms_days'],
            [
                ['PO-3001', '@120', 'Hawdaj Wholesale example', 'ordered', '@96', '', 'USD', '18400.00', '30'],
                ['PO-3002', '@96', 'Bahar Laboratories example', 'received', '@72', '@70', 'USD', '7250.00', '45'],
                ['PO-3003', '@72', 'Tilal Instruments example', 'received', '@52', '@48', 'USD', '31900.00', '30'],
                ['PO-3004', '@48', 'Hawdaj Wholesale example', 'ordered', '@24', '', 'USD', '12600.00', '30'],
            ], 'undone', 'number'],
        ['trading', 3, 'carrier', 'Sahra Cargo example, the cash it collected, by statement', 'KWD', 'cod_statement', 'cash-collected-in-the-month.csv',
            ['reference', 'made_on', 'expected_on', 'amount', 'gross', 'fees', 'currency', 'state'],
            [
                ['CS-7001', '@30', '@23', '4180.250', '4420.000', '239.750', 'KWD', 'paid'],
                ['CS-7002', '@23', '@16', '3905.500', '4130.000', '224.500', 'KWD', 'paid'],
            ], 'looked'],
        ['trading', 4, 'table', 'Hawdaj Wholesale example, the price list it sent', 'USD', 'supplier_prices', 'price-list-of-the-wholesale.csv',
            ['product_key', 'sku', 'name', 'price', 'currency', 'stock'],
            [
                ['DRS-100', 'DRS-100', 'Dressing pack, small example', '3.400', 'USD', '4000'],
                ['DRS-200', 'DRS-200', 'Dressing pack, large example', '6.150', 'USD', '1800'],
                ['GLV-050', 'GLV-050', 'Examination gloves example', '0.085', 'USD', '96000'],
                ['SYR-010', 'SYR-010', 'Syringe, ten millilitre example', '0.042', 'USD', '240000'],
                ['THR-002', 'THR-002', 'Suture thread example', '18.900', 'USD', '600'],
            ], 'taken'],

        ['service', 1, 'bank_account', 'Rimal Bank example, the account the service is paid into, by statement', 'USD', 'bank', 'statement-of-the-service-account.csv',
            ['booked_on', 'value_on', 'about', 'reference', 'amount', 'currency', 'balance_after', 'state'],
            [
                ['@50', '@50', 'Payout of the payment provider example', 'RS-4001', '28400.00', 'USD', '116200.00', 'booked'],
                ['@43', '@43', 'Machines of the cloud example', 'RS-4002', '-9850.00', 'USD', '106350.00', 'booked'],
                ['@36', '@36', 'Payout of the payment provider example', 'RS-4003', '31200.00', 'USD', '137550.00', 'booked'],
                ['@22', '@22', 'Fee of the payment provider example', 'RS-4004', '-1240.00', 'USD', '136310.00', 'booked'],
                ['@11', '@11', 'Whoever answers at night example', 'RS-4005', '-6400.00', 'USD', '129910.00', 'booked'],
            ], 'taken'],
        ['service', 3, 'table', 'Ishtirak Billing example, what each plan costs, by file', 'USD', 'supplier_prices', 'what-each-plan-costs.csv',
            ['product_key', 'sku', 'name', 'price', 'currency', 'stock'],
            [
                ['PLAN-M', 'PLAN-M', 'The monthly plan example', '39.00', 'USD', '0'],
                ['PLAN-Y', 'PLAN-Y', 'The yearly plan example', '396.00', 'USD', '0'],
                ['PLAN-T', 'PLAN-T', 'The plan for a whole clinic example', '1890.00', 'USD', '0'],
                ['PLAN-E', 'PLAN-E', 'The plan nobody has bought yet, which is kept in the list so that whoever asks after it is answered without a letter', '12400.00', 'USD', '0'],
            ], 'taken'],
    ];

    foreach ($all as $which => [$company, $rung, $of, $source, $currency, $kind, $name, $headings, $rows, $far]) {
        $numbered = $all[$which][10] ?? null;
        $center->on($center->rung($rung), static function () use ($center, $table, $day, $company, $of, $source, $currency, $kind, $name, $headings, $rows, $far, $numbered): void {
            $its = (int) $center->companies[$company]->id;

            if (DB::table('connect_imports')->where(['legal_entity_id' => $its, 'file_name' => $name])->exists()) {
                return;
            }

            $where = DB::table('connect_sources')->where(['legal_entity_id' => $its, 'name' => $source])->value('id')
                ?? $center->say('chief', 'POST', $company, 'files/sources', ['kind' => $of, 'name' => $source, 'currency' => $currency, 'zone' => $company === 'service' ? 'America/New_York' : 'Asia/Kuwait'])['id'];

            // A day in a table is written as `@` and how many days back it stands, so a world of any length holds.
            $told = array_map(static fn (array $one): array => array_map(static fn (string $cell): string => str_starts_with($cell, '@') ? $day((int) substr($cell, 1)) : $cell, $one), $rows);
            $file = $center->say('chief', 'POST', $company, 'files', ['file' => $table($name, $headings, $told), 'source' => (int) $where, 'kind' => $kind]);
            $at = 'files/'.$file['id'];

            if ($far === 'looked') {
                return;
            }

            $seen = $center->say('chief', 'GET', $company, $at);
            $shape = $seen['shape']['proposal'] ?? null;

            if ($shape === null) {
                return;
            }

            // What the reader could not settle by itself a person settles: these tables write the day as the year
            // first and the decimals after a point, as every table this world writes does.
            $shape['days'] ??= 'ymd';
            $shape['amounts'] ??= 'point';

            if ($numbered !== null) {
                $shape['key'] = ['from' => [$numbered]];
            }

            $said = $center->say('chief', 'PUT', $company, $at.'/shape', ['name' => 'The columns of '.$name, 'kind' => $kind, 'shape' => $shape]);
            $center->say('chief', 'POST', $company, $at.'/take', ['digest' => $said['digest'], 'acknowledged' => array_column($said['findings'] ?? [], 'code')]);

            if ($far === 'undone') {
                $center->say('chief', 'POST', $company, $at.'/undo', ['because' => 'The wholesale sent the orders of the week before by mistake, and the right file came the day after.']);
            }
        });
    }
};
