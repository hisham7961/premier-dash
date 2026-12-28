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
