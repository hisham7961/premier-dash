/// What one entity files with each authority, or every one the reader may open: the next one to hand
/// in, then every filing with where it stands and what was heard back.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'each_company.dart';
import 'filing_acts.dart';
import 'filing_adjustments_screen.dart';
import 'filing_reports_screen.dart';
import 'filing_screen.dart';
import 'filing_stairs.dart';
import 'form_asks.dart' show sheetOf;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'market_pieces.dart' show Rights, openAndReturn;
import 'paper_pieces.dart';
import 'register_at_rest.dart' show StillTakes;
import 'report_line.dart';
import 'searched_list.dart' show PagedRows, RegisterTile;
import 'signing_pieces.dart' show daysAway;

class FilingsScreen extends StatefulWidget {
  const FilingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<FilingsScreen> createState() => _FilingsScreenState();
}

class _FilingsScreenState extends State<FilingsScreen> {
  final _register = GlobalKey<_RegisterState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final auth = widget.auth;

    return LegalPage(
      module: LegalModule.filings,
      title: strings('legal.filing.title'),
      auth: auth,
      filters: widget.filters,
      entity: true,
      several: true,
      hasSides: true,
      follows: const {ViewPart.place, ViewPart.form},
      stillTakes: StillTakes.filed,
      mainAct: auth.may('tax.prepare_returns')
          ? MainButton(strings('legal.filing.open.title'), () => _register.currentState?.open)
          : null,
      regions: (context, subject) {
        final desk = deskOf(subject, auth, widget.filters);

        final ways = [
          if (auth.opensPage('legal.filing.reports'))
            EntryRow(
              name: strings('legal.filing.tabs.reports'),
              goesOn: true,
              onTap: () =>
                  openAndReturn(context, FilingReportsScreen(auth: auth, filters: widget.filters)),
            ),
          // They are read with the taxes, which an engagement opens apart from the returns.
          if (auth.opensPage('legal.filing.adjustments'))
            EntryRow(
              name: strings('legal.filing.tabs.adjustments'),
              goesOn: true,
              onTap: () => openAndReturn(
                context,
                FilingAdjustmentsScreen(auth: auth, filters: widget.filters),
              ),
            ),
        ];
        final atDesk = desk.fromOutside ? null : strings('legal.filing.atDesk');

        return [
          AsyncSection<Json>(
            load: () => desk.filings.list(desk.listed, subject.view),
            panel: true,
            rows: 5,
            builder: (context, answer) =>
                _Register(key: _register, desk: desk, view: subject.view, first: answer),
          ),
          if (ways.isNotEmpty || atDesk != null)
            RowPanel(foot: atDesk == null ? null : SmallWords([atDesk]), children: ways),
        ];
      },
    );
  }
}

class _Register extends StatefulWidget {
  const _Register({super.key, required this.desk, required this.view, required this.first});

  final Desk desk;
  final Map<String, String> view;

  /// The first page of every filing of the entity, the one due next on top.
  final Json first;

  @override
  State<_Register> createState() => _RegisterState();
}

class _RegisterState extends State<_Register> with Acts {
  String _stage = '';

