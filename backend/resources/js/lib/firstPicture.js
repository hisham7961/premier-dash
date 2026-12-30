/*
 * What keeps the graphics of the device busy, a building or a table of houses, begins once the words of the page have been seen: a
 * picture that is asked for before them holds them back with itself.
 *
 *     await onceItIsSeen();
 *     const { openOffice } = await import('../../../office/engine.js');
 *
 * The very first picture of the application is told by the browser. After that a page has been seen when a frame of it was drawn.
 */
const NAME = 'first-contentful-paint';
const PATIENCE = 4000;

const aFrame = () => new Promise((then) => { requestAnimationFrame(() => setTimeout(then, 0)); });
const isTold = () => globalThis.PerformanceObserver?.supportedEntryTypes?.includes('paint') === true;

/** Until the browser says that the first picture stands. One that says nothing of it, or takes long, is not waited for. */
const theFirst = () => new Promise((then) => {
    if (!isTold() || performance.getEntriesByName(NAME).length > 0) { then(); return; }
    let patience = null;
    const watch = new globalThis.PerformanceObserver((seen) => { if (seen.getEntriesByName(NAME).length > 0) end(); });
    const end = () => { clearTimeout(patience); watch.disconnect(); then(); };
    patience = setTimeout(end, PATIENCE);
    watch.observe({ type: 'paint', buffered: true });
});

export async function onceItIsSeen() {
    await aFrame();
    await theFirst();
}
