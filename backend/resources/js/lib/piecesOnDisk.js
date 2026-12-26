/*
 * The files of a folder where no bundler stands behind them: in the tests, which run the sources as they are.
 *
 * What the pieces of a center give (their words, their pages) is found by where it lies, so that a new piece changes no
 * list. In the application the bundler finds them (`import.meta.glob`, whose pattern has to stand where it is used) and
 * this is never called.
 *
 * @param {string} from `import.meta.url` of the module that asks
 * @param {RegExp} named which files of its folder
 * @returns {Record<string, unknown>} what each gives by default, by `./<file>`, in the order of their names
 */
export function piecesOnDisk(from, named) {
    const [{ readdirSync }, { createRequire }, { fileURLToPath }] = ['fs', 'module', 'url'].map((name) => globalThis.process.getBuiltinModule(`node:${name}`));
    const require = createRequire(from);

    return Object.fromEntries(readdirSync(fileURLToPath(new URL('.', from))).filter((file) => named.test(file)).sort()
        .map((file) => [`./${file}`, require(`./${file}`).default]));
}
