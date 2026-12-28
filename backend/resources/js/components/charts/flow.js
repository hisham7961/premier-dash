/*
 * Where the bands of a flow run. Nodes stand in columns, each as tall as what goes through it; a band leaves one
 * and arrives at another as thick as what it carries. All on one scale, so that two bands may be compared.
 *
 * Heights and places down are in pixels of a picture whose height is known, places across are shares of its width.
 */
import { known } from './scale.js';

/**
 * The column of every node: as far along as the longest way to it. Where ways lead round in a circle, the one that goes
 * from a later node of the page back to an earlier one is no way forward: the page says by its order what comes first.
 */
export function columnsOf(nodes, links) {
    const order = new Map(nodes.map(({ key }, index) => [key, index]));
    const next = new Map(nodes.map(({ key }) => [key, []]));
    links.forEach(({ from, to }) => next.get(from)?.push(to));
    const leads = (from, to) => {
        const [seen, open] = [new Set(), [from]];
        while (open.length > 0) {
            const key = open.pop();
            if (key === to) return true;
            if (seen.has(key)) continue;
            seen.add(key);
            open.push(...(next.get(key) ?? []));
        }

        return false;
    };
    const back = new Set(links.filter(({ from, to }) => order.get(from) >= order.get(to) && leads(to, from)).map(({ from, to }) => `${from}>${to}`));

    const column = new Map(nodes.map(({ key, column: given }) => [key, given ?? 0]));
    for (let round = 0; round < nodes.length; round += 1) {
        let isStill = true;
        links.forEach(({ from, to }) => {
            if (back.has(`${from}>${to}`) || !column.has(from) || !column.has(to)) return;
            const given = nodes.find(({ key }) => key === to).column;
            const least = given ?? column.get(from) + 1;
            if (column.get(to) < least) { column.set(to, least); isStill = false; }
        });
        if (isStill) break;
    }

    return { column, back };
}

/**
 * @param {Array<{key: string, column?: number}>} nodes
 * @param {Array<{from: string, to: string, value: string|number|null}>} links
 * @param {{height: number, pitch?: number, gap?: number}} options `pitch` is the least a node takes with the gap beneath it, so that its name has a line
 */
