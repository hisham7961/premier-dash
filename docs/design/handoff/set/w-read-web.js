export const meta = {
  name: 'premier-reasons-read',
  description: 'Hands that built none of it read every reason of the law, the strategy and the workforce in the web of Premier Dash beside the release before, and put back what was truly lost',
  phases: [{ title: 'Read', detail: 'centre by centre, some twenty pages a hand' }, { title: 'Read again', detail: 'what was put back, by somebody else' }],
}
// args: { centers: ['legal', 'strategy', 'workforce'] } — one after another; a lane of its own for each where places are free.
const WHERE = { legal: ['rl0', 8552], strategy: ['rs0', 8553], workforce: ['rw0', 8554], enterprise: ['rn0', 8555] }
const names = (what, n) => ({ type: 'array', items: { type: 'string' }, maxItems: n, description: what })
const READ = {
  type: 'object',
  properties: {
    commit: { type: 'string' },
    read: names('pages whose every line was read, by their names alone', 90),
    back: names('what was truly lost and stands again: "page: what, and the test that holds it"', 40),
    needless: { type: 'number', description: 'reasons taken out because they hide nothing any more' },
    doubt: names('what you could not settle: the page first, then the reason', 20),
    everywhere: names('what was lost on many pages and belongs into a shared part', 6),
    untouched: names('pages of the centre nobody has read yet, by their names alone', 90),
  },
  required: ['commit', 'read', 'back', 'needless', 'doubt', 'everywhere', 'untouched'],
}
const AGAIN = { type: 'object', properties: { commit: { type: 'string' }, holds: names('what holds', 60), mended: names('what you mended', 30), open: names('what is still open: the page first', 20) }, required: ['commit', 'holds', 'mended', 'open'] }
const out = []
for (const center of args.centers) {
  const [key, port] = WHERE[center]
  const first = `You are a head of web design who builds (Vue 3) on the redesign of Premier Dash, the owner's private control room for several companies, Arabic first. You built none of the pages before you.\n` +
    `Read /tmp/premier-v4/tmp/design/BRIEF.md first and keep to it: how to work fast, how to end. KEY=${key} · CENTER=${center} · PORT=${port} · your tree: /tmp/premier-v4/wt/${key} (begin with \`bash /tmp/premier-v4/tools/fresh.sh ${key}\`).\n`
  const back = [], doubt = [], everywhere = []
  let left = null
  for (let n = 1; n <= 8; n++) {
    const one = await agent(
      `${first}\n**Your job (hand ${n}): read what the reasons of the ${center} centre hide.** The owner's first wish is that no function, no button and no meaning is lost. Every page was compared with the release before; where something was gone, whoever built the page wrote a reason into docs/design/coverage/known/${center}.*.json. Such a reason can hide a true loss: on another machine eight were found in two closed pieces.\n` +
      `In the root of your tree \`node /tmp/premier-v4/tools/hides.mjs ${center} ['^(PAGE|PAGE)$'] > /tmp/premier-v4/tmp/shots/${key}/hides.txt\` prints, page by page and reason by reason, what stands on the page no longer in any words: \`-\` nothing like it in the whole centre, \`/\` the figure or day is there under another name, \`~\` only on another page of the centre, \`?\` a question to the server not asked. \`-\` and \`/\` were read by the lead and hold. Nobody has read \`~\` and \`?\` yet: read them all, and with each reason ask whether its sentence is true of every line behind it.\n` +
      `Where a line is in doubt open the page in both releases: the one before stands on 8400, yours with \`XDB=pd_dcover bash /tmp/premier-v4/tools/dev.sh ${key} ${port}\`; \`node /tmp/premier-v4/tools/who.mjs READER=/path\` (run in your tree, AFTER=${port}) says what one reader finds in both, \`snap.mjs\` takes pictures, the source of the release before is /tmp/premier-v4/wt/before. The worst losses lie in states no walk meets, so then read the code of both releases beside each other, page by page and state by state: an empty list, one row alone, one day alone, an act refused, never tested, put off, called off or decided elsewhere, a figure not known, somebody without the right. \`python3 /tmp/premier-v4/tools/sayable.py web '^(PAGE|PAGE)$' --beside\`, in the root of your tree, prints every sentence a page could say before in ANY state and cannot say any more, with the lines round it in both sources. The lead read that list for every page of the web on 1 January and put back what was lost; what the list cannot see is yours: an act that stands no more in one state, a figure that was told apart and is told in one now, a field that is asked no more, an answer of the server whose field no page reads any more.\n` +
      `What is truly lost goes back onto the page in the new clothes (docs/design/SYSTEM.md, docs/design/handoff/LEAD.md "Settled"), with a test that fails without it; no test is made looser. A reason that hides nothing any more is taken out, one that is too wide is narrowed. Settled and not a loss: a filter over a list that never had a row, noughts said in one sentence, a form that opens at its own press, days that stand behind the sign of their drawing, a centre's own row of pages that stands in the bar.\n` +
      (left ? `\nRead by those before you; yours are only these pages:\n${left.join(', ')}\n` : '') +
      `\nPage after page, each to its end; commit as you go, run the tests of what you touched, join with \`bash /tmp/premier-v4/tools/proof.sh --join ${key}\` before you end, and ask one proof of the pages you changed. When your context is as long as the brief allows, end there and name in \`untouched\` every page not read yet. End with the structured hand-in.`,
      { label: `${center}: read ${n}`, phase: 'Read', agentType: 'web-designer', effort: 'high', schema: READ },
    )
    if (!one) { log(`${center}: hand ${n} ended without a hand-in`); continue }
    back.push(...one.back); doubt.push(...one.doubt); everywhere.push(...one.everywhere)
    log(`${center}: ${one.read.length} pages read, ${one.back.length} put back, ${one.untouched.length} to go`)
    left = one.untouched
    if (left.length === 0) break
  }
  const again = back.length + doubt.length === 0 ? null : await agent(
    `${first}\n**Your job: judge what was put back.** Hands before you read what the reasons of this centre hide. Look at each of these on the page itself, in Arabic and English, at 1440 and 390, beside the release before (8400): is it there, does it say the same, does it work when it is pressed, does it stand well (docs/design/SYSTEM.md)? Does its test fail when it is taken out?\n${back.map((one) => `- ${one}`).join('\n')}\n` +
    (doubt.length ? `\nNot settled by them, yours to settle:\n${doubt.map((one) => `- ${one}`).join('\n')}\n` : '') + '\nMend what does not hold, join, end with the structured hand-in.',
    { label: `${center}: judge`, phase: 'Read again', agentType: 'web-designer', effort: 'high', schema: AGAIN },
  )
  out.push({ center, back, doubt, everywhere, left, again })
}
return out
