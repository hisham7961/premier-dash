/** Mouse, wheel, fingers and keys, turned into what the camera understands. A press that does not move is a pick. */

const STEP = 0.09; // the part of the picture an arrow key moves by

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{view: object, reach: () => number, under: (x: number, y: number) => {x: number, z: number}|null, onTap: Function, onHover: Function, floor: (n: number) => void}} to
 *   `reach`: metres a pixel has at the middle; `under`: the point of the floor below a point of the screen
 */
export function listen(canvas, to) {
    const down = new Map();
    let moved = 0;
    let pinch = null;
    const { view } = to;
    const turnSlope = () => Math.max(0.35, Math.sin((view.look().tilt * Math.PI) / 180));
    const drag = (dx, dy) => view.moveBy(-dx * to.reach(), (-dy * to.reach()) / turnSlope());
    const two = () => {
        const [a, b] = [...down.values()];
        return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, far: Math.max(12, Math.hypot(a.x - b.x, a.y - b.y)), turn: (Math.atan2(b.y - a.y, b.x - a.x) * 180) / Math.PI };
    };
    const on = {
        pointerdown(e) {
            if (e.pointerType === 'mouse' && e.button > 2) return;
            down.set(e.pointerId, { x: e.clientX, y: e.clientY, button: e.button });
            if (down.size === 1) moved = 0; else moved = Infinity;
            pinch = down.size === 2 ? two() : null;
            try { canvas.setPointerCapture(e.pointerId); } catch { /* the pointer is gone already */ }
        },
        pointermove(e) {
            const p = down.get(e.pointerId);
            if (!p) { if (e.pointerType === 'mouse') to.onHover(e); return; }
            const [dx, dy] = [e.clientX - p.x, e.clientY - p.y];
            if (down.size === 1) {
                moved += Math.hypot(dx, dy);
                if (moved < (e.pointerType === 'mouse' ? 4 : 9)) return;
                Object.assign(p, { x: e.clientX, y: e.clientY });
                if (p.button === 2 || p.button === 1 || e.shiftKey || e.ctrlKey) view.turnBy(-dx * 0.3, dy * 0.2); else drag(dx, dy);
                return;
            }
            Object.assign(p, { x: e.clientX, y: e.clientY });
            if (!pinch || down.size !== 2) return;
            const next = two();
            let turned = next.turn - pinch.turn;
            if (turned > 180) turned -= 360; else if (turned < -180) turned += 360;
            view.zoomBy(next.far / pinch.far, to.under(next.x, next.y));
            view.turnBy(turned);
            drag(next.x - pinch.x, next.y - pinch.y);
            pinch = next;
        },
        pointerup(e) {
            const p = down.get(e.pointerId);
            if (!p) return;
            down.delete(e.pointerId);
            pinch = null;
            if (!down.size && p.button === 0 && moved < (e.pointerType === 'mouse' ? 4 : 9)) to.onTap(e);
        },
        pointercancel(e) { down.delete(e.pointerId); pinch = null; },
        pointerleave(e) { if (e.pointerType === 'mouse' && !down.size) to.onHover(null); },
        contextmenu(e) { e.preventDefault(); },
        wheel(e) {
            e.preventDefault();
            const lines = e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? 400 : 1;
            if (e.shiftKey && !e.ctrlKey) { view.turnBy((e.deltaY || e.deltaX) * lines * 0.08); return; }
            view.zoomBy(Math.exp(-Math.max(-240, Math.min(240, e.deltaY * lines)) * (e.ctrlKey ? 0.008 : 0.0016)), to.under(e.clientX, e.clientY));
        },
        keydown(e) {
            if (e.altKey || e.metaKey || e.ctrlKey) return;
            const far = STEP * canvas.clientHeight * to.reach();
            const act = e.shiftKey
                ? { ArrowLeft: () => view.turnBy(-15), ArrowRight: () => view.turnBy(15), ArrowUp: () => view.turnBy(0, 6), ArrowDown: () => view.turnBy(0, -6), '+': () => view.zoomBy(1.25) }
                : { ArrowLeft: () => view.moveBy(-far, 0), ArrowRight: () => view.moveBy(far, 0), ArrowUp: () => view.moveBy(0, -far), ArrowDown: () => view.moveBy(0, far), '+': () => view.zoomBy(1.25), '=': () => view.zoomBy(1.25), '-': () => view.zoomBy(0.8), 0: view.home, Home: view.home, PageUp: () => to.floor(1), PageDown: () => to.floor(-1) };
            if (!act[e.key]) return;
            e.preventDefault();
            act[e.key]();
        },
    };
    for (const [name, fn] of Object.entries(on)) canvas.addEventListener(name, fn, name === 'wheel' ? { passive: false } : undefined);
    const had = canvas.style.touchAction;
    canvas.style.touchAction = 'none';
    if (!canvas.hasAttribute('tabindex')) canvas.tabIndex = 0;
    return () => {
        for (const [name, fn] of Object.entries(on)) canvas.removeEventListener(name, fn);
        canvas.style.touchAction = had;
    };
}
