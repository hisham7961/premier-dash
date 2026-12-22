/*
 * The menus of the risk register and the case file offer what the dictionary has words for. The
 * server holds the dictionary to its own vocabulary, so a kind it gains shows up here as missing.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window ??= {};
const en = (await import('../i18n/en.js')).default.legal.risk;
const risk = await import('./legalRisk.js');
const cases = await import('./legalCase.js');

const same = (list, words) => assert.deepEqual([...list].sort(), Object.keys(words).sort());

test('every menu offers each of the words there is, and none there is not', () => {
    same(risk.SEVERITIES, en.severity);
    same(risk.LIKELIHOODS, en.likelihood);
    same(risk.STANDINGS, en.determination);
    same(risk.EVIDENCE_KINDS, en.evidenceKind);
    same(cases.CASE_TYPES, en.caseType);
    same(cases.FORUMS, en.caseForumKind);
    same(cases.SIDES, en.casePosture);
    same(cases.STAGES, en.caseStage);
    same(cases.RISK_LINKS, en.caseRiskLink);
});

test('a stage asks for the days it needs, and never for one already on record', () => {
    const appeal = { type: 'appeal', filed_on: null };

    assert.deepEqual(cases.stageAsks(appeal, 'lodged'), { filing: true, hearing: false, decision: false, deadline: true });
    assert.equal(cases.stageAsks({ ...appeal, filed_on: '2026-12-01' }, 'decided').filing, false);
    assert.equal(cases.stageAsks({ type: 'violation', filed_on: null }, 'decided').filing, false, 'nobody files a violation');
    assert.equal(cases.stageAsks(appeal, 'withdrawn').deadline, false);
});
