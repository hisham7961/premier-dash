/// For one legal entity: what is met, on what evidence and how fresh that is, and what nobody knows.
///
/// What is confirmed wrong stands above every figure and every filter. The share under it counts only
/// the duties accepted evidence shows were met, out of all those that apply.
///
/// Over every company the reader may open, the duties are one list and each company keeps its own
/// share. What nobody has recorded and what no rule covers are read of one company at a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/metric.dart' hide Moved;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Figure, PagedList;
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'add_duty.dart';
import 'area_pieces.dart';
import 'duty_pieces.dart';
import 'duty_screen.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'report_line.dart';
import 'scenario_words.dart' show liesIn;
import 'searched_list.dart';

class StatusScreen extends StatefulWidget {
  const StatusScreen({super.key, required this.auth, required this.filters, this.only = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// The part of the list a link was about.
  final Map<String, String> only;

  @override
  State<StatusScreen> createState() => _StatusScreenState();
}

class _StatusScreenState extends State<StatusScreen> {
  final _report = GlobalKey<_ReportState>();

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.status,
    title: Strings.of(context)('legal.duty.title'),
    auth: widget.auth,
    filters: widget.filters,
    entity: true,
    several: true,
    hasSides: true,
    follows: const {ViewPart.place, ViewPart.activity, ViewPart.form},
    floatingAction: addDutyButton(context, widget.auth, () => _report.currentState?.add),
    regions: (context, subject) {
      final desk = deskOf(subject, widget.auth, widget.filters);

      return [
        AsyncSection<Json>(
          rows: 5,
          panel: true,
          load: () => _dutiesOf(desk, subject.view),
          builder: (context, answer) => _Report(
            key: _report,
            desk: desk,
            view: subject.view,
            answer: answer,
            only: widget.only,
          ),
        ),
      ];
    },
  );
}

/// What one company owes, or every one of them, narrowed to [filters].
Future<Json> _dutiesOf(Desk desk, Json filters) {
  final duties = DutiesRepository(desk.auth.api);

  return desk.every ? duties.ofEvery(filters) : duties.report(desk.entityId, filters);
}

class _Report extends StatefulWidget {
  const _Report({
    super.key,
    required this.desk,
    required this.view,
    required this.answer,
    required this.only,
  });

  final Desk desk;
  final Map<String, String> view;
  final Map<String, String> only;

  /// All of it, with no duty left out. What is true of the entity stays on screen while the list
  /// under it is narrowed.
  final Json answer;

  @override
  State<_Report> createState() => _ReportState();
}

class _ReportState extends State<_Report> {
  final _list = GlobalKey();
  late Map<String, String> _filters = widget.only;

  Desk get _desk => widget.desk;
  Json get _data => mapOf(widget.answer['data']);

  /// What is said of the duties beside the list of them. Of several companies it comes with the list.
  Json get _about => _desk.every ? mapOf(widget.answer['meta']) : _data;
  int get _soon => (mapOf(widget.answer['meta'])['due_soon_days'] as num?)?.toInt() ?? 30;

  String _due(Strings strings, String day) => switch (day) {
    'overdue' => strings('legal.duty.pastItsDay'),
    'nothing_recorded' => strings('legal.duty.earlier.filter'),
    _ => strings('legal.duty.withinDays', {'days': formatsOf(context).count(_soon)}),
  };

  Future<void> add() => addDuty(context, _desk);

  VoidCallback? _into(Json duty) => _desk.intoRecord('legal.duty', duty['id'], () => _open(duty));

  Future<void> _open(Json duty) async {
    await _desk.openUnder(
      context,
      duty,
      (desk) => DutyScreen(desk: desk, id: idOf(duty['id'])),
      title: Strings.of(context)('legal.duty.title'),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(:key, :value) in filters.entries)
        if (value.isNotEmpty) key: value,
    },
  );

