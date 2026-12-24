/*
 * The forms of a watchlist and of what stands on it: which boxes they have, what they open with, and the
 * body the server takes. What can be chosen comes with the answer of the page (`meta`), and what a list
 * can be about from the choices of the center.
 */
import { computed } from 'vue';
import { countryOptions } from '../lib/countries.js';
import { inLocale } from '../lib/bilingual.js';
import { optionsFrom } from '../lib/strategy/look.js';
import { said } from '../lib/legalDuty.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyResource } from './useStrategyView.js';

const OF_THE_PROFILE = ['brand', 'category', 'product', 'market'];
/** Those that are nothing without the page they stand on, as the server has them. */
const BY_THEIR_PAGE = ['product', 'price', 'site', 'channel'];

/** @param {() => object|null} meta what the server lets somebody choose from */
export function useWatchForms(meta) {
    const { t, locale } = useI18n();
    const choices = useStrategyResource((ask) => ask('/choices'), { ready: () => meta() !== null });
    /** Somebody outside whom a list can be about is one that was found and is in the book. */
    const parties = useStrategyResource((ask) => ask('/finds', { per_page: 100, sort: 'name', direction: 'asc' }), { ready: () => meta() !== null });

    const word = (key, values) => t(`strategy.look.watch.form.${key}`, values);
    const owners = computed(() => (meta()?.owners ?? []).map(({ id, name }) => ({ value: id, label: name })));
    const languages = computed(() => ['ar', 'en'].map((value) => ({ value, label: t(`strategy.look.languages.${value}`) })));
    const outside = computed(() => [...new Map((parties.data.value?.data ?? []).filter((one) => one.party_id !== null).map((one) => [one.party_id, { value: one.party_id, label: inLocale(one, 'name', locale.value) }])).values()]);

    const listFields = computed(() => [
        { key: 'name', type: 'text', label: word('name'), required: true, wide: true },
        { key: 'about', type: 'choice', label: word('about'), required: true, start: 'company', options: optionsFrom(meta()?.about, locale.value) },
        ...OF_THE_PROFILE.map((kind) => ({
            key: `of_${kind}`, type: 'choice', required: true, label: said(meta()?.about.find(({ code }) => code === kind), locale.value) ?? kind,
            options: (choices.data.value?.data?.[kind] ?? []).map((one) => ({ value: one.value, label: inLocale(one, 'name', locale.value) })),
            when: (values) => values.about === kind,
        })),
        { key: 'party_id', type: 'choice', required: true, label: word('party'), hint: word('partyHint'), options: outside.value, when: (values) => values.about === 'party' },
        { key: 'owner_id', type: 'choice', label: word('owner'), hint: word('ownerHint'), options: owners.value },
        { key: 'priority', type: 'choice', label: word('priority'), required: true, start: 'normal', options: optionsFrom(meta()?.priorities, locale.value) },
        { key: 'tells_from', type: 'choice', label: word('tellsFrom'), required: true, start: 'major', options: optionsFrom(meta()?.tells_from, locale.value) },
        { key: 'threshold', type: 'percent', label: word('threshold'), hint: word('thresholdHint'), required: true, start: '5' },
        { key: 'pages_a_month', type: 'number', label: word('pages'), hint: word('pagesHint') },
        { key: 'languages', type: 'several', label: word('languages'), required: true, start: ['ar', 'en'], options: languages.value },
        { key: 'countries', type: 'several', label: word('countries'), hint: word('countriesHint'), options: countryOptions(locale.value), wide: true },
        { key: 'left_out', type: 'words', label: word('leftOut'), hint: word('leftOutHint'), wide: true },
        { key: 'follows_suggestions', type: 'yes_no', label: word('suggestions'), hint: word('suggestionsHint'), required: true, start: 'no' },
    ]);

    /** What a list holds, as the boxes of its form do. */
    const heldBy = (list) => ({
        ...list, about: list.about.code, [`of_${list.about.code}`]: list.about_key, party_id: list.party?.id ?? null, owner_id: list.owner?.id ?? null, priority: list.priority.code,
        tells_from: list.tells_from.code, threshold: String(Number(list.threshold)), languages: list.languages?.length ? list.languages : ['ar', 'en'],
    });

    const listBody = (body) => ({
        ...Object.fromEntries(Object.entries(body).filter(([key]) => !key.startsWith('of_'))),
        countries: body.countries ?? [], left_out: (body.left_out ?? []).map((one) => one.toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').split('/')[0]),
        ...(OF_THE_PROFILE.includes(body.about) ? { about_key: body[`of_${body.about}`] } : {}),
    });

    /** How it is followed. What it is stays as it was entered: another address is another thing. */
    const howFields = computed(() => [
        { key: 'priority', type: 'choice', label: word('priority'), hint: word('fromTheList'), options: optionsFrom(meta()?.priorities, locale.value) },
        { key: 'threshold', type: 'percent', label: word('threshold'), hint: word('fromTheList') },
        { key: 'asked_hours', type: 'number', label: word('hours'), hint: word('hoursHint') },
        { key: 'owner_id', type: 'choice', label: word('owner'), options: owners.value },
    ]);

    const itemFields = computed(() => [
        { key: 'kind', type: 'choice', label: word('kind'), required: true, options: optionsFrom(meta()?.kinds, locale.value) },
        { key: 'name', type: 'text', label: word('itemName'), required: true },
        { key: 'country', type: 'choice', label: word('country'), required: true, options: countryOptions(locale.value), when: ({ kind }) => kind === 'law' },
        { key: 'address', type: 'text', label: word('address'), hint: word('addressHint'), placeholder: 'https://', required: true, wide: true, when: ({ kind }) => BY_THEIR_PAGE.includes(kind) },
        { key: 'its_address', type: 'text', label: word('address'), hint: word('addressOrWords'), placeholder: 'https://', wide: true, when: ({ kind }) => kind !== '' && kind !== 'law' && kind !== 'word' && !BY_THEIR_PAGE.includes(kind) },
        { key: 'words', type: 'text', label: word('words'), hint: word('wordsHint'), wide: true, when: (values) => values.kind !== '' && values.kind !== 'law' && !BY_THEIR_PAGE.includes(values.kind) && !values.its_address },
        { key: 'only', type: 'text', label: word('only'), hint: word('onlyHint'), wide: true, when: ({ kind }) => kind === 'price' },
        { key: 'language', type: 'choice', label: word('language'), options: languages.value, when: ({ kind }) => kind !== '' && kind !== 'law' },
        ...howFields.value,
    ]);

    const itemBody = ({ its_address: address, ...body }) => (address ? { ...body, address } : body);
    const changeFields = computed(() => [{ key: 'name', type: 'text', label: word('itemName'), required: true, wide: true }, ...howFields.value]);
    const heldByItem = (item) => ({ name: item.name, priority: item.own_priority, threshold: item.own_threshold === null ? null : String(Number(item.own_threshold)), asked_hours: item.asked_hours, owner_id: item.owner?.id ?? null });

    return { listFields, heldBy, listBody, itemFields, itemBody, changeFields, heldByItem };
}
