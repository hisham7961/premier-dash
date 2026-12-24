export const meta = {
  name: 'one-independent-check',
  description: 'One independent reading of a finished piece: what breaks is shown by a probe, then mended in the same tree',
  phases: [
    { title: 'Read', detail: 'one reader a piece, who did not write it; every finding with a probe that shows it' },
    { title: 'Mend', detail: 'one engineer a piece reproduces, repairs or refuses each finding, with a test' },
  ],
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
          id: { type: 'string', description: 'short, such as net-1' },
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
const where = (c) => `/tmp/premier-v4/wt/${c.tree}, branch wt/${c.tree}, database pd_${c.tree}`
const small = 'Keep what you print small: every line is read again at each later step. Do not start agents, do not wait in loops, end your background programs.'
return await pipeline(
  args.checks,
  (c) => agent(
    `You read a piece of Premier Dash (Laravel, Vue, Flutter) that somebody else has just built, and find what breaks its promises. The code stands in ${where(c)}. You change nothing in it but probes of your own in backend/tests/Feature/Zz/ (or a scratch folder under /tmp/premier-v4/tmp/), which stay uncommitted.\n` +
    `Read first: docs/v5/handoff/RULES.md (how tests are run here), /tmp/premier-v4/reports5/${c.report}.md, and the paragraphs named below. Then try to break it, in this order and once through; this is one bounded reading and not an audit without an end:\n${c.ask}\n` +
    `A finding counts when a probe shows it: write the probe, run it, say what it printed. What you only suspect goes in with shown=false. Do not report matters of taste, missing pages that another piece builds, or what the report already names as open. The more a fault could cost (a leak between companies, a door into the inner network, a wrong sum of money, spending without a budget, something invented and told as a fact), the earlier it stands in the list.\n${small}\n` +
    'Never try to go around the proxy of this container, never contact anybody, never enter a real address, name or key of the owner anywhere. End with the structured answer.',
    { label: `${c.tree}: read`, phase: 'Read', effort: 'high', schema: FOUND, ...(c.reader ? { agentType: c.reader } : {}) },
  ),
  (found, c) => {
    if (!found) return { check: c.tree, found: null, mended: null }
    if (!found.findings.length) { log(`${c.tree}: nothing found`); return { check: c.tree, found, mended: null } }
    return agent(
      `You are a senior engineer on Premier Dash (Laravel, Vue, Flutter). An independent reader went over the piece in ${where(c)} and found what stands below. Read docs/v5/handoff/RULES.md and /tmp/premier-v4/reports5/${c.report}.md first.\n` +
      `For each finding: reproduce it yourself, judge whether the promise it names is one the product really makes, then repair the cause at the smallest place that holds for every way in, look for the same fault elsewhere in the piece, and keep one proper test whose name says what holds now. Refuse what you cannot reproduce or what is no fault, with your reason. Low findings are repaired when the repair is small; otherwise say so in "open".\n` +
      'Faults are never named in commit messages, tests or documents: they say what holds now. Never weaken a test. Take the probes of the reader away (backend/tests/Feature/Zz/) when you are done.\n' +
      `The findings: ${JSON.stringify(found.findings)}\n` +
      `${small} Run the tests of the piece and tests/Architecture before you commit. Add to /tmp/premier-v4/reports5/${c.report}.md a last section "After the independent reading" of at most 15 lines. Answer with the structured hand-in.`,
      { label: `${c.tree}: mend`, phase: 'Mend', effort: 'high', schema: MENDED },
    ).then((m) => ({ check: c.tree, found, mended: m }))
  },
)