export function flowOf(nodes, links, { height, pitch = 40, gap = 10 } = {}) {
    const { column, back } = columnsOf(nodes, links);
    const there = links.map((link, index) => ({ ...link, key: link.key ?? `${link.from}>${link.to}`, index, amount: known(link.value), isBack: back.has(`${link.from}>${link.to}`) }))
        .filter(({ from, to }) => column.has(from) && column.has(to));
    const drawn = there.filter(({ amount }) => amount !== null && amount > 0);
    const sums = (side) => drawn.reduce((all, link) => all.set(link[side], (all.get(link[side]) ?? 0) + link.amount), new Map());
    const [given, taken] = [sums('from'), sums('to')];
    const count = Math.max(0, ...column.values()) + 1;
    const placed = nodes.map((node, order) => ({ ...node, order, column: column.get(node.key), given: given.get(node.key) ?? 0, taken: taken.get(node.key) ?? 0, amount: Math.max(given.get(node.key) ?? 0, taken.get(node.key) ?? 0) }));
    // A band that passes a column by takes its room in it, or it would run behind whoever stands there.
    const parts = drawn.flatMap((link) => {
        const [first, last] = [column.get(link.from), column.get(link.to)];
        if (link.isBack || last - first < 2) return [{ ...link, link: link.key, order: 0 }];
        const via = Array.from({ length: last - first - 1 }, (_, at) => ({ key: `${link.key}|${at}`, isVia: true, order: nodes.length + link.index, column: first + 1 + at, amount: link.amount }));
        placed.push(...via);
        const way = [link.from, ...via.map(({ key }) => key), link.to];

        return way.slice(1).map((to, at) => ({ ...link, key: `${link.key}|${at}`, link: link.key, order: at, from: way[at], to }));
    });
    const stacks = Array.from({ length: count }, (_, at) => placed.filter((node) => node.column === at));

    // One scale for all columns: the fullest decides. Thin nodes take more room than their size, for their names.
    const roomOf = (node, scale) => Math.max(node.amount * scale + gap, node.isVia ? 0 : pitch);
    const heightWith = (scale) => Math.max(...stacks.map((stack) => stack.reduce((sum, node) => sum + roomOf(node, scale), -gap)));
    let [low, high] = [0, height / Math.max(1e-12, ...stacks.map((stack) => stack.reduce((sum, { amount }) => sum + amount, 0)))];
    for (let step = 0; step < 40; step += 1) { const middle = (low + high) / 2; if (heightWith(middle) > height) high = middle; else low = middle; }
    const scale = low;

    // Two sweeps bring what belongs together to one height. The order of the caller decides where nothing else does.
    const middle = new Map(placed.map((node) => [node.key, node.order]));
    const settle = () => stacks.forEach((stack) => stack.forEach((node, at) => middle.set(node.key, at / Math.max(1, stack.length - 1))));
    settle();
    for (const way of ['to', 'from', 'to']) {
        const other = way === 'to' ? 'from' : 'to';
        for (const stack of way === 'to' ? stacks : [...stacks].reverse()) {
            const wish = new Map(stack.map((node) => {
                const own = parts.filter((link) => link[way] === node.key && !link.isBack);
                const weight = own.reduce((sum, { amount }) => sum + amount, 0);

                return [node.key, weight > 0 ? own.reduce((sum, link) => sum + middle.get(link[other]) * link.amount, 0) / weight : middle.get(node.key)];
            }));
            stack.sort((a, b) => wish.get(a.key) - wish.get(b.key) || a.order - b.order);
            stack.forEach((node, at) => middle.set(node.key, at / Math.max(1, stack.length - 1)));
        }
    }

    stacks.forEach((stack) => {
        const rooms = stack.map((node) => roomOf(node, scale));
        let at = (height - (rooms.reduce((sum, room) => sum + room, 0) - gap)) / 2;
        stack.forEach((node, index) => { Object.assign(node, { size: Math.max(node.amount * scale, 2), y: at, room: rooms[index] }); at += rooms[index]; });
    });

    const by = new Map(placed.map((node) => [node.key, node]));
    const run = { from: new Map(), to: new Map() };
    const thick = ({ amount }) => Math.max(amount * scale, 1);
    const port = (link, side) => { const from = run[side].get(link[side]) ?? 0; run[side].set(link[side], from + link.amount * scale); return by.get(link[side]).y + from; };
    const byPlace = (side) => (a, b) => by.get(a[side]).y - by.get(b[side]).y || a.index - b.index;
    const starts = new Map([...parts].sort(byPlace('to')).map((link) => [link.key, port(link, 'from')]));
    const ends = new Map([...parts].sort(byPlace('from')).map((link) => [link.key, port(link, 'to')]));

    return {
        columns: count, scale, nodes: placed.filter(({ isVia }) => !isVia),
        /* `points`: `[column, height]` where the band begins, every column it passes, and where it ends. */
        bands: drawn.map((link) => {
            const own = parts.filter((part) => part.link === link.key);
            const points = [[column.get(link.from), starts.get(own[0].key)], ...own.slice(1).map((part) => [by.get(part.from).column, by.get(part.from).y]), [column.get(link.to), ends.get(own.at(-1).key)]];

            return { ...link, columnFrom: points[0][0], columnTo: points.at(-1)[0], y0: points[0][1], y1: points.at(-1)[1], points, thick: thick(link) };
        }),
        // What has no figure has no thickness. It is named under the picture and not drawn thin.
        unknown: there.filter(({ amount }) => amount === null),
        none: there.filter(({ amount }) => amount !== null && amount <= 0),
    };
}

/**
 * The outline of a band through its points, `[x, y]` in the unit of the picture. Points come in pairs, the end of one
 * bend and the beginning of the next one, with a straight piece between the two.
 */
export function bandOutline(points, thick) {
    const f = (value) => Number(value.toFixed(2));
    const run = (row, add) => row.slice(1).map(([x, y], index) => {
        const [fromX, fromY] = row[index];
        const bend = (x - fromX) / 2;

        return index % 2 === 1 ? `L${f(x)} ${f(y + add)}` : `C${f(fromX + bend)} ${f(fromY + add)} ${f(x - bend)} ${f(y + add)} ${f(x)} ${f(y + add)}`;
    }).join('');
    const back = [...points].reverse();

    return `M${f(points[0][0])} ${f(points[0][1])}${run(points, 0)}V${f(back[0][1] + thick)}${run(back, thick)}Z`;
}

/** Everything that leads to a band or node and everything it leads to: the way that stays while the rest steps back. */
export function wayOf(bands, chosen) {
    if (chosen === null || chosen === undefined) return null;
    const own = bands.filter((band) => band.key === chosen);
    const on = new Set(own.map(({ key }) => key));
    const nodes = new Set(own.length > 0 ? [] : [chosen]);
    const walk = (key, side, other, seen) => bands.filter((band) => band[side] === key && !band.isBack).forEach((band) => {
        on.add(band.key); nodes.add(band[other]);
        if (!seen.has(band[other])) { seen.add(band[other]); walk(band[other], side, other, seen); }
    });
    own.forEach((band) => { nodes.add(band.from); nodes.add(band.to); walk(band.from, 'to', 'from', new Set()); walk(band.to, 'from', 'to', new Set()); });
    if (own.length === 0) { walk(chosen, 'to', 'from', new Set()); walk(chosen, 'from', 'to', new Set()); bands.filter(({ from, to }) => from === chosen || to === chosen).forEach(({ key }) => on.add(key)); }

    return { bands: on, nodes };
}
