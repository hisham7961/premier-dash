/*
 * Writes the words of a piece of the workforce or the connectivity center for the phone out of those of the web, so that both say
 * the same: `resources/js/i18n/workforce/<piece>.{en,ar}.js` becomes `mobile/lib/l10n/workforce/<piece>.dart`.
 *
 *     node tools/v6/phone_words.mjs parts shell          and then `dart format` over what it names
 *
 *     node tools/v6/phone_words.mjs enterprise/base      the same for a piece of the connectivity center
 *
 * `acts` is no piece: it takes the names of what the center does on the trail, which the web keeps with those of
 * every other act (`admin.audit.actions` in `resources/js/i18n/{en,ar}.js`).
 *
 * What only the phone says stands in a file of its own, `<piece>_phone.dart`, which nothing writes over.
 */
import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const SHAPES = { zero: 'Zero', one: 'One', two: 'Two', few: 'Few', many: 'Many', other: '' };
const isPlural = (words) => 'other' in words && Object.keys(words).every((name) => name in SHAPES);

/** A dictionary as the phone has one: every sentence by its whole key, a shape of a count by its ending. */
const flat = (words, under) => Object.entries(words).flatMap(([name, said]) => {
    const key = `${under}.${name}`;
    if (typeof said === 'string') return [[key, said]];
    if (isPlural(said)) return Object.entries(said).map(([shape, one]) => [key + SHAPES[shape], one]);

    return flat(said, key);
});
const written = (text) => `'${text.replaceAll('\\', '\\\\').replaceAll("'", "\\'").replaceAll('$', '\\$').replaceAll('\n', '\\n')}'`;
const table = (name, rows) => `const Map<String, String> ${name} = {\n${rows.map(([key, said]) => `  '${key}': ${written(said)},\n`).join('')}};\n`;

for (const asked of process.argv.slice(2)) {
    const [center, piece] = asked.includes('/') ? asked.split('/') : ['workforce', asked];
    const isActs = piece === 'acts';
    const [en, ar] = await Promise.all(['en', 'ar'].map(async (language) => {
        const { default: words } = await import(join(root, 'backend/resources/js/i18n', isActs ? `${language}.js` : `${center}/${piece}.${language}.js`));

        return isActs ? words.admin.audit.actions[center] : words;
    }));
    const to = join(root, `mobile/lib/l10n/${center}`, `${piece}.dart`);
    const [english, arabic] = [en, ar].map((words) => flat(words, isActs ? `admin.audit.actions.${center}` : `${center}.${piece}`));
    writeFileSync(to, `/// What the web says in the same places (\`${isActs ? `admin.audit.actions.${center}\` in \`i18n/{en,ar}.js` : `i18n/${center}/${piece}.{en,ar}.js`}\`). Written by \`tools/v6/phone_words.mjs\`.\nlibrary;\n\n${table(`${piece}En`, english)}\n${table(`${piece}Ar`, arabic)}`);
    console.log(`${to}: ${english.length} and ${arabic.length}`);
}
