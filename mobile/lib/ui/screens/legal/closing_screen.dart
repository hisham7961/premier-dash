/// The closing of every set of books the reader may see: the next filing that waits on one of them,
/// what each still needs, and who signed the rest.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_people_screen.dart';
import 'closing_period_screen.dart';
import 'closing_shelf.dart';
import 'compliance_pieces.dart' show FirstFew;
import 'form_asks.dart' show sheetOf;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'law_pieces.dart' show IfAny;
import 'market_pieces.dart' show Rights, WaysOn;
import 'paper_pieces.dart';
import 'signing_pieces.dart';

/// Signed periods shown before somebody asks for the rest.
const _recent = 12;

class ClosingScreen extends StatelessWidget {
  const ClosingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final desk = Desk(auth: auth, filters: filters, entity: const {});

    return LegalPage(
      module: LegalModule.closing,
      title: strings('legal.closing.title'),
      auth: auth,
      filters: filters,
      hasSides: true,
      regions: (context, _) => [
        AsyncSection<Json>(
          load: desk.closing.periods,
          panel: true,
          rows: 5,
          called: strings('legal.closing.standing'),
          builder: (context, answer) => _Periods(desk: desk, answer: answer),
        ),
        WaysOn([
          (
            title: strings('legal.closing.people.title'),
            figure: null,
            signal: Signal.none,
            page: () => ClosingPeopleScreen(auth: auth, filters: filters),
          ),
        ]),
      ],
    );
  }
}

class _Periods extends StatefulWidget {
  const _Periods({required this.desk, required this.answer});

  final Desk desk;
  final Json answer;

  @override
  State<_Periods> createState() => _PeriodsState();
}

