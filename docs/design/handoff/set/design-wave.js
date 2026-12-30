export const meta = {
  name: 'design-wave',
  description: 'Pieces of the redesign of Premier Dash, several beside each other: each built in short parts one after another in its own tree, judged by others with the pictures in hand, mended, judged again',
  phases: [
    { title: 'Build', detail: 'six to ten pages a designer, each to its end, handed over and proven on GitHub' },
    { title: 'Judge', detail: 'somebody who did not build them, page by page, with the pictures in hand' },
    { title: 'Mend', detail: 'what was sent back is thought again; what the proofs name is put back or gets its reason' },
    { title: 'Judge again', detail: 'only what was sent back, and the reasons written since' },
  ],
}
const { lanes, pieces } = __DATA__
const line = (what, n) => ({ type: 'array', items: { type: 'string' }, maxItems: n, description: what })
const BUILT = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit of the branch' },
    pages: line('each page that stands: its name, and what leads it now, in one short line', 40),
    runs: line('each proof handed over whose words nobody has worked through yet: "RUN: the pages in it"', 8),
    settled: line('what was settled that whoever takes the next pages has to follow', 8),
    left: line('what is not finished or weak: the page first, then the reason', 24),
  },
  required: ['commit', 'pages', 'runs', 'settled', 'left'],
}
const JUDGED = {
  type: 'object',
  properties: {
    commit: { type: 'string' },
    passed: line('names of the lines that pass and were written', 140),
    mended: line('what the judge mended, a short line each', 30),
    back: {
      type: 'array', maxItems: 24, description: 'what goes back, the gravest first',
      items: { type: 'object', properties: { page: { type: 'string' }, what: { type: 'string', description: 'what is wrong and where, at most 50 words' }, wanted: { type: 'string', description: 'what would pass' } }, required: ['page', 'what', 'wanted'] },
    },
    everywhere: line('what goes wrong on many pages and belongs into a shared part', 6),
    runs: line('proofs handed over whose words nobody has worked through yet: "RUN: the pages in it"', 8),
  },
  required: ['commit', 'passed', 'mended', 'back', 'everywhere', 'runs'],
}
const list = (some) => some.map((one) => `- ${one}`).join('\n')

