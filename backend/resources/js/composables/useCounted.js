/*
 * How many rows of a register want somebody, for a page that is not that register.
 *
 *     const waits = useCounted({
 *         invoice: { to: '/orders?invoice_status=to%20invoice', ask: (signal) => records.orders({ invoice_status: 'to invoice', per_page: 1 }, signal) },
 *     });
 *     waits.of('invoice')      the server's own count, null while it is not known
 *     waits.first('invoice')   the one row that came with the count: the oldest, where the ask puts the oldest first
 *     waits.isAsking.value     something is still on its way: say nothing yet, not that nothing waits
 *     waits.isKnown.value      somebody was asked, and every one of them has answered
 *
 * The count is the register's own, at its own address and under a filter it takes, one row of it asked for. Somebody
 * whose places do not include the register is asked nothing for, and is told nothing.
 */
import { computed } from 'vue';
import { useOpenable } from './useOpenable.js';
import { useResource } from './useResource.js';

export function useCounted(asks) {
    const opens = useOpenable();
    const all = Object.entries(asks).map(([key, { to, ask }]) => ({ key, isOpen: () => Boolean(opens(to)), ...useResource(ask) }));
    const asked = computed(() => all.filter((one) => one.isOpen()));
    const total = (one) => one.data.value?.meta?.total ?? null;

    return {
        of: (key) => { const one = all.find((each) => each.key === key); return one ? total(one) : null; },
        first: (key) => all.find((each) => each.key === key)?.data.value?.data?.[0] ?? null,
        isAsking: computed(() => asked.value.some((one) => total(one) === null && !one.blocked.value)),
        isKnown: computed(() => asked.value.length > 0 && asked.value.every((one) => total(one) !== null)),
        load: () => asked.value.forEach((one) => one.load()),
    };
}
