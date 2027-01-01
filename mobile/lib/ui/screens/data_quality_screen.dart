/// The data quality: what is wrong in the data, which figures it spoils, and what to do about it.
///
/// The page opens on how many conditions are confirmed and on the figures of the house they spoil. There is no
/// percentage: weighing an unclassified tax against a month of missing invoices has no answer anybody could defend, and the
/// server publishes none. Why stands at the foot, in its own words.
///
/// Four states, four claims, kept apart: `confirmed` was measured, `warning` is mostly something nobody set up, `unknown` is
/// a check that could not run, and `healthy` is one that ran and found nothing. What is unknown is never drawn as healthy.
///
/// One cause that was found many times is one row that says of how many. The state, the grade and the figure are chosen in
/// an answer that is here already; the companies belong to the whole app and are set where every page sets them. Reading
/// this page asks Odoo nothing.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart' show Decimal;
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart' show together;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/choice_menu.dart' show showChoiceSheet;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/legal_links.dart';
import 'notice_pieces.dart' show accountLink;
import 'quality_pieces.dart';

/// Worst first, `healthy` last: it is the longest list and the least interesting. The web reads them in the same order.
const _groups = ['confirmed', 'warnings', 'unknowns', 'healthy'];

class DataQualityScreen extends StatefulWidget {
  const DataQualityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<DataQualityScreen> createState() => _DataQualityScreenState();
}

class _DataQualityScreenState extends State<DataQualityScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  String _group = 'confirmed';

  /// Null for every grade, and for whatever is spoilt. Both narrow what is on the phone already and ask for nothing.
  String? _severity;
  String? _figure;

  final _list = GlobalKey();

  /// When the last fetch succeeded. §7 of the house standard: a screen that pulls to refresh
  /// says when it last did, or the reader cannot tell a stale answer from a current one.
  ///
  /// Held in UTC so that [Formats] can shift it to the business clock, which is the clock every
  /// other time on this screen is written in. Kept as the device's own, an owner reading from
  /// Dubai would see this stamp an hour off the verification date beside it, on the one screen
  /// whose subject is whether the figures can be trusted.
  DateTime? _refreshedAt;

  bool _starting = false;
  bool _notStarted = false;

  /// Looks again while a turn is under way. It ends by itself after five minutes: a turn that takes longer is
  /// seen on the next visit.
  Timer? _waiting;
  int _looks = 0;

  bool get _beingWorkedOut =>
      mapOf(mapOf(_view.currentState?.value?['data'])['worked_out'])['being_worked_out'] == true;

  Future<void> _again() async {
    setState(() {
      _starting = true;
      _notStarted = false;
      _looks = 0;
    });
    try {
      await QualityRepository(widget.auth.api).again();
      if (!mounted) return;
      await _view.currentState?.refresh();
    } catch (_) {
      if (mounted) setState(() => _notStarted = true);
    } finally {
      if (mounted) setState(() => _starting = false);
    }
  }

  void _follow() {
    _waiting?.cancel();
    if (!_beingWorkedOut || _looks >= 60) return;
    _waiting = Timer(const Duration(seconds: 5), () {
      if (!mounted) return;
      _looks++;
      _view.currentState?.refresh();
    });
  }

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    _waiting?.cancel();
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  /// The company scope lives in the app's own filter sheet, so a change there has to reach
  /// this screen: the findings are scoped by the server from exactly that set.
  void _reload() => _view.currentState?.refresh();

  /// A grade belongs to the findings that carry one, and a figure to the confirmed ones: another heap lets go of both.
  void _look(String group) => setState(() {
    _group = group;
    _severity = null;
    _figure = null;
  });

  void _spoiling(String? figure) {
    setState(() {
      _figure = figure;
      _severity = null;
      _group = 'confirmed';
    });
    if (figure == null) return;
    // What was asked for stands under the window: it is brought into it.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final list = _list.currentContext;
      if (list == null || !list.mounted) return;
      final isStill = MediaQuery.disableAnimationsOf(list);
      Scrollable.ensureVisible(
        list,
        duration: isStill ? Duration.zero : Time.slow,
        curve: Curves.easeOutCubic,
        alignment: 0.1,
      );
    });
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('quality.title'))),
    body: AsyncView<Map<String, dynamic>>(
      key: _view,
      load: () =>
          QualityRepository(widget.auth.api).report(companies: widget.filters.companyIds.toList()),
      onLoaded: (_) {
        if (!mounted) return;
        setState(() => _refreshedAt = DateTime.now().toUtc());
        _follow();
      },
      builder: (context, payload, state) => _Body(
        report: mapOf(payload['data']),
        meta: mapOf(payload['meta']),
        group: _group,
        severity: _severity,
        figure: _figure,
        refreshedAt: _refreshedAt,
        starting: _starting,
        notStarted: _notStarted,
        listKey: _list,
        onAgain: _again,
        onGroup: _look,
        onSeverity: (one) => setState(() => _severity = one),
        onFigure: _spoiling,
        open: (link) =>
            legalLink(context, link, auth: widget.auth, filters: widget.filters) ??
            accountLink(context, link ?? '', widget.auth),
      ),
    ),
  );
}

