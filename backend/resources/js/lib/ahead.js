/*
 * A drawing that has a file of its own. It is asked for while the page still waits for its figures, so that it stands as soon as they are
 * there and the piece it is in has its height at once.
 *
 *     const Falls = ahead(() => import('../../current/Falls.vue'));
 *
 * Where the figures were quicker its place is kept, and what stands under it waits (`useFillsDown`).
 */
import { defineAsyncComponent, defineComponent, h, ref } from 'vue';
import { useFillsDown } from '../composables/useFillsDown.js';

/** About as high as a drawing stands. */
const Place = defineComponent({
    name: 'PlaceOfADrawing',
    setup() {
        const host = ref(null);
        useFillsDown(host);

        return () => h('span', { ref: host, class: 'skeleton', style: { display: 'block', blockSize: '240px' }, 'aria-hidden': 'true' });
    },
});

export function ahead(loader) {
    let asked = null;
    /** Asked for once; what did not come is asked for again when it is drawn. */
    const load = () => (asked ??= loader().catch((wrong) => { asked = null; throw wrong; }));
    setTimeout(() => load().catch(() => {}), 0);

    return defineAsyncComponent({ loader: load, loadingComponent: Place, delay: 0 });
}
