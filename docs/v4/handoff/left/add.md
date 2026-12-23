1. Nothing of the brief is left to build. `acd26911` is joined already; after it come two merges and one answer in a test (`fa0ad126`), up to `42abcab1`.
2. Regenerate `docs/openapi.json` (four summaries of the `from-file` addresses, the field `columns`), the locale manifest (`legal.fromFile.columns.*`) and the matrix. No migration, no new address.
3. Run first: `legal_onboarding_test`, `legal_entity_file_test`, `legal_books_test`, `legal_redacted_copy_test`, `redaction_test`, `entityFilePage.test.mjs`, `RecordsFromFileTest`. Nothing written here has ever run, so expect some of it to need correcting.
4. The page document is yours for the rest: `tax settings`, `how the center is run` and `writing a policy` leave "Only on the web" and get their screens in the page table; `/legal/inbox/everybody` needs its row. `parityDocument.test.mjs` fails until then.
5. R35.21 stays `partial` until `lawphone` is in. `rows/add.json` holds the evidence of `acts` too and replaces that row.
6. The choice of a column's meaning is `3691c6c9` with `54747374`: revert both or neither.
7. Faults outside my piece are in `reports/add.md`: a scan's refusal said twice on the web, and months of the books offered to advisers whom no door lets in.
