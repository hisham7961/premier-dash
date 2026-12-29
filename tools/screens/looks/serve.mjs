/*
 * One release over the invented world, for as long as this runs: `node tools/screens/looks/serve.mjs TREE PORT DATABASE [NOW]`.
 * It says `up` once it answers. The web files of the tree are built already.
 */
const [tree, port, database, now] = process.argv.slice(2);
Object.assign(process.env, { TOUR_TREE: tree, DB_DATABASE: database, ...(now ? { TOUR_NOW: now } : {}) });
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) process.on(signal, () => process.exit(0));
const { served } = await import('../tour/server.mjs');
await served({ flags: { serve: port }, base: `http://127.0.0.1:${port}`, workers: 4 });
console.log('up');
setInterval(() => {}, 60_000);
