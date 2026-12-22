/*
 * What a person does to a dated record once it exists: say what it was checked against, which is what
 * lets a rule read it, and say when it stopped. `send` takes the fields of the form.
 */
import { today } from '../lib/legalRisk.js';
import { useI18n } from '../i18n/index.js';

export function useRecordActs(dialog) {
    const { t } = useI18n();

    return {
        confirm: (send) => dialog.ask({
            title: t('legal.shared.confirmTitle'),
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
    };
}
