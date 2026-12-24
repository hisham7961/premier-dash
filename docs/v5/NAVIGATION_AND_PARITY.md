# The Strategic Intelligence Center: where everything is, on the web and on the phone

Both clients show the same pages under the same names, in the same groups and the same order. This file says
how somebody gets there and what every page has around it. The web is described first; what the phone does
otherwise is said where it differs.

## How somebody gets there

- **One entry.** The side menu of the web holds one entry, "Strategic Intelligence Center", in a group of its
  own under the legal center. It opens the first page its reader may open: the control tower, where they may.
- **Inside.** Pages stand in seven groups. A page its reader may not open is not offered, and a group with
  nothing left in it is not drawn. The map is `backend/resources/js/lib/strategy/sitemap.js`; a page of a piece
  is listed in `lib/strategy/pages/<piece>.js` and takes the place the map gives it.
- **Search.** The box in the center's own navigation finds its records for the company in view, grouped by
  kind, and its pages by name.
- **Work that lives elsewhere.** Legal work stays in the legal center, and orders, products, invoices and
  payments open where they always did. The center leads there and does not repeat them.

| Group | Pages, in their order |
|---|---|
| Overview | Control tower, Portfolio, Health, Coverage, Daily briefing |
| Our business and brands | Onboarding, Knowledge, Digital assets, Brands |
| Market intelligence | Research, Expansion, Markets, Gaps, Competitors, Comparisons, Changes, Presence, Channels, Reputation, Brand score, Watchlists |
| Opportunities and strategy | Pipeline, Papers, Partners, Plans, Objectives, Initiatives, Analyses |
| Business Autopilot | Guardians, Incidents, Forecasts, Remediation |
| Executive management | War room, Decisions, Executive office, Briefings, Accountability |
| AI and administration | Workspace, Strategic officer, Sources, Budget, Settings and permissions |

## What is in view

- **Company.** One company is chosen above the page, among those its reader holds. One they hold in part is
  named with the reason and not opened. The companies of Odoo behind the chosen one come into view in the rest
  of the application as well.
- **Several companies.** Only by asking for it, on a page that can compare, with the permission for it. What
  was chosen elsewhere never adds companies to a comparison.
- **Filters.** Days, activity, brand, product, category, market, country, tax and currency. A page shows those
  it takes. What belongs to one company, such as a brand, is dropped when another is chosen.
- **The address.** Company, days and filters stand in it, so a page can be reloaded, handed on and gone back
  to. It gives no access: every address asks for its rights again, and the server asks again for each answer.
- **Late answers.** An answer about the company that was left is dropped, whenever it arrives.
- **Saved views.** A page and what it is narrowed to, under a name. They belong to one person and one company.

## What stands there while no page can

| State | What is said |
|---|---|
| The companies are being read, or could not be | Loading, no connection, or that it failed, with a way to try again |
| No company is open to the reader | That, and who can change it |
| The center is off | That it is off, and where to turn it on for whoever may |
| It is off for this company | The same, by the company's name |
| The company is held in part | Which company, and that all its books are needed |
| The address names a company that is not theirs | That it cannot be opened, and the way to their own |

The settings and the pages about the whole center open without a company, and the settings also while the
center is off, because it is turned on there.

## Languages and screens

English and Arabic are written for both clients in `backend/resources/js/i18n/strategy/` and
`mobile/lib/l10n/strategy/`, one file for each piece. On a narrow screen the groups open as a sheet, and tables
become cards. Light, dark and the setting of the device are followed, and so is the wish for less movement.

## What the phone does otherwise

One entry of the menu leads into the center there too, and a page of it is listed in
`mobile/lib/ui/screens/strategy/pages/<piece>.dart`. `strategy_frame_test.dart` compares that list with the web's,
and `reader_pages_test.dart` the addresses with the table of the server.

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
