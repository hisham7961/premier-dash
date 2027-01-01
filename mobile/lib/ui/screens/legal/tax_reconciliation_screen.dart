/// What each set of books recorded of the tax on sales beside what the approved rules work out for
/// the same days.
///
/// The two answer different questions, so each stands on a bar of its own and the only thing taken
/// between them is the difference. It leads, over the way from the one to the other.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show Span;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_comparison.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes, figureNotes;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show Rights, openAndReturn;
import 'tax_pieces.dart';

class TaxReconciliationScreen extends StatelessWidget {
  const TaxReconciliationScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.taxPosition,
      page: 'legal.taxReconciliation',
      title: strings('legal.taxWork.tabs.compare'),
      auth: auth,
      filters: filters,
      entity: true,
      period: true,
      now: now,
      hasSides: true,
      regions: (context, subject) {
        final desk = TaxDesk(auth, filters, subject);

        return [
          AsyncSection<Json>(
            rows: 5,
            panel: true,
            load: () => desk.api.reconciliation(desk.period.span),
            builder: (context, answer) => _Compared(
              desk,
              mapOf(answer['data']),
              workedOutAt: mapOf(answer['meta'])['worked_out_at'] as String?,
            ),
          ),
        ];
      },
    );
  }
}

class _Compared extends StatelessWidget {
  const _Compared(this.desk, this.data, {this.workedOutAt});

  final TaxDesk desk;
  final Json data;

  /// A year of sales is behind it, so the server keeps it until something it rests on changes.
  final String? workedOutAt;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final books = [for (final one in rowsOf(data['books'])) ComparedBook(one)];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (books.isEmpty) ...[
          NoBooks(desk, 'legal.taxWork.compare.lead'),
          Tile(child: _LedgerLink(desk)),
        ],
        // One set of books after another, each in its own money. Nothing is added across them.
        for (final (index, book) in books.indexed)
          Sides(_book(context, book, rank: index == 0 ? Rank.lead : Rank.usual)),
        ExplainNotes([
          for (final book in books.where((one) => one.saysTax))
            for (final key in [if (book.way.isEmpty) 'net', 'paid', 'outstanding'])
              if (book.measure(key) case final one?)
                '${_nameOf(strings, one)}: ${_about(strings, one)}',
          if (data['every_book_is_here'] == false) strings('legal.taxWork.partial'),
          ...basesOf(strings, [
            for (final book in books)
              for (final one in book.measures) ...one.figures,
          ]),
          if (workedOutAt case final at?)
            strings('legal.frame.workedOutAt', {'when': isolated(formatsOf(context).dateTime(at))}),
        ]),
      ],
    );
  }

  List<Widget> _book(BuildContext context, ComparedBook book, {required Rank rank}) {
    final strings = Strings.of(context);
    // Why the lead has no figure is said there, and nowhere again.
    final led = whyMissing(
      strings,
      book.saysTax
          ? book.measure('net')?.figures ?? const []
          : [?book.measures.firstOrNull?.recorded],
    );
    final purchases = rowsOf(book.said['on_purchases']);
    final accounts = rowsOf(book.said['accounts']);

    return [
      ...gripped(
        context,
        above: (grip) => _Lead(desk, book, why: led, rank: rank, grip: grip),
        below: book.saysTax && book.measure('outstanding') != null
            ? (grip) => _Owed(desk, book, told: led, grip: grip)
            : null,
      ),
      if (book.saysTax && book.rest.isNotEmpty)
        _SideBySide(book, told: led, about: sentenceOf(strings, data['what_this_is'])),
      if (purchases.isNotEmpty) Aside(_Purchases(purchases, told: led)),
      if (accounts.isNotEmpty)
        Aside(_Accounts(accounts, currency: book.said['currency'] as String?)),
    ];
  }
}

String _said(Strings strings, String key, [Json? args]) =>
    strings('legal.taxWork.compare.$key', args);
String _nameOf(Strings strings, ComparedMeasure one) =>
    inLanguage(strings, one.said['label'], one.said['label_ar']) ?? '';
String _about(Strings strings, ComparedMeasure one) =>
    inLanguage(strings, one.said['note'], one.said['note_ar']) ?? '';

/// By how much the two are apart, over the way from what the books hold to what the rules come to. Where one of them is not
/// known there is no difference, and both stand on one scale with the reason under them.
class _Lead extends StatelessWidget {
  const _Lead(this.desk, this.book, {required this.why, required this.rank, this.grip});

  final TaxDesk desk;
  final ComparedBook book;
  final Set<String> why;
  final Rank rank;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tax = mapOf(book.said['tax']);
    final net = book.measure('net');
    final difference = net?.difference;

