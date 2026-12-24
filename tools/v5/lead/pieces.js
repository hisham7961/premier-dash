export const meta = {
  name: 'v5-pieces',
  description: 'Pieces of V5, each in a tree of its own: server half, web pages, one independent reading, and what it found mended',
  phases: [
    { title: 'Server', detail: 'tables, engines, addresses and their tests' },
    { title: 'Pages', detail: 'the pages of the web on those addresses' },
    { title: 'Read', detail: 'one reader who did not build it; every finding with a probe' },
    { title: 'Mend', detail: 'one engineer reproduces, repairs or refuses each finding' },
  ],
}
const HAND = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    done: { type: 'array', items: { type: 'string' }, description: 'what stands now, one short line each, at most 14' },
    contracts: { type: 'array', items: { type: 'string' }, description: 'classes, routes, parts others may call, one line each with its signature, at most 20' },
    open: { type: 'array', items: { type: 'string' }, description: 'rows or parts not finished, with the reason, at most 10' },
    look_at: { type: 'array', items: { type: 'string' }, description: 'shared files touched, changed contracts, what the lead has to settle' },
    tests: { type: 'string', description: 'which tests were run, with the last line of their output' },
  },
  required: ['commit', 'done', 'contracts', 'open', 'tests'],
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
          id: { type: 'string' },
          severity: { type: 'string', enum: ['critical', 'high', 'medium', 'low'] },
          title: { type: 'string' },
          where: { type: 'string', description: 'file:line' },
          what_happens: { type: 'string', description: 'input or state, and the wrong result, in at most 80 words' },
          promise: { type: 'string', description: 'the sentence of the specification, the directive or the rules it breaks' },
          probe: { type: 'string', description: 'path of the probe and what it printed' },
          shown: { type: 'boolean', description: 'true only when the probe was run and shows it' },
          repair: { type: 'string', description: 'the smallest repair that holds, and where else the same fault sits' },
        },
        required: ['id', 'severity', 'title', 'where', 'what_happens', 'promise', 'shown', 'repair'],
      },
    },
    held: { type: 'array', items: { type: 'string' }, description: 'what was tried and held, one line each, at most 20' },
    not_tried: { type: 'array', items: { type: 'string' }, description: 'what could not be tried here, with the reason' },
  },
  required: ['findings', 'held', 'not_tried'],
}
const MENDED = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    mended: { type: 'array', items: { type: 'string' }, description: 'finding, what holds now, name of the test' },
    refused: { type: 'array', items: { type: 'string' }, description: 'finding and the reason, with what was tried to reproduce it' },
    open: { type: 'array', items: { type: 'string' }, description: 'what is not repaired and why' },
    look_at: { type: 'array', items: { type: 'string' }, description: 'shared files or contracts changed, that other pieces have to know' },
    tests: { type: 'string', description: 'which tests were run, with the last line of their output' },
  },
  required: ['commit', 'mended', 'refused', 'open', 'tests'],
}
const small = 'Keep what you print small: every line is read again at each later step. Do not start agents, do not wait in loops, end your background programs. Never weaken a test. The database is always named (DB_DATABASE), never the default one.'
const where = (p) => `in /tmp/premier-v4/wt/${p}, branch wt/${p}, database pd_${p}`
const also = (p, k) => (args.also && args.also[p] && args.also[p][k] ? args.also[p][k] + '\n' : '')
const everyPiece =
  '1. Whose it is: a record of another company by its number, through a list, a search, a notice, a brief, an export, a job, a score; a person who holds the company in part, without a permission a conclusion rests on (`needs`), whose right was taken away a moment ago; an adviser from outside; the door of a group. What is withheld is told as withheld and tells nothing else.\n' +
  '2. Is it true: something unknown told as nought or as "none", a guess told as a fact, a day or a source that is not the one of the figure, an old thing told as today\'s, a word that claims more than the evidence, a gap filled with a general sentence, a failure that looks like quiet.\n' +
  '3. Sums and comparisons, worked out by hand beside the engine: currency, unit, pack, period, share of what, rounding, a missing part.\n' +
  '4. Twice, at once, half: the same find told twice, two people on one record, a job that dies in the middle and goes on, an approval used for something changed since.\n' +
  '5. What it must never do: write to Odoo, act outside, contact, publish, spend without a budget, activate a rule, send a name or a figure of the company into a search.\n' +
  '6. The pages: each state (nothing yet, partly known, off, not permitted, failed) and both languages, by reading the page beside the address it asks.\n'
