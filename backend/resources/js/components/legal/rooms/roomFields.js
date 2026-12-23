/*
 * What a room of papers is told: its name, whom it is for and why, and the days between which it can
 * be opened. The same fields when one is made and when its terms are changed.
 */
export function roomFields(t, { today, latestEnd, zone }) {
    return [
        { key: 'name', type: 'text', label: t('legal.room.name'), required: true },
        { key: 'recipient', type: 'text', label: t('legal.room.recipient'), hint: t('legal.room.recipientHint'), required: true },
        { key: 'purpose', type: 'long', label: t('legal.room.purpose'), hint: t('legal.room.purposeHint'), required: true },
        { key: 'from', type: 'date', label: t('legal.room.from'), start: today, required: true },
        { key: 'until', type: 'date', label: t('legal.room.until'), hint: t('legal.room.untilHint', { date: latestEnd, zone }), required: true },
    ];
}
