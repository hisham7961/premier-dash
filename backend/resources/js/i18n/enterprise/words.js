/*
 * What the pieces of the connectivity center say: `enterprise.<piece>.…`, each in two files of its own beside this one,
 * `<piece>.en.js` and `<piece>.ar.js`. They are found by their names and stand in no list.
 */
import { piecesOnDisk } from '../../lib/piecesOnDisk.js';

const files = import.meta.env ? import.meta.glob('./*.{en,ar}.js', { eager: true, import: 'default' }) : piecesOnDisk(import.meta.url, /\.(en|ar)\.js$/);

/** @param {'en'|'ar'} locale */
export const wordsIn = (locale) => Object.fromEntries(Object.entries(files)
    .filter(([file]) => file.endsWith(`.${locale}.js`))
    .map(([file, words]) => [file.slice(2, -`.${locale}.js`.length), words]));
