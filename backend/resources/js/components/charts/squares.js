/*
 * The tiles of a treemap: areas as large as their figures and as near to squares as they can be, because the
 * eye cannot compare a strip with a square. The way of Bruls, Huizing and van Wijk, "Squarified Treemaps", 2000.
 *
 * Places are shares of the field, from where reading begins.
 */
import { known } from './scale.js';

export function squaresOf(items, aspect = 1.6) {
    const there = items.map((item) => ({ item, amount: known(item.value) })).filter(({ amount }) => amount !== null && amount > 0).sort((a, b) => b.amount - a.amount);
    const all = there.reduce((sum, { amount }) => sum + amount, 0);
    const out = [];
    // The field is `aspect` wide and 1 tall while it is divided, so that a square is a square on the screen.
    let [x, y, wide, tall] = [0, 0, aspect, 1];
    const rest = there.map((one) => ({ ...one, area: (one.amount / all) * aspect }));
    const worst = (row, side) => {
        const sum = row.reduce((total, { area }) => total + area, 0);

        return Math.max(...row.map(({ area }) => Math.max((side * side * area) / (sum * sum), (sum * sum) / (side * side * area))));
    };
    while (rest.length > 0) {
        const side = Math.min(wide, tall);
        const row = [rest.shift()];
        while (rest.length > 0 && worst([...row, rest[0]], side) <= worst(row, side)) row.push(rest.shift());
        const depth = row.reduce((sum, { area }) => sum + area, 0) / side;
        let along = 0;
        row.forEach(({ item, amount, area }) => {
            const length = area / depth;
            out.push({ item, share: amount / all, ...(wide >= tall ? { x, y: y + along, wide: depth, tall: length } : { x: x + along, y, wide: length, tall: depth }) });
            along += length;
        });
        if (wide >= tall) { x += depth; wide -= depth; } else { y += depth; tall -= depth; }
    }

    return { tiles: out.map((one) => ({ ...one, x: one.x / aspect, wide: one.wide / aspect })), all, left: items.filter((item) => !there.some((one) => one.item === item)) };
}
