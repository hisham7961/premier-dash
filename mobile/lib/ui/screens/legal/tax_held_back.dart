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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'area_pieces.dart';
import 'filing_pieces.dart' show bookInUse, booksOfEntity, chooseBook;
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

    final books = booksOfEntity(desk.desk);

    return RowPanel(
      title: _said(strings, 'title'),
      about: _said(strings, 'body'),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: ScopeLine([
            if (books.length > 1)
              ScopePick(
                label: strings('legal.filing.books'),
                value: bookInUse(desk.desk)!.called(strings),
                onTap: () async {
                  final key = await showChoiceSheet<int>(
                    context,
                    title: strings('legal.filing.books'),
                    value: bookInUse(desk.desk)!.key,
                    choices: [for (final one in books) (one.key, one.called(strings), null)],
                  );
                  if (key != null) chooseBook(desk.desk, key);
                },
              ),
            ScopePick(
              label: strings('legal.frame.period'),
              value: period.label(strings),
              onTap: () async {
                final key = await showChoiceSheet<String>(
                  context,
                  title: strings('legal.frame.period'),
                  value: period.key,
                  choices: [for (final one in _periods) (one.key, one.label(strings), null)],
                );
                if (key != null) scope.choosePeriod(key);
              },
            ),
          ]),
        ),
        // Books somebody keeps and this reader may not open are not the same as no books.
        if (book == null && booksAreKept(desk.subject.entity))
          SmallWords([strings('legal.frame.closedBooks')])
        else
          AsyncSection<Json>(
            key: ValueKey('${book?.id} ${period.key}'),
            called: _said(strings, 'title'),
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

    if (found['why'] != null) return SmallWords([why(found['why'])]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (countries.isEmpty) Text(said('none'), style: context.type.bodyLarge),
        for (final country in countries) _country(context, strings, country, found, meta),
        SmallWords([
          count('notListed', found['not_listed']),
          count('unplaced', found['unplaced']),
          count('unsorted', unsorted),
        ]),
        if (unsorted > 0 && desk.auth.opens(LegalModule.tax))
          LeadsOn(
            said('sort'),
            () => openPage<void>(context, LegalModule.tax.screen(desk.auth, desk.filters)),
          ),
        SmallWords([
          why(found['incomplete']),
          if (countries.isNotEmpty && meta['names_withheld'] == true)
            strings('legal.shared.namesWithheld'),
          inLanguage(strings, meta['note'], meta['note_ar']),
        ]),
      ],
    );
  }

  /// A country by its name with what was held back there. The documents open under it; putting them on
  /// the register stands in sight.
  Widget _country(BuildContext context, Strings strings, Json country, Json found, Json meta) {
    final documents = rowsOf(country['documents']);
    final waiting = (country['waiting'] as num?)?.toInt() ?? 0;
    final onRecord = country['is_on_record'] == true;
    final mayPut =
        meta['may_propose'] == true && desk.mayRecord && !desk.rests && desk.book != null;
    String said(String key) => strings('legal.taxEntry.credits.abroad.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: isolated(nameOf(strings, country) ?? '${country['code']}'),
          about: waiting > 0
              ? strings.plural('legal.taxEntry.credits.abroad.waiting', waiting)
              : said('allOn'),
          figure: country['held_back'] == null ? null : Figure(Metric.from(country['held_back'])),
          state: !onRecord && waiting > 0
              ? NewsMark(said('notOnRecord'), news: News.critical)
              : null,
        ),
        SmallWords([
          if (country['income'] != null)
            strings('legal.taxEntry.credits.income', {
              'amount': amountIn(strings, country['income']),
            }),
        ]),
        FoldRow(
          name: strings.plural('legal.taxEntry.credits.documents', documents.length),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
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
