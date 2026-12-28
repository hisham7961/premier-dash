/*
 * One word of the address as something to read and to set: which row is open, which tool is in hand.
 *
 *     const open = useInAddress('open');      ?open=1301      <ListAndReading v-model:chosen="open" … />
 *
 * So a link leads to the very row, and going back closes what was opened. What opens it is a step of its own; going from one
 * to the next is none, or whoever read ten rows would press back ten times.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

export function useInAddress(name) {
    const route = useRoute();
    const router = useRouter();

    return computed({
        get: () => (typeof route.query[name] === 'string' ? route.query[name] : null),
        set(value) {
            const { [name]: before, ...rest } = route.query;
            const query = value === null || value === undefined || value === '' ? rest : { ...rest, [name]: String(value) };
            if (before === query[name]) return;
            router[before === undefined ? 'push' : 'replace']({ query });
        },
    });
}