class _PeriodsState extends State<_Periods> with Acts {
  Future<void> _read(Object? id) async {
    await openPage<void>(context, ClosingPeriodScreen(desk: widget.desk, id: idOf(id)));
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> open() async {
    Object? made;
    final asked = await act(() async {
      made = await sheetOf(context, widget.desk.closing.catalogue, (answer) {
        final strings = Strings.of(context);

        return openPeriodSheet(
          strings,
          widget.desk,
          booksToOpen(strings, widget.desk, mapOf(widget.answer['meta'])),
          mapOf(answer['data']),
        );
      });
    });
    if (!mounted) return;
    if (!asked) return sayDone(context, refusals.first);
    if (made case {'id': final Object id}) await _read(id);
  }

  Json get _meta => mapOf(widget.answer['meta']);

  /// Whether this reader has the next step of a period in hand: its preparation, or the signature it waits for.
  bool _isTheirs(Json row) {
    final auth = widget.desk.auth;
    final waiting = mapOrNull(row['waiting']);
    if (waiting != null) {
      if (waiting['requested_by'] == auth.user?.name) return false;

      return auth.may(
        waiting['stage'] == 'review' ? 'legal.review_closing' : 'legal.approve_closing',
      );
    }

    return row['company_id'] == null
        ? rowsOf(_meta['may_open_own_books_of']).any((one) => one['id'] == row['legal_entity_id'])
        : listOf(_meta['may_open_for']).contains(row['company_id']);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final periods = rowsOf(mapOf(widget.answer['data'])['periods']);
    final disclaimer = mapOf(_meta['disclaimer']);
    final caution = inLanguage(strings, disclaimer['en'], disclaimer['ar']) ?? '';
    final mayOpen = booksToOpen(strings, widget.desk, _meta).isNotEmpty;
    Widget opening({required bool isMain}) => Act(
      strings('legal.closing.open.title'),
      kind: isMain ? ActKind.main : ActKind.usual,
      sign: Signs.add,
      onPressed: open,
    );
    if (periods.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Blank(
                title: strings('legal.closing.standing'),
                body: strings('legal.closing.none'),
                sign: Signs.paper,
                act: mayOpen ? opening(isMain: true) : null,
              ),
              ProseText(caution, style: context.type.bodySmall),
            ],
          ),
        ),
      );
    }

    final unfinished = [
      for (final row in periods)
        if (row['status'] != 'approved') row,
    ]..sort(bySoonest);
    final signed = [
      for (final row in periods)
        if (row['status'] == 'approved') row,
    ];
    final next =
        unfinished.where((row) => row['waiting'] != null && _isTheirs(row)).firstOrNull ??
        unfinished.where(_isTheirs).firstOrNull ??
        unfinished.firstOrNull;
    final others = [
      for (final row in unfinished)
        if (row != next) row,
    ];
    final several = {for (final row in periods) _booksOf(row)}.length > 1;
    // The filing the page leads with is not said again on a period it rests on.
    bool isLed(Json row) =>
        row['next_filing'] != null && _filingOf(row) == _filingOf(unfinished.first);
    final older = (_meta['total'] as num? ?? 0) > periods.length
        ? strings('legal.closing.older', {'n': formatsOf(context).count(periods.length)})
        : null;
    Widget foot(BuildContext context, {bool withOlder = true}) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (older != null && withOlder) ProseText(older, style: context.type.bodySmall),
        ProseText(caution, style: context.type.bodySmall),
      ],
    );
    final waiting = others.isEmpty
        ? null
        : RowPanel(
            title: strings('legal.closing.unfinished'),
            foot: signed.isEmpty ? foot(context) : null,
            children: [
              for (final row in others)
                _unfinished(context, strings, row, several, isLed: isLed(row)),
            ],
          );

    Widget lead(Cuts? grip) => _Shelves(
      periods: periods,
      unfinished: unfinished,
      several: several,
      grip: grip,
      act: mayOpen ? opening(isMain: next == null || !_isTheirs(next)) : null,
    );
    Widget first(Cuts? grip) => _next(
      context,
      strings,
      next!,
      several,
      grip,
      signed.isEmpty && others.isEmpty ? foot : null,
      isLed: isLed(next),
    );
    final rest = [
      ?waiting,
      if (signed.isNotEmpty)
        FirstFew(
          count: signed.length,
          most: _recent,
          builder: (context, shown, more) =>
              _signed(context, strings, signed.take(shown).toList(), several, more, foot),
        ),
    ];
    if (next == null || !Gripping.isFor(context)) {
      return Sides.led([lead(null), if (next != null) first(null), ...rest]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Gripping(above: lead, below: first),
        ...rest,
      ],
    );
  }

  /// Whose it is, which time it is being closed, and what waits for somebody's decision.
  List<String> _about(BuildContext context, Strings strings, Json row, bool several) {
    final version = (row['version'] as num?) ?? 1;
    final waiting = mapOrNull(row['waiting']);

    return [
      if (several) isolated(inLanguage(strings, row['company'], row['company_ar']) ?? ''),
      if (version > 1)
        strings('legal.closing.versions.one', {'n': isolated(formatsOf(context).count(version))}),
      if (waiting != null) strings('legal.closing.waits.${waiting['stage']}'),
    ];
  }

  /// What is filed from a period, and when.
  String _filing(BuildContext context, Strings strings, Json row) {
    final next = strings('legal.closing.filing');
    final filing = mapOrNull(row['next_filing']);
    if (filing == null) return '$next: ${amidLine(strings('legal.closing.noFiling'))}';

    return '${isolated(inLanguage(strings, filing['title'], filing['title_ar']) ?? next)}: '
        '${isolated(formatsOf(context).date('${filing['due_on']}'))}';
  }

  /// The period that is worked on first, on the signal where its next step is this reader's.
  Widget _next(
    BuildContext context,
    Strings strings,
    Json row,
    bool several,
    Cuts? grip,
    Widget Function(BuildContext context)? foot, {
    required bool isLed,
  }) {
    final isTheirs = _isTheirs(row);
    final waits = mapOrNull(row['waiting']);
    final left = stillOpen(strings, row['open_work']) ?? strings('legal.closing.nothingLeft');
    final about = _about(context, strings, row, several);

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                periodName(strings, row),
                about: inLanguage(strings, row['status_label'], row['status_label_ar']),
              ),
            ),
            Text(
              waits == null ? left : strings('legal.closing.waits.${waits['stage']}'),
              style: FigureSize.head.words(context),
            ),
            if ([
                  ...about.take(about.length - (waits == null ? 0 : 1)),
                  if (waits != null) left,
                  if (!isLed) _filing(context, strings, row),
                ]
                case final more when more.isNotEmpty)
              ProseText(more.join('\n'), style: context.type.bodyMedium),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings(
                  !isTheirs
                      ? 'legal.closing.go.look'
                      : waits == null
                      ? 'legal.closing.go.on'
                      : 'legal.closing.go.decide',
                ),
                kind: isTheirs ? ActKind.main : ActKind.usual,
                after: Signs.onward,
                onPressed: () => _read(row['id']),
              ),
            ),
            ?foot?.call(context),
          ],
        ),
      ),
    );
  }

  Widget _unfinished(
    BuildContext context,
    Strings strings,
    Json row,
    bool several, {
    required bool isLed,
  }) => EntryRow(
    name: periodName(strings, row),
    about: [
      ..._about(context, strings, row, several),
      stillOpen(strings, row['open_work']) ?? strings('legal.closing.nothingLeft'),
      if (!isLed) _filing(context, strings, row),
    ].join('\n'),
    state: row['status'] == 'in_progress'
        ? null
        : NewsMark(
            inLanguage(strings, row['status_label'], row['status_label_ar']) ?? '',
            news: row['status'] == 'reopened' ? News.watch : News.calm,
          ),
    goesOn: true,
    onTap: () => _read(row['id']),
  );

  /// The approved ones by their day. Who approved them stands once where it was one person.
  Widget _signed(
    BuildContext context,
    Strings strings,
    List<Json> rows,
    bool several,
    List<Widget> more,
    Widget Function(BuildContext context) foot,
  ) {
    String? by(Json row) {
      final approved = mapOf(row['approved']);

      // One name, or the two that a year takes.
      return approved['by'] == null
          ? null
          : '${strings('legal.closing.approvedBy')}: '
                '${someOf(strings, [approved['by'], ?approved['with']])}';
    }

    final all = {for (final row in rows) by(row)};
    final once = all.length == 1 ? all.single : null;

    return RowPanel(
      title: strings('legal.closing.approved'),
      about: once,
      foot: foot(context),
      children: [
        for (final row in rows)
          EntryRow(
            name: periodName(strings, row),
            about: [
              ..._about(context, strings, row, several),
              if (once == null) ?by(row),
            ].join('\n').ifAny,
            figureText: formatsOf(context).dayInList('${mapOf(row['approved'])['at'] ?? ''}'),
            goesOn: true,
            onTap: () => _read(row['id']),
          ),
        ...more,
      ],
    );
  }
}

