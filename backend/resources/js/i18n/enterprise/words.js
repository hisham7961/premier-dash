/*
 * What the pieces of the connectivity center say: `enterprise.<piece>.…`, each in two files of its own beside this one,
 * `<piece>.en.js` and `<piece>.ar.js`. They are found by their names and stand in no list, and each language by itself (`en.js`,
 * `ar.js`), so that whoever reads one does not wait for the other.
 */

/** The words of each piece under its name, out of the files they stand in. */
export const byPiece = (files) => Object.fromEntries(Object.entries(files).map(([file, words]) => [/([^/.]+)\.[a-z]+\.js$/.exec(file)[1], words]));
