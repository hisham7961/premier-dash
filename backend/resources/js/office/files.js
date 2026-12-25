/**
 * Where the files of the office are found: every shape, movement and texture under `resources/office` by the name it
 * has there. The build gives each a name of its own, so a new file is never mistaken for the one a browser has kept. The pictures of the catalogue are for pages alone: `arrange/pictures.js`.
 */
const found = import.meta.glob(['../../office/**/*.{glb,bin,webp,jpg,png}', '!../../office/pictures/**'], { eager: true, query: '?url', import: 'default' });
const byName = new Map(Object.entries(found).map(([path, url]) => [path.replace('../../office/', ''), url]));

/** The address of a file, or null when there is none of that name. */
export const fileOf = (name) => byName.get(name) ?? null;
export const fileNames = () => [...byName.keys()];
