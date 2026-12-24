export const meta = {
  name: 'v5-phone',
  description: 'The pages of the strategic center on the phone: each engineer a few pieces, one independent reading, and what it found mended',
  phases: [
    { title: 'Build', detail: 'the pages of a few pieces in Flutter' },
    { title: 'Read', detail: 'one reader who did not build them' },
    { title: 'Mend', detail: 'each finding reproduced, repaired or refused' },
  ],
}
const HAND = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    done: { type: 'array', items: { type: 'string' }, description: 'which pages stand, one short line each, at most 20' },
    open: { type: 'array', items: { type: 'string' }, description: 'what is not finished or stays on the web, with the reason, at most 10' },
    look_at: { type: 'array', items: { type: 'string' }, description: 'shared files touched, answers of the server a phone lacks something in, what the lead has to settle' },
    tests: { type: 'string', description: 'which tests were run, with the last line of their output' },
  },
  required: ['commit', 'done', 'open', 'tests'],
}
const FOUND = {
  type: 'object',
  properties: {
    findings: {
      type: 'array',
      maxItems: 12,
      items: {
        type: 'object',
        properties: {
          id: { type: 'string' }, severity: { type: 'string', enum: ['critical', 'high', 'medium', 'low'] }, title: { type: 'string' },
          where: { type: 'string', description: 'file:line' }, what_happens: { type: 'string', description: 'input or state, and the wrong result, in at most 80 words' },
          promise: { type: 'string' }, shown: { type: 'boolean', description: 'true only when a probe was run and shows it' }, repair: { type: 'string' },
        },
        required: ['id', 'severity', 'title', 'where', 'what_happens', 'promise', 'shown', 'repair'],
      },
    },
    held: { type: 'array', items: { type: 'string' } },
    not_tried: { type: 'array', items: { type: 'string' } },
  },
  required: ['findings', 'held', 'not_tried'],
}
const MENDED = {
  type: 'object',
  properties: {
    commit: { type: 'string' },
    mended: { type: 'array', items: { type: 'string' }, description: 'finding, what holds now, name of the test' },
    refused: { type: 'array', items: { type: 'string' } },
    open: { type: 'array', items: { type: 'string' } },
    look_at: { type: 'array', items: { type: 'string' } },
    tests: { type: 'string' },
  },
  required: ['commit', 'mended', 'refused', 'open', 'tests'],
}
const small = 'Keep what you print small: every line is read again at each later step. Do not start agents, do not wait in loops, end your background programs. Never weaken a test. Run single test files or the folder of the center with --concurrency=2, never the whole suite: other engineers work on this machine.'
const where = (one) => `in /tmp/premier-v4/wt/${one.name}, branch wt/${one.name}, database pd_${one.name}`
const lists = (one) => one.of.map((p) => `"${p}"`).join(', ')
return await pipeline(
  args.phones,
  (one) => agent(
    `You are a senior Flutter engineer on Premier Dash (Laravel, Vue, Flutter). You build the pages of the phone for these pieces of V5, the Strategic Intelligence Center: ${lists(one)}. You work ${where(one)}. Their server and their web pages stand in the same tree.\n` +
    'Read, in this order and once: .claude/skills/premier-ui-excellence/SKILL.md (what it says of the phone), docs/v5/handoff/RULES.md, docs/v5/handoff/briefs/phone2.md, /tmp/premier-v4/reports5/phone1.md and mobile/lib/ui/screens/strategy/README.md (the frame, the desk, the shared parts, how a page is listed). ' +
    `Then for one piece at a time, and not all at once: /tmp/premier-v4/reports5/<piece>-server.md, <piece>.md beside it, its brief in docs/v5/handoff/briefs/ and its pages in backend/resources/js/pages/strategy/. Build it, test it, commit it, then open the next.\n` +
    'Every page of the web has its page here with the same facts, states, reasons and acts, in the shape of a phone: lists that load by page, a record as sections, comparing as swiped cards, a chart with a sentence that says what it shows, forms only where a phone is used for them (confirm, refuse, approve with password, acknowledge, snooze, ask, note, choose what is watched). What stays on the web goes into strategyWebOnly and into docs/v5/NAVIGATION_AND_PARITY.md with its reason. ' +
    'Arabic from right to left and English, light and dark, narrow screens, large text; nothing yet, partly known, off, not permitted, failed. What is not known is told with its reason and never as nought; what is withheld says that it is; an answer to what was in view before is dropped. Texts of the server come as they are stored; the rest goes to l10n/strategy/<piece>.dart in both languages, with the words of the web.\n' +
    `Take the pages you build out of mobile/test/strategy_still_to_come.dart (python3 tools/v5/phone_waits.py says what waits). Tests: one for each repository with answers of the real shape, states and refusals, and one for each kind of page.\n` +
    (one.build ? one.build + '\n' : '') +
    `Hand in /tmp/premier-v4/reports5/${one.name}.md (at most 40 lines) and /tmp/premier-v4/rows5/${one.name}.json with the rows of these pieces that were waiting for the phone alone (python3 tools/v5/matrix.py --list <piece> --open), checked with --check. Take git merge --no-edit wt/int once more before you hand in. ${small} When it stands, is committed and tested, answer with the structured hand-in.`,
    { label: `${one.name}: build`, phase: 'Build', effort: 'high', schema: HAND },
  ),
  (built, one) => agent(
    `You read pages of the phone app of Premier Dash (Flutter) that somebody else has just built for these pieces of the Strategic Intelligence Center: ${lists(one)}. The code stands ${where(one)}. You change nothing in it but probes of your own in mobile/test/zz/, which stay uncommitted.\n` +
    `Read first: docs/v5/handoff/RULES.md, docs/v5/handoff/briefs/phone2.md, /tmp/premier-v4/reports5/${one.name}.md, and of each piece its /tmp/premier-v4/reports5/<piece>-server.md. Then compare page by page with the web (backend/resources/js/pages/strategy/) and with what the server really answers (its views in backend/app/Http/Support and its tests), once through:\n` +
    '1. A field read under another name or as another type than the server sends, a state or a refusal the page does not know, something unknown or withheld shown as nought, as empty or as fine, an amount without its currency, a day without its year or of another clock.\n' +
    '2. An act that sends another shape than the server takes, that is offered to somebody who may not, that goes out twice, that needs the password or a second factor and does not ask for it, that approves something other than what is on the screen (digest, revision).\n' +
    '3. An answer that arrives after the company, the companies or the person changed; a kept page after a right was taken away; a link that opens another company; a page of the web that is missing here without a reason in the list.\n' +
    '4. Arabic: axes, arrows, order, plural forms, numbers; words that differ from the web for the same thing. Large text on a narrow screen: what is cut or runs over.\n' +
    (one.read ? one.read + '\n' : '') +
    `A finding counts when a probe or the two files side by side show it. No matters of taste, nothing the report already names as open. ${small} End with the structured answer.`,
    { label: `${one.name}: read`, phase: 'Read', effort: 'high', schema: FOUND },
  ).then((found) => ({ name: one.name, built, found })),
  (so, one) => {
    if (!so.found || !so.found.findings.length) { log(`${one.name}: the reading found nothing`); return { ...so, mended: null } }
    return agent(
      `You are a senior Flutter engineer on Premier Dash. An independent reader went over the pages of the phone for ${lists(one)} ${where(one)} and found what stands below. Read docs/v5/handoff/RULES.md and /tmp/premier-v4/reports5/${one.name}.md first.\n` +
      'For each finding: see it for yourself, repair the cause at the smallest place that holds for every page, look for the same fault in the other pages of these pieces, and keep one proper test whose name says what holds now. Refuse what is no fault, with your reason. Faults are never named in commit messages, tests or documents: they say what holds now. Take the probes of the reader away (mobile/test/zz/) when you are done.\n' +
      `The findings: ${JSON.stringify(so.found.findings)}\n` +
      `${small} First take the joined tree in: git merge --no-edit wt/int. Run the tests of the center on the phone and dart analyze before the last commit. Bring /tmp/premier-v4/reports5/${one.name}.md and /tmp/premier-v4/rows5/${one.name}.json up to date. Answer with the structured hand-in.`,
      { label: `${one.name}: mend`, phase: 'Mend', effort: 'high', schema: MENDED },
    ).then((m) => ({ ...so, mended: m }))
  },
)
