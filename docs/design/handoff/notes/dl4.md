# dl4: products, borders and the advisers

**Stands:** `products`. Everything else of the piece is in the shape of before.

**How it was thought.** What ended and what ends soon leads as `legal/products/EndsAlong`: a paper is its row, its bar along the days and
its link at once (coral before today, amber after). What is open against a product stands on coral, the products with a file among all of
them as dots on teal. Where nothing ends, the dots lead (first day: `XDB=pd_first`). The list names only the markets a product has a file in;
the markets looked at stand once under it by name.

**For the next pages.**
- `EndsAlong` takes `{ key, name, under, days, on, to }` and is made for `product` (`files[].next_expiry`, the name is the market) and
  `product-file` (`expiry`), so that a paper that runs out looks the same on all three.
- `product` (`ProductMarketsPage.vue`): the question is "may it be sold there". `trade.countries` with `flag` (sold where nothing is in
  force) is what leads; then a market a line with its state, what is sold, what is in stock; an ingredient table, claims, batches and what
  happened are parts of one sheet, an empty one is one line. The legal entity and the stock are the same in every row: say them once.
- `product-file`: `supports_selling` with `requirements.outstanding` leads, the requirements as met and open; ten parts under it want
  the three questions "what is missing", "what is on file", "who answers for it". The parts `Market*.vue` still use `PageSection`.
- `product-parties`: the certificate of a site and its day differ, the rest is a name and a country.
- Look at it: `/legal/products?entity=1`, `/legal/products/39` (two markets), `/10` (sold in three without a file), `/files/1`.
- `allNote` in the words stays: the phone uses it.

**Handed over:** RUN 52731719640 holds `products` alone; first reasons stand in `coverage/known/legal.dl4.json`, not yet held against its words (`told.sh 52731719640`, `left.py`).
