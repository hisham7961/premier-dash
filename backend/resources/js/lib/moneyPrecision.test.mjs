import { strict as assert } from 'node:assert';
import test from 'node:test';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

/*
 * No money figure in this client decides its own precision.
 *
 * Every one of the 45 `MoneyText` call sites here used to pass `:decimals="3"`. Three is the
 * dinar's precision and the owner's home currency, so a dinar figure read correctly and every
 * dirham, riyal, euro and dollar figure printed a fils that currency has not got — 1,234.500
 * where the books say 1,234.50. The server writes each amount at the column's stored scale of
 * six and now publishes `currency_decimals` beside every currency code it serves, so the
 * precision is a fact the client reads rather than a number it assumes.
 *
 * This test is a search, so it is written to fail loudly if it stops finding anything: the
 * second case asserts the premise of the first.
 */

const ROOT = new URL('..', import.meta.url).pathname;

function vueFiles(dir) {
    const out = [];

    for (const entry of readdirSync(dir)) {
        const path = join(dir, entry);

        if (statSync(path).isDirectory()) {
            out.push(...vueFiles(path));
        } else if (entry.endsWith('.vue')) {
            out.push(path);
        }
    }

    return out;
}

const FILES = vueFiles(ROOT);

test('no component hard-codes how many decimals a currency has', () => {
    const offenders = [];

    for (const file of FILES) {
        const lines = readFileSync(file, 'utf8').split('\n');

        lines.forEach((line, index) => {
            // A literal integer passed as the decimals prop. `decimals="0"` on a COUNT is a
            // different thing and is not matched: this looks for the money prop only, which is
            // bound (`:decimals`) and passed alongside a currency.
            if (/:decimals="\d+"/.test(line)) {
                offenders.push(`${file.slice(ROOT.length)}:${index + 1} — ${line.trim()}`);
            }
        });
    }

    assert.deepEqual(
        offenders,
        [],
        'A money figure states its own precision instead of the server\'s:\n  ' + offenders.join('\n  '),
    );
});

test('the rule above is reading the files it thinks it is', () => {
    // A search assertion that matches nothing passes for ever, including after a rename.
    assert.ok(FILES.length > 50, `only ${FILES.length} .vue files found under ${ROOT}`);

    const usingHelper = FILES.filter((file) => readFileSync(file, 'utf8').includes('moneyDecimals'));

    assert.ok(
        usingHelper.length >= 12,
        `only ${usingHelper.length} components read the server's precision; the helper has been renamed or removed`,
    );
});
