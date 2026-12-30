/*
 * What can be done with a chosen way at the step it stands at: begin it, say that it is done, or drop it. The next step is `main`.
 */
export function workActs({ state }, t, may) {
    if (!may) return [];
    const word = (key) => t(`strategy.guard.work.${key}`);
    const note = (label) => ({ key: 'note', type: 'long', label: word(label), required: true });

    return [
        state === 'approved' && { key: 'start', label: word('start'), main: true, said: word('started') },
        state === 'underway' && { key: 'done', label: word('done'), main: true, said: word('doneSaid'), fields: [{ key: 'on', type: 'date', label: word('doneOn'), required: true }, note('doneNote')] },
        ['waiting', 'approved', 'underway'].includes(state) && { key: 'drop', label: word('drop'), danger: true, said: word('dropped'), fields: [note('dropNote')] },
    ].filter(Boolean);
}