  Future<void> _read(Json filing) async {
    await widget.desk.openUnder(
      context,
      filing,
      (desk) => FilingScreen(desk: desk, id: idOf(filing['id'])),
      title: Strings.of(context)('legal.filing.title'),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> open() async {
    final (strings, formats) = (Strings.of(context), formatsOf(context));
    Object? made;
    final asked = await act(() async {
      made = await sheetOf(
        context,
        () => widget.desk.filings.options(widget.desk.entityId),
        (options) => openFilingSheet(strings, formats, widget.desk, options),
      );
    });
    if (!mounted) return;
    if (!asked) return sayDone(context, refusals.first);
    if (made case {'id': final Object id}) await _read({'id': id});
  }

  Future<Json> _ask(int page) => widget.desk.filings.list(widget.desk.listed, {
    ...widget.view,
    if (_stage.isNotEmpty) 'status': _stage,
    'page': page,
  });

  Future<void> _narrow() async {
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.filing.stage'),
      value: _stage,
      choices: _stages(strings),
    );
    if (chosen != null && mounted) setState(() => _stage = chosen);
  }

  List<(String, String, String?)> _stages(Strings strings) => [
    ('', strings('legal.filing.anyStage'), null),
    for (final row in rowsOf(mapOf(widget.first['meta'])['statuses']))
      ('${row['key']}', inLanguage(strings, row['label'], row['label_ar']) ?? '', null),
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(widget.first['meta']);
    final disclaimer = mapOf(meta['disclaimer']);
    String said(String key, [Json? args]) => strings('legal.filing.$key', args);

    // What is left out of the answer, for the one company or for each of them. Filings are kept with
    // the books: some of an entity's may be there and not be this reader's.
    final every = widget.desk.every;
    final answers = every
        ? [for (final company in rowsOf(meta['companies'])) mapOf(company['counts'])]
        : [meta];
    final closed = answers.any((one) => (one['books_closed'] as num? ?? 0) > 0);
    final others = [for (final one in answers) ...listOf(one['books_not_shown'])];
    final each = every
        ? EachCompany(
            meta,
            desk: widget.desk,
            rank: Rank.usual,
            figures: [
              (label: said('toHandIn'), count: (counts) => counts['to_hand_in'], tone: null),
              (label: said('onRecord'), count: (counts) => counts['total'], tone: null),
            ],
          )
        : null;

    if (listOf(widget.first['data']).isEmpty) {
      return Sides([
        _nothing(
          widget.view.isEmpty || closed
              ? closed
                    ? said('notOpen')
                    : widget.desk.fromOutside
                    ? strings('legal.portal.assigned.none')
                    : said('none')
              : strings('legal.view.nothing'),
          isFirst: widget.view.isEmpty && !closed,
        ),
        ?each,
      ]);
    }

    final next = mapOrNull(meta['next']);
    final left = [
      if (others.isNotEmpty)
        said('notShown', {
          'names': formatsOf(context).list([for (final name in others) isolated('$name')]),
        }),
      if (closed) said('notOpen'),
      inLanguage(strings, disclaimer['en'], disclaimer['ar']),
    ];

    return Sides([
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ...gripped(
            context,
            above: (grip) => _lead(context, grip, next),
            below: next == null ? null : (grip) => _next(context, grip, next),
          ),
          ?each,
        ],
      ),
      Aside(
        AsyncSection<Json>(
          key: ValueKey(_stage),
          called: said('register'),
          initial: _stage.isEmpty ? widget.first : null,
          load: () => _ask(1),
          rows: 4,
          builder: (context, answer) => _list(context, answer, left),
        ),
      ),
    ]);
  }

  /// Nothing is here: the way that every filing takes, drawn before the first one takes it.
  Widget _nothing(String why, {required bool isFirst}) => Tile(
    title: Strings.of(context)('legal.filing.title'),
    rank: Rank.lead,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.five,
        children: [
          Text(why, style: context.type.titleMedium),
          if (isFirst) const FilingStairs(null),
        ],
      ),
    ),
  );

  /// The day of the next one to hand in over the steps it takes, whatever is chosen below.
  Widget _lead(BuildContext context, Cuts? grip, Json? next) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.filing.$key');
    final due = next == null ? null : dueOf(next);

    return Tile(
      title: said('next'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (due == null)
              Text(said(next == null ? 'nothingNext' : 'noDate'), style: context.type.headlineSmall)
            else
              // A day is one thing and never breaks: in a narrow window it is written smaller.
              FittedBox(
                fit: BoxFit.scaleDown,
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  isolated(formatsOf(context).date(due).replaceAll(' ', '\u00A0')),
                  style: FigureSize.lead.words(context),
                  softWrap: false,
                  overflow: TextOverflow.visible,
                ),
              ),
            if (next != null) ...[
              FilingStairs('${next['status']}'),
              AboveGrip(
                grip,
                child: SmallWords([
                  inLanguage(strings, next['status_label'], next['status_label_ar']),
                ]),
              ),
            ],
          ],
        ),
      ),
    );
  }

  /// Which one that is, how far away its day is, and the way into it.
  Widget _next(BuildContext context, Cuts? grip, Json next) {
    final strings = Strings.of(context);
    final auth = widget.desk.auth;
    final due = dueOf(next);
    final isMine = auth.may('tax.prepare_returns') || auth.may('tax.approve_returns');
    final duty = isolated(inLanguage(strings, next['obligation'], next['obligation_ar']) ?? '');

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(due == null ? duty : daysAway(strings, due).text)),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (due != null) Text(duty, style: context.type.titleLarge),
                SmallWords([
                  widget.desk.whose(strings, next),
                  together(strings, [
                    isolated(inLanguage(strings, next['period'], next['period_ar']) ?? ''),
                    isolated(inLanguage(strings, next['authority'], next['authority_ar']) ?? ''),
                  ]),
                ]),
              ],
            ),
            Act(
              strings('legal.filing.see'),
              kind: isMine ? ActKind.main : ActKind.usual,
              isWide: true,
              onPressed: () => _read(next),
            ),
          ],
        ),
      ),
    );
  }

  Widget _list(BuildContext context, Json answer, List<String?> left) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['data']);
    final total = (mapOf(answer['meta'])['total'] as num?)?.toInt() ?? rows.length;
    final report = reportLine(
      context,
      'legal_filings',
      auth: widget.desk.auth,
      filters: widget.desk.filters,
      of: widget.desk.entity,
      every: widget.desk.every,
      isFoot: true,
    );

    return PagedRows(
      first: answer,
      page: _ask,
      empty: SmallWords([strings('legal.filing.noneLike')]),
      frame: (rows, list) => RegisterTile(
        counts: '${strings('legal.filing.register')}: ${formatsOf(context).count(total)}',
        shown: rows.length,
        total: total,
        onNarrow: _narrow,
        picks: [
          if (_stage.isNotEmpty)
            ScopePick(
              label: strings('legal.filing.stage'),
              value: _stages(strings).firstWhere((one) => one.$1 == _stage).$2,
              onTap: _narrow,
              onClear: () => setState(() => _stage = ''),
            ),
          if (_Agreed.of(rows) case final agreed?)
            SmallWords([
              together(strings, [
                if (agreed.duty) _dutyOf(strings, rows.first),
                if (agreed.authority) _authorityOf(strings, rows.first),
              ]),
            ]),
        ],
        list: list,
        foot: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [SmallWords(left), ?report],
        ),
      ),
      row: (row) => _filing(context, row, rows),
      together: (rows) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [for (final row in rows) _filing(context, row, rows)],
      ),
    );
  }

  String _dutyOf(Strings strings, Json row) =>
      isolated(inLanguage(strings, row['obligation'], row['obligation_ar']) ?? '');

  String _authorityOf(Strings strings, Json row) =>
      isolated(inLanguage(strings, row['authority'], row['authority_ar']) ?? '');

  /// One filing by what tells it from the others: its period where all of them are the same return.
  Widget _filing(BuildContext context, Json row, List<Json> among) {
    final strings = Strings.of(context);
    final due = dueOf(row);
    final isOpen = !const ['submitted', 'accepted', 'rejected'].contains(row['status']);
    final version = (row['version'] as num?)?.toInt() ?? 1;
    final agreed = _Agreed.of(among);
    final period = isolated(inLanguage(strings, row['period'], row['period_ar']) ?? '');
    final several = {for (final one in among) one['company_id']}.length > 1;

    final about = together(strings, [
      ?widget.desk.whose(strings, row),
      if (agreed?.duty != true) period,
      if (version > 1) strings('legal.filing.versionOf', {'n': isolated('$version')}),
      if (agreed?.authority != true) _authorityOf(strings, row),
      if (several && !widget.desk.every)
        isolated(inLanguage(strings, row['company'], row['company_ar']) ?? ''),
      if (due == null)
        amidLine(strings('legal.filing.${version > 1 ? 'amendmentUndated' : 'noDate'}')),
    ]);

    return EntryRow(
      name: agreed?.duty == true ? period : _dutyOf(strings, row),
      about: about.isEmpty ? null : about,
      figureText: due == null ? null : formatsOf(context).dayInList(due),
      under: due == null
          ? null
          : isOpen
          ? daysAway(strings, due).text
          : strings('legal.filing.due'),
      beneath: Wrap(
        spacing: Space.two,
        runSpacing: Space.one,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          FilingMarks('${row['status']}'),
          NewsMark(
            inLanguage(strings, row['status_label'], row['status_label_ar']) ?? '',
            news: row['status'] == 'rejected' ? News.critical : News.calm,
          ),
        ],
      ),
      goesOn: true,
      onTap: () => _read(row),
    );
  }
}

/// What every filing of a list agrees on, which is then said once over them. Null for one alone.
class _Agreed {
  const _Agreed({required this.duty, required this.authority});

  static _Agreed? of(List<Json> rows) {
    if (rows.length < 2) return null;
    bool same(String key) => {for (final row in rows) row[key]}.length == 1;
    final agreed = _Agreed(duty: same('obligation'), authority: same('authority'));

    return agreed.duty || agreed.authority ? agreed : null;
  }

  final bool duty;
  final bool authority;
}
