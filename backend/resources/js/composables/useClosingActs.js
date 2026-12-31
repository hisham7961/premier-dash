/*
 * What is signed, turned down or taken back on one closing: the form of each, and where it is sent.
 *
 * Every signature is given on the fingerprint of what the page showed. If that changed meanwhile the
 * server refuses it and says so.
 */
import { closing as api, legal } from '../api/endpoints.js';
import { isDecidedOnThePeriod } from '../lib/closing.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';

/** What each waiting decision is called when it is signed, and what signing it says. */
const SIGNED_AS = {
    review: ['doReview', 'reviewBody'],
    approval: ['doApproval', 'approvalBody'],
    second_approval: ['doSecond', 'approvalBody'],
    reopening: ['doReopening', 'reopeningBody'],
    second_reopening: ['doReopening', 'reopeningBody'],
};

/** What follows when a signature is taken back, by what was signed. */
const TAKEN_BACK = {
    'legal.closing_period.review': 'legal.closing.signing.takeBackReview',
    'legal.closing_period.approve': 'legal.closing.signing.takeBackApproval',
    'legal.closing_period.reopen': 'legal.closing.signing.takeBackReopening',
    'legal.closing_exception.accept': 'legal.closing.exceptions.takeBackBody',
};

/** @param one a ref of the period as the page has it */
export function useClosingActs(one) {
    const { t, locale } = useI18n();
    const word = (key) => t(`legal.closing.signing.${key}`);

    /** Which period it is done to, under the name of the act: the page lies under the window. */
    const its = () => inLocale(one.value, 'name', locale.value);

    const signature = () => [
        { key: 'qualification', type: 'text', label: word('standing'), hint: word('standingHint'), required: true, wide: true },
        { key: 'note', type: 'long', label: word('note') },
    ];
    const reason = (label, key = 'note') => [{ key, type: 'long', label, required: true }];

    const nameOf = (stage) => word(SIGNED_AS[stage][0]);

    /** What approving does to the books: nothing in Odoo, and in a company's own no more entry is taken. */
    const effect = (stage) => (['approval', 'second_approval'].includes(stage) ? word(one.value.company_id ? 'locksNothing' : 'locksOwn') : null);

    function sign(waiting) {
        const firstOfTwo = waiting.stage === 'approval' && one.value.scope === 'year';

        return {
            title: nameOf(waiting.stage),
            about: its(),
            action: nameOf(waiting.stage),
            body: [word(firstOfTwo ? 'yearBody' : SIGNED_AS[waiting.stage][1]), effect(waiting.stage)].filter(Boolean).join(' '),
            fields: signature(),
            send: (typed) => (isDecidedOnThePeriod(waiting.stage)
                ? api.decide(one.value.id, waiting.stage, { decision: 'approve', seen_digest: waiting.digest, ...typed })
                : legal.approveRequest(waiting.id, { seen_digest: waiting.digest, ...typed })),
        };
    }

    const staysApproved = (stage) => ['reopening', 'second_reopening'].includes(stage);
    const downName = (stage) => word(staysApproved(stage) ? 'refuseReopening' : 'sendBack');

    const turnDown = (waiting) => ({
        title: downName(waiting.stage),
        about: its(),
        action: downName(waiting.stage),
        body: word(staysApproved(waiting.stage) ? 'refuseReopeningBody' : 'sendBackBody'),
        fields: reason(word(staysApproved(waiting.stage) ? 'whyRefuse' : 'whyBack')),
        send: (typed) => (isDecidedOnThePeriod(waiting.stage)
            ? api.decide(one.value.id, waiting.stage, { decision: 'refuse', seen_digest: waiting.digest, ...typed })
            : legal.rejectRequest(waiting.id, { seen_digest: waiting.digest, ...typed })),
    });

    /** `about` is what the signature was put to. */
    const takeBack = (id, about, what = its()) => ({
        title: word('takeBack'),
        about: what,
        action: word('takeBack'),
        body: t(TAKEN_BACK[about]),
        danger: true,
        fields: reason(word('whyTakeBack'), 'reason'),
        send: ({ reason: why }) => legal.takeBackApproval(id, why),
    });

    return { nameOf, downName, its, sign, turnDown, takeBack, signature, reason };
}
