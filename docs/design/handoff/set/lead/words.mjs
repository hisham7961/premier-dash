// words.mjs [--before] KEY…   the English words of these keys as they stand now, or in the release before. The strategy and the workforce keep theirs in files of their own: i18n/strategy, i18n/workforce.
import { pathToFileURL } from 'node:url';
const isBefore = process.argv[2] === '--before', tree = isBefore ? 'before' : 'qa0';
const m = await import(pathToFileURL(`/tmp/premier-v4/wt/${tree}/backend/resources/js/i18n/en.js`)), d = m.default ?? m.en ?? Object.values(m)[0];
for (const key of process.argv.slice(isBefore ? 3 : 2)) console.log(key, JSON.stringify(key.split('.').reduce((at, k) => at?.[k], d)));
