/// Words the pages about filings share.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart' show Decimal;
import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../../models/papers.dart';
import '../../../models/records.dart' show Company;
import '../../../state/legal_scope.dart' show booksAreKept;
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../reports_screen.dart';
import 'act_sheet.dart' show openPage;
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

/// The companies whose books an entity answers for, among those this reader has.
List<Company> booksOfEntity(Desk desk) => [
  for (final link in rowsOf(desk.entity['company_links']))
    if (link['link_state'] == 'verified')
      ...desk.companies.where((company) => company.id == link['company_id']),
];

/// The books a page reads: the ones chosen last, or the first of the entity's.
Company? bookInUse(Desk desk) {
  final books = booksOfEntity(desk);
  final chosen = desk.filters.legal.booksCompanyIn(desk.entity);

  return books.where((company) => company.id == chosen).firstOrNull ?? books.firstOrNull;
}

/// Why there is no book to read. [none] is the page's own sentence, for an entity nobody keeps books
/// for; a reader none of whose companies keeps them is told that instead.
String withoutBooks(Strings strings, Desk desk, String none) =>
    strings(booksAreKept(desk.entity) ? 'legal.frame.closedBooks' : none);

/// Asks whose books to read, where the entity answers for several companies.
class BookChoice extends StatelessWidget {
  const BookChoice(this.desk, {super.key});

  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final books = booksOfEntity(desk);
    if (books.length < 2) return const SizedBox.shrink();

    return ChoiceMenu<int>(
      value: bookInUse(desk)!.id,
      label: Strings.of(context)('legal.filing.books'),
      choices: [for (final company in books) (company.id, company.displayName)],
      onChanged: (id) {
        if (id != null) desk.filters.legal.chooseBooks(id);
      },
    );
  }
}

/// Opens a report of the centre on one company's books and these days, which are chosen there first.
Future<void> openReport(
  BuildContext context,
  Desk desk,
  String report, {
  required int company,
  required String from,
  required String to,
}) {
  final filters = desk.filters
    ..apply(
      preset: 'custom',
      customStart: DateTime.parse(from),
      customEnd: DateTime.parse(to),
      companies: {company},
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
