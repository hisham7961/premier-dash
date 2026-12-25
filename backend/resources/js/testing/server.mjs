/*
 * What the server answers at, out of its own document (`docs/openapi.json`). A page that is tested with an
 * address nobody answers works in the test and nowhere else.
 */
import { readFileSync } from 'node:fs';

const paths = Object.entries(JSON.parse(readFileSync(new URL('../../../../docs/openapi.json', import.meta.url), 'utf8')).paths)
    .map(([path, methods]) => [new RegExp(`^${path.replace('/api/v1', '').replace(/[.*+?^$()|[\]\\]/g, '\\$&').replace(/\{[^}]+\}/g, '[^/]+')}$`), methods]);

/** Whether the server has an answer to this method at this address, said without `/api/v1` and without its query. */
export const serverHas = (method, path) => paths.some(([at, methods]) => method.toLowerCase() in methods && at.test(path));
