/*
 * The kinds of case, where each is heard, and what has to be known before it reaches a stage.
 */
export const CASE_TYPES = ['violation', 'dispute', 'claim', 'objection', 'appeal', 'proceeding'];
/** These contest something, and have to say what. */
export const CONTESTING = ['objection', 'appeal'];
export const FORUMS = ['authority', 'court', 'arbitration', 'between_the_parties'];
export const SIDES = ['brought_by_us', 'brought_against_us'];
export const STAGES = ['draft', 'lodged', 'under_review', 'pleadings', 'hearing_set', 'awaiting_decision', 'decided', 'settled', 'withdrawn', 'lapsed'];
export const RISK_LINKS = ['concerns', 'contests_penalty', 'arose_from'];

const CLOSED = ['decided', 'settled', 'withdrawn', 'lapsed'];
/** Nobody files these. They are found, or they arise. */
const NEVER_FILED = ['violation', 'dispute'];

/** What the server has to be told with a stage, and what it may be. A day already on record is not asked again. */
export function stageAsks(one, stage) {
    const filing = !one.filed_on && !NEVER_FILED.includes(one.type) && ['lodged', 'decided'].includes(stage);

    return {
        filing,
        hearing: stage === 'hearing_set',
        decision: stage === 'decided',
        deadline: stage !== '' && !CLOSED.includes(stage),
    };
}

/** The next step against a decision: an objection to what an authority found, an appeal from anything later. */
export const contestOf = (type) => (type === 'violation' ? 'objection' : 'appeal');

/** The colour behind a stage's own word: a case that is running, or one that is not. */
export const stageTone = (one) => (one.is_closed || one.stage === 'draft' ? 'neutral' : 'info');
