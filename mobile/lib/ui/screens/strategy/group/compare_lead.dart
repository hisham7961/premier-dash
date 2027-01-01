/// How several companies did over the same days: how much of what came in each kept, side by side, for that is the
/// one measure all of them share; the figures of the chosen one under it; and what each has in hand over what it owes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf, refusalsOf;
import '../parts/charts.dart' show Lengths, Vessel;
import '../parts/said.dart';
import 'compare_screen.dart' show pickOf;
import 'group_frame.dart';
import 'group_words.dart';

const _held = ['cash', 'receivables', 'payables'];
const _figures = ['ledger_revenue', 'net_profit', ..._held];

/// The books of a company: one, or each of those that are told apart. No length on one scale holds two currencies.
class Book {
  const Book(this.company, this.of, {this.name});

  final Object? company;
  final Json of;

  /// Null where the company has one.
  final String? name;

  static List<Book> allOf(Json row) {
    if (row['state'] != 'told') return [Book(row['company_id'], const {})];
    final names = {
      for (final key in _figures)
        for (final part in rowsOf(mapOf(_figureOf(row, key)['figure'])['parts']))
          if (part['name'] != null) '${part['name']}',
    };

    return names.isEmpty
        ? [Book(row['company_id'], row)]
        : [for (final name in names) Book(row['company_id'], row, name: name)];
  }

  static Json _figureOf(Json row, String key) => mapOf(mapOf(row['figures'])[key]);

  Metric metric(String key) {
    final figure = mapOf(_figureOf(of, key)['figure']);
    if (name == null) return Metric.from(figure['metric']);

    return Metric.from(
      rowsOf(figure['parts']).where((part) => '${part['name']}' == name).firstOrNull?['metric'],
    );
  }

  /// What it was before is told of a company, and not of one of its books.
  Metric before(String key) => Metric.from(name == null ? _figureOf(of, key)['before'] : null);

  /// Whether a figure says something: what it is, or where that is not known yet, what it was.
  bool tells(String key) => metric(key).isAvailable || before(key).isAvailable;

  Json change(String key) => name == null ? mapOf(_figureOf(of, key)['change']) : const {};

  Metric get margin => Metric.from(name == null ? of['net_margin'] : null);

  double? amount(String key) {
    final metric = this.metric(key);

    return metric.isAvailable ? shareOf(metric.raw)?.toDouble() : null;
  }

  /// How much of what came in was left, as the part of a drawing: a loss is as long as it eats of it.
  ({double share, bool isLoss})? get kept =>
      switch ((amount('ledger_revenue'), amount('net_profit'))) {
        (final revenue?, final profit?) when revenue > 0 => (
          share: (profit.abs() / revenue * 100).clamp(0, 100),
          isLoss: profit < 0,
        ),
        _ => null,
      };
}

/// Days that are not over for every company are refused with a sentence, and other days are chosen where it stands.
class DaysRefused extends StatelessWidget {
  const DaysRefused(this.cause, {super.key, required this.days});

  final ApiException cause;
  final ScopePick days;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: told(context, 'compare.did'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        ScopeLine([days]),
        for (final said in refusalsOf(Strings.of(context), cause))
          ProseText(said, style: context.type.titleLarge),
      ],
    ),
  );
}

class HowTheyDid extends StatelessWidget {
  const HowTheyDid(
    this.desk,
    this.answer, {
    super.key,
    required this.company,
    required this.onCompany,
    required this.days,
    required this.model,
    required this.onModel,
  });

  final GroupDesk desk;
  final Json answer;
  final Object? company;
  final ValueChanged<Object?> onCompany;
  final ScopePick days;
  final String model;
  final ValueChanged<String> onModel;

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    final strings = Strings.of(context);
    final models = rowsOf(answer['models']);
    final only = models.where((one) => '${one['key']}' == model).firstOrNull;
    final all = rowsOf(answer['data']);
    final shown = [
      for (final row in all)
        if (only == null || listOf(only['company_ids']).contains(row['company_id'])) row,
    ];
    final first = all.where((row) => row['state'] == 'told').firstOrNull;
    final books = [for (final row in shown) ...Book.allOf(row)];
    final chosen =
        shown.where((row) => row['company_id'] == company).firstOrNull ??
        shown.where((row) => row['state'] == 'told').firstOrNull ??
        shown.firstOrNull;
    final holds = [
      for (final one in books)
        if (_held.any(one.tells)) one,
    ];
    final picks = [
      days,
      if (models.isNotEmpty)
        pickOf(
          context,
          label: told(context, 'compare.model'),
          choices: [
            ('', told(context, 'compare.everyModel')),
            for (final one in models) ('${one['key']}', isolated(nameOf(strings, one) ?? '')),
          ],
          chosen: only == null ? '' : model,
          onChoose: onModel,
        ),
    ];
    final before = switch (mapOf(first?['before'])) {
      {'from': final String from, 'to': final String to} => told(context, 'compare.beforeDays', {
        'days': formats.range(from, to),
      }),
      _ => null,
    };

