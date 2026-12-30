/*
 * The form of an option for capital. What it takes is said in one of two ways, with a plan by months that the
 * feasibility engine works out or with an amount and where it is from, or it is left open for now.
 */
import { ACTS, SUBJECTS, newKey } from '../lib/strategy/group.js';
import { BASES, projectFields, projectHeld, projectOf } from '../lib/strategy/project.js';
import { countryOptions } from '../lib/countries.js';
import { inLocale } from '../lib/bilingual.js';
import { evidenceOption, idsOf, useEvidenceField } from './useEvidenceField.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

const isPlan = ({ takes }) => takes === 'plan';
const isAmount = ({ takes }) => takes === 'amount';
const isSaid = (values) => isPlan(values) || isAmount(values);

/** @param {(answer: object) => void} done after something was saved */
export function useCapitalForms(done) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const evidenceField = useEvidenceField();
    const dialog = useDialog(done);
    const word = (key) => t(`strategy.group.form.${key}`);
    const choices = (all, family) => all.map((value) => ({ value, label: t(`strategy.group.${family}.${value}`) }));

    async function make(one) {
        const activities = (await center.get('/profile/choices')).data.activities.map((it) => ({ value: it.value, label: inLocale(it, 'name', locale.value) }));
        const key = newKey();
        const known = (one?.evidence.rows ?? []).map((it) => evidenceOption(it, locale.value));
        // One that was written in words of its own stays in the list, or a change of something else would drop it.
        if (one?.activity && !activities.some(({ value }) => value === one.activity)) activities.push({ value: one.activity, label: inLocale(one.activity_named, 'name', locale.value) });
        const project = projectFields({ t }).map((field) => {
            // Asked for by both ways: the currency, and the month it begins in.
            if (field.key === 'currency') return { ...field, when: isSaid };
            if (field.key === 'starts_on') return { ...field, required: false, label: word('begins'), when: isSaid };

            return { ...field, when: isPlan };
        });

        return {
            title: word(one ? 'changeTitle' : 'newTitle'), action: word(one ? 'save' : 'write'), said: word('saved'), size: 'lg',
            held: one ? {
                ...projectHeld(one.plan), ...one, takes: one.plan ? 'plan' : one.stated ? 'amount' : 'later',
                evidence_ids: known.map(({ value }) => ({ id: value })),
                ...(one.stated ? { currency: one.stated.currency, amount: one.stated.amount, amount_low: one.stated.low, amount_high: one.stated.high, amount_basis: one.stated.basis, amount_source: one.stated.source } : {}),
                starts_on: one.plan?.starts_on ?? (one.begins_in ? `${one.begins_in}-01` : null),
            } : { takes: 'amount' },
            fields: [
                { key: 'title', type: 'text', wide: true, label: word('title'), required: true },
                { key: 'act', type: 'choice', label: word('act'), required: true, options: choices(ACTS, 'acts') },
                { key: 'subject', type: 'choice', label: word('subject'), required: true, options: choices(SUBJECTS, 'subjects') },
                { key: 'because', type: 'long', label: word('because'), required: true },
                { key: 'takes', type: 'choice', wide: true, label: word('takes'), hint: word('takesHint'), required: true, options: choices(['amount', 'plan', 'later'], 'form.ways') },
                { key: 'amount', type: 'number', label: word('amount'), required: true, when: isAmount },
                ...project.filter(({ key }) => ['currency', 'starts_on'].includes(key)),
                { key: 'amount_low', type: 'number', label: word('low'), when: isAmount },
                { key: 'amount_high', type: 'number', label: word('high'), hint: word('highHint'), when: isAmount },
                { key: 'amount_basis', type: 'choice', label: word('basis'), required: true, options: BASES.map((value) => ({ value, label: t(`strategy.parts.project.bases.${value}`) })), when: isAmount },
                { key: 'amount_source', type: 'text', wide: true, label: word('source'), hint: word('sourceHint'), required: true, when: isAmount },
                ...project.filter(({ key }) => !['currency', 'starts_on'].includes(key)),
                // Which law and which work it is of, and what it rests on, may be said later: they wait behind one line.
                { key: 'country', type: 'choice', rest: true, label: word('country'), hint: word('countryHint'), options: countryOptions(locale.value) },
                { key: 'activity', type: 'choice', rest: true, label: word('activity'), options: activities },
                { ...evidenceField(known), rest: true },
            ],
            send: (body) => {
                const said = {
                    title: body.title, language: one?.language ?? locale.value, act: body.act, subject: body.subject, because: body.because,
                    country: body.country ?? null, activity: body.activity ?? null, evidence_ids: idsOf(body.evidence_ids),
                    ...(isPlan(body) ? { plan: projectOf(body, one?.plan) } : {}),
                    ...(isAmount(body) ? {
                        amount: body.amount, currency: body.currency?.toUpperCase(), amount_basis: body.amount_basis, amount_source: body.amount_source,
                        amount_low: body.amount_low ?? null, amount_high: body.amount_high ?? null, starts_on: body.starts_on?.slice(0, 7) ?? null,
                    } : {}),
                };

                return one ? center.put(`/capital-options/${one.id}`, { ...said, version: one.version }) : center.post('/capital-options', { ...said, request_key: key });
            },
        };
    }

    return { dialog, write: (one = null) => dialog.ask(() => make(one)) };
}
