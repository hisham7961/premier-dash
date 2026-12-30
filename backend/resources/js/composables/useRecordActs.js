/*
 * Everything a person may write in a company's record, each as the form it opens.
 *
 * The entity's page and the onboarding share them, so a shareholder is entered one way wherever
 * they are entered. Every record says since when it is true and what bears it out: a paper from the
 * company's own archive, or where the writer had it from.
 */
import { shallowReactive } from 'vue';
import { entityRecord as api } from '../api/endpoints.js';
import { countryOptions } from '../lib/countries.js';
import { asChange, boxesFor, currencyOptions, factBody, howItDiffers, kept, opened, plainBody } from '../lib/entityForms.js';
import { nameOf } from '../lib/entityWords.js';
import { placeName } from '../lib/legalPlaces.js';
import { inLanguage, today } from '../lib/legalRisk.js';
import { useEntityRecord } from './useEntityRecord.js';
import { useI18n } from '../i18n/index.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';

/** @param {object} [given] the record, for the page that provides it */
export function useRecordActs(given = null) {
    const record = given ?? useEntityRecord();
    const directory = useLegalEntityStore();
    const { catalogue, dialog, entityId, ready } = record;
    const { t, locale } = useI18n();

    /** The authorities of a place, asked for when somebody chooses it. */
    const authorities = shallowReactive({});

    const named = (rows, value = 'key') => (rows ?? []).map((row) => ({ value: String(row[value]), label: nameOf(row, locale.value) }));
    const places = (country = null) => catalogue.placeRows
        .filter((place) => country === null || place.country_code === country)
        .map((place) => ({ value: String(place.id), label: placeName(place, locale.value) }))
        .sort((a, b) => a.label.localeCompare(b.label, locale.value));

    const known = () => ({
        locale: locale.value, places: catalogue.placeRows, people: record.people.value,
        entities: directory.rows.filter(({ id }) => id !== entityId.value),
        currencies: directory.rows.map((row) => row.functional_currency),
    });

    /** What stands behind a record: a paper, a sentence, and the decision it came of. */
    const behind = (decidedBy, { wants = null, paper = wants === 'paper' ? { hint: t('legal.record.paperWanted') } : {} } = {}) => [
        record.paper(paper),
        { key: 'source_note', type: 'text', label: t('legal.record.source'), hint: t(wants === 'source' ? 'legal.record.sourceWanted' : 'legal.record.sourceHint'), wide: true },
        ...record.decision(decidedBy),
    ];
    const from = (key, over = {}) => ({ key, type: 'date', label: t('legal.record.trueFrom'), required: true, ...over });

    /* ── Facts ─────────────────────────────────────────────────────────────────────────── */

    const cameOf = (kind) => ({ may_cause: causes }) => (causes ?? []).includes(kind.key);

    const addFact = (kind) => dialog.ask(async () => {
        await ready();

        return {
            title: nameOf(kind, locale.value), body: t('legal.folder.addedDoes'), action: t('legal.record.add'), size: 'lg',
            fields: [...boxesFor(kind, known()), from('effective_from'), ...behind(cameOf(kind), { wants: kind.evidence })],
            send: (sent) => api.writeFact(entityId.value, factBody(kind, sent)),
        };
    }, `add-${kind.key}`);

    const changeFact = (kind, fact) => dialog.ask(async () => {
        await ready();
        const boxes = boxesFor(kind, known());

        return {
            title: nameOf(kind, locale.value), action: t('app.save'), size: 'lg',
            fields: [...howItDiffers({ t, date: 'effective_from', held: fact.effective_from }), ...boxes, ...behind(cameOf(kind), { wants: kind.evidence })],
            held: opened(boxes, fact.value),
            send: (sent) => api.writeFact(entityId.value, { ...factBody(kind, asChange(sent, 'effective_from'), kept(kind, boxes, fact.value)), supersedes: fact.id }),
        };
    });

    /** Several stand under each other, so a dialog about one of them says which: the row's own name, and what it is on record as. */
    const which = (row, kind) => ({ about: row.name, note: kind && nameOf(kind, locale.value) !== row.name ? nameOf(kind, locale.value) : null });

    const endFact = (kind, fact, row) => dialog.ask({
        title: t('legal.record.end.title'), ...which(row, kind), body: t('legal.record.end.body'), action: t('legal.record.end.action'),
        fields: [
            { key: 'effective_to', type: 'date', label: t('legal.record.end.lastDay'), required: true },
            { key: 'source_note', type: 'text', label: t('legal.record.source'), wide: true },
        ],
        send: (sent) => api.factAct(entityId.value, fact.id, 'end', sent),
    });

    const withdrawFact = (kind, fact, row) => dialog.ask({
        title: t('legal.record.never.title'), ...which(row, kind), body: t('legal.record.never.body'), action: t('legal.record.never.action'), danger: true,
        fields: [{ key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true }],
        send: (sent) => api.factAct(entityId.value, fact.id, 'withdraw', sent),
    });

    /** Somebody has held the record against its paper. `send` is the request it is told with. */
    const check = (row, kind, send) => dialog.ask({ title: t('legal.record.check.title'), ...which(row, kind), body: t('legal.record.check.body'), action: t('legal.record.check.action'), send });
    const checkFact = (kind, fact, row) => check(row, kind, () => api.factAct(entityId.value, fact.id, 'verify', {}));

    /* ── Places ────────────────────────────────────────────────────────────────────────── */

    const decided = (about) => ({ kind }) => (catalogue.offered.decided_by?.[about] ?? []).includes(kind);

    const placeBoxes = (warehouses) => [
        { key: 'kind', type: 'choice', label: t('legal.record.place.kind'), required: true, options: named(catalogue.offered.establishment_kinds) },
        { key: 'jurisdiction_id', type: 'choice', label: t('legal.record.place.where'), hint: t('legal.record.place.whereHint'), options: places() },
        { key: 'country_code', type: 'choice', label: t('legal.record.place.country'), options: countryOptions(locale.value), when: (values) => !values.jurisdiction_id },
        { key: 'name', type: 'both', label: t('legal.record.place.name'), required: 'english' },
        { key: 'address', type: 'long', label: t('legal.record.place.address') },
        { key: 'licence_number', type: 'text', label: t('legal.record.place.licence') },
        ...(warehouses.length > 0 ? [{ key: 'warehouse_id', type: 'choice', label: t('legal.record.place.warehouse'), options: named(warehouses, 'id') }] : []),
    ];

    const addPlace = (warehouses = []) => dialog.ask(async () => {
        await ready();

        return {
            title: t('legal.record.place.title'), body: t('legal.folder.addedDoes'), action: t('legal.record.add'), size: 'lg',
            fields: [...placeBoxes(warehouses), { key: 'opened_on', type: 'date', label: t('legal.record.place.opened'), required: true }, ...behind(decided('establishment'))],
            send: (sent) => api.writeEstablishment(entityId.value, plainBody(sent)),
        };
    }, 'add-place');

    const changePlace = (place, warehouses = []) => dialog.ask(async () => {
        await ready();
        const boxes = placeBoxes(warehouses);

        return {
            title: inLanguage(locale.value, place.name, place.name_ar), action: t('app.save'), size: 'lg',
            fields: [...howItDiffers({ t, date: 'effective_on', held: place.opened_on }), ...boxes, ...behind(decided('establishment'))],
            held: opened(boxes, place),
            send: (sent) => api.changeEstablishment(entityId.value, place.id, plainBody(asChange(sent, 'effective_on'))),
        };
    });

    const closePlace = (place, row) => dialog.ask({
        title: t('legal.record.place.close'), ...which(row), body: t('legal.record.place.closeBody'), action: t('legal.record.place.close'),
        fields: [{ key: 'closed_on', type: 'date', label: t('legal.record.place.closed'), start: today(), required: true }, ...behind(decided('establishment'))],
        send: (sent) => api.establishmentAct(entityId.value, place.id, 'close', plainBody(sent)),
    });

    const checkPlace = (place, row) => check(row, null, () => api.establishmentAct(entityId.value, place.id, 'verify', {}));

    /* ── Registrations ─────────────────────────────────────────────────────────────────── */

    function authoritiesOf({ jurisdiction_id: place }) {
        if (!place) return [];
        if (authorities[place] === undefined) {
            authorities[place] = [];
            api.place(place).then(({ data }) => { authorities[place] = data.authorities ?? []; }).catch(() => { delete authorities[place]; });
        }

        return named(authorities[place], 'id');
    }

    const isOver = ({ status }) => ['deregistered', 'expired'].includes(status);
    /** One that is on record with an authority keeps that box, so that moving it can say it has none there. */
    const registrationBoxes = (held = {}, keeps = () => true) => [
        { key: 'kind', type: 'choice', label: t('legal.record.registration.kind'), required: true, options: named((catalogue.offered.registration_kinds ?? []).filter(({ key }) => keeps(key))) },
        { key: 'number', type: 'text', label: t('legal.record.registration.number') },
        { key: 'status', type: 'choice', label: t('legal.record.registration.status'), required: true, options: named(catalogue.offered.registration_statuses) },
        { key: 'jurisdiction_id', type: 'choice', label: t('legal.record.place.where'), required: true, options: places() },
        { key: 'authority_id', type: 'choice', label: t('legal.record.registration.authority'), options: authoritiesOf, when: (values) => authoritiesOf(values).length > 0 || Boolean(held.authority_id) },
        { key: 'registered_on', type: 'date', label: t('legal.record.registration.registered') },
        { key: 'effective_from', type: 'date', label: t('legal.record.registration.from') },
        { key: 'effective_to', type: 'date', label: t('legal.record.registration.to'), required: true, when: isOver },
        { key: 'filing_frequency', type: 'choice', label: t('legal.record.registration.cycleEvery'), hint: t('legal.record.registration.cycleHint'), options: named(catalogue.offered.filing_frequencies) },
        { key: 'filing_period_days', type: 'number', label: t('legal.record.registration.cycleDays'), hint: t('legal.record.registration.cycleDaysHint'), when: ({ filing_frequency: every }) => !every },
        { key: 'filing_periods_from', type: 'date', label: t('legal.record.registration.cycleFrom'), hint: t('legal.record.registration.cycleFromHint'), when: ({ filing_frequency: every, filing_period_days: days }) => Boolean(every || days || held.filing_periods_from) },
        { key: 'group_registration', type: 'yes_no', label: t('legal.record.registration.group') },
        { key: 'notes', type: 'long', label: t('legal.shared.note') },
    ];

    /** @param {(kind: string) => boolean} keeps whether a kind is one this reader keeps the record of */
    const addRegistration = (keeps) => dialog.ask(async () => {
        await ready();

        return {
            title: t('legal.record.registration.title'), action: t('legal.record.add'), size: 'lg',
            fields: [...registrationBoxes({}, keeps), ...behind(decided('registration'))],
            send: (sent) => api.writeRegistration(entityId.value, plainBody(sent)),
        };
    }, 'add-registration');

    const changeRegistration = (registration) => dialog.ask(async () => {
        await ready();
        // What it is for never changes: that would be another registration.
        const boxes = registrationBoxes(registration).filter(({ key }) => key !== 'kind');

        return {
            title: nameOf(registration.kind_name, locale.value), action: t('app.save'), size: 'lg',
            fields: [...howItDiffers({ t, date: 'effective_on', held: registration.effective_from }), ...boxes, ...behind(decided('registration'))],
            held: opened(boxes, registration),
            send: (sent) => api.changeRegistration(entityId.value, registration.id, plainBody(asChange(sent, 'effective_on'))),
        };
    });

    const checkRegistration = (registration, row) => check(row, null, () => api.checkRegistration(entityId.value, registration.id, {}));

    /* ── What the company is ───────────────────────────────────────────────────────────── */

    /** The forms of company the rules of its place describe. Without them the form still opens, and it is typed as it was. */
    const formsHere = async () => ((await api.formOfCompany(entityId.value).catch(() => null))?.data.offered ?? [])
        .map((form) => ({ value: nameOf(form, locale.value), label: nameOf(form, locale.value) }));
    const suggested = (forms) => (forms.length > 0 ? { options: forms, hint: t('legal.place.form.suggested') } : {});

    const particulars = (company, forms = []) => [
        { key: 'name', type: 'text', label: t('legal.record.particulars.name'), required: true, wide: true },
        { key: 'name_ar', type: 'text', label: t('legal.record.particulars.name_ar'), wide: true },
        { key: 'country_code', type: 'choice', label: t('legal.record.particulars.country_code'), required: true, options: countryOptions(locale.value) },
        { key: 'jurisdiction_id', type: 'choice', label: t('legal.record.particulars.within'), options: ({ country_code: country = company.country_code }) => places(country) },
        { key: 'entity_form', type: 'text', label: t('legal.record.particulars.entity_form'), ...suggested(forms) },
        { key: 'registration_number', type: 'text', label: t('legal.record.particulars.registration_number') },
        // Another number waits for somebody else, and is written by whoever manages tax registrations.
        ...(record.may.taxNumber ? [{ key: 'tax_identification_number', type: 'text', label: t('legal.record.particulars.tax_identification_number') }] : []),
        { key: 'formation_date', type: 'date', label: t('legal.record.particulars.formation_date') },
        { key: 'functional_currency', type: 'choice', label: t('legal.record.particulars.functional_currency'), options: currencyOptions(locale.value, known().currencies) },
        { key: 'tax_residency_country', type: 'choice', label: t('legal.record.particulars.tax_residency_country'), options: countryOptions(locale.value) },
    ];
    const isBlank = (company, key) => [null, undefined, ''].includes(company[key]);

    /** Fields nobody has said anything of. Filling one in departs from nothing, so it needs no decision. */
    const blanksOf = (company, forms = []) => particulars(company, forms).filter(({ key }) => isBlank(company, key));

    const fillIn = (company) => dialog.ask(async () => {
        await ready();

        return {
            title: t('legal.record.particulars.fillIn'), action: t('app.save'), size: 'lg',
            fields: [...blanksOf(company, await formsHere()), from('effective_on'), { key: 'source_note', type: 'text', label: t('legal.record.source'), hint: t('legal.record.sourceHint'), wide: true }],
            send: (sent) => api.changeParticulars(entityId.value, plainBody(sent)),
        };
    }, 'fill-in');

    const changeParticulars = (company) => dialog.ask(async () => {
        await ready();
        const boxes = particulars(company, await formsHere()).filter(({ key }) => !isBlank(company, key));

        return {
            title: t('legal.record.particulars.change'), body: t('legal.record.particulars.changeBody'), action: t('app.save'), size: 'lg',
            fields: [
                ...howItDiffers({ t, date: 'effective_on', held: company.formation_date }), ...boxes,
                { key: 'source_note', type: 'text', label: t('legal.record.source'), wide: true }, ...record.decision(decided('particulars')),
            ],
            held: opened(boxes, company),
            send: (sent) => api.changeParticulars(entityId.value, plainBody(asChange(sent, 'effective_on'))),
        };
    }, 'particulars');

    return {
        dialog, addFact, changeFact, endFact, withdrawFact, checkFact,
        addPlace, changePlace, closePlace, checkPlace,
        addRegistration, changeRegistration, checkRegistration,
        blanksOf, fillIn, changeParticulars, behind, decided, known, places, formsHere, suggested,
    };
}