/// The `meta` note, which is the one sentence this endpoint spells as two sibling keys rather
/// than as a pair: `note` and `note_ar`.
String? _note(Map<String, dynamic> meta, bool arabic) {
  final text = arabic ? (meta['note_ar'] ?? meta['note']) : meta['note'];
  final said = text is String ? text.trim() : '';

  return said.isEmpty ? null : said;
}

class _Body extends StatelessWidget {
  const _Body({
    required this.report,
    required this.meta,
    required this.group,
    required this.severity,
    required this.figure,
    required this.refreshedAt,
    required this.starting,
    required this.notStarted,
    required this.listKey,
    required this.onAgain,
    required this.onGroup,
    required this.onSeverity,
    required this.onFigure,
    required this.open,
  });

  final Map<String, dynamic> report;
  final Map<String, dynamic> meta;
  final String group;
  final String? severity;
  final String? figure;
  final DateTime? refreshedAt;
  final bool starting;
  final bool notStarted;
  final GlobalKey listKey;
  final VoidCallback onAgain;
  final ValueChanged<String> onGroup;
  final ValueChanged<String?> onSeverity;
  final ValueChanged<String?> onFigure;

  /// Opens the page a finding is put right on. Null where this reader has none.
  final VoidCallback? Function(String? link) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final method = mapOf(report['methodology']);

    // An answer that never came. The number of conditions is absent only where the report itself is, and "0 of 0" over it
    // would say that the data were checked and found clean.
    if (report.isEmpty || (method['conditions_total'] as num?) == null) {
      return ListView(
        padding: pageRoom(context),
        children: [
          Blank(
            title: strings('quality.noReportTitle'),
            body: strings('quality.noReportBody'),
            room: Room.page,
          ),
        ],
      );
    }

    final confirmed = QualityMatter.of(report['confirmed'], strings);
    final gravest = confirmed.firstOrNull;
    final spoilt = spoiltBy(confirmed, strings.isArabic);
    Widget lead(Cuts? grip) =>
        _Lead(report: report, spoilt: spoilt, figure: figure, onFigure: onFigure, grip: grip);
    Widget first(Cuts? grip) =>
        _First(gravest!, open: open, isWhereTold: !_isOneAccount, grip: grip);
    Widget list(Cuts? grip) =>
        KeyedSubtree(key: listKey, child: _list(context, confirmed, spoilt, grip));
    final checks = _checks(context, method);
    final rest = _rest(context, method);

