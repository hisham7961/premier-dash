/*
 * Beginning to write a contract, wherever it is asked for: the page of drafts, the documents, the
 * entry of a contract, or a template that is in use.
 *
 * A draft begins from a template somebody approved. Where there is none yet the form asks for that
 * first, and says why. `<LegalDialog :dialog="dialog" />` draws whichever is open.
 */
import { useRouter } from 'vue-router';
import { contractTexts as api } from '../api/endpoints.js';
import { headingsOf } from '../lib/contractTexts.js';
import { inLocale, saidIn } from '../lib/bilingual.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';

/** A template for any kind of contract is offered for every one. */
const ANY = 'other';

export function useContractBeginning() {
    const { t, locale } = useI18n();
    const router = useRouter();
    const dialog = useDialog(({ data }) => router.push({ name: 'legal.contractText', params: { text: data.id }, query: { entity: data.legal_entity_id } }));

    const said = (key) => t(`legal.contractText.begin.${key}`);
    const named = (row, field) => inLocale(row, field, locale.value);
    const choices = (rows, keys = null) => rows.filter(({ key }) => keys === null || keys.includes(key)).map((row) => ({ value: row.key, label: named(row, 'name') }));

    const forTemplate = (entity, words, body) => ({
        title: said('template'),
        action: said('templateDo'),
        body,
        fields: [
            { key: 'contract_type', type: 'choice', label: said('type'), hint: said('typeHint'), options: choices(words.types), required: true },
            { key: 'language', type: 'choice', label: said('language'), options: choices(words.languages), required: true },
            { key: 'title', type: 'both', label: said('name') },
            { key: 'headings', type: 'yes_no', label: said('headings'), hint: said('headingsHint'), start: 'yes', wide: true },
        ],
        send: ({ headings, ...body }) => api.begin(entity, {
            kind: 'template',
            ...body,
            // A text has at least one clause. The first one is empty but for a heading somebody changes.
            clauses: headings ? headingsOf(words, body.contract_type, body.language) : headingsOf(words, body.contract_type, body.language).slice(0, 1),
        }),
    });

    const forDraft = (entity, words, { templates, contracts }, { record, template }) => {
        const kindOf = (number) => contracts.find(({ id }) => String(id) === String(number))?.contract_type;
        const offered = ({ record_id: number }) => templates.filter(({ contract_type: type }) => !number || [ANY, kindOf(number)].includes(type));
        const languages = ({ template_id: number }) => templates.find(({ id }) => String(id) === String(number))?.languages ?? [];
        /** The box to choose a template in, or the same with nothing in it and why. */
        const chooses = (some, hint = null) => ({
            key: 'template_id',
            type: 'choice',
            label: said('from'),
            hint,
            options: (values) => offered(values).map((row) => ({ value: row.id, label: named(row, 'title') })),
            when: (values) => (offered(values).length > 0) === some,
            required: true,
            wide: true,
        });

        return {
            title: said('draft'),
            action: said('draftDo'),
            body: said('draftBody'),
            fields: [
                {
                    key: 'record_id',
                    type: 'choice',
                    label: said('record'),
                    hint: said('recordHint'),
                    placeholder: said('noRecord'),
                    // One that is being written already is gone on with, and not begun again.
                    options: contracts.filter(({ draft_id: begun }) => begun === null).map((row) => ({ value: row.id, label: named(row, 'title') })),
                    wide: true,
                },
                chooses(true),
                chooses(false, said('noneFits')),
                { key: 'language', type: 'choice', label: said('language'), options: (values) => choices(words.languages, languages(values)), when: (values) => languages(values).length > 1, placeholder: said('asTemplate') },
                { key: 'title', type: 'both', label: said('name'), hint: said('nameHint') },
            ],
            held: { record_id: record === null ? '' : String(record), template_id: template === null ? '' : String(template) },
            send: ({ record_id: number, template_id: from, ...body }) => api.begin(entity, { kind: 'draft', template_id: Number(from), ...(number ? { record_id: Number(number) } : {}), ...body }),
        };
    };

    return {
        dialog,
        template: (entity) => dialog.ask(async () => forTemplate(entity, (await api.words()).data, said('templateBody')), 'template'),
        /** `record` is the contract's number in the register, `template` the number of one in use. */
        draft: (entity, { record = null, template = null } = {}) => dialog.ask(async () => {
            const [{ data: words }, { meta: { begin } }] = await Promise.all([api.words(), api.list(entity, { kind: 'draft', per_page: 1 })]);

            if (begin.no_draft_because) throw Object.assign(new Error(), { payload: { message: saidIn(begin.no_draft_because, 'en'), message_ar: saidIn(begin.no_draft_because, 'ar') } });

            return begin.templates.length === 0
                ? forTemplate(entity, words, said('templateFirst'))
                : forDraft(entity, words, begin, { record, template });
        }, 'draft'),
    };
}
