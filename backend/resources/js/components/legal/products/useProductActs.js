/* What can be recorded about one product, whichever market it is sold in, each as the form that asks for it. */
import { productFiles as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { heldBy, holderOf } from '../../../lib/holders.js';
import { inLocale } from '../../../lib/bilingual.js';
import { plainDecimal } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

export const ROLES = ['importer', 'manufacturer', 'distributor', 'authorised_representative'];

/**
 * @param {ReturnType<typeof import('../../../composables/useDialog.js').useDialog>} dialog
 * @param {import('vue').Ref<object|null>} product the answer of `/legal/products/{id}`
 */
export function useProductActs(dialog, product) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const id = () => product.value.id;

    /** `sold` is a line of what is sold where, for a file that is opened because of it. */
    const openFile = (sold = null) => dialog.ask(async () => {
        const holder = await choices.holder();
        const sellers = holder.options.filter(({ value }) => holderOf(value).company_id === sold?.company_id);

        return {
            title: t('legal.products.one.openFile'),
            body: t('legal.products.one.openFileIntro'),
            action: t('legal.products.one.openFileDo'),
            fields: [
                { ...holder, start: sellers.length === 1 ? sellers[0].value : holder.start },
                await choices.place({ label: t('legal.products.market'), required: true, start: sold?.country.id ? String(sold.country.id) : '' }),
                { key: 'role', type: 'choice', label: t('legal.products.roleLabel'), required: true, options: ROLES.map((value) => ({ value, label: t(`legal.products.role.${value}`) })) },
            ],
            send: heldBy((body) => api.open(id(), body)),
        };
    }, 'file');

    const recordVersion = () => dialog.ask(async () => {
        const now = product.value.formulations.find((version) => version.is_current);

        return {
            title: t('legal.products.one.recordVersion'),
            body: t('legal.products.one.recordVersionIntro'),
            size: 'lg',
            fields: [
                await choices.holder(),
                {
                    key: 'ingredients', type: 'rows', label: t('legal.products.one.ingredients'), add: t('legal.products.one.addIngredient'), required: true,
                    of: [
                        { key: 'name', type: 'text', label: t('legal.products.one.ingredient') },
                        { key: 'percentage', type: 'percent', label: t('legal.products.one.share') },
                        { key: 'identifier', type: 'text', label: t('legal.products.one.identifier') },
                        { key: 'purpose', type: 'text', label: t('legal.products.one.purpose') },
                    ],
                },
                { key: 'reason', type: 'long', label: t('legal.products.one.whyChanged'), required: true, when: () => Boolean(now) },
            ],
            // The version before is where the next one starts: most changes touch one line of it.
            held: now ? { ingredients: now.ingredients.map((row) => ({ ...row, percentage: plainDecimal(row.percentage) })) } : {},
            send: heldBy((body) => api.recordFormulation(id(), body)),
        };
    }, 'version');

    const recordClaim = () => dialog.ask(async () => ({
        title: t('legal.products.one.recordClaim'),
        body: t('legal.products.one.recordClaimIntro'),
        fields: [await choices.holder(), { key: 'text', type: 'bothLong', label: t('legal.products.one.claim'), required: 'either' }],
        send: heldBy((body) => api.recordClaim(id(), body)),
    }), 'claim');

    const retireClaim = (claim) => dialog.ask({
        title: t('legal.products.one.retire'),
        about: inLocale(claim, 'text', locale.value),
        body: t('legal.products.one.retireIntro'),
        action: t('legal.products.one.retireDo'),
        send: () => api.retireClaim(claim.id),
    });

    return { openFile, recordVersion, recordClaim, retireClaim };
}
