/**
 * The frame of every page of the phone: its head is a `HeadBar`, and a page is opened by `openPage`, which puts
 * it beside the list where the window has room for both.
 *
 *   node design/phone/frame.mjs          turns `AppBar(` and `Navigator.of(x).push(MaterialPageRoute(…))`
 *                                        and the room around a page into `pageRoom`
 *   node design/phone/frame.mjs --check  says what is left, and ends with 1 where there is something
 *
 * It may be run again at any time. A route whose page is built out of the context of the route itself is said and
 * left as it is.
 */
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { argumentsOf, closes, filesOf, importing, MOBILE, read } from './dart.mjs';

const CHECKS = process.argv.includes('--check');
let left = 0;

function pushes(text, file) {
    let turned = false;
    const start = /Navigator\s*\.of\((\w+(?:\.\w+)?)\)\s*\.push(<[^>(]*>)?\(/g;
    for (let found; (found = start.exec(text)); ) {
        const open = found.index + found[0].length - 1;
        const end = closes(text, open);
        const route = argumentsOf(text.slice(open + 1, end));
        const page = route[0]?.match(/^MaterialPageRoute(<[\s\S]*?>)?\(/);
        if (route.length !== 1 || !page) continue;
        const inside = argumentsOf(route[0].slice(page[0].length, closes(route[0], page[0].length - 1)));
        const build = inside[0]?.match(/^builder:\s*\((\w+)\)\s*=>\s*/);
        const made = build && inside[0].slice(build[0].length);
        if (inside.length !== 1 || !build || (build[1] !== '_' && new RegExp(`\\b${build[1]}\\b`).test(made))) {
            console.log(`${file}: a route that is more than its page`);
            left += 1;
            continue;
        }
        const of = found[2] ?? page[1] ?? '';
        text = `${text.slice(0, found.index)}openPage${of}(${found[1]}, ${made})${text.slice(end + 1)}`;
        start.lastIndex = found.index + 8;
        turned = true;
    }
    return turned ? importing(text, file, 'lib/ui/kit/passage.dart', ['kit/kit.dart', 'act_sheet.dart', 'audit_pieces.dart']) : text;
}

function heads(text, file) {
    const turned = text.replace(/(?<![\w.])AppBar\(/g, 'HeadBar(');
    return turned === text ? text : importing(turned, file, 'lib/ui/kit/head.dart');
}

/** The room of a page is one thing, whatever the numbers were that a page had written for it. */
function rooms(text, file) {
    const said = (above, below) => {
        const all = [above === '4' ? '' : `above: ${above}`, below === '28' ? '' : `below: ${below}`];
        return `padding: pageRoom(${['context', ...all.filter(Boolean)].join(', ')})`;
    };
    const turned = text
        .replace(/padding: const EdgeInsets\.fromLTRB\((1[46]), \d+, \1, (\d+)\)/g, (whole, _, below) =>
            Number(below) < 28 ? whole : said('4', Number(below) < 40 ? '28' : below),
        )
        .replace(/padding: SectionedPage\.pagePadding(?:\.copyWith\(bottom: (.*?)\))?(?=[,)])/g, (_, below) =>
            below ? `padding: pageRoom(context, below: ${below.replace('? null :', '? 28 :').replace(/: null$/, ': 28')})` : said('4', '28'),
        );
    return turned === text ? text : importing(turned, file, 'lib/ui/kit/panes.dart');
}

let files = 0;
for (const file of filesOf('lib/ui')) {
    if (file.startsWith('lib/ui/kit/')) continue;
    const before = read(file);
    const after = rooms(heads(pushes(before, file), file), file);
    if (after === before) continue;
    files += 1;
    if (CHECKS) {
        console.log(`${file}: turns`);
        left += 1;
    } else {
        writeFileSync(join(MOBILE, file), after);
    }
}
console.log(`${files} files ${CHECKS ? 'would turn' : 'turned'}, ${left} left`);
process.exitCode = CHECKS && left ? 1 : 0;
