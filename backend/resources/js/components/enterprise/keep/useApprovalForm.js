/* Asking for the yes of somebody else, with the first day of a version and the day to look at it again. */
import { useI18n } from '../../../i18n/index.js';

export function useApprovalForm(dialog) {
    const { t } = useI18n();
    const word = (key, values) => t(`enterprise.keep.${key}`, values);

    return (draft, today, post, about = null) => dialog.ask({
        about, title: word('askTitle'), action: word('askDo'), body: word('askMeans'), said: word('asked'), held: { from: today },
        fields: [{ key: 'from', type: 'date', label: word('from'), required: true }, { key: 'review_on', type: 'date', label: word('reviewOn'), hint: word('reviewHint'), required: true }],
        send: (body) => post({ ...body, lock_version: draft.lock_version }),
    });
}
