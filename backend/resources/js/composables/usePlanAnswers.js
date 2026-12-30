/*
 * What can be done with the version of a plan that is on the screen, and what a yes to it does: the targets it makes easier and the goals it
 * measures otherwise are asked of the server and told before the answer, and the yes goes to exactly what was read.
 */
import { computed } from 'vue';
import { amountOf, goalIn, planAt } from '../lib/strategy/plans.js';
import { asWritten } from '../lib/bilingual.js';
import { formatDate, formatList } from '../lib/format.js';
import { isolateFigures } from '../components/figureText.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyApi, useStrategyResource } from './useStrategyView.js';

/** `props.plan` is the plan as the server told it, `again` reads it once more. */
export function usePlanAnswers(props, again) {
    const { t, locale } = useI18n();
    const auth = useAuthStore();
    const center = useStrategyApi();
    const router = useRouter();
    const word = (key, values) => t(`strategy.plans.top.${key}`, values);
    const version = computed(() => props.plan.version);
    const isOver = computed(() => ['ended', 'replaced'].includes(props.plan.state.value));

    /** Against what is in force, for whoever reads a version that would take its place. */
    const isBeside = computed(() => ['draft', 'waiting'].includes(version.value.state.value) && props.plan.version_in_force !== null);
    const difference = useStrategyResource((ask) => ask(`/plans/${props.plan.id}/difference`, { from: props.plan.version_in_force, to: version.value.version }), { ready: () => isBeside.value, also: () => [props.plan.id, version.value.version, version.value.revision] });
    const easier = computed(() => (isBeside.value ? difference.data.value?.data.easier_targets ?? [] : []));

    /** Goals under the same name that are not the same goal any more: another figure, another start, the other direction. */
    const otherwise = computed(() => (isBeside.value ? difference.data.value?.data.measured_otherwise ?? [] : []));
    const named = (all) => formatList(all.map(({ name }) => asWritten(name)), locale.value);
    /** What a yes does, with what it does to the goals told first. */
    const effectOf = () => [
        easier.value.length > 0 ? word('approveEasier', { names: named(easier.value) }) : word('approveBody'),
        otherwise.value.length > 0 ? word('approveOtherwise', { names: named(otherwise.value) }) : null,
    ].filter(Boolean).join(' ');

    /** `12000 2027-06-30`, as the server compares two targets, in the words of the page. */
    const goalOf = (key, told) => { const [amount, day] = told.split(' '); return word('goal', { amount: isolateFigures(amountOf(amount, goalIn(version.value, key), locale.value)), day: formatDate(day, locale.value) }); };

    const acts = computed(() => {
        const [now, may] = [version.value, version.value.may];
        const mayPrepare = auth.can('strategy.prepare');
        const hasDraft = props.plan.versions.some(({ state }) => state.value === 'draft');

        return [
            may.answer && now.digest && (!may.is_among_its_writers || auth.isOwner) ? { key: 'approve', label: word('approve'), main: true, title: word('approveTitle', { name: now.name }), body: effectOf(), said: word('approved') } : null,
            may.answer ? { key: 'refuse', label: word('refuse'), danger: true, reason: true, said: word('refused') } : null,
            may.withdraw ? { key: 'withdraw', label: word('withdraw'), body: word('withdrawBody'), said: word('withdrawn') } : null,
            may.write ? { key: 'submit', label: word('submit'), main: true, body: word('submitBody'), said: word('submitted') } : null,
            mayPrepare && !isOver.value && !hasDraft && !may.write ? { key: 'draft', label: word('draft'), body: word('draftBody'), said: word('drafted') } : null,
            may.write ? { key: 'leave', label: word('leave'), danger: true, body: word('leaveBody'), said: word('left') } : null,
            auth.can('strategy.approve') && !isOver.value ? { key: 'end', label: word('end'), danger: true, body: word('endBody'), reason: true, said: word('ended') } : null,
        ].filter(Boolean);
    });

    function act(key, { reason } = {}) {
        const [plan, now] = [`/plans/${props.plan.id}`, version.value];
        const at = `${plan}/versions/${now.version}`;

        return {
            approve: () => center.post(`${at}/approve`, { digest: now.digest }),
            refuse: () => center.post(`${at}/refuse`, { digest: now.digest, note: reason }),
            withdraw: () => center.post(`${at}/withdraw`),
            submit: () => center.post(`${at}/submit`, { revision: now.revision }),
            draft: () => center.post(`${plan}/versions`, { on_version: now.version }),
            leave: () => center.post(`${at}/leave`),
            end: () => center.post(`${plan}/end`, { because: reason }),
        }[key]();
    }

    /** What was just written or approved is what stands on the screen next. */
    function done(answer) {
        const shown = answer?.data?.version?.version;
        if (shown && shown !== version.value.version) router.replace(planAt(props.plan.id, { version: shown }));
        else again();
    }

    /** Whether this reader can answer it, take it back or hand it in. */
    const isMine = computed(() => acts.value.some(({ key }) => ['approve', 'refuse', 'withdraw', 'submit'].includes(key)));

    return { version, acts, act, done, easier, otherwise, goalOf, isMine, isAmongWriters: computed(() => version.value.may.answer && version.value.may.is_among_its_writers && !auth.isOwner), mayApprove: computed(() => auth.can('strategy.approve')) };
}
