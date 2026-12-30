/*
 * What may be done to something an authority published and somebody described here: one version of a
 * form (`forms`), of the layout its file has (`layouts`) or of a taxonomy (`taxonomies`). Each is a
 * description of the form that asks for it.
 *
 * It is written as a draft, approved whole and then left alone: what the authority changes is
 * described as another version beside it.
 */
import { useRouter } from 'vue-router';
import { filingConnections, filingForms, filingLayouts, taxonomies } from '../api/endpoints.js';
import { inLocale } from '../lib/bilingual.js';
import { versionName } from '../lib/filings.js';
import { carriedTo, KINDS } from '../lib/formLayout.js';
import { useI18n } from '../i18n/index.js';

const API = { forms: filingForms, layouts: filingLayouts, taxonomies };
const PAGES = { forms: ['legal.filing.form', 'form'], layouts: ['legal.filing.layout', 'layout'], taxonomies: ['legal.filing.taxonomy', 'taxonomy'] };

/**
 * @param {'forms'|'layouts'|'taxonomies'} kind
 * @param {() => object|null} one the version being read, on its own page
 */
export function usePublishedActs(kind, one = () => null) {
    const { t, locale } = useI18n();
    const router = useRouter();
    const api = API[kind];
    const word = (key) => t(`legal.filing.${kind}.${key}`);
    const page = (id) => ({ name: PAGES[kind][0], params: { [PAGES[kind][1]]: id } });
    const open = ({ data }) => router.push(page(data.id));

    const code = () => ({ key: 'code', type: 'text', label: t('legal.filing.published.code'), hint: word('codeHint'), required: true });
    const version = () => ({ key: 'version', type: 'text', label: t('legal.filing.published.version'), hint: t('legal.filing.published.versionHint'), required: true });
    // Asked once. It is part of what a version is and never changes.
    const invented = () => ({ key: 'test_only', type: 'yes_no', wide: true, label: t('legal.filing.published.isInvented'), hint: t('legal.filing.published.isInventedHint'), start: 'no', required: true });
    const about = () => [
        { key: 'title', type: 'both', label: t('legal.filing.published.title'), required: true },
        { key: 'published_at', type: 'text', label: t('legal.filing.published.at'), hint: t('legal.filing.published.atHint'), required: true, wide: true },
        ...(kind === 'taxonomies' ? [{ key: 'entry_point', type: 'text', label: t('legal.filing.taxonomies.entry'), hint: t('legal.filing.taxonomies.entryHint'), required: true, wide: true }] : []),
        { key: 'effective_from', type: 'date', label: t('legal.filing.published.from'), hint: t('legal.filing.published.fromHint'), required: true },
        { key: 'effective_to', type: 'date', label: t('legal.filing.published.to') },
    ];

    /** Which version it is done to, under the name of the act. */
    const its = () => versionName(one(), { t, locale: locale.value });

    /** What another version of the one at hand has in common with it, and what of it is kept to start from. */
    const next = (before, fields, send, held = {}) => ({
        title: t('legal.filing.published.another'),
        about: its(),
        action: t('legal.filing.published.another'),
        body: word('anotherBody'),
        size: 'lg',
        fields,
        held: { title: before.title, title_ar: before.title_ar, ...held },
        // What follows an invented version is invented.
        send: (body) => send({ ...body, code: before.code, ...(before.test_only ? { test_only: true } : {}) }),
        after: open,
    });

    return {
        page,

        /** Of any authority on record. Fetched when somebody asks for the form, and not before. */
        async describe() {
            const { data } = await filingConnections.list();
            const authorities = new Map(data.map((row) => [row.authority_id, [inLocale(row, 'authority', locale.value), inLocale(row, 'jurisdiction', locale.value)].filter(Boolean)]));

            if (authorities.size === 0) {
                const why = t('legal.filing.published.noAuthority');
                throw Object.assign(new Error(why), { status: 422, payload: { details: [{ en: why, ar: why }] } });
            }

            return {
                title: word('describe'),
                action: word('describe'),
                body: word('describeBody'),
                size: 'lg',
                fields: [
                    { key: 'authority_id', type: 'choice', label: t('legal.filing.authority'), required: true, wide: true, options: [...authorities].map(([value, names]) => ({ value, label: names.join(locale.value === 'ar' ? '، ' : ', ') })) },
                    code(), version(), ...about(), invented(),
                ],
                send: ({ authority_id: authority, ...body }) => api.describe({ ...body, authority_id: Number(authority) }),
                after: open,
            };
        },

        /** A layout is of one version of a form, which says whose it is and, where it is invented, that this is. */
        describeFor: (form) => ({
            title: word('describe'),
            action: word('describe'),
            body: word('describeBody'),
            size: 'lg',
            fields: [
                { key: 'kind', type: 'choice', label: word('kind'), required: true, wide: true, options: KINDS.map((value) => ({ value, label: t(`legal.filing.layouts.kinds.${value}`) })) },
                code(), version(), ...about(), ...(form.test_only ? [] : [invented()]),
            ],
            held: { effective_from: form.effective_from, effective_to: form.effective_to },
            send: (body) => api.describe({ ...body, form_definition_id: form.id }),
            after: open,
        }),

        /** What the authority changed, beside the version it changed. A form keeps its fields to start from, and a layout its places. */
        async another() {
            const before = one();
            if (kind !== 'layouts') return next(before, [version(), ...about()], (body) => api.describe({ ...body, authority_id: before.authority_id, ...(kind === 'forms' ? { fields: before.fields } : {}) }));

            // It may be for another version of the form it was of.
            const { data: forms } = await filingForms.list();
            const its = forms.find(({ id }) => id === before.form_definition_id);
            const versions = forms.filter((form) => form.authority_id === its?.authority_id && form.code === its.code && form.status !== 'retired');
            const isOffered = versions.some(({ id }) => id === before.form_definition_id);

            return next(before, [
                ...(versions.length > (isOffered ? 1 : 0) ? [{ key: 'form_definition_id', type: 'choice', label: word('form'), required: true, wide: true, options: versions.map((form) => ({ value: form.id, label: versionName(form, { t, locale: locale.value }) })) }] : []),
                version(), ...about(),
            ], async ({ form_definition_id: chosen, ...body }) => {
                const form = Number(chosen ?? before.form_definition_id);
                const fields = form === before.form_definition_id ? before.fields : (await filingForms.one(form)).data.fields;

                return api.describe({ ...body, form_definition_id: form, kind: before.kind, settings: before.settings, places: carriedTo(before.places, fields) });
            }, isOffered ? { form_definition_id: before.form_definition_id } : {});
        },

        change: () => ({
            title: t('legal.filing.published.change'),
            about: its(),
            size: 'lg',
            fields: about(),
            held: one(),
            send: (body) => api.change(one().id, body),
        }),

        ask: () => ({
            title: t('legal.filing.published.ask'),
            about: its(),
            action: t('legal.filing.published.ask'),
            body: t('legal.filing.published.askBody'),
            said: t('legal.filing.signing.askedSaid'),
            send: () => api.askApproval(one().id),
        }),

        withdraw: () => ({
            title: t('legal.filing.published.withdraw'),
            about: its(),
            action: t('legal.filing.published.withdraw'),
            body: t('legal.filing.published.withdrawBody'),
            danger: true,
            said: t('legal.filing.published.withdrawn'),
            send: () => api.retire(one().id),
        }),

        discard: () => ({
            title: t('legal.filing.published.discard'),
            about: its(),
            action: t('legal.filing.published.discard'),
            body: t('legal.filing.published.discardBody'),
            danger: true,
            said: t('legal.filing.published.discarded'),
            send: () => api.discard(one().id),
            // A layout has no list of its own: it stands on the page of its form.
            after: () => router.push(kind === 'layouts' ? { name: 'legal.filing.form', params: { form: one().form_definition_id } } : { name: `legal.filing.${kind}` }),
        }),
    };
}