    return ListView(
      padding: pageRoom(context, hasSides: true),
      children: [
        if (MediaQuery.sizeOf(context).width >= Sides.window)
          Sides([
            lead(null),
            if (gravest != null) Aside(first(null)),
            list(null),
            Aside(checks),
            ?switch (rest) {
              final Widget one => Aside(one),
              _ => null,
            },
          ])
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (Gripping.isFor(context))
                Gripping(above: lead, below: gravest == null ? list : first)
              else ...[
                lead(null),
                if (gravest != null) first(null),
              ],
              if (gravest != null || !Gripping.isFor(context)) list(null),
              checks,
              ?rest,
            ],
          ),
      ],
    );
  }

  /// What was found, in four heaps, and the one that is pressed read under them.
  Widget _list(
    BuildContext context,
    List<QualityMatter> confirmed,
    List<SpoiltFigure> spoilt,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    final formats = formatsIn(context);
    final counts = mapOf(report['counts']);
    final matters = group == 'confirmed' ? confirmed : QualityMatter.of(report[group], strings);
    final isGraded = group == 'confirmed' || group == 'warnings';
    final isWhole = severity == null && figure == null;
    final shown = [
      for (final one in matters)
        if ((severity == null || one.grade == severity) &&
            (figure == null || one.figures.contains(figure)) &&
            // The gravest stands over the list already.
            !(isWhole && group == 'confirmed' && one == confirmed.first))
          one,
    ];
    final grades = [
      for (final grade in gradesOfFindings)
        if (_countOf(matters.where((one) => one.grade == grade)) case final count when count > 0)
          (grade, count),
    ];

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(strings('quality.seenBy'))),
          Semantics(
            container: true,
            label: strings('quality.groupLabel'),
            child: FoundHeaps(
              [
                for (final key in _groups)
                  (
                    key: key,
                    name: strings('quality.group.$key'),
                    count: ((counts[key] as num?) ?? listOf(report[key]).length).toInt(),
                    grades: [
                      for (final matter in QualityMatter.of(report[key], strings))
                        for (final _ in matter.rows) matter.grade,
                    ],
                  ),
              ],
              chosen: group,
              onChoose: onGroup,
            ),
          ),
          if (_severities(strings, formats) case final held when held.isNotEmpty) _Grades(held),
          if (isGraded && (grades.length > 1 || !isWhole))
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                ScopePick(
                  label: strings('quality.severityLabel'),
                  value: severity == null
                      ? strings('quality.anySeverity')
                      : strings('quality.severity.$severity'),
                  onTap: () async {
                    final chosen = await showChoiceSheet<String>(
                      context,
                      title: strings('quality.severityLabel'),
                      value: severity ?? '',
                      choices: [
                        ('', strings('quality.anySeverity'), null),
                        for (final (grade, count) in grades)
                          (
                            grade,
                            strings('quality.severity.$grade'),
                            strings.plural('quality.together.any', count),
                          ),
                      ],
                    );
                    if (chosen != null) onSeverity(chosen.isEmpty ? null : chosen);
                  },
                ),
                if (group == 'confirmed' && spoilt.isNotEmpty)
                  ScopePick(
                    label: strings('quality.affects'),
                    value:
                        spoilt.where((one) => one.key == figure).firstOrNull?.name ??
                        strings('quality.anyFigure'),
                    onClear: figure == null ? null : () => onFigure(null),
                    onTap: () async {
                      final chosen = await showChoiceSheet<String>(
                        context,
                        title: strings('quality.affects'),
                        value: figure ?? '',
                        choices: [
                          ('', strings('quality.anyFigure'), null),
                          for (final one in spoilt) (one.key, one.name, null),
                        ],
                      );
                      if (chosen != null) onFigure(chosen.isEmpty ? null : chosen);
                    },
                  ),
              ],
            ),
          if (isWhole && group == 'confirmed' && matters.isEmpty)
            // That there is none is what the page opens on.
            ProseText(strings('quality.emptyBody.confirmed'), style: context.type.bodyMedium)
          else if (shown.isEmpty && !(isWhole && matters.isNotEmpty))
            Blank(
              title: isWhole ? strings('quality.empty.$group') : strings('quality.emptySeverity'),
              body: isWhole
                  ? strings('quality.emptyBody.$group')
                  : strings('quality.emptySeverityBody'),
              sign: group == 'healthy' ? Signs.inbox : Signs.checkCircle,
            )
          else
            for (final grade in [...gradesOfFindings, null])
              if (shown.where((one) => one.grade == grade).toList() case final held
                  when held.isNotEmpty)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    // The grade is said once over all that share it.
                    if (grade != null)
                      Semantics(header: true, child: _Grade(grade, _countOf(held), isHead: true)),
                    for (final one in held)
                      FoldRow(
                        key: ValueKey((
                          group,
                          one.name,
                          one.first['company_id'],
                          held.indexOf(one),
                        )),
                        name: one.name,
                        // Two of one name are told apart by their company and their account before either is opened.
                        about: _whereOf(
                          strings,
                          one.where,
                          isShort:
                              _isOneAccount &&
                              matters.where((other) => other.name == one.name).length < 2,
                        ),
                        within: (context) => _Reading(one, open: open),
                      ),
                  ],
                ),
          if (refreshedAt case final at?)
            Text(
              strings('quality.refreshedAt', {'at': isolated(formats.time(at.toIso8601String()))}),
              style: context.type.bodySmall,
            ),
        ],
      ),
    );
  }

  /// The checks went over one account of one company, so that no finding has to say whose it is.
  bool get _isOneAccount => [
    for (final key in const ['companies', 'connections']) listOf(mapOf(report['scope'])[key]),
  ].every((held) => held.length < 2);

  int _countOf(Iterable<QualityMatter> matters) =>
      matters.fold(0, (sum, one) => sum + one.rows.length);

  /// The server counts the grades over the confirmed findings and the warnings together. One that nothing reached is left
  /// out: a nought would read as a measurement.
  List<(String, int)> _severities(Strings strings, Formats formats) => [
    for (final key in gradesOfFindings)
      if (((mapOf(report['severities'])[key] as num?) ?? 0) > 0)
        (key, (mapOf(report['severities'])[key] as num).toInt()),
  ];

  /// How many checks ran, over what, as of when, and the press that has them run again.
  Widget _checks(BuildContext context, Map<String, dynamic> method) {
    final strings = Strings.of(context);
    final formats = formatsIn(context);
    final run = (method['checks_run'] as num?) ?? 0;
    final total = (method['conditions_total'] as num?) ?? 0;
    final unknown = (method['conditions_unknown'] as num?) ?? 0;
    final scope = mapOf(report['scope']);
    String? names(String key) {
      final held = [
        for (final row in listOf(scope[key]).whereType<Map>())
          if (row['name'] case final String name) name,
      ];

      return held.isEmpty ? null : formats.list(held);
    }

    final worked = mapOf(report['worked_out']);
    final isUnderWay = worked['being_worked_out'] == true;

    return Tile(
      title: strings('quality.checksRun'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Text(
            strings('quality.ofConditions', {
              'run': isolated(formats.count(run)),
              'total': isolated(formats.count(total)),
            }),
            style: context.type.titleMedium,
          ),
          if (total > 0)
            ExcludeSemantics(
              child: Bullet(
                value: (run - unknown).toDouble(),
                of: total.toDouble(),
                color: context.hues.teal.hue,
              ),
            ),
          // Never counted among the healthy ones, and said in words.
          if (inOneOf(method['unknown_coverage'], strings.isArabic) case final String coverage)
            ProseText(coverage, style: context.type.bodySmall),
          Pairs([
            if (names('companies') case final String said)
              (strings('quality.scopeCompanies'), said),
            if (names('connections') case final String said)
              (strings('quality.scopeConnections'), said),
          ]),
          if (worked['at'] != null) ...[
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                ProseText(
                  strings('quality.workedOutAt', {
                    'at': isolated(formats.dateTime('${worked['at']}')),
                  }),
                  style: context.type.bodySmall,
                ),
                if (isUnderWay || worked['changed_since'] == true)
                  Semantics(
                    liveRegion: true,
                    child: ProseText(
                      strings(isUnderWay ? 'quality.beingWorkedOut' : 'quality.changedSince'),
                      style: context.type.bodyMedium,
                    ),
                  ),
                if (notStarted)
                  Semantics(
                    liveRegion: true,
                    child: Text(
                      strings('quality.againFailed'),
                      style: context.type.bodyMedium?.copyWith(color: context.shades.critical),
                    ),
                  ),
              ],
            ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings('quality.again'),
                sign: Signs.sync,
                isUnderWay: starting,
                onPressed: isUnderWay || starting ? null : onAgain,
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// Why there is no score, where a reader who went looking for one arrives.
  Widget? _rest(BuildContext context, Map<String, dynamic> method) {
    final strings = Strings.of(context);
    final why = inOneOf(method['why_no_score'], strings.isArabic);
    if (why == null) return null;
    final note = _note(meta, strings.isArabic);

    return RowPanel(
      children: [
        FoldRow(
          name: strings('quality.whyNoScore'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(why, style: context.type.bodyMedium),
              if (note != null) ProseText(note, style: context.type.bodySmall),
            ],
          ),
        ),
      ],
    );
  }
}

/// Where a finding is. The company and the account are said once with the checks where there is one of each, and again with
/// the whole of each finding; in the row stands the set of data then.
String? _whereOf(Strings strings, Map<String, dynamic> row, {bool isShort = false}) {
  final said = together(strings, [
    if (row['dataset'] case final String dataset) strings.or('quality.dataset.$dataset', dataset),
    if (!isShort) ...[row['company'] as String?, row['connection'] as String?],
  ]);

  return said.isEmpty ? null : said;
}

/// How many are confirmed, and the figures they spoil.
class _Lead extends StatefulWidget {
  const _Lead({
    required this.report,
    required this.spoilt,
    required this.figure,
    required this.onFigure,
    required this.grip,
  });

  final Map<String, dynamic> report;
  final List<SpoiltFigure> spoilt;
  final String? figure;
  final ValueChanged<String?> onFigure;
  final Cuts? grip;

  @override
  State<_Lead> createState() => _LeadState();
}

class _LeadState extends State<_Lead> {
  /// So many stand from the start, and the finding that presses most is still seen under them.
  static const _most = 3;
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final count = (mapOf(widget.report['counts'])['confirmed'] as num?) ?? 0;
    final spoilt = widget.spoilt;
    final isMore = spoilt.length > _most;
    final shown = [
      for (final (at, one) in spoilt.indexed)
        if (_isWhole || at < _most || one.key == widget.figure) one,
    ];

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: strings('quality.headline'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (count == 0)
              Text(strings('quality.empty.confirmed'), style: FigureSize.head.words(context))
            else
              MergeSemantics(
                child: Wrap(
                  spacing: Space.three,
                  crossAxisAlignment: WrapCrossAlignment.end,
                  children: [
                    Digits(Decimal.tryParse(count), style: FigureSize.lead.style(context)),
                    Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: Text(
                        spoilt.isEmpty
                            ? strings('quality.touchesNone')
                            : strings.plural('quality.touches', spoilt.length),
                        style: context.type.titleSmall,
                      ),
                    ),
                  ],
                ),
              ),
            if (shown.isNotEmpty) ...[
              const SizedBox(height: Space.two),
              SpoiltFigures(shown, chosen: widget.figure, onChoose: widget.onFigure),
            ],
            AboveGrip(
              widget.grip,
              child: isMore
                  ? Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: WordLink.folds(
                        strings(_isWhole ? 'quality.fewerFigures' : 'quality.allFigures', {
                          'n': isolated(formatsIn(context).count(spoilt.length)),
                        }),
                        isOpen: _isWhole,
                        onPressed: () => setState(() => _isWhole = !_isWhole),
                      ),
                    )
                  : null,
            ),
          ],
        ),
      ),
    );
  }
}

