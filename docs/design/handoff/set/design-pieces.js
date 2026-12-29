export const meta = {
  name: 'design-pieces',
  description: 'Pieces of the deep redesign, each in a tree of its own: redesigned page by page, judged by another with the pictures in hand, mended, judged again',
  phases: [
    { title: 'Redesign', detail: 'every page of the piece with its dialogs, forms and states, proven against the release before' },
    { title: 'Judge', detail: 'somebody who did not build it, screen by screen, with the pictures in hand' },
    { title: 'Mend', detail: 'what was sent back is thought again and proven again' },
    { title: 'Judge again', detail: 'only what was sent back' },
  ],
}
// args: { at_once, pieces: [{ key, center, base, title, phone, say }] }

// `say` may be short: the pages of a piece, what they are asked and what to watch stand in /tmp/premier-v4/tmp/design/pieces/KEY.md.
const line = (what, n) => ({ type: 'array', items: { type: 'string' }, maxItems: n, description: what })
const BUILT = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    pages: line('each page finished: its name, its question, what leads now', 60),
    parts: line('shared parts changed or added, that other pieces will meet', 24),
    settled: line('what was settled for the whole centre and has to be followed by whoever takes the next piece of it', 16),
    left: line('pages, dialogs or states of the piece that are not finished, with the reason', 40),
    proven: { type: 'string', description: 'which pages prove.mjs went through in every window, and what whole.md and faults.md say now' },
    tests: { type: 'string', description: 'which tests were run, with the last line of their output' },
  },
  required: ['commit', 'pages', 'parts', 'settled', 'left', 'proven', 'tests'],
}
const JUDGED = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'the commit that holds the judgements that were written' },
    passed: line('names of the pages that pass, with a line each in done/', 80),
    back: {
      type: 'array',
      maxItems: 40,
      description: 'what goes back to the engineer, the gravest first',
      items: {
        type: 'object',
        properties: {
          page: { type: 'string' },
          grave: { type: 'string', enum: ['lost', 'broken', 'not rethought', 'not the Control Room', 'unclear', 'unfinished'] },
          what: { type: 'string', description: 'what is wrong and where, in at most 60 words, with the picture it is seen in' },
          wanted: { type: 'string', description: 'what would pass' },
        },
        required: ['page', 'grave', 'what', 'wanted'],
      },
    },
    everywhere: line('what goes wrong on many pages at once and belongs into a shared part', 10),
  },
  required: ['commit', 'passed', 'back', 'everywhere'],
}

const pool = (n) => {
  let free = n
  const waiting = []
  return async (work) => {
    if (free > 0) free--
    else await new Promise((go) => waiting.push(go))
    try { return await work() } finally { waiting.length ? waiting.shift()() : free++ }
  }
}
const few = pool(args.at_once ?? 1)
const maker = (p) => (p.phone ? 'mobile-designer' : 'web-designer')
const first = (p) => `Read /tmp/premier-v4/tmp/design/WAVE.md first: it says what to read, how a page is thought anew, how it is proven and when it is finished. Wherever it says KEY, yours is \`${p.key}\`; CENTER is \`${p.center}\`${p.center.includes(' ') ? ' (each of them in turn, with its own files)' : ''}; BASE is \`${p.base}\`.${p.phone ? ' Your surface is the phone app (Flutter, iOS and Android, tablet as well): `prove.mjs … --phone`.' : ''}\n`

