# The workforce center on the phone

One entry of the menu leads into it. Every page stands on one frame (`workforce_page.dart`), which draws the
navigation of the center, the office in view, what the page is narrowed to, the saved views, the choice between
the office and the management view, and why a page stays closed. A page draws its regions and nothing else.

## Adding a page

1. Its address, by its id, in `lib/models/workforce_pages.dart`. Both are the server's (`WorkforcePages.php`),
   and `reader_pages_test.dart` compares the two.
2. Its row in `pages/<piece>.dart`, with the name, group and filters it has in the web's
   `lib/workforce/pages/<piece>.js`. A record stands `behind` the page it is opened from. `whose` says what it
   reads: one office (as it is without a word), what is the reader's own, or the center itself.
3. Its words in `lib/l10n/workforce/<piece>.dart`, in both tables. What the web already says is taken from it with
   `node tools/v6/phone_words.mjs`, so that the two never differ; `strings_parity_test.dart` holds both tables.
4. `python3 tools/v5/phone_waits.py`, which takes the page off the list of those still to come.
5. Its screen, a `StatelessWidget` like this one:

```dart
Widget build(BuildContext context) => WorkforcePage(
  page: 'workforce.employees',
  auth: auth,
  filters: filters,
  regions: (context, office) => [EmployeesList(office: office, filters: filters)],
);
```

`office.desk` is what a repository is made with: it names the office in every address, and an answer that comes
after the reader went on to another office is dropped. `office.isNarrowed` tells an empty list from a list
nothing matches; `office.way` is the view the reader chose. No page writes `/workforce/offices/` itself.

## The shared parts (`parts/`)

| File | What it draws |
|---|---|
| `who.dart` | Who somebody is. An AI employee is square with a mark, a colleague is round, and the word stands beside it |
| `states.dart` | Every state by its shape and its word; one this app does not know is said to be not known |
| `amounts.dart` | Steps, levels, a limit and what is used of it; charged, estimated and held stay apart |
| `moments.dart` | When something was, and one line of what happened |
| `work.dart` | An order, a result, a review, an approval; due days, priority and risk |
| `asking.dart` | Asking for a reason, for somebody, and holding or lifting |
| `foot.dart` | What may be done about a record, at the foot of its page, in reach of the thumb |

What nobody has counted is said to be not known and is never a nought. What may be done is what the record
says in `may`; the phone works out no right, no state and no sum.

## Links

Every link the server names goes through `workforceLink` (`workforce_links.dart`). It asks first whether the reader
has the page, carries the office and the filters along, and opens nothing the phone does not have.

`workforce_shared_parts_test.dart` holds the rules above; `test/workforce_screen.dart` opens a page for a test
with an office, and `test/workforce_answers.dart` holds answers in the shape the server gives them.
