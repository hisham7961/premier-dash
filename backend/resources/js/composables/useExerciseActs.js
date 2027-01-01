/*
 * Setting an exercise and putting together what has to be known, with approving and ending both. An exercise asks first
 * for its skill: what it can be asked with, and the books its answer is worked out from, hang on that.
 */
import { asWritten } from '../lib/bilingual.js';
import { boxesFrom, inputFrom, whoseIs, whoseOf } from '../lib/workforce/academy.js';
import { shallowRef } from 'vue';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWhose } from './useWhose.js';
import { useWorkforceApi } from './useWorkforceView.js';

const ENDS = ['done', 'nothing_found', 'needs_input'];
const BESIDE = ['state', 'figures', 'says', 'says_not'];

/** @param {(answer: object) => unknown} after */
export function useExerciseActs(after) {
    const { t, tn, locale } = useI18n();
    const office = useWorkforceApi();
    const whose = useWhose();
    const dialog = useDialog(after);
    /** The form with the books beside it, which `ExerciseForm` draws: `{ spec, books }`, or null. */
    const setting = shallowRef(null);
    const word = (key, values) => t(`workforce.academy.exercises.act.${key}`, values);

    /** Everything the form of an exercise needs, once its skill is known. `held` is one that is there already. */
    async function describe(skill, held, { title, body, action, said, send, forWhom = true }) {
        const [{ data: practice }, { choices, fields }] = await Promise.all([office.get('/academy/practice', { skill }), whose.load(held?.for)]);
        const { asks, places } = practice.skill;
        const known = places.filter(({ at }) => /^(figure|row)\./.test(at));
        // One that is looked at already and that the list does not hold stays what it is.
        const others = (held?.expects ?? []).filter(({ at }) => !BESIDE.includes(at) && !known.some((one) => one.at === at));
        const at = [...known, ...others].map((one) => ({ value: one.at, label: one.what[locale.value] }));
        const isEnd = ({ at: place }) => place === 'state';
        const months = [...['last', 'before'], ...(held && boxesFrom(held.input, asks).asks_from === 'asIs' ? ['asIs'] : [])];
        const box = ({ key, name, type, needed, options }) => ({
            key: `asks_${key}`, label: name[locale.value], required: needed, type: ['month', 'choice'].includes(type) ? 'choice' : type,
            ...(type === 'month' ? { options: months.map((value) => ({ value, label: t(`workforce.academy.exercises.act.months.${value}`, held?.input) })) } : type === 'choice' ? { options: options.map((one) => ({ value: one.value, label: one[locale.value] })) } : {}),
        });

        return {
            books: practice.companies,
            spec: {
                title, body, action, said, size: 'xl',
                held: {
                    title: held?.title, kind: held?.kind.key ?? 'arithmetic', reckoning: held?.reckoning, ...whoseIs(held?.for ?? {}), ...(held ? boxesFrom(held.input, asks) : { asks_from: 'last' }),
                    expects: held?.expects.map((one) => (one.at === 'state' ? { at: one.at, ends: one.is } : { at: one.at, is: one.is })),
                },
                fields: [
                    { key: 'title', type: 'text', label: word('title'), hint: word('titleHint'), required: true, wide: true },
                    { key: 'kind', type: 'choice', label: word('kind'), required: true, options: choices.exercise_kinds.filter((one) => one.may_be_set).map((one) => ({ value: one.key, label: one[locale.value] })) },
                    ...asks.map(box),
                    {
                        key: 'expects', type: 'rows', label: word('expects'), hint: word('expectsHint'), required: true, add: word('addPoint'),
                        of: [
                            { key: 'at', type: 'choice', label: word('at'), required: true, options: [...at, ...BESIDE.map((value) => ({ value, label: t(`workforce.academy.exercises.act.places.${value}`) }))] },
                            { key: 'is', type: 'text', label: word('is'), hint: word('isHint'), required: true, when: (row) => !isEnd(row) },
                            { key: 'ends', type: 'choice', label: word('ends'), required: true, options: ENDS.map((value) => ({ value, label: t(`workforce.academy.exercises.act.states.${value}`) })), when: isEnd },
                        ],
                    },
                    { key: 'reckoning', type: 'long', label: word('reckoning'), hint: word('reckoningHint'), required: true },
                    ...(forWhom ? fields : []),
                ],
                send: (typed) => {
                    const { expects, title: question, kind, reckoning, ...rest } = typed;
                    const of = Object.fromEntries(Object.entries(rest).filter(([key]) => !key.startsWith('asks_')));

                    return send({
                        ...whoseOf(of), skill, title: question, kind, reckoning, input: inputFrom(typed, asks, held?.input),
                        expects: (expects ?? []).map((one) => ({ at: one.at, is: one.at === 'state' ? one.ends : one.is })),
                    });
                },
            },
        };
    }

    async function open(skill, held, more) {
        setting.value = await describe(skill, held, more);
    }

    /** First the skill, then the exercise for it. `more` is what the form says and does. */
    const forASkill = (more) => dialog.ask(async () => {
        // The office answers with its skills among what else its library holds.
        const { data: { skills } } = await office.get('/skills');

        return {
            title: word('skillTitle'), body: word('skillBody'), action: word('next'), said: '',
            // What leaves something behind or reaches outside has no answer that could be worked out beforehand.
            fields: [{ key: 'skill', type: 'choice', label: t('workforce.academy.exercises.skill'), required: true, options: skills.filter(({ effect, reach }) => effect === 'none' && reach !== 'public').map((one) => ({ value: one.key, label: (locale.value === 'ar' && one.name_ar) || one.name })) }],
            send: ({ skill }) => open(skill, null, more), after: () => {},
        };
    }, 'exercise');

    const written = () => ({ title: t('workforce.academy.exercises.add'), body: word('setBody'), action: t('workforce.academy.exercises.add'), said: word('set') });
    const add = () => forASkill({ ...written(), send: (body) => office.post('/academy/exercises', body) });
    const change = (one) => open(one.skill.key, one, { title: word('changeTitle'), body: word('setBody'), action: word('change'), said: word('changed'), send: (body) => office.put(`/academy/exercises/${one.id}`, { ...body, lock_version: one.lock_version }) });
    const replace = (one) => open(one.skill.key, one, { ...written(), send: (body) => office.post('/academy/exercises', { ...body, replaces: one.id }) });

    /** @param {'exercises'|'curricula'} where */
    const settle = (where, act, one) => {
        const isCurriculum = where === 'curricula';
        const send = (body) => office.post(`/academy/${where}/${one.id}/act`, { act, confirm: true, lock_version: one.lock_version, ...body });

        // The row it was opened from lies under the window: that names which one.
        const about = asWritten(isCurriculum ? one.title[locale.value] : one.title);

        return dialog.ask(act === 'approve'
            ? { title: isCurriculum ? word('approveCurriculumTitle', { title: asWritten(one.title[locale.value]) }) : word('approveTitle'), about: isCurriculum ? null : about, body: word('approveBody'), action: word('approve'), said: word('approved'), fields: [], send }
            : { title: word('endTitle'), about, body: word('endBody'), action: word('end'), said: word('ended'), danger: true, fields: [{ key: 'why', type: 'text', label: word('endWhy'), required: true, wide: true }], send });
    };

    /** What has to be known: new, changed while it is a draft, or a newer version of what is in use. */
    const curriculum = (one = null, isNewer = false) => dialog.ask(async () => {
        const [{ fields }, papers, exercises, curricula] = await Promise.all([
            whose.load(one?.for), office.get('/academy/materials', { per_page: 100 }), office.get('/academy/exercises', { per_page: 100 }), office.get('/academy/curricula', { per_page: 100 }),
        ]);
        // What is there already is offered with how it stands, though it has ended: so it is told by its name and can be taken out.
        const open = (rows) => rows.filter(({ state }) => state.key !== 'ended');
        const others = (rows, there) => (there ?? []).filter(({ id }) => !open(rows).some((its) => its.id === id));
        const called = (its, name) => (its.state?.key === 'ended' ? [name, its.state[locale.value]].join(t('workforce.academy.list.sep')) : name);
        const picks = (rows, there, name = (its) => its.title) => [...open(rows), ...others(rows, there)].map((its) => ({ value: its.id, label: called(its, name(its)) }));
        const closed = one?.papers_closed_to_you ?? 0;
        const ids = (rows) => (rows ?? []).map(({ id }) => id);

        return {
            title: word('curriculumTitle'), body: word('setBody'), action: t('app.save'), said: word('written'), size: 'lg',
            held: { title_en: one?.title.en, title_en_ar: one?.title.ar, knows: one?.knows.map(({ en, ar }) => ({ en, en_ar: ar })), materials: ids(one?.materials), exercises: ids(one?.exercises), comes_first: ids(one?.comes_first), holds_days: one?.holds_days ?? '', ...whoseIs(one?.for ?? {}) },
            fields: [
                { key: 'title_en', type: 'both', label: word('name'), required: 'either' },
                // For whom it is decides what belongs into it; what it follows and how long its test holds have their usual answer and wait behind one line.
                ...fields,
                { key: 'knows', type: 'rows', label: t('workforce.academy.exercises.knows'), add: word('knowsAdd'), startsEmpty: true, of: [{ key: 'en', type: 'both', label: word('knowsOne'), required: 'either' }] },
                { key: 'materials', type: 'several', label: word('papers'), options: picks(papers.data, one?.materials), hint: closed > 0 ? `${tn('workforce.academy.exercises.papersClosed', closed)}. ${word('closedStay')}` : undefined },
                { key: 'exercises', type: 'several', label: word('exercises'), options: picks(exercises.data, one?.exercises) },
                { key: 'comes_first', type: 'several', label: word('first'), rest: true, options: picks(curricula.data.filter(({ id }) => id !== one?.id), one?.comes_first, (its) => its.title[locale.value]) },
                { key: 'holds_days', type: 'number', label: word('holds'), hint: word('holdsHint'), rest: true },
            ],
            send: ({ title_en: en, title_en_ar: ar, knows, materials, exercises: tasks, comes_first: first, ...rest }) => {
                const body = {
                    ...whoseOf(rest), title_en: en ?? null, title_ar: ar ?? null, knows: (knows ?? []).map((its) => ({ en: its.en ?? null, ar: its.en_ar ?? null })),
                    materials: materials ?? [], exercises: tasks ?? [], comes_first: first ?? [],
                };

                return one && !isNewer ? office.put(`/academy/curricula/${one.id}`, { ...body, lock_version: one.lock_version }) : office.post('/academy/curricula', { ...body, ...(isNewer ? { replaces: one.id } : {}) });
            },
        };
    }, 'curriculum');

    return { dialog, setting, close: () => { setting.value = null; }, add, change, replace, settle, curriculum, forASkill };
}