  /// The list a figure opens starts elsewhere on the page than the figure.
  void _show(Map<String, String> only) {
    _narrow(only);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final list = _list.currentContext;
      if (list != null && list.mounted) Scrollable.ensureVisible(list);
    });
  }

  Future<void> _more(Strings strings) async {
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice('status', strings('legal.duty.statusLabel'), [
            for (final status in dutyStatuses) (status, strings('legal.status.$status'), null),
          ]),
          FormAsk.choice('topic', strings('legal.duty.subject'), [
            for (final topic in listOf(_about['topics']))
              ('$topic', strings('legal.topic.$topic'), null),
          ]),
          FormAsk.choice('due', strings('legal.duty.due'), [
            for (final day in const ['overdue', 'soon', 'nothing_recorded'])
              (day, _due(strings, day), null),
          ]),
        ],
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(:key, :value) in answers.entries) key: '${value ?? ''}'});
    }
  }

  @override
  Widget build(BuildContext context) => _desk.every ? _ofEvery(context) : _ofOne(context);

  /// Over every company: what is confirmed wrong, what each of them has, and one list of all duties.
  Widget _ofEvery(BuildContext context) {
    final strings = Strings.of(context);
    final companies = [...rowsOf(_about['companies'])]
      ..sort(
        (a, b) => _worst(
          (name) => _count(mapOf(a['counts']), name),
          (name) => _count(mapOf(b['counts']), name),
        ),
      );
    final score = mapOf(mapOf(companies.firstOrNull)['counts'])['score'];

    final found = mapOf(_about['confirmed_critical']);
    final isWrong = (found['count'] ?? 0) != 0;
    final anyone = companies.any((company) => _count(mapOf(company['counts']), 'total') > 0);
    // The day it is where the company of the first of them is.
    final whose = mapOf(mapOf(rowsOf(found['items']).firstOrNull)['legal_entity'])['id'];
    final today = companies
        .where((company) => company['legal_entity_id'] == whose)
        .map((company) => mapOf(company['counts'])['today'] as String?)
        .firstOrNull;
    Widget wrong([Cuts? grip]) => ConfirmedFindings(
      found,
      link: linkerOf(context, _desk),
      named: true,
      today: today,
      grip: grip,
    );
    Widget each([Cuts? grip]) => EachCompany(
      {..._about, 'companies': companies},
      desk: _desk,
      figures: _figures(strings),
      grip: grip,
      instead: (counts) => _instead(strings, counts),
      under: (counts) => _Share(counts['score']),
    );

    return Sides([
      ...gripped(context, above: isWrong ? wrong : each, below: isWrong ? each : null, deep: 66),
      if (anyone) ...[
        Aside(_duties_(strings)),
        ?_report(context),
      ] else
        Blank(
          title: strings(widget.view.isEmpty ? 'legal.duty.nothingYetEvery' : 'legal.view.nothing'),
          room: Room.page,
        ),
      ProseText(strings('legal.duty.oneByOne'), style: context.type.bodySmall),
      _explained(strings, Metric.from(score)),
    ]);
  }

  Widget? _report(BuildContext context) => reportLine(
    context,
    'legal_duties',
    auth: _desk.auth,
    filters: _desk.filters,
    of: _desk.entity,
    every: _desk.every,
  );

  /// How the share was measured, what this page is not, and what is asked in what order.
  Widget _explained(Strings strings, Metric score) {
    final meta = mapOf(widget.answer['meta']);

    return ExplainNotes([
      saidOf(strings, mapOf(mapOf(score.meta['method'])['how_this_was_measured'])),
      saidOf(strings, meta['boundary']),
      for (final step in listOf(meta['steps'])) saidOf(strings, step),
    ]);
  }

  Widget _ofOne(BuildContext context) {
    final strings = Strings.of(context);
    final counts = mapOf(_data['counts']);
    final missing = rowsOf(mapOf(_data['missing'])['items']);
    final uncovered = mapOf(_data['uncovered']);
    final score = Metric.from(_data['score']);
    final link = linkerOf(context, _desk);

    final found = mapOf(_data['confirmed_critical']);
    final isWrong = (found['count'] ?? 0) != 0;
    final nothing = counts['total'] == 0;
    Widget wrong([Cuts? grip]) =>
        ConfirmedFindings(found, link: link, today: '${_data['today']}', grip: grip);
    Widget lead([Cuts? grip]) => _Met(
      score: score,
      counts: counts,
      noRule: (uncovered['subjects_uncovered'] as num?)?.toInt() ?? 0,
      today: '${_data['today']}',
      onShow: (status) => _show({'status': status}),
      grip: grip,
    );
    final soonest = isWrong ? null : _soonest();
    final asides = [
      if (mapOrNull(_data['earlier']) case final earlier?)
        _Earlier(earlier, onShow: () => _show({'due': 'nothing_recorded'})),
      if (missing.isNotEmpty)
        FoldRow(
          name: strings('legal.duty.missing'),
          about: liesIn(strings, [
            for (final piece in missing) isolated(pieceName(strings, piece)),
          ]),
          figureText: formatsOf(context).count(missing.length),
          within: (_) =>
              MissingLines(missing, note: strings('legal.duty.missingIntro'), link: link),
        ),
      if (rowsOf(uncovered['jurisdictions']) case final places when places.isNotEmpty)
        FoldRow(
          name: strings('legal.duty.uncovered'),
          about: liesIn(strings, [
            for (final place in places) isolated(nameOf(strings, place) ?? ''),
          ]),
          figureText: switch (uncovered['subjects_uncovered']) {
            final num n when n > 0 => formatsOf(context).count(n),
            _ => null,
          },
          within: (_) => UncoveredPlaces(places, note: saidOf(strings, uncovered['note'])),
        ),
    ];

    return Sides([
      if (nothing) ...[
        if (isWrong) wrong(),
        Blank(
          title: strings(widget.view.isEmpty ? 'legal.duty.nothingYet' : 'legal.view.nothing'),
          body: widget.view.isEmpty ? strings('legal.duty.nothingYetBody') : null,
          room: Room.page,
        ),
      ] else ...[
        // A share says nothing about the breach it left out, so what is known to be wrong stands above it and holds on to
        // it. Where nothing is, the day that comes next does.
        ...gripped(
          context,
          above: isWrong ? wrong : lead,
          below: isWrong
              ? lead
              : soonest == null
              ? null
              : (grip) => _Soonest(
                  soonest,
                  today: '${_data['today']}',
                  onTap: _into(soonest),
                  grip: grip,
                ),
          deep: 66,
        ),
        Aside(_duties_(strings)),
        ?_report(context),
      ],
      if (asides.isNotEmpty) RowPanel(children: asides),
      if (!_desk.fromOutside)
        _Everyone(
          desk: _desk,
          view: widget.view,
          figures: _figures(strings),
          instead: (counts) => _instead(strings, counts),
        ),
      _explained(strings, score),
    ]);
  }

  /// The duty whose day is the nearest: one that passed before one that is still to come. Null where the answer holds only
  /// the first of them, since another one could be nearer.
  Json? _soonest() {
    final rows = rowsOf(_data['rows']);
    if ((_data['total'] as num? ?? 0) > rows.length) return null;
    final open = [
      for (final row in rows)
        if (row['due_on'] is String &&
            !isUntold(row) &&
            !const {'compliant', 'not_applicable'}.contains(row['status']))
          row,
    ]..sort((a, b) => '${a['due_on']}'.compareTo('${b['due_on']}'));

    return open.firstOrNull;
  }

  List<CompanyFigure> _figures(Strings strings) => [
    for (final (name, words, tone) in const [
      ('confirmed', 'legal.duty.breaches', Urgency.danger),
      ('at_risk', 'legal.status.at_risk', Urgency.warning),
      ('unknown', 'legal.status.unknown', null),
    ])
      (label: strings(words), count: (counts) => _count(counts, name), tone: tone),
  ];

  /// Nothing was worked out for it, and noughts would say that it owes nothing.
  String? _instead(Strings strings, Json counts) => _count(counts, 'total') > 0
      ? null
      : counts['planned'] == true
      ? together(strings, [
          strings('legal.duty.planned'),
          amidLine(strings('legal.duty.nothingYet')),
        ])
      : strings('legal.duty.nothingYet');

  Widget _duties_(Strings strings) => KeyedSubtree(
    key: _list,
    child: AsyncSection<Json>(
      key: ValueKey('$_filters'),
      initial: _filters.isEmpty ? widget.answer : null,
      load: () => _dutiesOf(_desk, {...widget.view, ..._filters}),
      builder: (context, answer) =>
          _desk.every ? _pages(strings, answer) : _rows(context, strings, mapOf(answer['data'])),
    ),
  );

  /// What the rows are, and what they are narrowed by, each with the way out of it.
  Widget _line(Strings strings, {required int shown, required int total}) => RegisterLine(
    shown: shown,
    total: total,
    counts: '${strings('legal.duty.list')}: ${formatsOf(context).count(total)}',
    picks: [
      ScopePick(
        label: strings('filters.title'),
        value: strings('filters.title'),
        sign: Signs.tune,
        onTap: () => _more(strings),
      ),
      for (final (name, words) in [
        if (_filters['status'] case final status?) ('status', strings('legal.status.$status')),
        if (_filters['topic'] case final topic?) ('topic', strings('legal.topic.$topic')),
        if (_filters['due'] case final day?) ('due', _due(strings, day)),
      ])
        ScopePick(
          label: strings('filters.title'),
          value: words,
          onTap: () => _more(strings),
          onClear: () => _narrow({..._filters, name: ''}),
        ),
      if (_filters.isNotEmpty)
        WordLink(strings('legal.duty.anyStatus'), onPressed: () => _narrow(const {})),
    ],
  );

  /// What earlier periods asked for is left out of the list until somebody asks for it: [others].
  Widget _noneMatch(Strings strings, {required bool others}) =>
      Blank(title: strings(others ? 'legal.duty.earlier.nothingElse' : 'legal.duty.noneMatch'));

  /// The duties of several companies, each judged by the day it is where its company is.
  Widget _pages(Strings strings, Json answer) {
    final companies = rowsOf(mapOf(answer['meta'])['companies']);
    final days = {
      for (final company in companies)
        company['legal_entity_id']: '${mapOf(company['counts'])['today']}',
    };

    return _register(
      strings,
      first: answer,
      total: (mapOf(answer['meta'])['total'] as num?)?.toInt(),
      today: (row) => days[row['legal_entity_id']] ?? '',
      others:
          _filters.isEmpty &&
          companies.any((company) => _count(mapOf(company['counts']), 'nothing_recorded') > 0),
    );
  }

  Widget _rows(BuildContext context, Strings strings, Json data) {
    final rows = rowsOf(data['rows']);
    final total = (data['total'] as num?)?.toInt() ?? rows.length;

    return _register(
      strings,
      // It comes whole, or as the first of them: there is no second page to ask for.
      first: {'data': rows, 'meta': const <String, Object?>{}},
      total: total,
      today: (_) => '${data['today']}',
      others: _filters.isEmpty && (mapOf(data['counts'])['nothing_recorded'] as num? ?? 0) > 0,
      note: total > rows.length && rows.isNotEmpty
          ? strings('legal.duty.firstOnly', {'shown': rows.length, 'total': total})
          : null,
    );
  }

  /// The rows with their one line. A reason that several of them share is said once over all of them.
  Widget _register(
    Strings strings, {
    required Json first,
    required int? total,
    required String Function(Json row) today,
    required bool others,
    String? note,
  }) {
    final counts = <String, int>{};
    for (final row in rowsOf(first['data'])) {
      if (_why(strings, row) case final why?) counts[why] = (counts[why] ?? 0) + 1;
    }
    final shared = {
      for (final MapEntry(key: why, value: n) in counts.entries)
        if (n >= 2) why,
    };

    return PagedRows(
      first: first,
      page: (page) => _dutiesOf(_desk, {...widget.view, ..._filters, 'page': '$page'}),
      line: (rows) => _line(strings, shown: rows.length, total: total ?? rows.length),
      head: shared.isEmpty
          ? null
          : (_) => Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(6, 0, 6, Space.three),
              child: SmallWords([...shared]),
            ),
      row: (row) => Padding(
        padding: const EdgeInsets.symmetric(horizontal: Space.four),
        child: _DutyRow(
          row,
          company: _desk.every ? _desk.whose(strings, row) : null,
          today: today(row),
          shared: shared,
          onTap: _into(row),
        ),
      ),
      notes: (_) => [?note],
      empty: _noneMatch(strings, others: others),
    );
  }
}

