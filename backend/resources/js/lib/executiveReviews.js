/* How the reviews the executives make together are told, wherever one is drawn. */
import { said } from './legalDuty.js';

export const STATE_TONES = { queued: 'neutral', running: 'info', finished: 'positive', incomplete: 'warning', failed: 'danger', refused: 'danger' };

export const STEP_TONES = { waiting: 'neutral', running: 'info', done: 'positive', refused: 'warning', failed: 'danger' };

/** `unknown` is no bad news and no good news. */
export const CONCLUSION_TONES = { unknown: 'neutral', action_needed: 'warning', nothing_found: 'positive' };

/** The page of one review. */
export const reviewPage = (review) => ({ name: 'legal.review', params: { review: review.id }, query: { entity: review.legal_entity_id } });

/**
 * Where something was read, with the version it was read under. The version of a set of rules is a
 * mark made from them, and the rules themselves are listed.
 */
export function engineOf(engine, { t, locale }) {
    if (!engine) return null;
    const plain = !engine.version || engine.version.startsWith('rules:');

    return t(`legal.workspace.review.${plain ? 'engineOnly' : 'engine'}`, { engine: said(engine, locale), version: engine.version });
}
