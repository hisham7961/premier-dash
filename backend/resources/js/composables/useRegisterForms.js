/*
 * The forms the brands, the offers and the addresses of a company are entered and changed with, as
 * descriptions for `useDialog().ask`. A change sends what is different and nothing else.
 */
import { assetBody, assetFields, brandFields, heldAsset, heldOffer, offerFields, priceFields, roleBody, roleFields } from '../lib/strategy/knowForms.js';
import { countryName } from '../lib/countries.js';
import { inLocale } from '../lib/bilingual.js';
import { whatChanged } from '../lib/formFields.js';
import { formatFacts } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

/** @param {ReturnType<import('./useKnow.js').useKnow>} know */
export function useRegisterForms(know) {
    const { t, locale } = useI18n();
    const api = useStrategyApi();
    const words = () => ({ t, locale: locale.value, optionsOf: know.optionsOf });
    const word = (key) => t(`strategy.know.form.${key}`);

    const named = async (path) => (await api.get(path, { state: 'confirmed' })).data.map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) }));
    const called = (one) => inLocale(one, 'name', locale.value) ?? one.address ?? null;
    const changing = (path, one, held, fields) => ({ title: word('change'), about: called(one), action: word('save'), size: 'lg', fields, held, send: (body) => api.patch(`${path}/${one.id}`, whatChanged(body, held)) });
    /** A role is named with its brand and the place it was said for. */
    const roleOf = (brand, role) => formatFacts([called(brand), know.nameOf('roles', role.role), role.country ? countryName(role.country, locale.value) : t('strategy.know.brand.everywhere')], locale.value);
    const proofs = async () => (await api.get('/brands/proofs')).data.map((one) => ({ value: `${one.type}/${one.id}`, label: formatFacts([inLocale(one, 'title', locale.value), one.until], locale.value) }));

    return {
        addBrand: () => ({ title: word('addBrand'), action: word('addBrand'), said: word('added'), fields: brandFields(words()), send: (body) => api.post('/brands', body) }),
        changeBrand: (brand) => () => changing('/brands', brand, brand, brandFields(words())),

        addOffer: (held = {}) => async () => ({
            title: word('addOffer'), action: word('addOffer'), said: word('added'), size: 'lg', held, fields: offerFields(words(), { brands: await named('/brands') }), send: (body) => api.post('/offers', body),
        }),
        changeOffer: (offer) => async () => changing('/offers', offer, heldOffer(offer), offerFields(words(), { brands: await named('/brands') })),
        /** `instead` is the price that holds for the same country, whose place this one takes. */
        price: (offer, instead = null) => () => ({
            title: word(instead ? 'changePrice' : 'addPrice'), about: called(offer), body: word('priceBody'), action: word('savePrice'), said: word('added'), fields: priceFields(words()),
            held: instead ? { ...instead.value, country: instead.market } : {},
            send: (body) => api.post(`/offers/${offer.id}/prices`, { ...body, ...(instead ? { instead_of: instead.id } : {}) }),
        }),

        addAsset: (held = {}) => async () => ({
            title: word('addAsset'), body: word('addAssetBody'), action: word('addAsset'), said: word('added'), size: 'lg', held, fields: assetFields(words(), { brands: await named('/brands') }), send: (body) => api.post('/assets', assetBody(body)),
        }),
        changeAsset: (asset) => async () => changing('/assets', asset, heldAsset(asset), assetFields(words(), { brands: await named('/brands'), offers: await named('/offers'), asset })),

        giveRole: (brand) => async () => ({
            title: word('giveRole'), about: called(brand), body: word('giveRoleBody'), action: word('giveRole'), said: word('added'), fields: roleFields(words(), await proofs()), send: (body) => api.post(`/brands/${brand.id}/roles`, roleBody(body)),
        }),
        changeRole: (brand, role) => async () => {
            const held = { valid_to: role.to, proof: role.proof ? `${role.proof.type}/${role.proof.id}` : null };

            return {
                title: word('changeRole'), about: roleOf(brand, role), action: word('save'), fields: roleFields(words(), await proofs(), { isNew: false }), held,
                send: (body) => api.patch(`/brands/${brand.id}/roles/${role.id}`, roleBody(whatChanged(body, held))),
            };
        },
        endRole: (brand, role) => () => ({
            title: word('endRole'), about: roleOf(brand, role), body: word('endRoleBody'), action: word('endRole'), danger: true, fields: [{ key: 'because', type: 'long', label: t('strategy.parts.decision.reason'), required: true }],
            send: (body) => api.post(`/brands/${brand.id}/roles/${role.id}/withdraw`, body),
        }),
    };
}

/** What can be done with a row of a register in the state it is in, for `DecisionBar`. */
export function registerActs(state, t) {
    const word = (key) => t(`strategy.know.record.${key}`);

    return {
        proposed: [{ key: 'confirm', label: t('strategy.know.decide.confirm'), main: true }, { key: 'refuse', label: t('strategy.know.decide.refuse'), danger: true, reason: true }],
        confirmed: [{ key: 'archive', label: word('archive'), danger: true, body: word('archiveBody'), reason: true }],
        archived: [{ key: 'restore', label: word('restore') }],
        refused: [{ key: 'confirm', label: word('confirmAfterAll') }],
    }[state] ?? [];
}
