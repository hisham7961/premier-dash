export const meta = {
  name: 'v5-seams',
  description: 'The places where the pieces of V5 meet: each job built in a tree of its own, one independent reading, and what it found mended',
  phases: [
    { title: 'Build', detail: 'one engineer a job' },
    { title: 'Read', detail: 'one reader who did not build it' },
    { title: 'Mend', detail: 'each finding reproduced, repaired or refused' },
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
  args.jobs,
  (p) => agent(
    `You are a senior engineer on Premier Dash (Laravel, Vue, Flutter). The pieces of V5, the Strategic Intelligence Center, stand and are joined; you build the job "${p}", a place where they meet, ${where(p)}.\n` +
    `Read, in this order and once: docs/v5/handoff/RULES.md, /tmp/premier-v4/briefs5/${p}.md (your order), section 4 of docs/v5/ARCHITECTURE_AND_REUSE.md, and of the pieces your order names the report /tmp/premier-v4/reports5/<piece>-server.md, each only when you come to it.\n` +
    `Build it whole, test it, commit as parts work. A test that stands is changed only where your order changes what it holds. Give your helper scripts a folder of your own, /tmp/premier-v4/tmp/${p}: the scratchpad is shared with others.\n` +
    `Hand in /tmp/premier-v4/reports5/${p}.md (at most 50 lines: what holds now, how others call it, what a reader has to know, what stays open and why) and /tmp/premier-v4/rows5/${p}.json with the rows you settled, checked with python3 tools/v5/matrix.py --check. Take git merge --no-edit wt/int once more before you hand in.\n` +
    also(p, 'build') + small + ' When it stands, is committed and tested, answer with the structured hand-in.',
    { label: `${p}: build`, phase: 'Build', effort: 'high', schema: HAND },
  ).then((r) => ({ job: p, built: r })),
  (built, p) => agent(
    `You read a job of Premier Dash (Laravel, Vue, Flutter) that somebody else has just built, and find what breaks its promises. The code stands ${where(p)}. You change nothing in it but probes of your own in backend/tests/Feature/Zz/ (or a folder under /tmp/premier-v4/tmp/${p}-read/), which stay uncommitted.\n` +
    `Read first: docs/v5/handoff/RULES.md (how tests are run here), /tmp/premier-v4/briefs5/${p}.md (what was ordered), /tmp/premier-v4/reports5/${p}.md, and the commits of the branch (git log wt/int..HEAD). Then try to break it, once through; this is one bounded reading and not an audit without an end:\n${everyPiece}${also(p, 'read')}` +
    `A finding counts when a probe shows it: write the probe, run it, say what it printed. What you only suspect goes in with shown=false. Do not report matters of taste or what the report already names as open. The more a fault could cost, the earlier it stands in the list.\n${small}\n` +
    'Never try to go around the proxy of this container, never contact anybody, never enter a real address, name or key of the owner anywhere. End with the structured answer.',
    { label: `${p}: read`, phase: 'Read', effort: 'high', schema: FOUND },
  ).then((found) => ({ ...built, found })),
  (so, p) => {
    if (!so.found || !so.found.findings.length) { log(`${p}: the reading found nothing`); return { ...so, mended: null } }
    return agent(
      `You are a senior engineer on Premier Dash (Laravel, Vue, Flutter). An independent reader went over the job "${p}" ${where(p)} and found what stands below. Read docs/v5/handoff/RULES.md, /tmp/premier-v4/briefs5/${p}.md and /tmp/premier-v4/reports5/${p}.md first.\n` +
      `For each finding: reproduce it yourself, judge whether the promise it names is one the product really makes, then repair the cause at the smallest place that holds for every way in, look for the same fault elsewhere, and keep one proper test whose name says what holds now. Refuse what you cannot reproduce or what is no fault, with your reason. Low findings are repaired when the repair is small; otherwise say so in "open".\n` +
      'Faults are never named in commit messages, tests or documents: they say what holds now. Take the probes of the reader away (backend/tests/Feature/Zz/) when you are done.\n' +
      `The findings: ${JSON.stringify(so.found.findings)}\n` +
      `${small} First take the joined tree in: git merge --no-edit wt/int, and DB_DATABASE=pd_${p} php artisan migrate --force. Run the tests of what you changed and tests/Architecture before the last commit. Bring /tmp/premier-v4/reports5/${p}.md and /tmp/premier-v4/rows5/${p}.json up to date. Answer with the structured hand-in.`,
      { label: `${p}: mend`, phase: 'Mend', effort: 'high', schema: MENDED },
    ).then((m) => ({ ...so, mended: m }))
  },
)
