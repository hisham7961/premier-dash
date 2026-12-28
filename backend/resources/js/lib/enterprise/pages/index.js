/* The pages each piece of the center lists, found by its file beside this one: `<piece>.js` gives a list by default. */
import { piecesOnDisk } from '../../piecesOnDisk.js';

const files = import.meta.env ? import.meta.glob(['./*.js', '!./index.js'], { eager: true, import: 'default' }) : piecesOnDisk(import.meta.url, /^(?!index\.).+(?<!\.test)\.js$/);

/** @type {Record<string, object[]>} by piece */
export const LISTS = Object.fromEntries(Object.entries(files).map(([file, pages]) => [file.slice(2, -3), pages]));