/// The gravest of them, with what to do about it. On lime where it has a page this reader can put it right on; otherwise in
/// the colour of its grade, for then the step is outside this app.
class _First extends StatefulWidget {
  const _First(this.matter, {required this.open, required this.isWhereTold, required this.grip});

  final QualityMatter matter;

  /// More than one company or account was gone through, so that it says whose it is.
  final bool isWhereTold;
  final VoidCallback? Function(String? link) open;
  final Cuts? grip;

  @override
  State<_First> createState() => _FirstState();
}

class _FirstState extends State<_First> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final matter = widget.matter;
    // Where several stand together and each has a page of its own, each says its own.
    final go = widget.open(matter.shared('link') as String?);
    final isGrave = matter.grade == 'critical' || matter.grade == 'high';
    final does = inOneOf(matter.shared('remediation'), strings.isArabic);

    return Tile(
      rank: go == null ? Rank.usual : Rank.signal,
      block: go == null ? (hues) => isGrave ? hues.coral : hues.amber : null,
      grip: widget.grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              widget.grip,
              child: Headline(
                matter.grade == null
                    ? strings('quality.state.confirmed')
                    : strings('quality.severity.${matter.grade}'),
              ),
            ),
            NameText(matter.name, style: context.type.titleMedium),
            if (widget.isWhereTold)
              if (_whereOf(strings, matter.where) case final where?)
                Text(where, style: context.type.bodySmall),
            if (does != null) ...[
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(strings('quality.remediation'), style: context.type.labelMedium),
                  ProseText(does, style: context.type.bodyMedium),
                ],
              ),
            ],
            if (go != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(strings('quality.open'), kind: ActKind.main, onPressed: go),
              ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.folds(
                strings('quality.readIt'),
                isOpen: _isOpen,
                onPressed: () => setState(() => _isOpen = !_isOpen),
              ),
            ),
            if (_isOpen) _Reading(matter, open: widget.open, isUnderFirst: true),
          ],
        ),
      ),
    );
  }
}

