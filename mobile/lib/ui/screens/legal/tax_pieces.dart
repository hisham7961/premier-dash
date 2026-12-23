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
import '../../../models/other_taxes.dart' show TaxCredits;
import '../../../models/papers.dart';
import '../../../models/records.dart' show Company;
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'filing_pieces.dart' show BookChoice, bookInUse, withoutBooks;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'register_at_rest.dart';

/// Whose tax a page reads and what its reader may do about it.
class TaxDesk {
  TaxDesk(this.auth, this.filters, this.subject);

  final AuthController auth;
  final FiltersController filters;
  final LegalSubject subject;

  late final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
  late final api = TaxRepository(auth.api, subject.entityId);

  /// The books the page is about, among those this reader has. Null where none stands behind the
  /// entity.
  late final Company? book = bookInUse(desk);

  int get entity => subject.entityId;
  FilingPeriod get period => subject.period;

  /// One set of books and one period, as a request names them.
  Json get about => {'company_id': book!.id, ...period.span};

  /// The ledger is turned off here: it is read as before, and takes nothing new but what ends a
  /// liability.
  late final bool rests = restsFor(subject.entity, LegalModule.taxLedger);

  /// What is put on record about a tax: a payment, a claim, a credit, what an authority assessed.
  bool get mayRecord => auth.may('tax.prepare_calculations');

  /// What somebody else put on record, taken into the figures or sent back.
  bool get mayDecide => auth.may('tax.review_calculations');

  /// Figures worked out from rules, and the registers of them.
  bool get mayReadModelled =>
      auth.may('legal.view_financial_exposure') && auth.may('tax.view_exposure');

  /// How such a figure was worked out, which states what the books say beside it.
  bool get mayReadWorkings => mayReadModelled && auth.may('finance.view_tax');
}

/// The regions of a page about one set of books: whose they are, and what [regions] says of them.
List<Widget> ofTheBooks(
  BuildContext context,
  TaxDesk desk,
  List<Widget> Function(Company book) regions,
) => [BookChoice(desk.desk), if (desk.book case final book?) ...regions(book) else NoBooks(desk)];

/// Nobody keeps books for this entity, or somebody does and they are not open to this reader.
class NoBooks extends StatelessWidget {
  const NoBooks(this.desk, {super.key});

  final TaxDesk desk;

  @override
  Widget build(BuildContext context) => Card(
    child: NothingYet(withoutBooks(Strings.of(context), desk.desk, 'legal.taxWork.noBooks')),
  );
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

/// What the credits on the register take off an estimate.
class CreditsHeld extends StatelessWidget {
  const CreditsHeld(this.credits, {super.key});

  final TaxCredits credits;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return FigureStrip(
      title: strings('legal.otherTax.credits'),
      basis: true,
      figures: [
        Figure(strings('legal.otherTax.creditsApplied'), credits.applied),
        Figure(strings('legal.otherTax.afterCredits'), credits.after),
        Figure(strings('legal.otherTax.creditUnused'), credits.unused),
      ],
    );
  }
}

/// What the figure a page leads with covers: the period, and whose books.
List<Widget> coveredBy(BuildContext context, TaxDesk desk, {String? books}) => [
  Text(desk.period.label(Strings.of(context)), style: Theme.of(context).textTheme.titleMedium),
  if (books ?? desk.book?.displayName case final whose?)
    ProseText(isolated(whose), style: Theme.of(context).textTheme.bodySmall),
];

/// `{en, ar}`, as some answers give a sentence of theirs.
String? sentenceOf(Strings strings, Object? said) {
  final both = mapOf(said);

  return inLanguage(strings, both['en'], both['ar']);
}
