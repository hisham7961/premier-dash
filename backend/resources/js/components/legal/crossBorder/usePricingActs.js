/*
 * What can be done with a transfer pricing file: draw it up, change its argument, have it approved,
 * and save it as a file. It explains a price, and no act here changes one.
 */
import { useRouter } from 'vue-router';
import { crossBorder as api, exportsApi } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { choices as listed } from '../../../lib/legalRisk.js';
import { PRICING_METHODS } from '../../../lib/crossBorder.js';
import { agreementName } from '../../../lib/agreements.js';
import { formatDateRange, formatList } from '../../../lib/format.js';
import { periodText } from '../../../lib/records.js';
import { saveResponse, tokenOf } from '../../../lib/download.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const ARGUMENT = ['method', 'method_reason', 'tested_party', 'benchmark_source', 'range_unit', 'range_low', 'range_high', 'tested_result', 'conclusion'];
const DEALINGS = 'dealings';

export function usePricingActs(dialog, entity) {
    const { t, locale } = useI18n();
    const router = useRouter();
    const choices = useChoices();
    const word = (key, values) => t(`legal.crossBorder.pricing.${key}`, values);
    const open = (id) => router.push(`/legal/cross-border/transfer-pricing/${id}`);
    // Two of one kind are told apart by their days where this reader is not told their names.
    const nameOf = (one) => (one.title_withheld
        ? formatList([agreementName(one, t), periodText(one, { t, locale: locale.value })], locale.value)
        : one.title);

    /** Which file it is done to, under the name of the act: what was priced and with whom. */
    const its = (paper) => word('titled', { what: word(`category.${paper.category}`), who: asWritten(paper.party?.name ?? t('legal.crossBorder.party.withheld')) });

    /** Over which days, under it: one party has a file for each period. */
    const over = (paper) => formatDateRange(paper.period_from, paper.period_to, locale.value);

    return {
        draft: (period) => dialog.ask(async () => {
            const [parties, agreements] = await Promise.all([api.parties(entity.value, {}), api.agreements(entity.value, {})]);
            const onDealings = ({ about }) => about === DEALINGS;

            return {
                title: word('draft'),
                body: word('draftIntro'),
                held: { about: DEALINGS, period_from: period.from, period_to: period.to },
                fields: [
                    {
                        key: 'about', type: 'choice', label: word('about'), required: true, wide: true,
                        options: [
                            { value: DEALINGS, label: word('onDealings') },
                            ...agreements.data.filter((one) => one.kind !== 'dividend').map((one) => ({ value: String(one.id), label: nameOf(one) })),
                        ],
                    },
                    { key: 'related_party_id', type: 'choice', label: t('legal.crossBorder.party.name'), options: parties.data.map((one) => ({ value: String(one.id), label: one.name ?? t('legal.crossBorder.party.withheld') })), required: true, when: onDealings },
                    { key: 'category', type: 'choice', label: word('categoryLabel'), options: listed(['goods', 'services'], t, 'legal.crossBorder.pricing.category'), required: true, when: onDealings },
                    { key: 'period_from', type: 'date', label: word('from'), required: true },
                    { key: 'period_to', type: 'date', label: word('to'), required: true },
                ],
                send: ({ about, ...body }) => api.draftWorkpaper(entity.value, { ...body, ...(about === DEALINGS ? {} : { intercompany_arrangement_id: Number(about) }) }),
                after: (answer) => open(answer.data.id),
            };
        }, 'draft'),

        change: (paper) => dialog.ask({
            title: word('change'),
            about: its(paper),
            body: word('draftIntro'),
            size: 'lg',
            held: { ...Object.fromEntries(ARGUMENT.map((key) => [key, paper[key]])), benchmark_document_id: paper.benchmark_document?.id },
            fields: [
                { key: 'method', type: 'choice', label: word('methodLabel'), options: listed(PRICING_METHODS, t, 'legal.crossBorder.pricing.method') },
                { key: 'tested_party', type: 'choice', label: word('testedLabel'), options: listed(['ours', 'theirs'], t, 'legal.crossBorder.pricing.tested') },
                { key: 'method_reason', type: 'long', label: word('methodReason') },
                { key: 'benchmark_source', type: 'long', label: word('benchmark'), hint: word('benchmarkHint') },
                choices.paper(entity.value, {
                    key: 'benchmark_document_id',
                    label: word('benchmarkPaper'),
                    options: paper.benchmark_document ? [{ value: paper.benchmark_document.id, label: inLocale(paper.benchmark_document, 'title', locale.value) }] : [],
                }),
                { key: 'range_unit', type: 'text', label: word('unit'), hint: word('unitHint') },
                { key: 'range_low', type: 'percent', label: word('low') },
                { key: 'range_high', type: 'percent', label: word('high') },
                { key: 'tested_result', type: 'percent', label: word('result') },
                { key: 'conclusion', type: 'long', label: word('conclusion') },
            ],
            send: (body) => api.changeWorkpaper(entity.value, paper.id, body),
            // A change to an approved file starts its next version, which is another record.
            after: (answer) => (answer.data.id === paper.id ? undefined : open(answer.data.id)),
        }),

        ask: (paper) => dialog.ask({
            title: t('legal.shared.askApproval'),
            about: its(paper),
            note: over(paper),
            body: word('askIntro'),
            action: t('legal.shared.ask'),
            send: () => api.workpaperStep(entity.value, paper.id, 'approval-request'),
            said: t('legal.shared.asked'),
        }),
        approve: (paper) => dialog.ask({
            title: word('approve'),
            about: its(paper),
            note: over(paper),
            body: word('approveIntro'),
            action: word('approve'),
            send: () => api.workpaperStep(entity.value, paper.id, 'approval', { approval_id: paper.approval.id }),
        }),

        save: (paper) => dialog.ask({
            title: word('file'),
            about: its(paper),
            body: word('fileIntro'),
            action: word('file'),
            held: { format: 'xlsx' },
            fields: [{ key: 'format', type: 'choice', label: word('format'), options: listed(['xlsx', 'csv', 'pdf'], t, 'legal.crossBorder.pricing.formats'), required: true, wide: true }],
            send: async (body) => {
                const { data } = await api.workpaperStep(entity.value, paper.id, 'export', body);
                await saveResponse(await exportsApi.download(tokenOf(data.download_url)), `transfer-pricing-${paper.id}.${data.format}`);

                return { data };
            },
            after: () => {},
        }),
    };
}