async function piece(P) {
  const maker = P.phone ? 'mobile-designer' : 'web-designer'
  const effort = P.effort ?? 'high'
  const first = `You are a head of ${P.phone ? 'mobile design who builds (Flutter: iOS, Android, tablet)' : 'web design who builds (Vue 3)'} on the redesign of Premier Dash, the owner's private control room for several companies, Arabic first.\n` +
    `Read /tmp/premier-v4/tmp/design/BRIEF.md first and keep to it: what to read, how to work fast, when a page stands, how to end. KEY=${P.key} · CENTER=${P.center} · PORT=${P.port} · your tree: /tmp/premier-v4/wt/${P.key} (begin with \`bash /tmp/premier-v4/tools/fresh.sh ${P.key}\`; others may have worked in it before you: \`git log --oneline -8\`, docs/design/handoff/notes/${P.key}.md in it).\nThe piece: ${P.title}.${P.say ? ` ${P.say}` : ''}\n`
  let runs = [...(P.runs ?? [])]
  const settled = [], left = [], built = []

  for (const [i, part] of (P.parts ?? []).entries()) {
    const isLast = i === P.parts.length - 1
    const one = await agent(
      `${first}\n**Your part (${i + 1} of ${P.parts.length}): ${part.pages}**\n${part.say ?? ''}\n` +
      (settled.length > 0 ? `\nSettled by whoever worked before you in this piece:\n${list(settled.slice(-8))}\n` : '') +
      (runs.length > 0 ? `\nProofs of the pages before yours that nobody has worked through. Read them once your own pages stand (they may still run when you begin), put back what was lost, write the reasons for what was meant:\n${list(runs)}\n` : '') +
      (isLast && left.length > 0 ? `\nLeft over by those before you, yours after your own pages:\n${list(left)}\n` : '') +
      '\nTake the pages one after another, each to its end: thought anew, seen, its line and those of its dialogs, filters and parts written (`node /tmp/premier-v4/tools/mine.mjs KEY` names them), committed; not all of them half. Hand over with proof.sh when they stand, four or five pages to a specification and several specifications in one call, so that they are proven side by side; do not wait for the answer. If the room runs out, say honestly which pages are untouched: a page that only took new clothes is untouched. End with the structured hand-in.',
      { label: `${P.key}: build ${i + 1}/${P.parts.length}`, phase: 'Build', agentType: maker, effort, schema: BUILT },
    )
    if (!one) { log(`${P.key}: part ${i + 1} ended without a hand-in; the next goes on from what is committed`); left.push(`Part ${i + 1} (${part.pages}) ended without a hand-in: git log and the notes say how far it came`); continue }
    if (isLast) left.length = 0
    built.push(one); runs = one.runs; settled.push(...one.settled); left.push(...one.left)
    log(`${P.key} build ${i + 1}/${P.parts.length}: ${one.pages.length} pages stand, ${one.left.length} things left`)
  }

  const judge = (pages, say, again) => agent(
    `${first}\nYou **judge**, and did not build any of this; BRIEF.md, "Judging", says how. ${again ? 'These went back once and were mended; judge them again, and with them every reason written into `known/` since' : 'Your pages'}: ${pages}\n${say ? `${say}\n` : ''}` +
    (runs.length > 0 ? `Proofs of these pages, as far as they ran (\`told.sh RUN\`, \`left.py\`): ${runs.join(' · ')}\n` : '') +
    `Open the pages yourself (dev.sh, snap.mjs, the release before on 8400${P.phone ? '; phone.sh for the app' : ''}), before beside after. Mend at once what takes minutes, in a commit of its own, and look at it again. Write a judgement for every line that passes: the pages, and the dialogs, drawings and parts of these pages that have lines of their own (\`node /tmp/premier-v4/tools/mine.mjs KEY\` names every line of the piece without a judge, those counted as \`shared\` too), each in words that fit it alone. A line whose maker has not said why it is as it is goes back for its words, and is judged all the same if it stands well. What needs a page built anew goes into \`back\`. Then hand over: \`proof.sh KEY PAGES\` where you changed pages, \`proof.sh --join KEY\` where you only judged. End with the structured hand-in.`,
    { label: `${P.key}: judge${again ? ' again' : ''}`, phase: again ? 'Judge again' : 'Judge', agentType: maker, effort, schema: JUDGED },
  )
  const judged = []
  for (const one of P.judge ?? []) {
    const said = await judge(one.pages, one.say, false)
    if (!said) { log(`${P.key}: a judge ended without a word`); left.push(`Not judged: ${one.pages}`); continue }
    judged.push(said); runs = [...new Set([...runs, ...said.runs])].slice(-8)
    log(`${P.key}: ${said.passed.length} lines pass, ${said.mended.length} things mended by the judge, ${said.back.length} sent back`)
  }

  const back = judged.flatMap((one) => one.back), everywhere = judged.flatMap((one) => one.everywhere)
  // Few things that came back and the proofs go to one agent; many are mended by one and closed by the next, so that neither carries the other's pages about.
  let mended = null, last = null
  const things = back.length + everywhere.length + left.length
  const sent = `1. What was sent back, the gravest first:\n${back.length > 0 ? JSON.stringify(back, null, 1) : '(nothing)'}\n${everywhere.length > 0 ? `What goes wrong on many pages, to be mended in the shared part:\n${list(everywhere)}\n` : ''}${left.length > 0 ? `What the builders left:\n${list(left)}\n` : ''}`
  const closing = (n) => `${n}. What the proofs name (${runs.join(' · ') || 'none is open'}): \`told.sh RUN\`, then \`left.py\`; what was lost goes back on the page, what was meant gets its reason, \`faults.md\` ends empty.\n${n + 1}. \`node /tmp/premier-v4/tools/mine.mjs ${P.key}\` names every line of this piece that still wants something, those counted as \`shared\` too: at your end none wants words or a look (\`mine.mjs ${P.key} --words\` is the sheet to fill in; \`line.mjs CENTER ${P.key} --same\` where the thing stands as it was judged and only its words were missing).\n`
  const wait = 'Hand over what you changed and work through the answer before you end (`proof.sh --wait RUN`, as often as it takes). Write no judgement. In `pages` name every page you changed. End with the structured hand-in.'
  const look = 'Look at each thing yourself before you change it; where the judge is wrong, say so in `settled`. '
  const finish = (what, label) => agent(`${first}\n${what}`, { label: `${P.key}: ${label}`, phase: 'Mend', agentType: maker, effort, schema: BUILT })
  if (things > 8) {
    mended = await finish(`**You mend what came back.** A severe judge went over the piece. In this order:\n${sent}${look}The proofs and the lines of the register are not yours: whoever comes after you closes them. Hand over what you changed with proof.sh and do not wait for its answer. Write no judgement. In \`pages\` name every page you changed. End with the structured hand-in.`, 'mend')
    if (mended) { runs = [...new Set([...runs, ...mended.runs])].slice(-10); left.length = 0; left.push(...mended.left) }
    const closed = await finish(`**You close the piece.** What a judge sent back was mended by somebody before you${mended ? `; it changed: ${mended.pages.join(' · ')}` : ', who ended without a hand-in: `git log` says how far it came'}. In this order:\n${left.length > 0 ? `What is still left, as far as it can be done:\n${list(left)}\n` : ''}${closing(1)}${look}${wait}`, 'close')
    if (closed) mended = { ...closed, pages: [...(mended?.pages ?? []), ...closed.pages] }
  } else if (things + runs.length > 0) {
    mended = await finish(`**You finish the piece.** A severe judge went over it. In this order:\n${sent}${closing(2)}${look}${wait}`, 'finish')
  }
  if (mended) {
    runs = mended.runs
    const again = [...new Set([...back.map(({ page }) => page), ...mended.pages.map((one) => one.split(/[:,]/)[0].trim())])]
    last = await judge(again.length > 0 ? again.join(', ') : 'none was changed', 'Look also for whatever of the piece has no judgement yet (`node /tmp/premier-v4/tools/mine.mjs KEY` names it), and give it one or say what is wrong with it.', true)
    if (last) log(`${P.key}: at the end ${last.passed.length} more lines pass, ${last.back.length} still go back`)
  }
  return { key: P.key, built: built.map(({ pages, left: rest }) => ({ pages: pages.length, left: rest })), back: back.length, mended: mended?.left ?? null, still: last?.back ?? (mended ? 'no last judge' : back), everywhere, runs: last?.runs ?? runs }
}

// Each lane takes the next piece as soon as it is free; the app of a tree holds much memory, so only some lanes take phones.
const queue = [...pieces]
const next = (kinds) => { const at = queue.findIndex((one) => kinds.includes(one.phone ? 'phone' : 'web')); return at < 0 ? null : queue.splice(at, 1)[0] }
const done = []
await parallel(lanes.map((kinds) => async () => { for (let P = next(kinds); P; P = next(kinds)) { try { done.push(await piece(P)) } catch (error) { log(`${P.key}: ${error.message}`); done.push({ key: P.key, error: error.message }) } } }))
return done
