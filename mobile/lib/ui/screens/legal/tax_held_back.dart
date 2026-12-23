/// Tax that customers in other countries held back, as the documents of one period say it, waiting to
/// be put on the register of credits. One country at a time, because that is how a law gives it back
/// and how an authority proves it.
///
/// Nothing listed here comes off a tax. A document that is on the register already says so. The web's
/// `HeldBackAbroad.vue`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show Span;
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/legal_scope.dart' show booksAreKept;
import '../../widgets/choice_menu.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show RowsCard;
import 'filing_pieces.dart' show BookChoice, booksOfEntity;
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn;
import 'tax_credit_pieces.dart';
import 'tax_pieces.dart';
import 'tax_register_acts.dart';

class HeldBackAbroad extends StatefulWidget {
  const HeldBackAbroad(this.desk, {super.key, required this.acts});

  final TaxDesk desk;
  final EntryActs acts;

  @override
  State<HeldBackAbroad> createState() => _HeldBackAbroadState();
}

class _HeldBackAbroadState extends State<HeldBackAbroad> {
  late final List<FilingPeriod> _periods = FilingPeriod.around(Formats.toBusiness(DateTime.now()));

  static String _said(Strings strings, String key) => strings('legal.taxEntry.credits.abroad.$key');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final desk = widget.desk;
    final scope = desk.filters.legal;
    final period = scope.periodIn(_periods);
    final book = desk.book;

    return RowsCard(
      title: _said(strings, 'title'),
      note: _said(strings, 'body'),
      head: [
        if (booksOfEntity(desk.desk).length > 1) BookChoice(desk.desk),
        ChoiceMenu<String>(
          label: strings('legal.frame.period'),
          value: period.key,
          choices: [for (final one in _periods) (one.key, one.label(strings))],
          onChanged: (key) => key == null ? null : scope.choosePeriod(key),
        ),
      ],
      rows: [
        // Books somebody keeps and this reader may not open are not the same as no books.
        if (book == null && booksAreKept(desk.subject.entity))
          NothingYet(strings('legal.frame.closedBooks'))
        else
          AsyncSection<Json>(
            key: ValueKey('${book?.id} ${period.key}'),
            load: () => desk.api.heldBackAbroad({'company_id': ?book?.id, ...period.span}),
            builder: (context, answer) => _Found(desk, widget.acts, answer),
          ),
      ],
    );
  }
}

class _Found extends StatelessWidget {
  const _Found(this.desk, this.acts, this.answer);

  final TaxDesk desk;
  final EntryActs acts;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (found, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final countries = rowsOf(found['countries']);
    final unsorted = (found['unsorted'] as num?)?.toInt() ?? 0;
    String said(String key) => strings('legal.taxEntry.credits.abroad.$key');
    String? count(String key, Object? of) => switch ((of as num?)?.toInt() ?? 0) {
      > 0 && final n => strings.plural('legal.taxEntry.credits.abroad.$key', n),
      _ => null,
    };
    String? why(Object? missing) => missing == null
        ? null
        : Metric.from(missing)
                  .refusalText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
              strings('metric.unavailable');

    if (found['why'] != null) return NothingYet(why(found['why'])!);

    final rows = [
      if (countries.isEmpty) NothingYet(said('none')),
      for (final country in countries) _country(context, strings, country, found, meta),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, row) in rows.indexed) ...[if (index > 0) const Divider(), row],
        const Divider(),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              ...remarksOf(context, [
                count('notListed', found['not_listed']),
                count('unplaced', found['unplaced']),
                count('unsorted', unsorted),
              ]),
              if (unsorted > 0 && desk.auth.opens(LegalModule.tax))
                LinkText(
                  said('sort'),
                  onTap: () =>
                      openPage<void>(context, LegalModule.tax.screen(desk.auth, desk.filters)),
                ),
              ...remarksOf(context, [
                why(found['incomplete']),
                if (countries.isNotEmpty && meta['names_withheld'] == true)
                  strings('legal.shared.namesWithheld'),
                inLanguage(strings, meta['note'], meta['note_ar']),
              ]),
            ],
          ),
        ),
      ],
    );
  }

  Widget _country(BuildContext context, Strings strings, Json country, Json found, Json meta) {
    final documents = rowsOf(country['documents']);
    final waiting = (country['waiting'] as num?)?.toInt() ?? 0;
    final onRecord = country['is_on_record'] == true;
    final mayPut =
        meta['may_propose'] == true && desk.mayRecord && !desk.rests && desk.book != null;
    String said(String key) => strings('legal.taxEntry.credits.abroad.$key');

    return RecordRow(
      title: isolated(nameOf(strings, country) ?? '${country['code']}'),
      end: country['held_back'] == null
          ? null
          : MetricText(Metric.from(country['held_back']), strong: true),
      lines: [
        waiting > 0
            ? strings.plural('legal.taxEntry.credits.abroad.waiting', waiting)
            : said('allOn'),
        if (country['income'] != null)
          strings('legal.taxEntry.credits.income', {
            'amount': amountIn(strings, country['income']),
          }),
      ],
      children: [
        if (!onRecord && waiting > 0) SaidText((text: said('notOnRecord'), tone: Urgency.danger)),
        FoldedPart(
          title: strings.plural('legal.taxEntry.credits.documents', documents.length),
          inset: 0,
          children: [
            for (final one in documents)
              DocumentHeldBack(
                name: '${one['name']}',
                on: '${one['on']}',
                tax: one['held_back'],
                income: one['income'],
                currency: '${one['currency']}',
                lines: [
                  if (mapOf(one['customer'])['name'] case final customer?) named(customer),
                  if (one['credit_id'] != null) said('onRegister'),
                ],
              ),
          ],
        ),
        if (mayPut && onRecord && waiting > 0)
          ActRow([
            acts.putHeldBack(country, found, [
              for (final one in listOf(meta['eligibilities'])) '$one',
            ]),
          ], done: (done) => settled(context, done)),
      ],
    );
  }
}
