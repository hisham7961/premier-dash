/*
 * A declared dividend as a page and a list print it: what each owner is due, what is held back from
 * it, what somebody wrote down as paid, and what nobody has.
 *
 * "On record as paid" and never "paid": the platform knows what was written down here and no more.
 */
import { amountText } from './agreements.js';
import { behind, percentage } from './entityWords.js';
import { formatDate, formatList } from './format.js';
import { nameIn } from './legalRisk.js';
import { isAvailable, unavailableText } from './metric.js';

const sep = (locale) => (locale === 'ar' ? '، ' : ', ');

/** A figure the server sent, inside a sentence. */
const written = ({ value: amount, decimals, currency }, locale) => amountText({ amount, decimals, currency }, locale);

/** Who a holding is of. */
export const ownerOf = ({ holding }, { t }) => (holding.masked ? t('legal.record.nameWithheld') : holding.value.name);

/** The owners of the day and their parts, as `FigureTable` draws a table. */
export function dividendTable({ total, totals, owners }, words) {
    const { t, locale } = words;
    const money = (key, label) => ({ key, label: t(`legal.dividend.${label}`), kind: 'money' });
    // The same rule is said once beneath the table, and not once for each owner it was asked of.
    const bases = new Set(owners.filter(({ tax }) => isAvailable(tax)).map(({ tax }) => (locale === 'ar' ? tax.basis_ar : null) ?? tax.basis));
    // The table gives one reason for a row, which for these is why the tax is not known.
    const alsoOpen = owners.filter(({ tax, left }) => !isAvailable(tax) && !isAvailable(left));

    return {
        columns: [
            { key: 'what', label: t('legal.dividend.owner'), primary: true },
            money('due', 'due'), money('tax', 'tax'), money('after', 'after'), money('paid', 'paid'), money('left', 'left'),
        ],
        rows: owners.map((owner) => ({
            key: owner.holding.id,
            what: ownerOf(owner, words),
            under: [
                percentage(owner.percentage),
                owner.over && t('legal.dividend.over', { amount: written(owner.over, locale) }),
                owner.differs && t('legal.dividend.differs', { amount: written(owner.tax, locale) }),
            ].filter(Boolean),
            due: owner.due, tax: owner.tax, after: owner.after_tax, paid: owner.paid, left: owner.left,
        })),
        total: { what: t('legal.dividend.all'), due: total, tax: totals.tax, after: totals.after_tax, paid: totals.paid, left: totals.left },
        notes: [
            ...bases,
            ...(alsoOpen.length > 0 ? [`${formatList(alsoOpen.map((one) => nameIn(ownerOf(one, words))), locale)}: ${unavailableText(alsoOpen[0].left, t, locale)}`] : []),
        ],
    };
}

/** One payment as a row that opens. `isAnOwner` is whether it went to an owner of the day the dividend goes by. */
export function paymentRow(payment, words, isAnOwner = true) {
    const { t, locale } = words;
    const taxIsSaid = isAvailable(payment.tax_withheld);

    return {
        key: `payment-${payment.id}`,
        name: payment.to ?? t('legal.record.nameWithheld'),
        about: [formatDate(payment.paid_on, locale), isAnOwner ? null : t('legal.dividend.payment.notAnOwner')].filter(Boolean).join(sep(locale)),
        aside: written(payment.amount, locale),
        payment,
        facts: [
            { key: 'amount', label: t('legal.dividend.payment.amount'), value: written(payment.amount, locale) },
            { key: 'tax', label: t('legal.dividend.tax'), value: taxIsSaid ? written(payment.tax_withheld, locale) : unavailableText(payment.tax_withheld, t, locale), sentence: !taxIsSaid },
            { key: 'reference', label: t('legal.dividend.payment.reference'), value: payment.reference },
            ...behind({ ...payment, closing_note: payment.withdrawal_reason }, words),
        ],
    };
}

/** What a list says of a dividend beside its date: how much, when it is payable, and what is on record as paid. */
export function dividendLine({ particulars: said, dividend_paid: standing }, { t, locale }) {
    if (!standing || !said) return null;

    return [
        t('legal.dividend.line.declared', { amount: amountText({ amount: said.total_amount, decimals: standing.paid.decimals, currency: said.currency }, locale) }),
        said.payment_date ? t('legal.dividend.line.payable', { on: formatDate(said.payment_date, locale) }) : null,
        t('legal.dividend.line.paid', { amount: written(standing.paid, locale) }),
    ].filter(Boolean).join(sep(locale));
}
