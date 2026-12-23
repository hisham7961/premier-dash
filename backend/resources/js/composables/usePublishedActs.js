/*
 * What may be done to something an authority published and somebody described here: one version of a
 * form (`forms`) or of a taxonomy (`taxonomies`). Each is a description of the form that asks for it.
 *
 * It is written as a draft, approved whole and then left alone: what the authority changes is
 * described as another version beside it.
 */
import { useRouter } from 'vue-router';
import { filingConnections, filingForms, taxonomies } from '../api/endpoints.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';

const API = { forms: filingForms, taxonomies };

/**
 * @param {'forms'|'taxonomies'} kind
 * @param {() => object|null} one the version being read, on its own page
 */
export function usePublishedActs(kind, one = () => null) {
    const { t, locale } = useI18n();
    const router = useRouter();
    const api = API[kind];
    const word = (key) => t(`legal.filing.${kind}.${key}`);
    const page = (id) => (kind === 'forms' ? { name: 'legal.filing.form', params: { form: id } } : { name: 'legal.filing.taxonomy', params: { taxonomy: id } });
    const open = ({ data }) => router.push(page(data.id));

    const version = () => ({ key: 'version', type: 'text', label: t('legal.filing.published.version'), hint: t('legal.filing.published.versionHint'), required: true });
    const about = () => [
        { key: 'title', type: 'both', label: t('legal.filing.published.title'), required: true },
        { key: 'published_at', type: 'text', label: t('legal.filing.published.at'), hint: t('legal.filing.published.atHint'), required: true, wide: true },
        ...(kind === 'taxonomies' ? [{ key: 'entry_point', type: 'text', label: t('legal.filing.taxonomies.entry'), hint: t('legal.filing.taxonomies.entryHint'), required: true, wide: true }] : []),
        { key: 'effective_from', type: 'date', label: t('legal.filing.published.from'), hint: t('legal.filing.published.fromHint'), required: true },
        { key: 'effective_to', type: 'date', label: t('legal.filing.published.to') },
    ];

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
                    { key: 'code', type: 'text', label: t('legal.filing.published.code'), hint: word('codeHint'), required: true },
                    version(),
                    ...about(),
                    // Asked once. It is part of what a version is and never changes.
                    { key: 'test_only', type: 'yes_no', wide: true, label: t('legal.filing.published.isInvented'), hint: t('legal.filing.published.isInventedHint'), start: 'no', required: true },
                ],
                send: ({ authority_id: authority, ...body }) => api.describe({ ...body, authority_id: Number(authority) }),
                after: open,
            };
        },

        /** What the authority changed, beside the version it changed. A form keeps its fields to start from, and what follows an invented version is invented. */
        another() {
            const before = one();

            return {
                title: t('legal.filing.published.another'),
                action: t('legal.filing.published.another'),
                body: word('anotherBody'),
                size: 'lg',
                fields: [version(), ...about()],
                held: { title: before.title, title_ar: before.title_ar },
                send: (body) => api.describe({
                    ...body, authority_id: before.authority_id, code: before.code,
                    ...(before.test_only ? { test_only: true } : {}),
                    ...(kind === 'forms' ? { fields: before.fields } : {}),
                }),
                after: open,
            };
        },

        change: () => ({
            title: t('legal.filing.published.change'),
            size: 'lg',
            fields: about(),
            held: one(),
            send: (body) => api.change(one().id, body),
        }),

        ask: () => ({
            title: t('legal.filing.published.ask'),
            action: t('legal.filing.published.ask'),
            body: t('legal.filing.published.askBody'),
            said: t('legal.filing.signing.askedSaid'),
            send: () => api.askApproval(one().id),
        }),

        withdraw: () => ({
            title: t('legal.filing.published.withdraw'),
            action: t('legal.filing.published.withdraw'),
            body: t('legal.filing.published.withdrawBody'),
            danger: true,
            said: t('legal.filing.published.withdrawn'),
            send: () => api.retire(one().id),
        }),

        discard: () => ({
            title: t('legal.filing.published.discard'),
            action: t('legal.filing.published.discard'),
            body: t('legal.filing.published.discardBody'),
            danger: true,
            said: t('legal.filing.published.discarded'),
            send: () => api.discard(one().id),
            after: () => router.push({ name: `legal.filing.${kind}` }),
        }),
    };
}
