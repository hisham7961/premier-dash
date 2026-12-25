/**
 * The portraits of the pages, taken of the finished figures: 640 square, made smaller by `faces.py`.
 *
 *     node tools/office/cast/look.mjs $CAST_WORK/faces tools/office/cast/faces.mjs --size 640x640
 */
import { readFileSync } from 'node:fs';

const keys = Object.keys(JSON.parse(readFileSync(new URL('../../../backend/resources/office/cast.json', import.meta.url), 'utf8')).cast);

export default async ({ run, shot }) => {
    for (const key of keys) {
        await run((k) => window.stage.portrait(k), key);
        await shot(key, 'png');
    }
};