/// How a duty stands and why, where the word alone does not say it.
String? _why(Strings strings, Json row) => switch (reasonOf(strings, row)) {
  final why? => '${strings('legal.status.${row['status']}')}: $why',
  null => null,
};

/// The hue of a standing, or none where nothing is to be said of it yet.
HueStep _hueOf(String status, Spectrum hues) => switch (status) {
  'non_compliant' => hues.coral,
  'at_risk' => hues.amber,
  'under_review' => hues.sky,
  'compliant' => hues.teal,
  _ => hues.mute,
};

/// The share shown to be met, a dot for each duty by how it stands, and each standing with its count: a press shows
/// exactly the duties it counted.
class _Met extends StatelessWidget {
  const _Met({
    required this.score,
    required this.counts,
    required this.noRule,
    required this.today,
    required this.onShow,
    this.grip,
  });

  final Metric score;
  final Json counts;

  /// How many subjects no approved rule says anything about.
  final int noRule;
  final String today;
  final ValueChanged<String> onShow;
  final Cuts? grip;

  int _of(String key) => (counts[key] as num?)?.toInt() ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String status) => strings('legal.status.$status');
    // What nothing is recorded about since an earlier period is in neither part of the share.
    final measured = _of('applicable') - _of('nothing_recorded');
    final kinds = [
      for (final status in dutyStatuses)
        if (_of(status) > 0) status,
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.duty.met'))),
            if (score.isAvailable)
              MetricText(score, kind: MetricKind.percent, style: FigureSize.lead.style(context))
            else ...[
              Text(
                strings('legal.tower.scoreUnknown'),
                style: context.type.titleLarge?.copyWith(color: context.shades.text2),
              ),
              ProseText(
                score.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                    strings('metric.unavailable'),
                style: context.type.bodySmall,
              ),
            ],
            if (measured > 0)
              ProseText(
                strings.plural('legal.duty.metOf', measured, {
                  'met': isolated(formats.count(_of('compliant'))),
                }),
                style: context.type.bodySmall,
              ),
            CountDots(
              [
                for (final status in kinds)
                  (word(status), _of(status), (hues) => _hueOf(status, hues)),
              ],
              unsure: {
                for (final (at, status) in kinds.indexed)
                  if (status == 'unknown') at,
              },
              says: '',
            ),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final status in kinds)
                  _Standing(
                    word(status),
                    formats.count(_of(status)),
                    hue: status == 'unknown' ? null : (hues) => _hueOf(status, hues),
                    onTap: () => onShow(status),
                  ),
              ],
            ),
            AboveGrip(
              grip,
              child: SmallWords([
                if (score.isEstimate)
                  score.basisText(strings.isArabic, strings.or, strings('metric.estimateNote')),
                if (noRule > 0) strings.plural('legal.duty.noRuleFor', noRule),
                strings('legal.duty.judgedOn', {'date': isolated(formats.date(today))}),
              ]),
            ),
          ],
        ),
      ),
    );
  }
}

