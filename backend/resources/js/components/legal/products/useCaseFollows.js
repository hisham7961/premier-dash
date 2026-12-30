/*
 * What a report of harm or a recall asks for, in the words of a page: the duties approved rules say it began, the letters to
 * authorities about it, and the one of the duties whose day comes first.
 *
 * A letter is opened from here with what is on record already. Writing it, approving it, recording that a person handed it in and what
 * became of it are on the letter's own page.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { useAct } from '../../../composables/useAct.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { said, STATUS_TONES } from '../../../lib/legalDuty.js';
import { nameOf, subjectOf } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const SETTLED = ['compliant', 'not_applicable'];
const isOver = (duty) => SETTLED.includes(duty.compliance_status) || duty.lifecycle_state === 'closed';
const TONES = { approved: 'info', sent: 'info', received: 'info', accepted: 'positive', rejected: 'danger' };

/**
 * @param {() => object|null} record the answer about the report or the recall
 * @param {(payload: object) => Promise} prepare opens a letter, or gives back the one that was not sent yet
 */
export function useCaseFollows(record, prepare) {
    const { t, locale } = useI18n();
    const router = useRouter();
    const { busy, refusals, run } = useAct();
    const here = (key, words) => t(`legal.products.follows.${key}`, words);

    const duties = computed(() => (record()?.duties ?? []).map((duty) => ({
        key: duty.id,
        name: inLocale(duty, 'title', locale.value),
        to: duty.link,
        isOver: isOver(duty),
        dueOn: duty.due_on,
        // How far off the day is matters while the duty is open.
        waits: isOver(duty) ? null : duty.due_on,
        toWhom: here('to', { authority: inLocale(duty, 'authority', locale.value) ?? here('noAuthority'), place: inLocale(duty, 'place', locale.value) }),
        by: duty.due_on ? here('due', { on: formatDate(duty.due_on, locale.value) }) : here('noDay'),
        doubt: inLocale(duty, 'doubt', locale.value),
        how: [duty.form && here('form', { form: duty.form }), duty.channel && here('channel', { channel: duty.channel })].filter(Boolean),
        state: t(`legal.status.${duty.compliance_status}`),
        tone: STATUS_TONES[duty.compliance_status],
    })));
    /** The open duty whose day comes first; one without a day after all that have one. */
    const next = computed(() => duties.value.filter((duty) => !duty.isOver).sort((a, b) => (a.dueOn ?? '9999').localeCompare(b.dueOn ?? '9999'))[0] ?? null);

    const letters = computed(() => (record()?.letters ?? []).map((letter) => ({
        key: letter.id,
        name: subjectOf(letter, locale.value) ?? t('legal.letter.subjectWithheld'),
        to: letter.link,
        about: [
            inOneLine([t(`legal.letter.direction.${letter.direction}`), nameOf(letter.authority, locale.value) ?? here('namesNobody')], locale.value),
            t('legal.shared.since', { on: formatDate(letter.since, locale.value) }),
        ],
        state: said(letter.state_label, locale.value),
        tone: TONES[letter.state] ?? 'neutral',
    })));

    const write = (duty = null) => run(async () => {
        const { data } = await prepare(duty === null ? {} : { duty_id: duty });
        await router.push({ name: 'legal.letter', params: { letter: data.id }, query: { entity: data.legal_entity_id } });
    });
    const note = computed(() => said(record()?.duties_note, locale.value));

    /** What holds nothing yet, for the quiet piece at the foot of the page. */
    const lacks = (mayWrite) => [
        duties.value.length === 0 && { key: 'duties', name: here('duties'), says: note.value },
        letters.value.length === 0 && {
            key: 'letters', name: here('letters'), says: `${here('lettersNone')} ${here('lettersNote')}`, acts: mayWrite ? [{ key: 'letter', label: here('prepare'), do: () => write() }] : [],
        },
    ].filter(Boolean);

    return { duties, next, letters, note, lacks, write, busy, refusals };
}