    return Tile(
      rank: rank,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              _said(strings, 'lead'),
              about: together(strings, [
                inLanguage(strings, tax['label'], tax['label_ar']),
                if (nameOf(strings, book.said['company']) case final books?) isolated(books),
              ]),
            ),
            if (difference != null && difference.isAvailable)
              Figure(difference, size: FigureSize.lead, signed: true)
            else
              LeadWord(strings('metric.unavailable')),
            if (book.way.isNotEmpty)
              _way(context, net!)
            else if (book.saysTax && net != null) ...[
              Text(_nameOf(strings, net), style: context.type.titleSmall),
              _TwoSides(net, most: _longest([net]), isLarge: true),
            ],
            if (why.isNotEmpty) SmallWords([...eachSentenceOnce(why)]),
            if (!book.saysTax) _LedgerLink(desk),
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  Widget _way(BuildContext context, ComparedMeasure net) {
    final strings = Strings.of(context);
    final places = '${net.modelled!.raw}'.split('.');

    return Falls(
      [
        Fall(
          _said(strings, 'recorded'),
          net.recorded.decimal,
          kind: FallKind.total,
          hue: (hues) => hues.mute,
        ),
        for (final (:measure, :by) in book.way)
          Fall(_nameOf(strings, measure), by, hue: (hues) => hues.sky),
        // Owed, or to be had back.
        Fall(
          _said(strings, 'modelled'),
          net.modelled!.decimal,
          kind: FallKind.net,
          hue: (hues) => '${net.modelled!.raw}'.startsWith('-') ? hues.azure : hues.coral,
        ),
      ],
      says: _said(strings, 'lead'),
      measure: Measure(
        currency: net.modelled!.currency,
        decimals: places.length < 2 ? 0 : places.last.length,
      ),
    );
  }
}

/// What is still owed for these days and what was paid of it, with the way to the taxes it is owed under.
class _Owed extends StatelessWidget {
  const _Owed(this.desk, this.book, {required this.told, this.grip});

  final TaxDesk desk;
  final ComparedBook book;
  final Set<String> told;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final owed = book.measure('outstanding')!;
    final paid = book.measure('paid');
    final isKnown = owed.large.isAvailable;
    final isOwed = isKnown && lengthOf(owed.large) > 0 && !'${owed.large.raw}'.startsWith('-');
    final why = [
      for (final note in figureNotes([
        for (final one in [owed, ?paid])
          for (final metric in one.figures) (_nameOf(strings, one), metric),
      ], strings))
        if (!told.contains(note.text)) note.named(strings),
    ];

    return Tile(
      // What nobody can tell has no colour of its own.
      block: isKnown ? (hues) => isOwed ? hues.coral : hues.sky : null,
      grip: grip,
      child: Builder(
        builder: (context) {
          Widget line(String name, Metric? metric) => EntryRow(
            name: name,
            figure: metric == null
                ? Text(_said(strings, 'notWorkedOut'), style: context.type.bodyMedium)
                : Figure(metric, size: FigureSize.dense),
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(_nameOf(strings, owed))),
              if (isKnown)
                Figure(owed.large, size: FigureSize.high)
              else
                Text(strings('metric.unavailable'), style: context.type.titleLarge),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (identical(owed.large, owed.modelled))
                    line(_said(strings, 'recorded'), owed.recorded)
                  else
                    line(_said(strings, 'modelled'), owed.modelled),
                  if (owed.restated case final restated?)
                    line(
                      _said(strings, 'restated', {'currency': isolated('${restated.currency}')}),
                      restated,
                    ),
                  if (owed.isApart) line(_said(strings, 'difference'), owed.difference),
                  if (paid != null) ...[
                    line(_nameOf(strings, paid), paid.recorded),
                    if (paid.modelled case final modelled?)
                      line('${_nameOf(strings, paid)}: ${_said(strings, 'modelled')}', modelled),
                  ],
                ],
              ),
              if (why.isNotEmpty) SmallWords([...eachSentenceOnce(why)]),
              _LedgerLink(desk),
            ],
          );
        },
      ),
    );
  }
}

class _LedgerLink extends StatelessWidget {
  const _LedgerLink(this.desk);

  final TaxDesk desk;

  @override
  Widget build(BuildContext context) => desk.auth.opens(LegalModule.taxLedger)
      ? LeadsOn(
          Strings.of(context)('legal.taxWork.openLedger'),
          () => openAndReturn(context, LegalModule.taxLedger.screen(desk.auth, desk.filters)),
        )
      : const SizedBox.shrink();
}

double _longest(Iterable<ComparedMeasure> measures) => [
  for (final one in measures) ...[lengthOf(one.comparable), lengthOf(one.modelled)],
].fold(0, (a, b) => a > b ? a : b);

/// The two sides of a measure on one scale: what the books hold whole, what the rules come to hatched. A side that is not
/// known is hatched from end to end where the page is about it, and has its word alone in a row.
class _TwoSides extends StatelessWidget {
  const _TwoSides(this.measure, {required this.most, this.isLarge = false});

