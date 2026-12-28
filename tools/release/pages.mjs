#!/usr/bin/env node
/*
 * What the web of one release offers, as JSON.
 *
 *   node tools/release/pages.mjs BACKEND_DIRECTORY
 *
 * Every page with the name it goes by and what it asks for, the entries of the menu, and every address of
 * the server a page asks. The router of that release is loaded and its files are read, so nothing here is
 * a list somebody typed. `fixture.sh` keeps the answer for the release before, and
 * `releaseBefore.test.mjs` compares it with what stands here.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { argv } from 'node:process';
import { fileURLToPath, pathToFileURL } from 'node:url';
// What a router looks for as it loads, and how a component file is read.
import '../../backend/resources/js/testing/openPage.mjs';

/** A file without its remarks. */
const code = (file) => readFileSync(file, 'utf8').replace(/\/\*[\s\S]*?\*\/|^\s*\/\/.*$/gm, '');

/** An address with something in the place of each name: what a browser would have in its bar. */
const written = (path) => path.replace(/:\w+(\([^)]*\))?[?*+]?/g, (name, only) => (
    !only || new RegExp(`^${only}$`).test('7') ? '7' : only.slice(1, -1).split('|')[0].replace('.*', 'nobody-has-this')
));

/**
 * Each page by the address in the bar: its name, and the permissions it and the section it is in ask for.
 * One that only leads elsewhere says where.
 */
export function pagesOf(router, asks) {
    const pages = {};

    for (const { path, redirect } of router.getRoutes()) {
        const at = written(path);
        const { name, matched } = router.resolve(at);

        // A section on its own is the first of its pages, which is named by its own address.
        if (matched.at(-1)?.path !== path) continue;

        pages[at] = redirect
            ? { leads: router.resolve(typeof redirect === 'function' ? redirect(router.resolve(at)) : redirect).path }
            : { name, asks: [...new Set(matched.flatMap(asks))] };
    }

    return pages;
}

/**
 * Each entry of the menu, with the permission that offers it.
 *
 * Until V5 the menu named it. Since then the server says whose a page is, and `asksAt` reads that of the
 * address. The section of the administration goes without saying, as it did.
 */
export function menuOf(js, asksAt) {
    // The menu had no file of its own in an earlier release: it stood in the part that draws it.
    const written = existsSync(`${js}/lib/menu.js`) ? `${js}/lib/menu.js` : `${js}/components/SideNav.vue`;

    if (asksAt) {
        return Object.fromEntries([...code(written).matchAll(/\{ to: '([^']+)'/g)].map(([, to]) => {
            const asks = asksAt(to).filter((key) => key !== 'admin.view');

            return [to, asks.length > 1 ? asks : asks[0] ?? null];
        }));
    }

    const entries = code(written).matchAll(/\{ to: '([^']+)'.*?permission: (?:'([\w.]+)'|null)/g);

    return Object.fromEntries([...entries].map(([, to, permission]) => [to, permission ?? null]));
}

/** Every address the pages ask, with `{}` for what is put into it as they run. */
export function asksOf(js) {
    const files = readdirSync(js, { recursive: true }).filter((name) => /(?<!\.test)\.(js|vue)$/.test(name) && !name.startsWith('testing'));
    const calls = files.flatMap((name) => [...code(`${js}/${name}`).matchAll(/\bapi\.(get|post|put|patch|delete|raw)\(\s*(['"`])(.*?)\2/gs)]);

    return [...new Set(calls.map(([, verb, , path]) => `${verb} ${path.replace(/\$\{(?:[^{}]|\{[^{}]*\})*\}/g, '{}').split('?')[0]}`))].sort();
}

/** All three, of the release at that directory. */
export async function offeredBy(backend) {
    const js = `${backend}/resources/js`;
    const { createMemoryHistory, createRouter } = await import('../../backend/node_modules/vue-router/dist/vue-router.mjs');
    const { requirementsOf, routes } = await import(pathToFileURL(`${js}/router.js`));
    const router = createRouter({ history: createMemoryHistory(), routes });
    const table = requirementsOf ? null : (await import(pathToFileURL(`${js}/testing/pages.mjs`))).asksOf;

    return {
        pages: pagesOf(router, table ? ({ name }) => table(name) : ({ meta }) => requirementsOf(meta)),
        menu: menuOf(js, table && ((to) => table(router.resolve(to).name))),
        asks: asksOf(js),
    };
}

if (argv[1] === fileURLToPath(import.meta.url)) {
    console.log(JSON.stringify(await offeredBy(argv[2])));
}
