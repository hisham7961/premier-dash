/*
 * What a person does to a dated record once it exists: say what it was checked against, which is what
 * lets a rule read it, and say when it stopped. `send` takes the fields of the form.
 */
import { today } from '../lib/legalRisk.js';
import { useI18n } from '../i18n/index.js';

export function useDatedRecordActs(dialog) {
    const { t } = useI18n();

    return {
        /** With a name it says whose record is confirmed, where several stand under each other. */
        confirm: (send, name = null) => dialog.ask({
            title: name ? `${t('legal.shared.confirm')}: ${name}` : t('legal.shared.confirmTitle'),
            body: t('legal.shared.confirmIntro'),
            action: t('legal.shared.confirm'),
            fields: [{ key: 'checked_against', type: 'text', label: t('legal.shared.checkedAgainst'), required: true, wide: true }],
            send,
        }),

        end: (send) => dialog.ask({
            title: t('legal.shared.endTitle'),
            body: t('legal.shared.endIntro'),
            action: t('legal.shared.end'),
            fields: [{ key: 'last_day', type: 'date', label: t('legal.shared.lastDay'), start: today(), required: true }],
            send,
        }),

        /** A suggestion nobody accepts stops on the day it is refused, or on its first day if that is later. */
        refuse: (record, send) => dialog.ask({
            title: t('legal.shared.refuseTitle'),
            body: t('legal.shared.refuseIntro'),
            action: t('legal.shared.refuse'),
            fields: [],
            send: () => send({ last_day: record.effective_from > today() ? record.effective_from : today() }),
        }),
    };
}
