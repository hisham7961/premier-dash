/// What the pages of the tax centre share: whose books they read, what their reader may do there,
/// and how a figure, a day and the name of a tax are drawn.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show Span;
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart' show booksAreKept;
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart' show figureNotes;
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'each_company.dart' show deskOf;
import 'filing_pieces.dart' show Book, BookChoice, LeadWithoutBooks, bookInUse, hasBookChoice;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'register_at_rest.dart';

/// Whose tax a page reads and what its reader may do about it.
class TaxDesk {
  TaxDesk(this.auth, this.filters, this.subject);

  final AuthController auth;
  final FiltersController filters;
  final LegalSubject subject;

  late final desk = deskOf(subject, auth, filters);
  late final api = TaxRepository(auth.api, desk.listed);

  /// The books the page is about, among those this reader has. Null where none stands behind the
  /// entity.
  late final Book? book = bookInUse(desk);

  int get entity => subject.entityId;
  FilingPeriod get period => subject.period;

  /// One set of books and one period, as a request names them. No company is the entity's own books.
  Json get about => {'company_id': book!.id, ...period.span};

  /// The ledger is turned off here: it is read as before, and takes nothing new but what ends a
  /// liability.
  late final bool rests = restsFor(subject.entity, LegalModule.taxLedger);

  /// What is put on record about a tax: a payment, a claim, a credit, what an authority assessed.
  bool get mayRecord => auth.may('tax.prepare_calculations');

  /// What somebody else put on record, taken into the figures or sent back.
  bool get mayDecide => auth.may('tax.review_calculations');
}

/// The regions of a page about one set of books: whose they are, and what [regions] says of them. [lead] names what would
/// have led where there are none.
List<Widget> ofTheBooks(
  BuildContext context,
  TaxDesk desk,
  List<Widget> Function(Book book) regions, {
  required String lead,
}) => [
  if (hasBookChoice(desk.desk)) BookChoice(desk.desk),
  if (desk.book case final book?) ...regions(book) else NoBooks(desk, lead),
];

/// The answer of the server says why there are no books, and it says so only where nobody keeps any.
bool saidByAnswer(Json entity) => !booksAreKept(entity);

/// Nobody keeps books for this entity, or somebody does and they are not open to this reader.
class NoBooks extends StatelessWidget {
  const NoBooks(this.desk, this.lead, {super.key});

  final TaxDesk desk;

  /// The key of what would have stood here.
  final String lead;

  @override
  Widget build(BuildContext context) =>
      LeadWithoutBooks(desk.desk, title: lead, none: 'legal.taxWork.noBooks');
}

/// "Value added tax, Kuwait": one tax in one place, which is what a row of these pages is about.
String taxAndPlace(Strings strings, Json row) => together(strings, [
  inLanguage(strings, row['label'], row['label_ar']),
  nameOf(strings, row['place']),
]);

/// Says what was done, where the act had words for it, and asks the page's questions again.
Future<void> settled(BuildContext context, Object said) async {
  if (said is String) sayDone(context, said);
  await SectionedPage.refresh(context);
}

/// One figure of a row that has several, by its name.
class AmountLine extends StatelessWidget {
  const AmountLine(
    this.label,
    this.metric, {
    super.key,
    this.strong = false,
    this.signed = false,
    this.instead,
  });

  final String label;
  final Metric metric;

  /// The one the row is read for.
  final bool strong;
  final bool signed;

  /// What stands in the place of a figure that is not there, where that is itself the answer.
  final String? instead;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return FigureRow(
      start: Text(label, style: theme.textTheme.bodyMedium),
      end: instead != null && !metric.isAvailable && !metric.isRange
          ? Text(
              instead!,
              style: theme.textTheme.bodyMedium?.copyWith(color: PremierColors.of(context).muted),
            )
          : MetricText(metric, strong: strong, signed: signed),
    );
  }
}

/// What has to be known about a row, under its figures: a sentence to a line.
List<Widget> remarksOf(BuildContext context, Iterable<String?> remarks) => [
  for (final words in remarks.nonNulls)
    if (words.isNotEmpty) ProseText(words, style: Theme.of(context).textTheme.bodySmall),
];

/// Several reasons one under another, each sentence once: a reason that begins as the one before it
/// goes on from there.
List<String> eachSentenceOnce(Iterable<String?> reasons) {
  final said = <String>{};

  return [
    for (final reason in reasons.nonNulls)
      if (reason.split(RegExp(r'(?<=[.!?؟])\s+')).where(said.add).join(' ') case final left
          when left.isNotEmpty)
        left,
  ];
}

/// What the figure a page leads with covers: the period, and whose books.
List<Widget> coveredBy(BuildContext context, TaxDesk desk, {String? books}) => [
  Text(desk.period.label(Strings.of(context)), style: Theme.of(context).textTheme.titleMedium),
  if (books ?? desk.book?.called(Strings.of(context)) case final whose?)
    ProseText(isolated(whose), style: Theme.of(context).textTheme.bodySmall),
];

/// Why figures are missing, each sentence once. What an estimate rests on is none of them ([basesOf]).
Set<String> whyMissing(Strings strings, Iterable<Metric> metrics) => {
  for (final note in figureNotes([for (final one in metrics) ('', one)], strings)) note.text,
};

/// What estimates rest on, for the fold at the foot of a page that says how its figures are worked out.
Iterable<String> basesOf(Strings strings, Iterable<Metric> metrics) => [
  for (final metric in metrics)
    if (metric.isEstimate && metric.basis != null)
      ?metric.basisText(strings.isArabic, strings.or, strings('metric.estimateNote')),
];

/// `{en, ar}`, as some answers give a sentence of theirs.
String? sentenceOf(Strings strings, Object? said) {
  final both = mapOf(said);

  return inLanguage(strings, both['en'], both['ar']);
}
