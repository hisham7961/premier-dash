/*
 * What can be done with a schedule, on its page as in the list of them: set, take over from a rhythm that would
 * fit, change, pause, resume, turn on, end, and the quiet hours. The server names in `may` which are the reader's.
 */
import { reactive } from 'vue';
import { asWritten, inLocale, saidIn } from '../lib/bilingual.js';
import { hourOf, inBoxes, rhythmOf, scheduleFields, scheduleSays, willBe } from '../lib/workforce/ops.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

/**
 * @param {(answer: object|null) => unknown} after what is read again once something was done
 * @param {() => string|null} zone the clock of the office, by which the form says what will come of it
 */
export function useScheduleActs(after, zone = () => null) {
    const { t, locale } = useI18n();
    const api = useWorkforceApi();
    const dialog = useDialog(after);
    const say = (key, words) => t(`workforce.ops.${key}`, words);
    const called = (schedule) => asWritten(saidIn(schedule.names, locale.value));

    /** What each employee has the skills for, asked for when somebody is chosen. What needs an answer each time cannot come by itself. */
    const kinds = reactive({});
    async function learn(who) {
        if (!who || kinds[who]) return;
        const { data } = await api.get('/methods', { to: who });
        kinds[who] = data.filter(({ fields }) => !(fields ?? []).some((field) => field.is_needed)).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) }));
    }
    const kindsOf = (who) => kinds[String(who ?? '').replace(/^(?=\d)/, 'd')] ?? [];

    /** The form as it is filled in: with another employee other kinds of work are offered. */
    const typed = ({ deployment } = {}) => { if (deployment) learn(`d${deployment}`).catch(() => {}); };

    const add = (held = {}) => dialog.ask(async () => {
        const { data, meta } = await api.get('/schedules/whom');
        const staff = data.map((one) => ({ value: one.id.slice(1), label: asWritten(inLocale(one, 'name', locale.value)), plans: one.plans === true }));

        return {
            title: say('form.addTitle'), body: [say('form.addBody'), !meta.may.includes('give') ? say('form.notToGive') : staff.length === 0 ? say('form.nobodyYet') : null].filter(Boolean).join(' '), action: say('form.add'), said: say('form.added'), size: 'lg',
            fields: scheduleFields({ staff, kindsOf }, t, locale.value), held, send: (body) => api.post('/schedules', scheduleSays(body)),
            says: (values) => willBe(values, { zone: zone(), staff, kindsOf }, t, locale.value),
        };
    }, 'add');

    /** A part of the rhythm that would fit, with its hour open to a change. */
    const take = (part) => dialog.ask({
        title: say('fits.takeTitle', { name: called(part) }), about: rhythmOf(part, t, locale.value), body: say('form.addBody'), action: say('fits.take'), said: say('form.added'),
        fields: scheduleFields({ staff: [], kindsOf }, t, locale.value, { ...part, of_the_terms: true }).filter(({ key }) => key !== 'from_on'), held: inBoxes(part),
        send: ({ on_week: week, on_month: month, at }) => api.post('/schedules', {
            does: part.does, every: part.every, at: hourOf(at), ...(week || month ? { on_day: Number(week || month) } : {}), ...(part.does === 'work' ? { deployment: part.deployment, method: part.method } : {}),
        }),
    }, part.key);

    const change = (schedule) => dialog.ask(async () => {
        if (!schedule.of_the_terms && schedule.who && schedule.does !== 'project') await learn(schedule.who.id);
        const held = inBoxes(schedule);

        return {
            title: say('form.changeTitle', { name: called(schedule) }), about: rhythmOf(schedule, t, locale.value), body: say(schedule.of_the_terms ? 'form.termsBody' : 'form.changeBody'), action: say('form.save'), said: say('form.changed'), size: schedule.of_the_terms ? 'md' : 'lg',
            fields: scheduleFields({ staff: [], kindsOf }, t, locale.value, schedule), held, send: (body) => api.patch(`/schedules/${schedule.id}`, scheduleSays(body, schedule)),
            says: (values) => { const will = willBe(values, { zone: schedule.zone, staff: [], kindsOf, schedule }, t, locale.value); return will === rhythmOf(schedule, t, locale.value) ? null : will; },
        };
    }, `change ${schedule.id}`);

    const DONE = { pause: ['paused', 'pause'], go_on: ['went_on', 'go-on'], turn_on: ['turned_on', 'turn-on'], end: ['ended', 'end'] };
    function act(what, schedule) {
        if (what === 'change') return change(schedule);
        const [said, end] = DONE[what];

        return dialog.ask({
            title: say(`acts.${what}Title`, { name: called(schedule) }), about: rhythmOf(schedule, t, locale.value), body: say(`acts.${what}Body`), action: say(`acts.${what}`), said: say(`acts.${said}`), danger: what === 'end',
            fields: what === 'pause' ? [{ key: 'why', type: 'long', label: say('acts.why'), required: true, wide: true }] : [],
            send: (body) => api.post(`/schedules/${schedule.id}/${end}`, { seen: schedule.seen, ...body }),
        }, `${what} ${schedule.id}`);
    }

    const keepQuiet = (hours) => dialog.ask({
        title: say('form.quietTitle'), body: say('form.quietBody'), action: say('form.save'), said: say('form.quietSaved'), held: hours ?? {},
        fields: ['from', 'until'].map((key) => ({ key, type: 'text', label: say(key === 'from' ? 'form.quietFrom' : 'form.quietUntil'), placeholder: key === 'from' ? '22:00' : '06:00' })),
        send: ({ from, until }) => api.put('/schedules/quiet-hours', { from: from ? hourOf(from) : null, until: until ? hourOf(until) : null }),
    }, 'quiet');

    return { dialog, typed, add, take, act, keepQuiet };
}