    final span = switch (mapOf(first?['days'])) {
      {'from': final String from, 'to': final String to} => formats.range(from, to),
      _ => null,
    };

    Widget lead([Cuts? grip]) => _lead(context, books, chosen, models, picks, span, before, grip);
    Widget held([Cuts? grip]) => _InHand(
      holds,
      called: calledIn(context, answer.scope['companies']),
      company: chosen?['company_id'],
      grip: grip,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (holds.isEmpty)
          lead()
        else if (Gripping.isFor(context))
          Gripping(above: lead, below: held, share: 0.44)
        else ...[
          lead(),
          held(),
        ],
        InViewLine(desk, also: [told(context, 'compare.marginNote')]),
      ],
    );
  }

  Widget _lead(
    BuildContext context,
    List<Book> books,
    Json? chosen,
    List<Json> models,
    List<ScopePick> picks,
    String? days,
    String? before,
    Cuts? grip,
  ) {
    final called = calledIn(context, answer.scope['companies']);

    return Tile(
      rank: Rank.lead,
      title: told(context, 'compare.did'),
      about: days,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            ScopeLine(picks),
            _Kept(books, called: called, company: chosen?['company_id'], onCompany: onCompany),
            if (chosen != null)
              for (final (index, book) in Book.allOf(chosen).indexed)
                _Read(
                  book,
                  row: chosen,
                  name: called(chosen['company_id']),
                  about: index == 0 ? _earnsWith(context, chosen, models) : null,
                  isLast: index == Book.allOf(chosen).length - 1,
                  onOpen: desk.into(context, '/strategy/knowledge', chosen['company_id']),
                ),
            if (grip != null || before != null)
              if (grip == null)
                _Quiet(before!)
              else
                AboveGrip(grip, child: before == null ? null : _Quiet(before)),
          ],
        ),
      ),
    );
  }

  String? _earnsWith(BuildContext context, Json row, List<Json> models) {
    final names = [
      for (final one in models)
        if (listOf(one['company_ids']).contains(row['company_id']))
          isolated(nameOf(Strings.of(context), one) ?? ''),
    ];

    return names.isEmpty ? null : formatsOf(context).list(names);
  }
}

class _Quiet extends StatelessWidget {
  const _Quiet(this.words);

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2));
}

/// How much of every hundred that came in each kept, as vessels side by side. A press chooses the company.
class _Kept extends StatelessWidget {
  const _Kept(this.books, {required this.called, required this.company, required this.onCompany});