/// A finding in full: what it means, what to do, what it spoils, what was measured, and when.
class _Reading extends StatelessWidget {
  const _Reading(this.matter, {required this.open, this.isUnderFirst = false});

  final QualityMatter matter;
  final VoidCallback? Function(String? link) open;

  /// What to do and the way there stand over it already.
  final bool isUnderFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final row = matter.first;
    final remediation = isUnderFirst
        ? null
        : inOneOf(matter.shared('remediation'), strings.isArabic);
    final figures = matter.shared('affected_figures');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (!matter.isTogether) ?_measured(context, row),
        if (remediation != null)
          _named(
            context,
            'quality.remediation',
            ProseText(remediation, style: context.type.bodyMedium),
          ),
        ?_spoilt(context, figures),
        if (!matter.isTogether) ...[
          _facts(context, row),
          ?_way(context, row),
        ] else
          _named(
            context,
            'quality.together.which',
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (at, one) in matter.rows.indexed)
                  FoldRow(
                    key: ValueKey(at),
                    name: matter.names[at],
                    within: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.three,
                      children: [
                        if (matter.names[at] != inOneOf(one['detail'], strings.isArabic))
                          ?_measured(context, one),
                        if (matter.shared('remediation') == null)
                          if (inOneOf(one['remediation'], strings.isArabic) case final String does)
                            _named(
                              context,
                              'quality.remediation',
                              ProseText(does, style: context.type.bodyMedium),
                            ),
                        if (figures == null) ?_spoilt(context, one['affected_figures']),
                        _facts(context, one),
                        ?_way(context, one),
                      ],
                    ),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  Widget _named(BuildContext context, String key, Widget child) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      Text(Strings.of(context)(key), style: context.type.labelMedium),
      child,
    ],
  );

  /// The figures it spoils, by the names they have on every other page.
  Widget? _spoilt(BuildContext context, Object? figures) {
    final names = [
      for (final one in listOf(figures).map(mapOf))
        '${(Strings.of(context).isArabic ? one['name_ar'] : null) ?? one['name']}',
    ];

    return names.isEmpty
        ? null
        : _named(
            context,
            'quality.affects',
            Text(formatsIn(context).list(names), style: context.type.bodyMedium),
          );
  }

  Widget? _measured(BuildContext context, Map<String, dynamic> row) {
    final detail = inOneOf(row['detail'], Strings.of(context).isArabic);

    return detail == null ? null : ProseText(detail, style: context.type.bodyMedium);
  }

  /// Where it was found, what the check measured and when. A list is its length and nothing more.
  Widget _facts(BuildContext context, Map<String, dynamic> row) {
    final strings = Strings.of(context);
    final formats = formatsIn(context);
    final verified = row['last_verified_at'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (_evidence(row, strings, formats) case final held when held.isNotEmpty) Pairs(held),
        if (_whereOf(strings, row) case final String where)
          NameText(where, style: context.type.bodySmall),
        if (verified is String && verified.isNotEmpty)
          Text(
            strings('quality.lastVerified', {'at': isolated(formats.dateTime(verified))}),
            style: context.type.bodySmall,
          ),
      ],
    );
  }

  Widget? _way(BuildContext context, Map<String, dynamic> row) {
    final go = isUnderFirst && matter.shared('link') != null ? null : open(row['link'] as String?);

    return go == null
        ? null
        : Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(Strings.of(context)('quality.open'), onPressed: go),
          );
  }

  /// The evidence, as label-and-value pairs a phone can wrap.
  ///
  /// A list went through `toString()` on the web and came out as `[object Object]` ten times
  /// across two lines in the middle of a financial screen. Here a list is its length, a
  /// boolean is yes or no in the reader's language, and a date or a moment is read as one rather
  /// than as a string of digits.
  List<(String, String)> _evidence(Map<String, dynamic> row, Strings strings, Formats formats) {
    final iso = RegExp(r'^\d{4}-\d{2}-\d{2}$');
    final moment = RegExp(r'^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}');

    return [
      for (final entry in mapOf(row['evidence']).entries)
        (
          // The dictionary is the list: a key it has a name for is labelled, and there is no
          // second copy of that list here to drift out of step with it.
          // `mobile/test/data_quality_test.dart` holds the dictionary to every key the quality
          // checks under `backend/app/Domain/Quality/` write, so a condition that starts
          // reporting a new one fails there rather than printing an English word in an Arabic
          // row. The fallback is for a key that arrives anyway: it names the server's own
          // field rather than prettifying it, because `order_to_invoice_rate` read as "order
          // to invoice rate" looks like a label somebody forgot to translate, when it is the
          // name of a field.
          strings.or(
            'quality.evidence.${entry.key}',
            strings('quality.evidenceUnnamed', {'name': isolated(entry.key)}),
          ),
          switch (entry.value) {
            null => '—',
            final bool flag => strings(flag ? 'app.yes' : 'app.no'),
            // The count inside the sentence is isolated like every other number on this
            // screen; the plural category is still chosen from the integer.
            final List list => strings.plural('quality.examples', list.length, {
              'n': isolated(formats.count(list.length)),
            }),
            final Map _ => strings.plural('quality.examples', 1, {'n': isolated(formats.count(1))}),
            final num count => formats.count(count),
            final Object value when iso.hasMatch('$value') => formats.date('$value'),
            final Object value when moment.hasMatch('$value') => formats.dateTime('$value'),
            final Object value => strings.or('quality.evidenceValue.$value', '$value'),
          },
        ),
    ];
  }
}

/// How many came to each grade, in the colours the beads over it have.
class _Grades extends StatelessWidget {
  const _Grades(this.held);

  final List<(String, int)> held;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      Text(Strings.of(context)('quality.severitiesLabel'), style: context.type.bodySmall),
      Wrap(
        spacing: Space.three,
        runSpacing: Space.one,
        children: [for (final (grade, count) in held) _Grade(grade, count)],
      ),
    ],
  );
}

class _Grade extends StatelessWidget {
  const _Grade(this.grade, this.count, {this.isHead = false});

  final String grade;
  final int count;
  final bool isHead;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.one,
    children: [
      Container(
        width: 9,
        height: 9,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: grade == 'low' ? null : hueOfGrade(context, grade),
          border: grade == 'low' ? Border.all(color: hueOfGrade(context, grade), width: 1.5) : null,
        ),
      ),
      Flexible(
        child: Text(
          '${Strings.of(context)('quality.severity.$grade')} '
          '${isolated(formatsIn(context).count(count))}',
          style: isHead ? context.type.titleSmall : context.type.bodySmall,
        ),
      ),
    ],
  );
}
