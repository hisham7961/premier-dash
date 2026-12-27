# The connectivity center on the phone

One entry of the menu leads into it. Every page of it stands on one frame, which draws the navigation of the center,
the companies in view, the days, why a page stays closed, and that the work of a company was stopped. A page draws its
regions and nothing else. The bar, the closed states and the switch are those of the strategic center
(`../strategy/view_bar.dart`, `closed_center.dart`, `center_switch.dart`).

## Adding a page

1. Its address, by its id, in `lib/models/enterprise_pages.dart`. The id and the address are the server's
   (`EnterprisePages.php`), and `reader_pages_test.dart` compares the two.
2. Its row in `pages/<piece>.dart`, with the same name, group and filters as on the web in
   `lib/enterprise/pages/<piece>.js`, and that list in `_pages` of `enterprise_modules.dart`. A record stands `behind`
   the page it is opened from.
3. Its words in `lib/l10n/enterprise/<piece>.dart`, in both tables, joined in `words.dart`. Those of the web are written
   by `node tools/v6/phone_words.mjs enterprise/<piece>`; what only the phone says stands in `<piece>_phone.dart`.
4. Its screen: an `EnterprisePage` whose `regions` are handed an `EnterpriseSubject`.

A repository takes the desk of the subject (`lib/data/enterprise/enterprise_desk.dart`) and no company.
`desk.read('views/<key>')` names one company or several beside the question. Everything else is asked of one company and
has it in the address; asked while several are in view, it throws, so such a page is `about: About.company`.

`area_screen.dart` is the page of all nine areas. A new page of an area needs nothing here: the server tells it, and the
phone draws it out of its parts.

## A page the server tells (`views/`)

| File | What it holds |
|---|---|
| `view_question.dart` | Which page is read and what it is asked. Days, currency and tax are the whole app's; the comparison goes along within the area; what narrows a page belongs to it and its companies |
| `view_filters.dart` | The two cells of the bar and the one sheet with all of it |
| `view_page.dart` | The states and the order of a page |
| `sources.dart` | The line that says how far an answer can be believed, and what is behind it |
| `view_block.dart`, `figures.dart`, `course.dart`, `table.dart` | The sixteen kinds of parts, and the two an app of today can meet: a kind it does not know, and one it cannot read |
| `view_file.dart` | A file now, and planned |
| `dashboard_part.dart` | One part on a dashboard, and the choosing of it |
| `view_scope.dart` | What every part reaches for: where links lead, whose a source is, how rows are asked for |

The answer is read by `lib/models/enterprise_view.dart` and asked by `lib/data/enterprise/views_repository.dart`, which
keeps the last answer to each question for reading without a connection and drops it with the right to it.

A new kind of part is a class in the model, a line in `ViewBlockCard.build` and an answer in
`backend/tests/Fixtures/enterprise/blocks/`; `enterprise_blocks_test.dart` fails until it has all three. No figure is
worked out here: a machine number (`placeOf`) is only ever a place in a picture. A picture has its figures in words
beside it, a colour has a shape or a word, and a list stands where the web has a table.

## Links

`enterpriseLink` opens an address of the center, and is null where this app has no such page or it is not the reader's.
`legalLink` hands over what begins with `/enterprise/`, so notices, tasks and the assistant open these pages as well.