  final ComparedMeasure measure;
  final double most;
  final bool isLarge;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hues = context.hues;
    final size = isLarge ? FigureSize.row : FigureSize.dense;
    Widget line(String name, Widget figure) => Wrap(
      alignment: WrapAlignment.spaceBetween,
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: Space.two,
      children: [
        Text(name, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        figure,
      ],
    );
    Widget side(String key, Metric? metric, {required bool isRule, Metric? also}) {
      final length = lengthOf(also ?? metric);
      final isUnknown = metric != null && !metric.isAvailable;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          line(
            _said(strings, key),
            metric == null
                ? Text(_said(strings, 'notWorkedOut'), style: context.type.bodySmall)
                : Figure(metric, size: size),
          ),
          if (also != null)
            line(
              _said(strings, 'restated', {'currency': isolated(also.currency ?? '')}),
              Figure(also, size: size),
            ),
          if (length > 0 && most > 0)
            Bullet(
              value: length,
              of: most,
              high: isLarge ? 20 : 8,
              color: isRule ? hues.sky.hue : hues.mute.hue,
              isNotYet: isRule,
            )
          else if (isLarge && isUnknown)
            Bullet(value: 1, of: 1, high: 20, color: hues.sky.hue, isNotYet: true),
        ],
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: isLarge ? Space.three : Space.two,
      children: [
        side('recorded', measure.recorded, isRule: false, also: measure.restated),
        side('modelled', measure.modelled, isRule: true),
      ],
    );
  }
}

/// The other measures, each with both its sides and what lies between them at its end. What it counts opens under it.
class _SideBySide extends StatelessWidget {
  const _SideBySide(this.book, {required this.told, this.about});

  final ComparedBook book;
  final Set<String> told;
  final String? about;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // The way draws the liability in short, so it stands here to the last digit.
    final rows = [if (book.way.isNotEmpty) book.measure('net')!, ...book.rest];
    final most = _longest(rows);

    return RowPanel(
      title: _said(strings, 'title'),
      foot: SmallWords.foot([about]),
      children: [
        for (final one in rows)
          FoldRow(
            name: _nameOf(strings, one),
            about: switch (whyMissing(strings, one.figures).difference(told)) {
              final why when why.isEmpty => null,
              final why => eachSentenceOnce(why).join(' '),
            },
            // Both sides under it say what is an estimate.
            figure: one.isApart ? Figure(one.difference!, signed: true, marked: false) : null,
            under: one.isApart ? _said(strings, 'difference') : null,
            beneath: _TwoSides(one, most: most),
            within: (context) => SmallWords([_about(strings, one)]),
          ),
      ],
    );
  }
}

/// What the tax on purchases is made of. Parts nobody can tell stand together by name, with the reason where the lead has
/// not given it.
class _Purchases extends StatelessWidget {
  const _Purchases(this.parts, {required this.told});

  final List<Json> parts;
  final Set<String> told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final read = [
      for (final part in parts)
        (
          name: inLanguage(strings, part['label'], part['label_ar']) ?? '',
          amount: Metric.from(part['amount']),
        ),
    ];
    final known = read.where((one) => one.amount.isAvailable).toList();
    final unknown = read.where((one) => !one.amount.isAvailable).toList();
    final most = known.map((one) => lengthOf(one.amount)).fold(0.0, (a, b) => a > b ? a : b);
    final why = whyMissing(strings, unknown.map((one) => one.amount)).difference(told);

    return RowPanel(
      title: _said(strings, 'purchases'),
      children: [
        for (final one in known)
          EntryRow(
            name: one.name,
            figure: Figure(one.amount),
            beneath: lengthOf(one.amount) > 0 && known.length > 1
                ? Bullet(
                    value: lengthOf(one.amount),
                    of: most,
                    high: 6,
                    color: context.hues.teal.hue,
                  )
                : null,
          ),
        if (unknown.isNotEmpty)
          EntryRow(
            name: strings('metric.unavailable'),
            about: [
              '${together(strings, amidLines(unknown.map((one) => one.name)))}.',
              ...eachSentenceOnce(why),
            ].join('\n'),
          ),
      ],
    );
  }
}

class _Accounts extends StatelessWidget {
  const _Accounts(this.accounts, {this.currency});

  final List<Json> accounts;
  final String? currency;

  @override
  Widget build(BuildContext context) => RowPanel(
    children: [
      FoldRow(
        name: _said(Strings.of(context), 'accounts'),
        about: _said(Strings.of(context), 'accountsNote'),
        figureText: formatsOf(context).count(accounts.length),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final account in accounts)
              EntryRow(
                name: '${isolated('${account['code']}')} ${isolated('${account['name']}')}',
                figure: MoneyText(account['balance'], currency: currency),
              ),
          ],
        ),
      ),
    ],
  );
}