return await pipeline(
  args.pieces,
  (p) => agent(
    `You are a senior engineer on Premier Dash (Laravel, Vue, Flutter). You build the server half of the piece "${p}" of V5, the Strategic Intelligence Center, ${where(p)}.\n` +
    `Read, in this order and once: docs/v5/handoff/RULES.md, docs/v5/ARCHITECTURE_AND_REUSE.md, docs/v5/handoff/briefs/${p}.md, /tmp/premier-v4/reports5/core-contracts.md and core.md beside it (what the contracts are now and how they are called), your rows (python3 tools/v5/matrix.py --list ${p}), and the paragraphs of docs/specifications/MASTER_V5.md your brief names.\n` +
    `Build everything of the piece that is not a page: tables, models, engines, addresses with strict requests and answers, texts of the server in both languages, jobs, what it adds to the common surfaces of section 4, rows of PageRegistry, tests. Commit as parts work.\n` +
    `Another engineer builds the pages after you, in the same tree, and the phone comes later on the same addresses. Write for both /tmp/premier-v4/reports5/${p}-server.md (at most 90 lines): every address with its permission, what it takes, the shape of its answer with one short example, its states and refusals, and what of the brief a page has to show. Write /tmp/premier-v4/rows5/${p}.json with every row of the piece (rows that wait for the page as partial).\n` +
    also(p, 'server') + small + ' When it stands, is committed and tested, answer with the structured hand-in.',
    { label: `${p}: server`, phase: 'Server', effort: 'high', schema: HAND },
  ),
  (server, p) => agent(
    `You are a senior engineer on Premier Dash (Laravel, Vue 3). You build the web pages of the piece "${p}" of V5, the Strategic Intelligence Center, ${where(p)}. The server half stands in the same tree.\n` +
    `First take the joined tree in: git merge --no-edit wt/int, and DB_DATABASE=pd_${p} php artisan migrate --force.\n` +
    `Read, in this order and once: .claude/skills/premier-ui-excellence/SKILL.md, docs/v5/handoff/RULES.md, /tmp/premier-v4/reports5/web-1.md and web.md beside it (the shell, the shared parts and how a page is listed), docs/v5/handoff/briefs/${p}.md, /tmp/premier-v4/reports5/${p}-server.md, your rows (python3 tools/v5/matrix.py --list ${p}) and the paragraphs of docs/specifications/MASTER_V5.md that say what is shown.\n` +
    `Build every page of the piece in Arabic and English, right to left and left to right, light and dark, for a wide and a narrow screen, with its states: nothing yet, partly known, off, not permitted, failed. A page is built out of the shared parts; a part another piece needs as well goes to the shared ones. Where an address lacks something a page needs, add it on the server with its test. Tests of the pages as the others in the tree. Look at your pages in a browser once with invented records and mend what is wrong; the shell's report says how.\n` +
    `Hand in /tmp/premier-v4/reports5/${p}.md (at most 60 lines: what stands from the database to the screen, how others call it, what a reader has to know) and /tmp/premier-v4/rows5/${p}.json with every row of the piece as it is now, checked with python3 tools/v5/matrix.py --check.\n` +
    also(p, 'pages') +
    (server ? '' : 'The engineer before you ended without a hand-in: look at git log and git status first and finish the server half.\n') + small + ' When it stands, is committed and tested, answer with the structured hand-in.',
    { label: `${p}: pages`, phase: 'Pages', effort: 'high', schema: HAND },
  ).then((r) => ({ piece: p, server, pages: r })),
  (built, p) => agent(
    `You read a piece of Premier Dash (Laravel, Vue, Flutter) that somebody else has just built, and find what breaks its promises. The code stands ${where(p)}. You change nothing in it but probes of your own in backend/tests/Feature/Zz/ (or a scratch folder under /tmp/premier-v4/tmp/), which stay uncommitted.\n` +
    `Read first: docs/v5/handoff/RULES.md (how tests are run here), docs/v5/handoff/briefs/${p}.md, /tmp/premier-v4/reports5/${p}.md and ${p}-server.md beside it, and the paragraphs of docs/specifications/MASTER_V5.md the brief names. Then try to break it, once through; this is one bounded reading and not an audit without an end:\n${everyPiece}${also(p, 'read')}` +
    `A finding counts when a probe shows it: write the probe, run it, say what it printed. What you only suspect goes in with shown=false. Do not report matters of taste, missing parts that another piece builds, or what the report already names as open. The more a fault could cost, the earlier it stands in the list.\n${small}\n` +
    'Never try to go around the proxy of this container, never contact anybody, never enter a real address, name or key of the owner anywhere. End with the structured answer.',
    { label: `${p}: read`, phase: 'Read', effort: 'high', schema: FOUND },
  ).then((found) => ({ ...built, found })),
  (so, p) => {
    if (!so.found || !so.found.findings.length) { log(`${p}: the reading found nothing`); return { ...so, mended: null } }
    return agent(
      `You are a senior engineer on Premier Dash (Laravel, Vue, Flutter). An independent reader went over the piece "${p}" ${where(p)} and found what stands below. Read docs/v5/handoff/RULES.md and /tmp/premier-v4/reports5/${p}.md first.\n` +
      `For each finding: reproduce it yourself, judge whether the promise it names is one the product really makes, then repair the cause at the smallest place that holds for every way in, look for the same fault elsewhere in the piece, and keep one proper test whose name says what holds now. Refuse what you cannot reproduce or what is no fault, with your reason. Low findings are repaired when the repair is small; otherwise say so in "open".\n` +
      'Faults are never named in commit messages, tests or documents: they say what holds now. Take the probes of the reader away (backend/tests/Feature/Zz/) when you are done.\n' +
      `The findings: ${JSON.stringify(so.found.findings)}\n` +
      `${small} First take the joined tree in: git merge --no-edit wt/int, and DB_DATABASE=pd_${p} php artisan migrate --force. Run the tests of the piece and tests/Architecture before the last commit. Bring /tmp/premier-v4/reports5/${p}.md up to date with a last section "After the independent reading" of at most 15 lines, and /tmp/premier-v4/rows5/${p}.json. Answer with the structured hand-in.`,
      { label: `${p}: mend`, phase: 'Mend', effort: 'high', schema: MENDED },
    ).then((m) => ({ ...so, mended: m }))
  },
)
