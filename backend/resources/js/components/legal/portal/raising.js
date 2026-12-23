/*
 * Asking the business for something: the one form of it, whichever of the adviser's pages it is
 * opened from, about the record on that page or about none.
 *
 * Whom they can ask is read as the form opens. It is whoever engaged them or asked them for something.
 */
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { myEngagement as api } from '../../../api/endpoints.js';
import { recordName } from '../../../lib/advice.js';

/** @returns the description `useDialog().ask` takes, to be fetched */
export const raising = ({ t, locale, entity, about = null }) => async () => {
    // The closings of the books, where the engagement opens those: one can be made to wait for the answer.
    const { data: { contacts, closings = [] }, meta } = await api.start(entity);

    return {
        title: t('legal.portal.ask.title'),
        body: about ? t('legal.portal.ask.about', { what: asWritten(recordName(about, { t, locale })) }) : t('legal.portal.ask.body'),
        action: t('legal.portal.ask.act'),
        said: t('legal.portal.ask.said'),
        fields: [
            { key: 'kind', type: 'choice', label: t('legal.portal.ask.kind'), options: meta.request_kinds.map((one) => ({ value: one.key, label: inLocale(one, 'name', locale) })), start: 'missing_data', required: true },
            { key: 'needed_on', type: 'date', label: t('legal.portal.ask.neededOn') },
            { key: 'title', type: 'text', label: t('legal.portal.ask.what'), hint: t('legal.portal.ask.whatHint'), required: true, wide: true },
            { key: 'detail', type: 'long', label: t('legal.portal.ask.detail') },
            ...(contacts.length > 0 ? [{ key: 'asked_of', type: 'choice', label: t('legal.portal.ask.of'), hint: t('legal.portal.ask.ofHint'), options: contacts.map(({ id, name }) => ({ value: id, label: name })) }] : []),
            ...(closings.length > 0 ? [{ key: 'closing_period_id', type: 'choice', label: t('legal.portal.ask.closing'), hint: t('legal.portal.ask.closingHint'), options: closings.map(({ id, name, books }) => ({ value: id, label: inOneLine([saidIn(name, locale), saidIn(books, locale)], locale) })) }] : []),
        ],
        send: (body) => api.raise(entity, { ...body, ...(about ? { subject_kind: about.kind, subject_id: about.id } : {}) }),
    };
};
