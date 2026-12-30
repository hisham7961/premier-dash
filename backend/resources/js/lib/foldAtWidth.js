/**
 * The width at which a bar folded, and whether there is more room now.
 *
 * A bar as wide as what is in it may be wider folded, with its chips, than open. The width it has once it is folded therefore
 * counts as too narrow as well: otherwise it would unfold, fall under itself, and fold again without end, and the page with it.
 *
 * @returns {{ fold: (width: number) => void, hasRoom: (width: number) => boolean }} `hasRoom` is asked while it is folded
 */
export function foldAtWidth() {
    let tooNarrow = 0;
    let hasJustFolded = false;

    return {
        fold(width) { tooNarrow = width; hasJustFolded = true; },
        hasRoom(width) {
            if (hasJustFolded) { tooNarrow = Math.max(tooNarrow, width); hasJustFolded = false; }

            return width > tooNarrow;
        },
    };
}
