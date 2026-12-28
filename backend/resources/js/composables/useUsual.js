/*
 * What most of a list of facts rest on, and from which day they are: said once under the list, so that a word beside a fact
 * is always the word of one that differs.
 *
 *     provideUsual(() => facts)      in whatever draws several facts: `CompareTable`, `StatementList`, a panel of a page
 *     useUsual()                     in what draws one of them: `FactValue`, `StandingChip`
 *
 * A fact that carries the usual word still says it to whoever hears the page. One that is out of date always says so.
 */
import { computed, inject, provide } from 'vue';
import { theUsual } from '../lib/sameForAll.js';

const USUAL = Symbol('usual');
const NONE = { standing: null, as_of: null };

/**
 * @param {() => object[]} facts those in view, each with `standing` and `as_of` where it has them.
 * @param {() => string|null} day the day the whole page is of, where it says one itself.
 */
export function provideUsual(facts, day = () => null) {
    const usual = computed(() => {
        const known = facts().filter(Boolean);
        const [standing, on] = [theUsual(known.map((one) => one.standing ?? null)), day() ?? theUsual(known.map((one) => (one.stale ? null : one.as_of ?? null)))];

        // What is not known, estimated or in dispute is what somebody has to see beside the fact itself.
        return { standing: ['verified_internal', 'owner_stated', 'observed_public', 'inferred'].includes(standing) ? standing : null, as_of: on };
    });
    provide(USUAL, usual);

    return usual;
}

export const useUsual = () => inject(USUAL, computed(() => NONE));