/// What is filed from a period, by its number.
Object? _filingOf(Json row) => mapOf(row['next_filing'])['obligation_id'];

/// Whose books a period is of.
Object? _booksOf(Json row) => row['company_id'] ?? ownBooksOf(row['legal_entity_id']);

/// The filing whose books are not closed yet and that is due first, over the months of those books.
class _Shelves extends StatelessWidget {
  const _Shelves({
    required this.periods,
    required this.unfinished,
    required this.several,
    required this.act,
    this.grip,
  });

  final List<Json> periods;
  final List<Json> unfinished;
  final bool several;
  final Widget? act;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final next = unfinished.where((row) => row['next_filing'] != null).firstOrNull;
    final filing = mapOf(next?['next_filing']);
    final behind = [
      for (final row in unfinished)
        if (next != null && mapOf(row['next_filing'])['obligation_id'] == filing['obligation_id'])
          row,
    ];
    final books = <Object?, List<Json>>{};
    for (final row in [?next, ...unfinished, ...periods]) {
      final of = books.putIfAbsent(_booksOf(row), () => []);
      if (!of.contains(row)) of.add(row);
    }

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (next == null)
              ..._without(context, strings)
            else
              ..._filingFirst(context, strings, next, filing),
            FirstFew(
              count: books.length,
              most: 3,
              builder: (context, shown, more) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  for (final of in books.values.take(shown))
                    MonthsClosed(of, behind: behind, isNamed: several),
                  ...more,
                ],
              ),
            ),
            AboveGrip(
              grip,
              child: act == null
                  ? null
                  : Align(alignment: AlignmentDirectional.centerStart, child: act),
            ),
          ],
        ),
      ),
    );
  }

  /// The day it is due, how far off that is, and what is filed by whom.
  List<Widget> _filingFirst(BuildContext context, Strings strings, Json next, Json filing) {
    final due = '${filing['due_on']}';

    return [
      Headline(strings('legal.closing.nextFiling')),
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Text(isolated(formatsOf(context).date(due)), style: FigureSize.lead.words(context)),
          SaidText(daysAway(strings, due)),
        ],
      ),
      ProseText(
        [
          isolated(inLanguage(strings, filing['title'], filing['title_ar']) ?? ''),
          isolated(inLanguage(strings, next['company'], next['company_ar']) ?? ''),
        ].join('\n'),
        style: context.type.bodyMedium,
      ),
    ];
  }

  /// Every one is approved, or nothing is filed from those that are not.
  List<Widget> _without(BuildContext context, Strings strings) => unfinished.isEmpty
      ? [
          Headline(strings('legal.closing.standing')),
          Text(strings('legal.closing.allApproved'), style: FigureSize.head.words(context)),
        ]
      : [
          Headline(strings('legal.closing.unfinishedCount')),
          Figure(counted(unfinished.length), kind: MetricKind.count, size: FigureSize.lead),
        ];
}
