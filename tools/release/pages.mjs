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
import { readdirSync, readFileSync } from 'node:fs';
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
export function pagesOf(router, requirementsOf) {
    const pages = {};

    for (const { path, redirect } of router.getRoutes()) {
        const at = written(path);
        const { name, matched } = router.resolve(at);

        // A section on its own is the first of its pages, which is named by its own address.
        if (matched.at(-1)?.path !== path) continue;

        pages[at] = redirect
            ? { leads: router.resolve(typeof redirect === 'function' ? redirect(router.resolve(at)) : redirect).path }
            : { name, asks: [...new Set(matched.flatMap(({ meta }) => requirementsOf(meta)))] };
    }

    return pages;
}

/** Each entry of the menu, with the permission that offers it. */
export function menuOf(js) {
    const entries = code(`${js}/components/SideNav.vue`).matchAll(/\{ to: '([^']+)'.*?permission: (?:'([\w.]+)'|null)/g);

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

    return {
        pages: pagesOf(createRouter({ history: createMemoryHistory(), routes }), requirementsOf),
        menu: menuOf(js),
        asks: asksOf(js),
    };
}

if (argv[1] === fileURLToPath(import.meta.url)) {
    console.log(JSON.stringify(await offeredBy(argv[2])));
}
