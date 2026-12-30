/*
 * What the page of an employee is made of, by the tab it stands under. A part is a component that is given `one`, the
 * employee as the registry tells it, and asks for the rest itself: its own loading, its own refusal, its own right.
 * So a part that fails or is closed never takes the page with it, and a piece that comes later adds its line here.
 */
import { defineAsyncComponent } from 'vue';

const part = (id, load, more = {}) => ({ id, component: defineAsyncComponent(load), ...more });
/** `with` says what a part is given besides, `gives` that work can be given from it. */
export const EMPLOYEE_PARTS = {
    now: [part('now', () => import('../../components/workforce/people/NowPart.vue'), { gives: true })],
    terms: [
        part('terms', () => import('../../components/workforce/people/TermsPart.vue')),
        part('cost', () => import('../../components/workforce/shared/CostOf.vue'), { with: (one) => ({ what: 'deployment', id: one.id }) }),
    ],
    talk: [part('talk', () => import('../../components/workforce/shared/TalkWith.vue'), { with: (one) => ({ employee: Number(one.id), plain: true }) })],
    learned: [
        part('academy', () => import('../../components/workforce/academy/TestedPart.vue')),
        part('performance', () => import('../../components/workforce/people/PerformancePart.vue')),
        part('memory', () => import('../../components/workforce/people/MemoryPart.vue')),
    ],
    history: [part('history', () => import('../../components/workforce/people/HistoryPart.vue'))],
};
