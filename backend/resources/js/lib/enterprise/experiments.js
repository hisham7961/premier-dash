/* What an experiment can be: how people were left out, what is counted of each, and which step comes next. */
export const CONTROLS = ['chance', 'chosen', 'before', 'none'];
export const MEASURES = ['bought', 'bought_again', 'visited', 'filled_a_cart', 'signed_up', 'got_in_touch'];
export const STATES = ['running', 'ended', 'drafted', 'read'];
export const STATE_TONES = { running: 'info', ended: 'warning', drafted: 'neutral', read: 'success' };

/** What a person may do with it now, the next step first. */
export const stepsOf = ({ state, decision }) => ({
    drafted: ['begin', 'change'], running: ['end'], ended: ['read', ...(decision ? [] : ['board'])], read: decision ? [] : ['board'],
}[state] ?? []);

/** Whether it was ended before the last day that was said for it. Days stand as they are written, so they compare as words. */
export const hasEndedEarly = ({ ends_on: last, planned_until: planned }) => Boolean(planned && last && last < planned);

const LEFT_OUT = ['chance', 'chosen'];
/**
 * What it waits for today and the step that brings it on: `{ key, act }`, `act` null where only a day has to come. The server refuses to begin
 * one without a first day, before it, or while nobody said how people were left out, so those are named first. Null once the board was asked.
 */
export const awaitsOf = (one, today) => {
    if (one.state === 'drafted') {
        if (!one.starts_on) return { key: 'firstDay', act: 'change' };
        if (LEFT_OUT.includes(one.control) && !one.control_how) return { key: 'how', act: 'change' };

        return one.starts_on > today ? { key: 'waitsForDay', act: null } : { key: 'begin', act: 'begin' };
    }
    const act = { running: 'end', ended: 'read' }[one.state] ?? (one.decision ? null : 'board');

    return act && { key: act, act };
};

/** Whether two groups were held against each other, so that there is a span to be drawn. */
export const isCompared = ({ state, measured }) => state === 'read' && Boolean(measured?.difference);
