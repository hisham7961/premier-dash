const { papers } = await import(process.argv[2] + '/docs/design/surfaces.mjs'); console.log(papers(process.argv[2]).filter((o) => o.kind === 'file').map((o) => o.id).sort().join('\n'));