const judge = (p, only) => few(() => agent(
  `You judge a piece of the redesign of Premier Dash that somebody else has made: **${p.title}**. You are a severe head of design and you did not make it. The owner asked for a deep redesign of every surface and pays for nothing less; a line you close is closed for good.\n` +
  `Read docs/design/SYSTEM.md, docs/design/COVERAGE.md ("A surface is done when…"), the page of the centre in docs/design/pages/, .claude/skills/premier-ui-excellence/SKILL.md §2 to §8 and /tmp/premier-v4/tmp/design/WAVE.md in the tree /tmp/premier-v4/wt/${p.key} (branch wt/${p.key}; you change no source there, only your judgements).\n` +
  (only ? `You judge again, and only these pages, which were sent back and mended:\n${JSON.stringify(only)}\n` : `The pages of the piece: ${p.say}\n`) +
  `For each page open its pictures with the Read tool, before and after; WAVE.md ("Pictures and proof") says where they lie: what was proven on GitHub's machines under \`/tmp/premier-v4/tmp/design/away\` (\`before${p.phone ? '-phone' : ''}/pictures\`, \`after-design${p.phone ? '-phone' : ''}/${p.center.includes(' ') ? 'CENTER' : p.center}/pictures\`, \`found/\`), what was taken here under \`/tmp/premier-v4/tmp/design/pairs\` (\`before${p.phone ? '-phone' : ''}/pictures\`, \`after-${p.key}${p.phone ? '-phone' : ''}/${p.center.includes(' ') ? 'CENTER' : p.center}/pictures\`, \`sheets/${p.key}${p.phone ? '-phone' : ''}/${p.center.includes(' ') ? 'CENTER' : p.center}\`); the newer counts. At least Arabic wide and narrow, English once, dark once, and its states and dialogs where they were taken. Read \`whole.md\` and \`faults.md\`: a function, a figure or a word of meaning that is gone and has no reason sends the page back. Then ask: does the first screen answer the question; what leads; is it rethought or only dressed: lay before and after beside each other and name what moved, joined, folded or became a drawing; are the forms and dialogs thought anew too; is anything of the three struck-out things in it; would a tired owner find in five seconds on a phone what needs them; is something clipped, cramped, doubled or empty.\n` +
  `What passes gets \`"judged": { "by": "judge-${p.key}", "on": "2026-12-28", "words": "…" }\` in its line of docs/design/coverage/done/${p.center.includes(' ') ? 'CENTER' : p.center}.${p.key}.json: what you saw, in words that fit this page alone, never one sentence for many (today's date if it is later). What does not pass gets no line and goes into \`back\`. Do not send back matters of taste, and do not pass a page because it is a lot of work. Commit the judgements (message ends with the two lines of /tmp/premier-v4/attribution.txt, names no model); push nothing. Pictures that are missing you take yourself as WAVE.md says, through /tmp/premier-v4/tools/loud.sh. No agents of your own; print little. End with the structured answer.`,
  { label: `${p.key}: judge${only ? ' again' : ''}`, phase: only ? 'Judge again' : 'Judge', agentType: maker(p), effort: 'high', schema: JUDGED },
))

return await pipeline(
  args.pieces,
  (p) => few(() => agent(
    `You redesign one piece of Premier Dash, the owner's private control room for several companies (Laravel, Vue 3, Flutter; Arabic first): **${p.title}**.\n${first(p)}\n${p.say}\n\n` +
    'Take the pages one after another, each to its end (rethought, seen, whole, working, its line written, committed), and not all of them half. Hand over what is committed as WAVE.md says, so that it is joined and proven while you go on, and mend what the proof brings. When you cannot reach all of them, say honestly in `left` which are untouched: a page that only took new clothes is untouched. End with the structured hand-in, once the last proof is read.',
    { label: `${p.key}: redesign`, phase: 'Redesign', agentType: maker(p), effort: 'high', schema: BUILT },
  )),
  (built, p) => {
    if (!built) log(`${p.key}: ended without a hand-in; the judge looks at what is committed`)
    return judge(p, null).then((judged) => ({ key: p.key, built, judged }))
  },
  (so, p) => {
    const back = so.judged?.back ?? []
    const left = so.built?.left ?? []
    if (!back.length && !left.length) return so
    log(`${p.key}: ${so.judged?.passed?.length ?? 0} pass, ${back.length} sent back, ${left.length} were left`)
    return few(() => agent(
      `You go on with a piece of the redesign of Premier Dash: **${p.title}**, in the tree /tmp/premier-v4/wt/${p.key}, which holds the work of the engineer before you.\n${first(p)}\n${p.say}\n\n` +
      `A severe judge went over it with the pictures in hand. What was sent back, the gravest first:\n${JSON.stringify(back, null, 1)}\nWhat goes wrong on many pages at once:\n${JSON.stringify(so.judged?.everywhere ?? [])}\nWhat the engineer before you left:\n${JSON.stringify(left)}\n\n` +
      'Look at each yourself before you change it; where the judge is wrong, say so in `settled` and leave it. Mend shared parts first, then the pages, then take what was left, each to its end; hand over and have proven again what you changed, and read what the proof brings before you end. Write no judgement yourself. End with the structured hand-in.',
      { label: `${p.key}: mend`, phase: 'Mend', agentType: maker(p), effort: 'high', schema: BUILT },
    )).then((mended) => ({ ...so, mended }))
  },
  (so, p) => {
    if (!so.mended) return so
    const again = [...new Set([...(so.judged?.back ?? []).map((one) => one.page), ...(so.mended.pages ?? [])])]
    return again.length ? judge(p, again).then((last) => ({ ...so, last })) : so
  },
)
