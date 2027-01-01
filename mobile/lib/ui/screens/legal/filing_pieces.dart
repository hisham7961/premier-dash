/// Words the pages about filings share.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart' show Decimal;
import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../../models/json.dart' show mapOrNull;
import '../../../models/papers.dart';
import '../../../models/records.dart' show Company;
import '../../../state/legal_scope.dart' show booksAreKept, isNotOnOdoo, ownBooks;
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../reports_screen.dart';
import 'choosing.dart' show chooseOne;
import 'compliance_pieces.dart' show LeadWord;
import 'paper_pieces.dart';

/// "VAT return, version 3": one version of an authority's form or taxonomy. One that was made up to
/// try the software says so with its name.
String versionName(Strings strings, Json row) {
  final name = strings('legal.filing.formVersion', {
    'form': isolated(inLanguage(strings, row['title'], row['title_ar']) ?? '${row['code']}'),
    'version': isolated('${row['version']}'),
  });

  return row['test_only'] == true
      ? strings('legal.filing.published.inventedName', {'name': name})
      : name;
}

/// "PDF, in Arabic", or the authority's own layout where it is in one: what a document is told from
/// the others by.
String documentName(Strings strings, Json document) {
  final format = isolated(formatName(document['format']));
  final layout = inLanguage(strings, document['layout'], document['layout_ar']);

  return layout == null
      ? strings('legal.filing.documents.called', {
          'format': format,
          'language': strings('legal.filing.documents.in.${document['language']}'),
        })
      : strings('legal.filing.documents.laidOut', {'format': format, 'layout': isolated(layout)});
}

/// Why what the authority's system answered about [submission] was not taken for a decision.
List<String> notTakenBecause(Strings strings, Json submission) => [
  for (final why in rowsOf(answerToRead(submission)?['not_recorded_because']))
    ?inLanguage(strings, why['message'], why['message_ar']),
];

/// A figure with every decimal the server sent: a filing is copied from here digit by digit.
String exactly(Formats formats, Object? raw) {
  final point = '$raw'.indexOf('.');

  return formats.decimal(
    Decimal.tryParse('$raw'),
    places: point < 0 ? 0 : '$raw'.length - point - 1,
  );
}

/// What a field says, or null where it says nothing.
String? fieldSaid(Formats formats, Object? type, Json held) {
  final value = held['value'];
  if (value == null) return null;

  return switch (type) {
    'money' => isolated('${exactly(formats, value)} ${held['currency'] ?? ''}'.trim()),
    'number' => isolated(exactly(formats, value)),
    'date' => isolated(formats.date('$value')),
    _ => isolated('$value'),
  };
}

/// What a report put together here shows and how it is split. A figure a role does not open is
/// counted among the others and not named.
String madeOf(Strings strings, Formats formats, Json report) {
  String names(Object? rows) => formats.list([
    for (final row in rowsOf(rows))
      row['withheld'] == true
          ? strings('legal.filing.reports.withheld')
          : isolated(inLanguage(strings, row['label'], row['label_ar']) ?? '${row['key']}'),
  ]);
  final figures = names(report['figures']);

  return rowsOf(report['grouping']).isEmpty
      ? figures
      : strings('legal.filing.reports.by', {
          'figures': figures,
          'grouping': names(report['grouping']),
        });
}

String reportDays(Strings strings, Formats formats, Json report) => report['range'] == 'custom'
    ? formats.range('${report['start']}', '${report['end']}') ?? ''
    : strings('range.${report['range']}');

/// One set of books an entity answers for: those of a company on Odoo, or the ones the entity keeps by
/// itself. The second are no company's, so they have no number, and a question asked without a
/// company's number is about them.
class Book {
  const Book.of(Company this._company) : _entity = const {};
  const Book.own(this._entity) : _company = null;

  final Company? _company;
  final Json _entity;

  int? get id => _company?.id;
  bool get isOwn => _company == null;

  /// What it is chosen by among the others.
  int get key => id ?? ownBooks;

  /// Null where nobody recorded in which one the books are kept.
  String? get currency => _company?.currency ?? _entity['functional_currency'] as String?;

  /// The company's name. Books of its own beside those of a company that came later say that they are
  /// from before.
  String called(Strings strings) =>
      _company?.displayName ??
      (isNotOnOdoo(_entity)
          ? legalEntityName(strings, _entity)
          : strings('legal.frame.ownBooksBefore'));
}

