/*
 * The picture of a face by its key in `resources/office/cast.json`: `resources/office/faces/<key>.webp`, square.
 * Null while there is none, and the initials stand there. Only the build knows the files, a test has none.
 */
const found = import.meta.env ? import.meta.glob('../../../office/faces/*.webp', { eager: true, query: '?url', import: 'default' }) : {};
const byKey = new Map(Object.entries(found).map(([path, url]) => [path.split('/').at(-1).replace('.webp', ''), url]));

export const faceOf = (look) => byKey.get(look?.cast) ?? null;
