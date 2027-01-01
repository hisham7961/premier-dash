/// Whose work fell short of what is asked of their role, and in what; what lies on every table now; and every measure
/// of every AI employee of an office. They stand in the order of their departments and are never ranked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../ops/ops_parts.dart' show tapFrom;
import '../parts/further_pages.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap;
import '../workforce_page.dart';
import 'measured_work.dart';
import 'quality_words.dart';

const daysOfPerformance = ['30', '90', '180', '365'];

/// Over how many days it is counted. Ninety is what the server counts where nobody asks for more.
class DaysPick extends StatelessWidget {
  const DaysPick(this.days, {super.key, required this.onChanged});

  final String? days;
  final ValueChanged<String?> onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String last(String days) =>
        strings.plural('workforce.quality.performance.last', int.tryParse(days) ?? 0);
    final label = qualitySay(strings, 'performance.days');

    return ScopePick(
      label: label,
      value: last(days ?? '90'),
      onTap: () async {
        final one = await showChoiceSheet<String>(
          context,
          title: label,
          value: days ?? '90',
          choices: [
            for (final one in {...daysOfPerformance, ?days}) (one, last(one), null),
          ],
        );
        if (one != null) onChanged(one == '90' ? null : one);
      },
    );
  }
}

class PerformanceScreen extends StatefulWidget {
  const PerformanceScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> start;

  @override
  State<PerformanceScreen> createState() => _PerformanceScreenState();
}

class _PerformanceScreenState extends State<PerformanceScreen> {
  late String? _days = widget.start['days'];

  /// An office where nobody was ever taken in: there are no days to choose.
  bool _isEmpty = false;

  Future<Json> _load(OfficeSubject office) async {
    final now = await QualityRepository(office.desk).performance(_days);
    if (mounted) setState(() => _isEmpty = rowsOf(now['staff']).isEmpty);

    return now;
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.performance',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) => [
      if (!_isEmpty)
        ScopeLine([DaysPick(_days, onChanged: (days) => setState(() => _days = days))]),
      AsyncSection<Json>(
        key: ValueKey(_days),
        rows: 8,
        panel: true,
        load: () => _load(office),
        builder: (context, now) => _staff(context, office, now),
      ),
      FurtherPages(
        const ['workforce.performance.advice', 'workforce.models'],
        office: office,
        auth: widget.auth,
        filters: widget.filters,
      ),
    ],
  );

  Widget _staff(BuildContext context, OfficeSubject office, Json now) {
    final staff = rowsOf(now['staff']);
    final tap = tapFrom(context, office, auth: widget.auth, filters: widget.filters);
    if (staff.isEmpty) return _Nobody(tap: tap);
    final days = _days == null ? '' : '?days=$_days';
    VoidCallback? open(Json one) =>
        tap('/workforce/performance/${'${mapOf(one['who'])['id']}'.replaceFirst('d', '')}$days');

    Widget lead(Cuts? grip) => _FellShort(staff, open: open, grip: grip);
    Widget tables(Cuts? grip) => OnTheirTables(staff, grip: grip);
    final counted = _Counted(now, staff: staff, open: open);

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          // A long lead goes over the whole width in two columns, and the tables lie under it on one line.
          if (_shortOf(staff).length > 2) ...[
            lead(null),
            tables(null),
          ] else
            Sides([lead(null), Aside(tables(null))]),
          counted,
        ],
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: tables)
        else ...[
          lead(null),
          tables(null),
        ],
        counted,
      ],
    );
  }
}

/// Nobody works here yet, and the first step is the first employee.
class _Nobody extends StatelessWidget {
  const _Nobody({required this.tap});

  final Tap tap;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    child: Builder(
      builder: (context) => Blank(
        title: qualitySay(Strings.of(context), 'performance.none'),
        body: qualitySay(Strings.of(context), 'performance.how'),
        act: switch (tap('/workforce/studio')) {
          final open? => Act(
            Strings.of(context)('workforce.office.toStudio'),
            kind: ActKind.bone,
            onPressed: open,
          ),
          _ => null,
        },
      ),
    ),
  );
}

typedef _Short = ({Json one, List<Json> measures});

List<_Short> _shortOf(List<Json> staff) => [
  for (final one in staff)
    if (rowsOf(one['measures']).where(fellShort).toList() case final its when its.isNotEmpty)
      (one: one, measures: its),
];

/// Each whose work did not come out whole, with only what fell short, as a bar.
class _FellShort extends StatelessWidget {
  const _FellShort(this.staff, {required this.open, this.grip});