  final List<Book> books;
  final Called called;
  final Object? company;
  final ValueChanged<Object?> onCompany;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [
      _Quiet(told(context, 'compare.figures.net_margin')),
      LayoutBuilder(
        builder: (context, room) {
          const gap = 11.0;
          final least = 104 * MediaQuery.textScalerOf(context).scale(1).clamp(1.0, 1.25);
          final even = (room.maxWidth - gap * (books.length - 1)) / books.length;
          final row = Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: gap,
            children: [
              for (final book in books)
                SizedBox(width: even < least ? least : even, child: _vessel(context, book)),
            ],
          );

          return even < least
              ? MoreAside(
                  child: SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(vertical: 5),
                    clipBehavior: Clip.none,
                    child: row,
                  ),
                )
              : Padding(padding: const EdgeInsets.symmetric(vertical: 5), child: row);
        },
      ),
    ],
  );

  Widget _vessel(BuildContext context, Book book) {
    final (kept, isChosen) = (book.kept, book.company == company);
    final percent = Metric.from(book.change('net_profit')['percent']);
    final carries = (kept?.share ?? 0) >= 36;
    final onHue = kept?.isLoss ?? false ? context.hues.coral.on : context.hues.violet.on;

    return Semantics(
      container: true,
      button: true,
      selected: isChosen,
      inMutuallyExclusiveGroup: true,
      child: InkWell(
        onTap: () {
          if (isChosen) return;
          Feel.choose();
          onCompany(book.company);
        },
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Vessel(
              kept?.share,
              isLoss: kept?.isLoss ?? false,
              isChosen: isChosen,
              // With nothing known of any of them they are names to choose from, and as low as that.
              high: books.every((one) => one.kept == null && !one.margin.isAvailable)
                  ? Space.eight
                  : Vessel.whole,
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: book.margin.isAvailable
                    ? Figure(
                        book.margin,
                        kind: MetricKind.percent,
                        size: FigureSize.head,
                        tone: carries ? onHue : null,
                      )
                    : kept == null
                    ? Text(notKnown(context), style: context.type.labelMedium)
                    : const SizedBox.shrink(),
              ),
            ),
            NameText(
              book.name == null ? called(book.company) : isolated(book.name!),
              style: isChosen
                  ? context.type.labelLarge?.copyWith(fontSize: TypeStep.one)
                  : context.type.bodySmall,
            ),
            if (percent.isAvailable)
              Wrap(
                spacing: 6,
                children: [
                  _Quiet(told(context, 'compare.figures.net_profit')),
                  _badge(book.change('net_profit'), percent),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

ChangeBadge _badge(Json change, Metric percent) => ChangeBadge(
  percent,
  compact: true,
  direction: change['direction'] as String?,
  favourable: change['favourable'] as bool?,
);

/// How a figure moved, and what it was. Out of nothing there is no percentage, and the two amounts say it all.
class _Was extends StatelessWidget {
  const _Was(this.book, this.figure, {this.isMovedSaid = false});

  /// How it moved stands in the same piece already.
  final bool isMovedSaid;

  final Book book;
  final String figure;

  @override
  Widget build(BuildContext context) {
    final before = book.before(figure);
    if (!before.isAvailable) return const SizedBox.shrink();
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final percent = Metric.from(book.change(figure)['percent']);

    return Wrap(
      spacing: 6,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        if (percent.isAvailable && !isMovedSaid) _badge(book.change(figure), percent),
        Text(told(context, 'compare.was'), style: small),
        MetricText(before, style: small),
      ],
    );
  }
}

/// What the chosen one earned and what came in, each with what it was, and why something of it is missing.
class _Read extends StatelessWidget {
  const _Read(
    this.book, {
    required this.row,
    required this.name,
    required this.isLast,
    this.about,
    this.onOpen,
  });

  final Book book;
  final Json row;
  final String name;

  /// Why there is no margin over several books is said once, under the last of them.
  final bool isLast;
  final String? about;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final says = book.name == null ? about ?? name : isolated(book.name!);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Its name stands under its vessel. What it earns with leads to what is known of it.
        if (onOpen == null)
          _Quiet(says)
        else
          Align(
            alignment: AlignmentDirectional.centerStart,
            // The words begin where the figures under them do.
            child: Semantics(
              container: true,
              label: about == null ? null : name,
              child: WordLink.on(says, onPressed: onOpen),
            ),
          ),
        if (row['state'] != 'told')
          ProseText(sentenceOf(strings, row['said']) ?? notKnown(context))
        else ...[
          // Where nothing of it is known, now or before, why that is so says it all.
          if (_figures.any(book.tells))
            for (final (key, size) in const [
              ('net_profit', FigureSize.high),
              ('ledger_revenue', FigureSize.head),
            ])
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 2,
                children: [
                  _Quiet(told(context, 'compare.figures.$key')),
                  if (book.metric(key).isAvailable)
                    Figure(book.metric(key), size: size)
                  else
                    MetricText(book.metric(key), strong: true),
                  _Was(book, key, isMovedSaid: key == 'net_profit'),
                ],
              ),
          for (final words in _why(context)) _Quiet(words),
        ],
      ],
    );
  }

  /// Why something is missing or estimated is said once for a company, with the figures it is about.
  List<String> _why(BuildContext context) {
    final notes = figureNotes(
      [
        for (final key in _figures) (told(context, 'compare.figures.$key'), book.metric(key)),
        if (book.name == null || isLast)
          (told(context, 'compare.figures.net_margin'), Metric.from(row['net_margin'])),
      ],
      Strings.of(context),
      basis: true,
    );

    return [
      for (final note in notes)
        note.all
            ? note.text
            : '${formatsOf(context).list(note.labels.toSet().toList())}: ${note.text}',
    ];
  }
}

/// What each has in hand and is owed over what it owes itself, on one scale for each of them.
class _InHand extends StatelessWidget {
  const _InHand(this.books, {required this.called, required this.company, this.grip});

  final List<Book> books;
  final Called called;
  final Object? company;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final title = told(context, 'compare.holds');

    return Tile(
      title: grip == null ? title : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (grip case final grip?)
              BesideGrip(
                grip,
                child: Semantics(header: true, child: Text(title, style: context.type.titleMedium)),
              ),
            for (final book in books) _row(context, book),
          ],
        ),
      ),
    );
  }

  Widget _row(BuildContext context, Book book) {
    final hues = context.hues;
    final hue = {'cash': hues.azure, 'receivables': hues.violet, 'payables': hues.coral};
    double length(String key) => (book.amount(key) ?? 0).clamp(0, double.infinity);
    final isOpen = book.company == company;

    return FoldRow(
      key: ValueKey(('holds', book.company, book.name, isOpen)),
      name: called(book.company),
      about: book.name == null ? null : isolated(book.name!),
      isOpen: isOpen,
      beneath: _held.any((key) => book.metric(key).isAvailable)
          ? ExcludeSemantics(
              child: Lengths([
                [
                  for (final key in const ['cash', 'receivables']) (length(key), hue[key]!),
                ],
                [(length('payables'), hues.coral)],
              ]),
            )
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final key in _held)
            EntryRow(
              name: told(context, 'compare.figures.$key'),
              lead: HueMark((_) => hue[key]!),
              figure: MetricText(book.metric(key), strong: true),
              beneath: book.before(key).isAvailable ? _Was(book, key) : null,
            ),
        ],
      ),
    );
  }
}
