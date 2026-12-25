/*
 * What the page of an employee is made of, by the tab it stands under. A part is a component that is given `one`, the
 * employee as the registry tells it, and asks for the rest itself: its own loading, its own refusal, its own right.
 * So a part that fails or is closed never takes the page with it, and a piece that comes later adds its line here.
 */
import { defineAsyncComponent } from 'vue';

const part = (id, load, more = {}) => ({ id, component: defineAsyncComponent(load), ...more });
/** `side` stands beside the others where there is room. `with` says what else it is given. */
export const EMPLOYEE_PARTS = {
    now: [
        part('officer', () => import('../../components/workforce/people/OfficerPart.vue')),
        part('work', () => import('../../components/workforce/people/WorkPart.vue'), { with: (one) => ({ who: `d${one.id}` }) }),
        part('results', () => import('../../components/workforce/people/ResultsPart.vue')),
        part('lines', () => import('../../components/workforce/people/LinesPart.vue'), { side: true }),
        part('skills', () => import('../../components/workforce/people/SkillsPart.vue'), { side: true }),
    ],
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