  final List<Json> staff;
  final VoidCallback? Function(Json one) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final short = _shortOf(staff);
    final isTold = staff.any((one) => rowsOf(one['measures']).any((it) => fullOf(it) != null));

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          String t(String key) => qualitySay(Strings.of(context), 'performance.$key');

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (short.isEmpty)
                Text(t(isTold ? 'allWhole' : 'silent'), style: FigureSize.high.words(context))
              else
                Headline(t('fellShort')),
              LayoutBuilder(
                builder: (context, room) {
                  if (room.maxWidth < _Counted._twoColumns) return _column(context, short);
                  // The first takes as many as fill half of the bars, and the reading goes on in the next.
                  int barsOf(Iterable<_Short> some) =>
                      some.fold(0, (all, one) => all + one.measures.length + 1);
                  final half = barsOf(short) / 2;
                  final first = [
                    for (final (at, one) in short.indexed)
                      if (barsOf(short.take(at)) < half) one,
                  ];

                  return Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.six,
                    children: [
                      Expanded(child: _column(context, first)),
                      Expanded(child: _column(context, short.sublist(first.length))),
                    ],
                  );
                },
              ),
              if (grip != null) AboveGrip(grip),
            ],
          );
        },
      ),
    );
  }

  Widget _column(BuildContext context, List<_Short> some) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [for (final (:one, :measures) in some) _row(context, one, measures)],
  );

  Widget _row(BuildContext context, Json one, List<Json> measures) {
    final strings = Strings.of(context);
    final who = Somebody.from(one['who']);

    return RowTouch(
      onTap: open(one),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          if (who != null) WhoFace(who, size: 44, isMarked: false),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    NameText(who?.name(strings) ?? '', style: context.type.titleMedium),
                    if (_titleOf(strings, one) case final title?)
                      Text(
                        title,
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                  ],
                ),
                for (final measure in measures) MeasureBar(measure),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

String? _titleOf(Strings strings, Json one) {
  final who = mapOf(one['who']);

  return inLanguage(strings, who['title'], who['title_ar']);
}

typedef _Department = ({String name, List<Json> staff});

/// Everybody by department, each with a cell for every measure of its role. A row opens to what each came to.
class _Counted extends StatelessWidget {
  const _Counted(this.now, {required this.staff, required this.open});

  final Json now;
  final List<Json> staff;
  final VoidCallback? Function(Json one) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'performance.$key');
    // In the order the server gave them, one heading for each department.
    final departments = <_Department>[];
    for (final one in staff) {
      final who = mapOf(one['who']);
      final name =
          inLanguage(strings, who['department'], who['department_ar']) ?? t('noDepartment');
      if (departments.lastOrNull?.name != name) departments.add((name: name, staff: []));
      departments.last.staff.add(one);
    }

    return RowPanel(
      title: t('counted'),
      foot: Text(
        '${daysSaid(context, now['from'], now['until'])}. ${t('how')}'
        '${fewerSaid(strings, [for (final one in staff) ...rowsOf(one['measures'])])}'
        '${leftOutSaid(strings, staff.fold<int>(0, (all, one) => all + (one['left_out'] as int? ?? 0)), 'measures.leftOut')}',
        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
      ),
      children: [
        const MeasureKey(),
        LayoutBuilder(
          builder: (context, room) {
            if (room.maxWidth < _twoColumns) return _column(context, departments);
            // The first column takes departments until it holds half of everybody, and the reading goes on in the next.
            var held = 0;
            final first = [
              for (final group in departments)
                if (held * 2 < staff.length)
                  () {
                    held += group.staff.length;

                    return group;
                  }(),
            ];

            return Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.six,
              children: [
                Expanded(child: _column(context, first)),
                Expanded(child: _column(context, departments.sublist(first.length))),
              ],
            );
          },
        ),
      ],
    );
  }

  static const double _twoColumns = 640;

  Widget _column(BuildContext context, List<_Department> departments) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final group in departments) ...[
        Padding(
          padding: const EdgeInsets.only(top: Space.four),
          child: Semantics(
            header: true,
            child: Text(
              group.name,
              style: context.type.labelLarge?.copyWith(color: context.shades.text2),
            ),
          ),
        ),
        for (final one in group.staff) _row(context, one),
      ],
    ],
  );

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final who = Somebody.from(one['who']);

    return FoldRow(
      key: ValueKey('staff:${mapOf(one['who'])['id']}'),
      name: who?.name(strings) ?? '',
      about: _titleOf(strings, one),
      lead: who == null ? null : WhoFace(who, size: 38, isMarked: false),
      beneath: MeasureCells(rowsOf(one['measures'])),
      within: (context) => _Opened(one, open: open(one)),
    );
  }
}

/// What lies with one of them, what each of its measures came to, and what cannot be said yet.
class _Opened extends StatelessWidget {
  const _Opened(this.one, {required this.open});

  final Json one;
  final VoidCallback? open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        qualitySay(strings, 'measures.$key', args);
    final measures = rowsOf(one['measures']);
    final known = [...measures.where((it) => measuredSaid(context, it) != null)];
    final unknown = [
      for (final it in measures)
        if (measuredSaid(context, it) == null) namedIn(strings, it),
    ];
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(loadSaid(strings, mapOf(one['load'])), style: quiet),
        for (final measure in known) MeasureLine(measure),
        if (unknown.isNotEmpty)
          Text(
            t(known.isEmpty ? 'allUnknown' : 'unknown', {
              'names': formatsOf(context).list(unknown),
            }),
            style: quiet,
          ),
        if (open case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(t('details'), onPressed: open),
          ),
      ],
    );
  }
}