/// One standing on the black piece: the mark its dots have, its word and how many there are.
class _Standing extends StatelessWidget {
  const _Standing(this.words, this.count, {required this.hue, required this.onTap});

  final String words;
  final String count;

  /// None where nobody can tell: a ring, as among the dots.
  final HueStep Function(Spectrum hues)? hue;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    child: Material(
      color: Ground.raised(context),
      borderRadius: BorderRadius.circular(Corner.pill),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.two,
              children: [
                Container(
                  width: 11,
                  height: 11,
                  decoration: bead(
                    context,
                    hue?.call(context.hues).hue,
                    edge: hue == null ? context.shades.text2 : null,
                    width: 1.5,
                  ),
                ),
                Flexible(child: Text(words, style: context.type.bodyMedium)),
                Text(count, style: context.type.titleSmall),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}

/// The duty whose day is the nearest: how far it is, what it is, and the way to it.
class _Soonest extends StatelessWidget {
  const _Soonest(this.duty, {required this.today, required this.onTap, this.grip});

  final Json duty;
  final String today;
  final VoidCallback? onTap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final days = daysBetween(today, duty['due_on'] as String);

    return Tile(
      grip: grip,
      block: days < 0 ? (hues) => hues.coral : (days <= 30 ? (hues) => hues.amber : null),
      child: Builder(
        builder: (context) => RowTouch(
          onTap: onTap,
          padding: EdgeInsets.zero,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              BesideGrip(grip, child: Headline(strings('legal.duty.due'))),
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: Text(howFar(strings, days), style: FigureSize.high.style(context)),
              ),
              Row(
                spacing: Space.two,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 2,
                      children: [
                        NameText(
                          isolated(saidOf(strings, duty['title']) ?? ''),
                          style: context.type.titleMedium,
                        ),
                        ProseText(
                          together(strings, [
                            isolated(formatsOf(context).date(duty['due_on'] as String)),
                            placeAndPeriod(
                              strings,
                              nameOf(strings, duty['jurisdiction']),
                              duty['period_key'],
                            ),
                          ]),
                          style: context.type.bodySmall,
                        ),
                      ],
                    ),
                  ),
                  if (onTap != null) const Icon(Signs.onward, size: 18),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// How far back somebody looked for what earlier periods asked for, and what came of it.
///
/// Nothing recorded is neither done nor missed, and what nobody can tell of then is counted beside it.
class _Earlier extends StatelessWidget {
  const _Earlier(this.earlier, {required this.onShow});

  final Json earlier;
  final VoidCallback onShow;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final gaps = rowsOf(earlier['gaps']);
    int of(String key) => (earlier[key] as num?)?.toInt() ?? 0;
    final untold = of('nothing_recorded');
    final couldNotTell = of('could_not_tell');

    return FoldRow(
      name: strings('legal.duty.earlier.title'),
      about: switch (earlier['state']) {
        'looked' when untold == 0 => strings('legal.duty.earlier.none'),
        'looked' => null,
        'failed' => strings('legal.duty.earlier.failed'),
        _ => strings('legal.duty.earlier.notYet'),
      },
      figureText: untold == 0 ? null : formats.count(untold),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          if (earlier['state'] == 'looked')
            ProseText(
              strings('legal.duty.earlier.looked', {
                'on': isolated(formats.date(earlier['looked_at'] as String?)),
                'from': isolated(formats.date(earlier['from'] as String?)),
              }),
              style: text.bodySmall,
            ),
          if (untold > 0) ...[
            ProseText(
              strings.plural('legal.duty.earlier.recorded', untold),
              style: text.titleSmall,
            ),
            ProseText(strings('legal.duty.earlier.means'), style: text.bodyMedium),
            LeadsOn(strings('legal.duty.earlier.show'), onShow),
          ],
          if (gaps.isNotEmpty) ...[
            ProseText(
              couldNotTell > 0
                  ? strings.plural('legal.duty.earlier.couldNotTell', couldNotTell)
                  : strings('legal.duty.earlier.notLookedAt'),
              style: text.titleSmall,
            ),
            for (final gap in gaps) ProseText(saidOf(strings, gap) ?? '', style: text.bodyMedium),
          ],
        ],
      ),
    );
  }
}

/// One duty of the list: what it is, how far its day is, how it stands where that is news, and what it rests on.
class _DutyRow extends StatelessWidget {
  const _DutyRow(
    this.row, {
    required this.today,
    required this.onTap,
    required this.shared,
    this.company,
  });

