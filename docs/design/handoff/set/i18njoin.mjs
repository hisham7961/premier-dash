// i18njoin.mjs FILE — joins a conflict of one-line sections `name: { … },` : V7's words, what the design added beside them, and says where the two say different things.
import { readFileSync, writeFileSync } from 'node:fs';
const file = process.argv[2];
let text = readFileSync(file, 'utf8');
const nameOf = (line) => /^\s*(\w+):/.exec(line)?.[1];
const read = (line) => Function(`return {${line.trim().replace(/,$/, '')}}`)();
const say = (value) => typeof value === 'object' ? `{ ${Object.entries(value).map(([k, v]) => `${/^\w+$/.test(k) ? k : `'${k}'`}: ${say(v)}`).join(', ')} }` : `'${value.replaceAll('\\', '\\\\').replaceAll("'", "\\'").replaceAll('\n', '\\n')}'`;
const join = (ours, theirs, path) => {
    const out = { ...theirs };
    for (const [key, value] of Object.entries(ours)) {
        if (!(key in theirs)) out[key] = value;
        else if (typeof value === 'object') out[key] = join(value, theirs[key], `${path}.${key}`);
        else if (value !== theirs[key]) { console.log(`differs ${path}.${key}\n   design: ${value}\n   v7:     ${theirs[key]}`); out[key] = value; }
    }
    return out;
};
text = text.replace(/<<<<<<< [^\n]*\n([\s\S]*?)=======\n([\s\S]*?)>>>>>>> [^\n]*\n/g, (all, ours, theirs) => {
    const a = new Map(ours.trimEnd().split('\n').map((line) => [nameOf(line), line])), b = theirs.trimEnd().split('\n');
    return b.map((line) => {
        const name = nameOf(line), mine = a.get(name);
        if (!mine) return line;
        a.delete(name);
        if (mine === line) return line;
        const pad = /^\s*/.exec(line)[0], joined = join(read(mine)[name], read(line)[name], name);
        return `${pad}${name}: ${say(joined)},`;
    }).concat([...a.values()]).join('\n') + '\n';
});
writeFileSync(file, text);
