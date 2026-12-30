/*
 * The forms about markets: a market, something known of one, a gap, a possible partner, a point about one,
 * what is left of a price, and the paper on going in. What they offer comes from `GET markets/choices`,
 * asked for once by the page (`useMarketChoices`).
 */
import { computed } from 'vue';
import { countryOptions } from '../lib/countries.js';
import { evidenceOption } from './useEvidenceField.js';
import { inLocale } from '../lib/bilingual.js';
import { labelOf, optionsFrom } from '../lib/strategy/markets.js';
import { projectFields, projectHeld, projectOf } from '../lib/strategy/project.js';
import { toApiDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi, useStrategyResource } from './useStrategyView.js';

const PLACES = ['country', 'area'];
const PLANNED = ['lines', 'currency', 'starts_on', 'months', 'rates_on'];
const ofThePlan = (key) => PLANNED.includes(key) || /^(?:best|worst|rate)_/.test(key);

/** Every list with its names, the offers and the markets of the company. */
export function useMarketChoices() {
    const { locale } = useI18n();
    const resource = useStrategyResource((ask) => ask('/markets/choices'));
    const all = computed(() => resource.data.value?.data ?? {});
    const named = (list) => (list ?? []).map((one) => ({ value: one.key ?? one.id, label: inLocale(one, 'name', locale.value) }));

    return {
        resource, all,
        options: (list, only = null) => optionsFrom(all.value[list], locale.value, only),
        offers: computed(() => named(all.value.offers)),
        markets: computed(() => named(all.value.markets)),
        /** The name of an offer by its key, or null where the profile no longer has it. */
        offerName: (key) => named(all.value.offers).find(({ value }) => value === key)?.label ?? null,
        partName: (list, value) => labelOf((all.value[list] ?? []).find((one) => one.value === value), locale.value),
    };
}

