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

`area_screen.dart` is the page of all nine areas. Where the server gives an area views it only names them.

## Links

`enterpriseLink` opens an address of the center, and is null where this app has no such page or it is not the reader's.
`legalLink` hands over what begins with `/enterprise/`, so notices, tasks and the assistant open these pages as well.
