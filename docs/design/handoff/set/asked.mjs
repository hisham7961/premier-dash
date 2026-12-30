// asked.mjs 'PAGES': whether every page asked of a proof is called so in the register (`legal:^legal\.(risk|risks)$`, `phone/legal:^(RisksScreen)$`); names
// those that are not, with the ones that end alike. Run in the root of a tree. Ends with 1 where one is not found.
import { readFileSync } from 'node:fs';
const register = JSON.parse(readFileSync('docs/design/coverage/register.json', 'utf8'));
const wrong = [];
for (const word of (process.argv[2] ?? '').split(/\s+/).filter(Boolean)) {
    const [, phone, center, pattern] = /^(phone\/)?([^:]+):?(.*)$/.exec(word);
    if (pattern === '' || ['device', 'everything'].includes(center) || word.startsWith('look')) continue;
    const names = register.filter((one) => one.kind === (phone ? 'screen' : 'page') && one.center === center && !one.gone).map(({ name }) => name);
    const inside = /^(\^?)(.*?)\(([^()]+)\)(.*?)(\$?)$/.exec(pattern);
    for (const one of inside ? inside[3].split('|').map((part) => `${inside[1]}${inside[2]}${part}${inside[4]}${inside[5]}`) : [pattern]) {
        if (names.some((name) => new RegExp(one).test(name))) continue;
        const bare = one.replace(/^\^|\$$|\\/g, '').split(/[./]/).pop().toLowerCase();
        const near = names.filter((name) => name.toLowerCase().includes(bare)).slice(0, 6);
        wrong.push(`${word.split(':')[0]}: nothing is called ${one}${near.length > 0 ? `; there is ${near.join(', ')}` : ''}`);
    }
}
if (wrong.length > 0) { console.log(wrong.join('\n')); process.exit(1); }
