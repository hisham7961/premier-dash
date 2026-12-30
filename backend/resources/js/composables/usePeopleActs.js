/*
 * What is done with the colleagues of an office, each as a form of `useDialog`: taking in somebody who reaches the
 * office already, their place, how they stand, their leaving, and the handing over of everything in their hands.
 */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { isEmployee, numberOf } from '../lib/workforce/staff.js';
import { STANDING } from '../lib/workforce/colleagues.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { useWorkforceApi } from './useWorkforceView.js';

const PARTS = ['member', 'manager', 'reviewer', 'expert'];

export function usePeopleActs(after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.people.person.${key}`, values);
    const of = (key) => t(`workforce.people.people.${key}`);
    const named = (list) => list.map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) }));

    /** The fields of a place, with what the office has to choose from. */
    async function placing(without = null) {
        const [people, departments] = await Promise.all([office.get('/people'), office.get('/departments')]);

        return [
            { key: 'part', type: 'choice', label: of('part'), required: true, options: PARTS.map((value) => ({ value, label: t(`workforce.people.parts.${value}`) })) },
            { key: 'title', type: 'both', label: of('title') },
            { key: 'department_id', type: 'choice', label: of('department'), options: named(departments.data.departments.filter((one) => one.closed_at === null)) },
            { key: 'manager_user_id', type: 'choice', label: of('manager'), options: named(people.data.people.map((one) => one.person).filter((one) => one.id !== without)) },
        ];
    }
    const sent = ({ title, title_ar: arabic, ...body }) => ({ ...body, ...(title === undefined ? {} : { title_en: title }), ...(arabic === undefined ? {} : { title_ar: arabic }) });

    /** @param {number|null} user somebody whose page is open, who then needs no choosing */
    const takeIn = (user = null) => dialog.ask(async () => {
        const free = (await office.get('/people/candidates')).data.filter((one) => !one.is_a_colleague);
        if (free.length === 0) {
            useUiStore().toast(of('nobodyLeft'), 'info');

            return null;
        }

        return {
            title: of('takeInTitle'), body: of('takeInBody'), action: of('take'), said: of('taken'), held: { user_id: user, part: 'member' },
            fields: [
                { key: 'user_id', type: 'choice', label: of('person'), required: true, wide: true, options: named(free) }, ...await placing(user),
                { key: 'from_on', type: 'date', label: of('from') }, { key: 'until_on', type: 'date', label: of('until') },
            ],
            send: (body) => office.post('/people', sent(body)),
        };
    }, 'take-in');

    const change = (one) => dialog.ask(async () => ({
        title: word('change'), about: inLocale(one.person, 'name', locale.value), action: of('change'), said: word('changed'), fields: await placing(one.person.id),
        held: { part: one.part, title: one.title, title_ar: one.title_ar, department_id: one.department?.id ?? null, manager_user_id: one.manager?.id ?? null },
        send: (body) => office.put(`/people/${one.id}`, { ...sent(body), lock_version: one.lock_version }),
    }), 'change');

    const stand = (one) => dialog.ask({
        title: word('stand'), about: inLocale(one.person, 'name', locale.value), body: word('standBody'), action: word('say'), said: word('said'), held: { standing: one.standing },
        fields: [
            { key: 'standing', type: 'choice', label: word('standField'), required: true, options: Object.keys(STANDING).map((value) => ({ value, label: t(`workforce.people.standing.${value}`) })) },
            { key: 'until', type: 'date', label: word('untilField'), when: ({ standing }) => standing !== 'available' },
        ],
        // A day is meant with its evening, on the clock of whoever says it.
        send: ({ standing, until }) => office.put(`/people/${one.id}/standing`, { standing, until: until ? new Date(`${until}T23:59:00`).toISOString() : null }),
    });

    const leave = (one) => dialog.ask(async () => {
        const people = (await office.get('/organisation')).data.nodes.filter(({ id, reaches_the_office: is }) => is && !isEmployee(id) && numberOf(id) !== one.person.id)
            .map((who) => ({ ...who, id: numberOf(who.id) }));

        return {
            title: word('leaveTitle', { name: asWritten(inLocale(one.person, 'name', locale.value)) }), body: word('leaveBody'), action: word('leaveAct'), said: word('left'), danger: true,
            fields: [{ key: 'successor_user_id', type: 'choice', label: word('to'), wide: true, options: named(people) }],
            send: (body) => office.post(`/people/${one.id}/leave`, { ...body, lock_version: one.lock_version }),
        };
    }, 'leave');

    /**
     * @param {string} at `/people/3` or `/deployments/12`
     * @param {{id: string}} who whose work it is; work that is handed over never comes back to them
     * @param {{in_hand: number, answered_for: number, to_review: number}} has how much of each: what there is none of is not asked for
     * @param {{to: string, orders: {id: number, title: string|null, title_ar: string|null, ticked: boolean}[], because: string[]}|null} advised what an advice says: to whom, and which pieces of it all
     */
    const handOver = (at, who, has, advised = null) => dialog.ask(async () => {
        const nodes = (await office.get('/organisation')).data.nodes.filter((one) => one.id !== who.id && one.reaches_the_office && one.state !== 'retired');
        const name = asWritten(inLocale(who, 'name', locale.value));

        return {
            title: word('handTitle', { name }), body: advised ? [...advised.because, t('workforce.quality.advice.stillYours')].join(' ') : word('handBody'), action: word('handAct'),
            held: advised ? { to: advised.to, orders: advised.orders.filter(({ ticked }) => ticked).map(({ id }) => id), done: advised.because.join('\n') } : {},
            fields: [
                ...(has.in_hand > 0 ? [{ key: 'to', type: 'choice', label: word('to'), wide: true, required: true, options: named(nodes) }] : []),
                ...(advised ? [{ key: 'orders', type: 'several', label: t('workforce.quality.advice.which'), hint: t('workforce.quality.advice.whichHint'), wide: true, required: true, options: advised.orders.map((one) => ({ value: one.id, label: inLocale(one, 'title', locale.value) ?? t('workforce.quality.advice.closedWork') })) }] : []),
                ...(has.answered_for > 0 ? [{ key: 'answers', type: 'choice', label: word('answers'), wide: true, required: true, options: named(nodes.filter(({ id }) => !isEmployee(id))) }] : []),
                ...(has.to_review > 0 ? [{ key: 'reviews', type: 'choice', label: word('reviewsIt'), wide: true, required: true, options: named(nodes) }] : []),
                { key: 'done', type: 'long', label: word('done'), required: true }, { key: 'open', type: 'long', label: word('open') },
            ],
            send: async ({ answers, ...body }) => {
                const { data } = await office.post(`${at}/hand-over`, { ...body, ...(answers ? { answers: numberOf(answers) } : {}) });
                // What stayed is said with its reason: nothing is passed over in silence.
                if (data.left.length === 0) useUiStore().toast(word('handed'), 'success');
                else dialog.tell(word('leftOver'), data.left.map(({ order, why }) => [asWritten(inLocale(order, 'title', locale.value) ?? ''), why.map((one) => one[locale.value]).join(' ')].filter(Boolean).join(': ')));
            },
        };
    }, 'hand-over');

    return { dialog, takeIn, change, stand, leave, handOver };
}