export function useMarketForms(choices) {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const word = (key, values) => t(`strategy.markets.form.${key}`, values);
    const today = () => toApiDate(new Date());

    const paper = (more = {}) => ({
        key: 'evidence_id', type: 'pick', label: word('paper'), hint: word('paperHint'), wide: true,
        search: async (words) => (await center.get('/market-papers', { words })).data.map((one) => evidenceOption(one, locale.value)), ...more,
    });
    const offerField = (more = {}) => ({ key: 'offer_key', type: 'choice', label: word('offer'), options: choices.offers.value, ...more });

    /* A market */
    const whoBuys = () => [
        { key: 'buyers', type: 'choice', label: word('buyers'), options: choices.options('buyers') },
        { key: 'models', type: 'several', label: word('models'), options: choices.options('models') },
        { key: 'offer_keys', type: 'several', label: word('offers'), hint: word('offersHint'), options: choices.offers.value },
    ];
    const parts = async () => (await center.get('/markets/places')).data.parts;
    const nameMarket = (send) => async () => {
        const places = await parts();
        const isOf = (...kinds) => ({ kind }) => kinds.includes(kind);

        return {
            title: word('nameMarket'), size: 'lg', action: word('nameMarketDo'), said: word('nameMarketDone'), send,
            fields: [
                { key: 'kind', type: 'choice', label: word('kind'), required: true, start: 'country', options: choices.options('kinds') },
                { key: 'country', type: 'choice', label: word('country'), required: true, options: countryOptions(locale.value), when: isOf(...PLACES) },
                {
                    key: 'jurisdiction_id', type: 'choice', label: word('part'), hint: places.length === 0 ? word('noParts') : word('partHint'), required: true, when: isOf('area'),
                    options: ({ country }) => places.filter((one) => one.country === country).map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) })),
                },
                { key: 'countries', type: 'several', label: word('countries'), options: countryOptions(locale.value), when: isOf('online') },
                { key: 'name', type: 'both', label: word('name'), required: 'either', when: isOf('segment', 'niche', 'online') },
                { key: 'about', type: 'long', label: word('about'), hint: word('aboutHint'), required: true, when: isOf('segment', 'niche') },
                { key: 'parent_id', type: 'choice', label: word('parent'), options: choices.markets.value, when: isOf('area', 'segment', 'niche') },
                ...whoBuys(),
            ],
        };
    };
    const changeMarket = (market, send) => ({
        title: word('changeMarket'), action: t('app.save'), said: word('changeMarketDone'), send,
        held: { ...market, buyers: market.buyers?.value ?? null, models: market.models.map(({ value }) => value) },
        fields: [{ key: 'about', type: 'long', label: word('about'), hint: word('aboutHint') }, ...whoBuys()],
    });

    /* Something known of a market */
    const isMoney = (measure) => choices.all.value.measures?.find(({ value }) => value === measure)?.unit === 'money';
    const needsSource = ({ basis }) => ['quoted', 'observed'].includes(basis);
    const isSize = ({ as, measure }) => as === 'number' && measure === 'market_size';
    const timeOfIt = (more) => [{ key: 'about_from', type: 'date', label: word('aboutFrom'), hint: word('aboutFromHint'), rest: false, ...more }, { key: 'about_to', type: 'date', label: word('aboutTo'), rest: false, ...more }];
    const enterFact = (send, { fact = null, currency = null, topic = null } = {}) => ({
        title: word(fact ? 'replaceFact' : 'enterFact'), body: fact ? word('replaceFactBody') : word('enterFactBody'), size: 'lg', action: word('enterFactDo'), said: word('enterFactDone'),
        held: fact ? { ...fact, as: fact.measure ? 'number' : 'words', measure: fact.measure?.value, topic: fact.topic.value, basis: fact.basis.value, nature: fact.nature?.value, seen_on: today() } : { topic },
        fields: [
            { key: 'as', type: 'choice', label: word('as'), required: true, start: topic ? 'words' : 'number', options: ['number', 'words'].map((value) => ({ value, label: word(`asIs.${value}`) })) },
            { key: 'measure', type: 'choice', label: word('measure'), required: true, options: choices.options('measures'), when: ({ as }) => as === 'number' },
            { key: 'value', type: 'number', label: word('value'), required: true, when: ({ as }) => as === 'number' },
            { key: 'value_to', type: 'number', label: word('valueTo'), hint: word('valueToHint'), when: ({ as }) => as === 'number' },
            { key: 'currency', type: 'text', label: word('currency'), hint: word('currencyHint'), required: true, start: currency ?? '', when: ({ as, measure }) => as === 'number' && isMoney(measure) },
            { key: 'definition', type: 'text', wide: true, label: word('definition'), hint: word('definitionHint'), when: ({ as }) => as === 'number' },
            { key: 'topic', type: 'choice', label: word('topic'), required: true, options: choices.options('topics'), when: ({ as }) => as === 'words' },
            { key: 'names', type: 'words', label: word('names'), hint: word('namesHint'), wide: true, when: ({ as }) => as === 'words' },
            { key: 'text', type: 'long', label: word('text'), when: ({ as }) => as === 'words' },
            offerField({ hint: word('offerHint'), when: ({ as, measure }) => as === 'words' || measure === 'price_level' }),
            { key: 'basis', type: 'choice', label: word('basis'), hint: word('basisHint'), required: true, options: choices.options('bases') },
            { ...paper(), required: true, when: ({ basis }) => basis === 'verified' },
            { key: 'source_name', type: 'text', label: word('source'), required: true, when: needsSource },
            // The size of a market is nothing without its year. Of anything else the time may be left out, and waits with the rest.
            ...timeOfIt({ when: isSize }),
            { key: 'seen_on', type: 'date', label: word('seenOn'), required: true, rest: true, start: today() },
            { key: 'address', type: 'text', label: word('address'), hint: word('addressHint'), when: needsSource },
            ...timeOfIt({ rest: true, when: (values) => !isSize(values) }),
        ],
        send: ({ as, evidence_id: evidence, ...body }) => send({ ...body, ...(body.currency ? { currency: body.currency.toUpperCase() } : {}), ...(evidence ? { evidence_id: Number(evidence) } : {}), ...(fact ? { instead_of: fact.id } : {}) }),
    });

    /* What is left of a price */
    const basisField = (required = true) => ({ key: 'basis', type: 'choice', label: word('basis'), required, options: choices.options('bases', ['verified', 'quoted', 'observed', 'assumed']) });
    const tryPrices = (offer, currency, send, after) => ({
        title: word('tryPrices', { offer: inLocale(offer, 'name', locale.value) }), body: word('tryPricesBody'), size: 'lg', action: word('tryPricesDo'), after, send: (body) => send({ ...body, offer_key: offer.key, ...(body.prices ? {} : { currency: undefined }) }),
        fields: [
            {
                key: 'costs', type: 'rows', label: word('costs'), add: word('addCost'), required: true,
                of: [
                    { key: 'name', type: 'text', label: word('costName'), required: true },
                    { key: 'amount', type: 'number', label: word('amount'), required: true },
                    { key: 'currency', type: 'text', label: word('currency'), required: true, start: currency ?? '' },
                    basisField(),
                    { key: 'source', type: 'text', label: word('source'), required: true, when: ({ basis }) => basis && basis !== 'assumed' },
                ],
            },
            { key: 'prices', type: 'words', label: word('prices'), hint: word('pricesHint') },
            { key: 'currency', type: 'text', label: word('pricesCurrency'), start: currency ?? '', required: true, when: ({ prices }) => prices?.length > 0 },
        ],
    });

    /* A gap */
    const enterGap = (send, held = {}) => ({
        title: word('enterGap'), body: word('enterGapBody'), size: 'lg', action: word('enterGapDo'), said: word('enterGapDone'), send, held,
        fields: [
            { key: 'kind', type: 'choice', label: word('gapKind'), required: true, options: choices.options('gap_kinds', choices.all.value.gap_kinds_by_hand) },
            { key: 'subject', type: 'both', label: word('gapSubject'), required: 'english' },
            { key: 'market_id', type: 'choice', label: word('market'), options: choices.markets.value },
            offerField(),
            { key: 'asked', type: 'long', label: word('asked'), hint: word('askedHint'), required: true },
            { key: 'offered', type: 'long', label: word('offered') },
            { key: 'could', type: 'long', label: word('could') },
            { key: 'against', type: 'long', label: word('against'), hint: word('againstHint') },
        ],
    });

    /* A possible partner */
    const namePartner = (send) => ({
        title: word('namePartner'), body: word('namePartnerBody'), action: word('namePartnerDo'), said: word('namePartnerDone'), send,
        fields: [
            { key: 'name', type: 'both', label: word('partnerName'), required: 'english' },
            { key: 'role', type: 'choice', label: word('role'), required: true, options: choices.options('roles') },
            { key: 'markets', type: 'several', label: word('worksIn'), options: countryOptions(locale.value) },
            { key: 'why', type: 'text', wide: true, label: word('why'), required: true },
            { key: 'address', type: 'text', label: word('site'), hint: word('addressHint'), rest: true },
        ],
    });
    const describePartner = (party, send) => ({
        title: word('describePartner'), about: inLocale(party, 'name', locale.value), size: 'lg', action: t('app.save'), said: word('describePartnerDone'),
        held: { ...party, contact_kind: party.contact?.kind.value ?? null, contact: party.contact?.value ?? null, contact_page: party.contact?.page ?? null, contact_seen_on: party.contact?.seen_on ?? null, risks: party.risks.map((text) => ({ text })) },
        send: ({ risks, ...body }) => send({ ...body, ...(risks ? { risks: risks.map(({ text }) => text).filter(Boolean) } : {}) }),
        fields: [
            { key: 'handles', type: 'words', label: word('handles'), hint: word('handlesHint'), options: choices.offers.value.map(({ label }) => ({ value: label, label })), wide: true },
            { key: 'channels', type: 'words', label: word('channels'), wide: true },
            { key: 'capacity', type: 'long', label: word('capacity') },
            { key: 'risks', type: 'rows', label: word('risks'), add: word('addRisk'), of: [{ key: 'text', type: 'text', label: word('risk'), wide: true }] },
            { key: 'contact_kind', type: 'choice', label: word('contactKind'), hint: word('contactHint'), options: choices.options('contacts'), rest: true },
            { key: 'contact', type: 'text', label: word('contact'), required: true, rest: true, when: (values) => Boolean(values.contact_kind) },
            { key: 'contact_page', type: 'text', label: word('contactPage'), hint: word('contactPageHint'), required: true, rest: true, when: (values) => Boolean(values.contact_kind) },
            { key: 'contact_seen_on', type: 'date', label: word('seenOn'), required: true, rest: true, when: (values) => Boolean(values.contact_kind) },
            { key: 'note', type: 'long', label: word('note'), rest: true },
        ],
    });
    const answerCheck = (check, send, about = null) => ({
        title: labelOf(check, locale.value), about, body: check.needs_a_paper ? word('needsPaper') : null, action: word('answerDo'), said: word('answerDone'),
        held: { answer: check.answer.value, note: check.note, valid_until: check.valid_until, evidence_id: check.paper?.id ?? null },
        send: ({ evidence_id: evidence, ...body }) => send({ ...body, ...(evidence ? { evidence_id: Number(evidence) } : {}) }),
        fields: [
            { key: 'answer', type: 'choice', cards: true, label: word('answer'), required: true, options: choices.options('answers') },
            paper({ required: check.needs_a_paper, when: ({ answer }) => answer === 'yes', options: check.paper ? [{ value: check.paper.id, label: evidenceOption(check.paper, locale.value).label }] : [] }),
            { key: 'valid_until', type: 'date', label: word('validUntil'), hint: word('validUntilHint'), when: ({ answer }) => answer === 'yes' },
            { key: 'note', type: 'long', label: word('note') },
        ],
    });

    /* The paper on going in */
    const planFields = () => projectFields({ t, locale: locale.value }).map((field) => (field.key !== 'lines' ? field : {
        ...field,
        of: field.of.flatMap((one) => (one.key === 'kind' ? [one, { key: 'what_for', type: 'choice', label: word('whatFor'), required: true, options: choices.options('what_for') }] : [one])),
    }));
    const planHeld = (version) => (version ? projectHeld({ ...version.plan, lines: version.plan.lines.map((line) => ({ ...line, what_for: version.what_for[line.key]?.value ?? 'other' })) }) : {});
    const planOf = (body, version = null) => projectOf(Object.fromEntries(Object.entries(body).filter(([key]) => ofThePlan(key))), version?.plan ?? null);
    const asksOf = (version) => (choices.all.value.asks ?? []).map(({ value }) => {
        const held = version?.asks.find(({ key }) => key === value);

        return { key: value, state: held?.state.value ?? 'open', note: held?.note ?? null };
    });
    const writeEntry = (send, { version = null, held = {}, after = undefined } = {}) => ({
        title: word(version ? 'reviseEntry' : 'writeEntry'), body: word('writeEntryBody'), size: 'lg', action: word(version ? 'reviseEntryDo' : 'writeEntryDo'), said: word('writeEntryDone'), after,
        held: { ...held, ...planHeld(version), activity: version?.activity, offer_keys: version?.offer_keys, note: version?.note, asks: asksOf(version), stops: version?.stops.map((text) => ({ text })) },
        fields: [
            ...(version ? [] : [
                { key: 'name', type: 'text', label: word('entryName'), required: true, wide: true },
                { key: 'market_id', type: 'choice', label: word('market'), required: true, options: choices.markets.value },
            ]),
            ...planFields(),
            {
                key: 'asks', type: 'rows', label: word('asks'), hint: word('asksHint'), add: word('addAsk'),
                of: [
                    { key: 'key', type: 'choice', label: word('ask'), required: true, options: choices.options('asks') },
                    { key: 'state', type: 'choice', label: word('askState'), required: true, options: choices.options('ask_states') },
                    { key: 'note', type: 'text', label: word('note'), required: true, wide: true, when: ({ state }) => state === 'settled' || state === 'not_needed' },
                    // An open point may say what is open about it; only a closed one has to say why.
                    { key: 'note', type: 'text', label: word('note'), wide: true, when: ({ state }) => state === 'open' },
                ],
            },
            { key: 'stops', type: 'rows', label: word('stops'), hint: word('stopsHint'), add: word('addStop'), of: [{ key: 'text', type: 'text', label: word('stop'), wide: true }] },
            // What the paper is about waits behind one line, open where something of it is said already: the money and the open points decide.
            { rest: true, key: 'activity', type: 'text', label: word('activity'), hint: word('activityHint'), options: (choices.all.value.activities ?? []).map((value) => ({ value, label: value })) },
            { rest: true, key: 'offer_keys', type: 'several', label: word('offers'), options: choices.offers.value },
            { rest: true, key: 'note', type: 'long', label: word('note') },
        ],
        send: (body) => send({
            ...Object.fromEntries(Object.entries(body).filter(([key]) => !ofThePlan(key))),
            plan: planOf(body, version), stops: (body.stops ?? []).map(({ text }) => text).filter(Boolean), asks: body.asks ?? [], offer_keys: body.offer_keys ?? [], ...(version ? { written_on_version: version.version } : {}),
        }),
    });
    const tryPlan = (version, send, after) => ({
        title: word('tryPlan'), body: word('tryPlanBody'), size: 'lg', action: word('tryPlanDo'), after, held: planHeld(version), fields: planFields(), send: (body) => send({ plan: planOf(body, version) }),
    });

    return { nameMarket, changeMarket, enterFact, tryPrices, enterGap, namePartner, describePartner, answerCheck, writeEntry, tryPlan };
}