  final Json row;

  /// Whose it is, in a list of several companies.
  final String? company;
  final String today;

  /// The reasons said once over the rows.
  final Set<String> shared;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final late = isLate(row, today);
    final asked = mapOf(row['override']);
    final awaiting = (row['evidence_awaiting'] as num?)?.toInt() ?? 0;
    final status = strings('legal.status.${row['status']}');
    final news = switch (row['status']) {
      'non_compliant' => News.critical,
      'at_risk' => News.watch,
      _ => null,
    };
    final due = row['due_on'] as String?;
    final settled = const {'compliant', 'not_applicable'}.contains(row['status']);
    final said = [
      if (_why(strings, row) case final why? when !shared.contains(why))
        ProseText(reasonOf(strings, row)!, style: small),
      ..._restsOn(context, strings, small),
      if (awaiting > 0) ProseText(strings.plural('legal.duty.awaiting', awaiting), style: small),
      if (asked['state'] == 'awaiting')
        ProseText(
          strings('legal.duty.aRequest', {'status': strings('legal.status.${asked['status']}')}),
          style: small,
        ),
    ];

    return EntryRow(
      name: isolated(saidOf(strings, row['title']) ?? ''),
      about: together(strings, [
        if (news == null) status,
        ?company,
        placeAndPeriod(strings, nameOf(strings, row['jurisdiction']), row['period_key']),
      ]),
      state: switch ((news, late)) {
        (final grave?, _) => NewsMark(status, news: grave),
        (null, true) => NewsMark(strings('legal.duty.passed'), news: News.critical),
        _ => null,
      },
      // How far a day is stands for what is still open; one that was met keeps its date alone.
      figureText: due == null
          ? strings('legal.duty.noDate')
          : settled
          ? formatsOf(context).date(due)
          : howFar(strings, daysBetween(today, due)),
      under: due == null || settled ? null : isolated(formatsOf(context).date(due)),
      beneath: said.isEmpty
          ? null
          : Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 2, children: said),
      goesOn: onTap != null,
      onTap: onTap,
    );
  }

  /// What it rests on today, and what became of that where it no longer holds or soon will not.
  /// Nothing is drawn where nothing was accepted: the reason beside the status says that already.
  List<Widget> _restsOn(BuildContext context, Strings strings, TextStyle? small) {
    final piece = mapOrNull(row['rests_on']);
    if (piece == null) return const [];

    final on = piece['occurred_on'];
    final standing = mapOf(piece['standing']);
    final freshness = mapOf(piece['freshness']);
    final ends = standing['code'] != 'stands'
        ? saidOf(strings, standing)
        : (freshness['running_out'] == true ? lastsFor(strings, freshness) : null);

    return [
      ProseText(
        strings('legal.duty.restsOnThis', {
          'evidence': together(strings, [
            strings('legal.duty.evidenceKind.${piece['kind']}'),
            if (on is String) isolated(formatsOf(context).date(on)),
          ]),
        }),
        style: small,
      ),
      if (ends != null) SaidText((text: ends, tone: Urgency.warning)),
    ];
  }
}

