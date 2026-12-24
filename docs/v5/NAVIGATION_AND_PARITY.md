# The strategic center on the web and on the phone

One entry of the menu leads into the center on both. Its pages, their names, their groups and their order are
one list. The web keeps it in `backend/resources/js/lib/strategy`, the phone in
`mobile/lib/ui/screens/strategy`, and the server says by the id of a page whether it is somebody's
(`StrategyPages.php`). `strategy_frame_test.dart` compares the phone's list with the web's, and
`reader_pages_test.dart` the addresses with the server's table.

## The phone

| What | On the web | On the phone |
| --- | --- | --- |
| Navigation | A list beside the page | A line at the top that says where you are and opens the list of all groups |
| Company | A list above the page | The first line of the card above the page |
| Several companies | A dialog with ticks | A sheet with ticks |
| What a page is narrowed to | A dialog | A sheet, taken up only by its button |
| Saved views | Kept, opened, deleted | Kept, opened, deleted, the same ones |
| Search | Records of the company in view, and pages by name | The same |
| Tables | Tables | Rows that open, or a card for each when things are compared |
| Fields of points and grids | Drawn, with a table | Drawn, with the list under them |
| Settings | Switches, reasons, permissions in words | The same |

### What stays on the web

Only forms of administration may, each named in `strategyWebOnly` (`strategy_modules.dart`) with its reason. The
test of the frame fails where a page is on the web alone and nothing says why. There is none at present.

From the settings of the center the web also leads to the companies and their books and to the providers of AI.
Both are set up on the web alone, as before.

### Android and iOS

Both are built from one code, and nothing in the center asks which of the two it runs on.

| What | Android | iOS |
| --- | --- | --- |
| Refreshing in the background | None. A page is asked again when it is opened, pulled down, or its company or filters change | The same |
| Notices | In the list of notices of the app. A message on the lock screen needs the Firebase app of the installation and its library in the app, neither of which is there yet | The same, and an APNs key in the Firebase project |
| Files | Kept in the cache of the app and handed over by the share sheet | The same. The cache is left out of the backups of the phone |
| Going back | The gesture or button of the system | The swipe from the edge |

A notice that names a page of the center opens it on both, after the rights and the companies of the reader are
asked for again.
