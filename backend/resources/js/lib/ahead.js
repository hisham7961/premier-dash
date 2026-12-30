/*
 * A drawing that has a file of its own. It is asked for while the page still waits for its figures, so that it stands as soon as they are
 * there and the piece it is in has its height at once.
 *
 *     const Falls = ahead(() => import('../../current/Falls.vue'));
 */
import { defineAsyncComponent } from 'vue';

export function ahead(loader) {
    let asked = null;
    /** Asked for once; what did not come is asked for again when it is drawn. */
    const load = () => (asked ??= loader().catch((wrong) => { asked = null; throw wrong; }));
    setTimeout(() => load().catch(() => {}), 0);

    return defineAsyncComponent(load);
}