/// How many duties a company has of one status, how many are confirmed breaches, or how many in all.
int _count(Json company, String name) =>
    ((name == 'confirmed' ? company[name] : mapOf(company['counts'])[name]) as num?)?.toInt() ?? 0;

/// What is confirmed wrong first, then what is at risk, then what nobody knows.
int _worst(int Function(String name) one, int Function(String name) other) {
  for (final name in const ['confirmed', 'at_risk', 'unknown']) {
    final by = other(name).compareTo(one(name));
    if (by != 0) return by;
  }

  return 0;
}

/// The share of one company's duties shown to be met. It is that company's own.
class _Share extends StatelessWidget {
  const _Share(this.score);

  final Object? score;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 6,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      Text(
        Strings.of(context)('legal.duty.share'),
        style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: context.shades.text2),
      ),
      MetricText(Metric.from(score), kind: MetricKind.percent, strong: true),
    ],
  );
}

/// Every company in reach, what is confirmed wrong first. Not drawn where there is only one.
class _Everyone extends StatelessWidget {
  const _Everyone({
    required this.desk,
    required this.view,
    required this.figures,
    required this.instead,
  });

  final Desk desk;

  /// What the page is narrowed to, and so what is counted for each of them.
  final Map<String, String> view;
  final List<CompanyFigure> figures;
  final String? Function(Json counts) instead;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 2,
    load: () => DutiesRepository(desk.auth.api).entities(view),
    builder: (context, answer) {
      final rows = rowsOf(mapOf(answer['data'])['entities']);
      if (rows.length < 2) return const SizedBox.shrink();

      return EachCompany(
        {
          'companies': [
            for (final row in rows)
              {
                'legal_entity_id': row['id'],
                'legal_entity': row['name'],
                'legal_entity_ar': row['name_ar'],
                'counts': row,
              },
          ],
        },
        desk: desk,
        title: Strings.of(context)('legal.duty.entities'),
        rank: Rank.usual,
        figures: figures,
        instead: instead,
        under: (counts) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _Share(counts['score']),
            if (counts['planned'] == true)
              Text(Strings.of(context)('legal.duty.planned'), style: context.type.bodySmall),
          ],
        ),
      );
    },
  );
}
