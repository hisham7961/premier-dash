/** The picture of a kind of furniture, 4 by 3 and without a ground, made by `tools/office/pictures.mjs`. Needs nothing of the engine: a page may show the catalogue before any office is drawn. */
// Only the build knows the files, a test has none.
const found = import.meta.env ? import.meta.glob('../../../office/pictures/*.webp', { eager: true, query: '?url&no-inline', import: 'default' }) : {};
const byKind = new Map(Object.entries(found).map(([path, url]) => [path.slice(path.lastIndexOf('/') + 1, -5), url]));

/** The address of the picture, or null for a kind that has none. */
export const pictureOf = (kind) => byKind.get(kind) ?? null;
