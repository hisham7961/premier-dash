/*
 * What is asked before something about a competitor is written down by hand: who they are, what they
 * offer, what it costs, what was seen. Every form of the pages about competitors is here once.
 */
import { computed } from 'vue';
import { countryOptions } from '../lib/countries.js';
import { SIGHTINGS } from '../lib/strategy/rivals.js';
import { toApiDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

export function useRivalForms() {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`strategy.rivals.forms.${key}`, values);
    const named = (family, keys) => keys.map((value) => ({ value, label: t(`strategy.rivals.words.${family}.${value}`) }));
    const today = () => toApiDate(new Date());
    const hint = (key) => ({ hint: word(`hints.${key}`) });
    const box = (key, type, more = {}) => ({ key, type, label: word(key), ...more });
    const seenOn = (key) => box('seen_on', 'date', { required: true, start: today(), ...hint(key) });

    /** For a filter: everything first, then each. */
    const choices = (family, keys) => [{ value: '', label: t('strategy.rivals.all') }, ...named(family, keys)];

    const rival = computed(() => [
        box('name', 'both', { required: 'english' }),
        box('address', 'text', { placeholder: 'https://', wide: true, ...hint('address') }),
        box('markets', 'several', { options: countryOptions(locale.value) }),
        box('kind', 'choice', { options: named('kinds', ['direct', 'indirect', 'aspirational']), ...hint('kind') }),
        box('because', 'long', { required: true, when: ({ kind }) => Boolean(kind), label: word('kindBecause') }),
        box('scope', 'text', { wide: true, ...hint('scope') }),
    ]);
    const kind = computed(() => [
        box('kind', 'choice', { options: named('kinds', ['direct', 'indirect', 'aspirational']), ...hint('kind') }),
        box('because', 'long', { required: true, when: ({ kind: one }) => Boolean(one), label: word('kindBecause') }),
    ]);
    const terms = computed(() => [
        box('tax', 'choice', { required: true, options: named('tax', ['included', 'excluded', 'unknown']), ...hint('tax') }),
        box('shipping', 'choice', { required: true, options: named('shipping', ['included', 'extra', 'unknown']) }),
        box('scope', 'long', hint('scope')),
    ]);
    const page = computed(() => [
        box('address', 'text', { required: true, wide: true, placeholder: 'https://', ...hint('page') }),
        box('kind', 'choice', { label: word('pageKind'), required: true, options: named('page_kinds', ['site', 'catalogue', 'product', 'plans', 'offers', 'news', 'app', 'channel']) }),
    ]);
    const item = computed(() => [
        seenOn('seenOn'),
        box('kind', 'choice', { label: word('itemKind'), required: true, start: 'product', options: named('item_kinds', ['product', 'service', 'plan', 'app']) }),
        box('name', 'both', { required: 'either', label: word('itemName') }),
        box('brand', 'text'),
        box('category', 'text'),
        box('size', 'text', hint('size')),
        box('period', 'choice', { options: named('periods', ['once', 'day', 'week', 'month', 'quarter', 'year']), when: ({ kind: one }) => one !== 'product' }),
        box('gtin', 'code', hint('gtin')),
        box('features', 'words'),
        box('limits', 'words', hint('limits')),
        box('address', 'text', { label: word('where'), wide: true, placeholder: 'https://' }),
    ]);
    const price = computed(() => [
        seenOn('seenOn'),
        box('kind', 'choice', { label: word('priceKind'), required: true, start: 'list', options: named('price_kinds', ['list', 'offer', 'from', 'to']) }),
        box('amount', 'money', { currency: 'currency', required: true }),
        box('place', 'choice', { options: countryOptions(locale.value), ...hint('place') }),
        box('seller', 'text', hint('seller')),
        box('tax', 'choice', { options: named('tax', ['included', 'excluded', 'unknown']) }),
        box('shipping', 'choice', { options: named('shipping', ['included', 'extra', 'unknown']) }),
        box('valid_from', 'date', { when: ({ kind: one }) => one === 'offer' }),
        box('valid_until', 'date', { when: ({ kind: one }) => one === 'offer' }),
        box('address', 'text', { label: word('where'), wide: true, placeholder: 'https://' }),
    ]);
    const groups = Object.entries(SIGHTINGS);
    const sighting = computed(() => [
        seenOn('seenOn'),
        box('kind', 'choice', { label: word('sightingKind'), required: true, options: groups.flatMap(([, kinds]) => named('sightings', kinds)) }),
        box('value', 'long', { required: true, when: ({ kind: one }) => one !== 'availability', ...hint('value') }),
        { ...box('availability', 'choice', { required: true, options: named('availability', ['in_stock', 'in_store_only', 'limited', 'out_of_stock', 'discontinued', 'pre_order', 'back_order', 'made_to_order', 'reserved']) }), when: ({ kind: one }) => one === 'availability' },
        box('topic', 'choice', { required: true, options: named('topics', ['revenue', 'profit', 'cost', 'stock', 'marketing_spend', 'customers', 'market_share', 'employees', 'plans']), when: ({ kind: one }) => one === 'claim', ...hint('topic') }),
        box('number', 'number', { when: ({ kind: one }) => one === 'rating', label: word('rating') }),
        box('sample', 'number', { when: ({ kind: one }) => one === 'rating', ...hint('sample') }),
        box('place', 'choice', { options: countryOptions(locale.value), when: ({ kind: one }) => ['place', 'expansion', 'distribution'].includes(one) }),
        box('address', 'text', { label: word('where'), wide: true, placeholder: 'https://', required: true, when: ({ kind: one }) => one === 'claim', ...hint('claimWhere') }),
        { ...box('page', 'text', { label: word('where'), wide: true, placeholder: 'https://' }), when: ({ kind: one }) => one !== 'claim' },
    ]);

    return {
        named, choices, today, fields: { rival, kind, terms, page, item, price, sighting },
        /** What was typed in the shape the server takes. */
        itemBody: ({ gtin, ...body }) => ({ ...body, ...(body.name ? {} : { name: body.name_ar }), ...(gtin ? { identifiers: { gtin } } : {}) }),
        sightingBody: ({ availability, page: at, ...body }) => ({ ...body, ...(availability ? { value: availability } : {}), ...(at ? { address: at } : {}), ...(body.kind === 'rating' ? { unit: '5' } : {}) }),
    };
}