/// The books an entity answers for, among those this reader has. Its own stand beside a company's for
/// as long as something is recorded over them, and are left out of what only Odoo can answer.
List<Book> booksOfEntity(Desk desk, {bool onOdoo = false}) => [
  for (final link in rowsOf(desk.entity['company_links']))
    if (link['link_state'] == 'verified')
      for (final company in desk.companies)
        if (company.id == link['company_id']) Book.of(company),
  if (!onOdoo && mapOrNull(desk.entity['own_books']) != null) Book.own(desk.entity),
];

/// The books a page reads: the ones chosen last, or the first of the entity's.
Book? bookInUse(Desk desk, {bool onOdoo = false}) {
  final books = booksOfEntity(desk, onOdoo: onOdoo);

  return books.where((book) => book.key == desk.filters.legal.books).firstOrNull ??
      books.firstOrNull;
}

/// Why there is no book to read. [none] is the page's own sentence, for an entity nobody keeps books
/// for; of one that is only planned that is said, and a reader to whom its books are closed is told so.
String withoutBooks(Strings strings, Desk desk, String none) => strings(switch (desk.entity) {
  {'kind': 'planned'} => 'legal.frame.planned',
  final entity when booksAreKept(entity) => 'legal.frame.closedBooks',
  _ => none,
});

/// What leads where no books can be read: what would have stood here, that there is none of it, and why.
class LeadWithoutBooks extends StatelessWidget {
  const LeadWithoutBooks(this.desk, {super.key, required this.title, required this.none});

  final Desk desk;
  final String title;
  final String none;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(strings(title)),
            LeadWord(strings('metric.unavailable')),
            ProseText(withoutBooks(strings, desk, none)),
          ],
        ),
      ),
    );
  }
}

/// [LeadWithoutBooks] says it, and it leads where the entity has no books of its own either.
bool saidByLead(Json entity) => mapOrNull(entity['own_books']) == null;

/// Whether there is more than one set of books to choose from.
bool hasBookChoice(Desk desk, {bool onOdoo = false}) =>
    booksOfEntity(desk, onOdoo: onOdoo).length > 1;

/// Asks which books to read, where the entity answers for several.
class BookChoice extends StatelessWidget {
  const BookChoice(this.desk, {super.key, this.onOdoo = false});

  final Desk desk;
  final bool onOdoo;

  @override
  Widget build(BuildContext context) {
    final pick = bookPick(context, desk, onOdoo: onOdoo);

    return pick == null ? const SizedBox.shrink() : ScopeLine([pick]);
  }
}

/// The same as one pick of a line that asks for more. Null where there is one set of books or none.
ScopePick? bookPick(BuildContext context, Desk desk, {bool onOdoo = false}) {
  final strings = Strings.of(context);
  final books = booksOfEntity(desk, onOdoo: onOdoo);
  if (books.length < 2) return null;

  final used = bookInUse(desk, onOdoo: onOdoo)!;
  final label = strings('legal.filing.books');

  return ScopePick(
    label: label,
    value: used.called(strings),
    onTap: () async {
      final picked = await chooseOne(
        context,
        title: label,
        choices: [for (final book in books) ('${book.key}', book.called(strings), null)],
        chosen: '${used.key}',
      );
      if (picked != null) chooseBook(desk, int.parse(picked.$1));
    },
  );
}

/// Reads the entity's own books from here on, or those of one of its companies.
void chooseBook(Desk desk, int key) => key == ownBooks
    ? desk.filters.legal.chooseOwnBooks(desk.entityId)
    : desk.filters.legal.chooseBooks(key);

/// Opens a report of the centre on one set of books and these days, which are chosen there first. The
/// own books of an entity are in it whichever companies are chosen, so those stay as they are.
Future<void> openReport(
  BuildContext context,
  Desk desk,
  String report, {
  required int? company,
  required String from,
  required String to,
}) {
  final filters = desk.filters
    ..apply(
      preset: 'custom',
      customStart: DateTime.parse(from),
      customEnd: DateTime.parse(to),
      companies: company == null ? desk.filters.companyIds : {company},
      tax: desk.filters.tax,
      currency: desk.filters.currency,
    );

  return openPage<void>(context, ReportsScreen(auth: desk.auth, filters: filters, opening: report));
}

/// Says why there is nothing to choose, where the choices would have been.
class NothingToChoose extends StatelessWidget {
  const NothingToChoose({super.key, required this.title, required this.why});

  final String title;
  final String why;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Text(title, style: theme.textTheme.titleLarge),
          ProseText(why, style: theme.textTheme.bodyMedium),
          OutlinedButton(
            onPressed: () => Navigator.of(context).pop(),
            child: Text(Strings.of(context)('app.close')),
          ),
        ],
      ),
    );
  }
}
