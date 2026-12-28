/// What is looked at for one entity without anybody asking: how often, and what the last look found.
///
/// It is read here and never set. How often each subject is looked at is one decision for
/// everybody, taken with the other settings of the center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/looks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/looks.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'duty_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show openAndReturn;
import 'paper_pieces.dart';

class MonitoringScreen extends StatelessWidget {
  const MonitoringScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.monitoring,
    title: Strings.of(context)('legal.monitoring.title'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        key: ValueKey(subject.entityId),
        rows: 6,
        panel: true,
        load: () => LooksRepository(auth.api).subjects(subject.entityId),
        builder: (context, answer) => _Watched(
          desk: Desk(auth: auth, filters: filters, entity: subject.entity),
          rows: rowsOf(answer['data']),
          meta: mapOf(answer['meta']),
        ),
      ),
    ],
  );
}

/// Every subject that is watched for one entity, those with something to read first.
class _Watched extends StatelessWidget {
  const _Watched({required this.desk, required this.rows, required this.meta});

  final Desk desk;
  final List<Json> rows;
  final Json meta;

  void _open(BuildContext context, String subject, [Json? row]) =>
      openPage<void>(context, SubjectScreen(desk: desk, subject: subject, row: row));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    if (meta['is_watched'] != true) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.monitoring.notWatched'),
          body: strings('legal.monitoring.notWatchedBody'),
        ),
      );
    }

    final sums = summedUp(rows);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.monitoring.found'),
          metric: counted(sums.found),
          kind: MetricKind.count,
          scope: [
            ProseText(
              strings('legal.monitoring.ofAll', {'n': formatsOf(context).count(rows.length)}),
              style: small,
            ),
            if (sums.unfinished > 0)
              ProseText(
                strings.plural('legal.monitoring.unfinished', sums.unfinished),
                style: small,
              ),
            if (sums.blind > 0)
              ProseText(strings.plural('legal.monitoring.blind', sums.blind), style: small),
            if (sums.never > 0)
              ProseText(strings.plural('legal.monitoring.never', sums.never), style: small),
            ProseText(
              meta['paid_research'] == true
                  ? strings('legal.monitoring.researchOn')
                  : strings('legal.monitoring.researchOff'),
              style: small,
            ),
          ],
        ),
        Panel(
          title: strings('legal.monitoring.subjects'),
          rows: [
            for (final row in worthReadingFirst(rows))
              PanelRow(
                onTap: () => _open(context, '${mapOf(row['subject'])['code']}', row),
                children: [
                  Text(saidOf(strings, row['subject']) ?? '', style: theme.textTheme.titleMedium),
                  _LookResult(mapOrNull(row['last'])),
                  ProseText(_turnOf(context, row, brief: true), style: small),
                ],
              ),
          ],
          foot: meta['may_change'] == true
              ? LinkText(
                  strings('legal.monitoring.howOften'),
                  onTap: () =>
                      openAndReturn(context, LegalModule.settings.screen(desk.auth, desk.filters)),
                )
              : null,
        ),
        Panel(
          title: strings('legal.monitoring.alsoOnRecord'),
          rows: [
            for (final pass in passes)
              PanelRow(
                onTap: () => _open(context, pass),
                children: [Text(_passName(strings, pass), style: theme.textTheme.titleMedium)],
              ),
          ],
        ),
        ExplainNotes([
          strings('legal.monitoring.howRead'),
          strings('legal.monitoring.howNew'),
          strings('legal.monitoring.howTold'),
        ], title: strings('legal.monitoring.howItWorks')),
      ],
    );
  }
}

String _passName(Strings strings, String pass) => switch (pass) {
  're_evaluation' => strings('legal.monitoring.passes.re_evaluation'),
  'look_back' => strings('legal.monitoring.passes.look_back'),
  _ => strings('legal.monitoring.passes.standing_task'),
};

/// "Every week, last on 22 Dec 2026, next on 26 Dec 2026". In [brief] the next turn is named only
/// where there has been none.
String _turnOf(BuildContext context, Json row, {bool brief = false}) {
  final strings = Strings.of(context);
  final last = mapOrNull(row['last']);
  String day(Object? on) => isolated(formatsOf(context).date(on as String?));

  return together(strings, [
    saidOf(strings, row['cadence']),
    if (last != null) strings('legal.monitoring.lastOn', {'date': day(last['started_at'])}),
    if (row['next_on'] case final next? when !brief || last == null)
      strings('legal.monitoring.nextOn', {'date': day(next)}),
  ]);
}

/// The entity a look was for. A page opened from a notice has nothing else that names it.
String? _whose(Strings strings, Json look) => switch (mapOrNull(look['entity'])) {
  final entity? => nameOf(strings, entity),
  null => null,
};

/// What one look came to, in a few lines.
///
/// "Nothing found" is said only of a look that finished. What it could not see is said beside what
/// it found, because the two must never read alike.
class _LookResult extends StatelessWidget {
  const _LookResult(this.look, {this.brief = false});

  final Json? look;

  /// The findings and the gaps are listed in full elsewhere.
  final bool brief;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final plain = Theme.of(context).textTheme.bodyMedium?.copyWith(color: colors.text);
    final quiet = Theme.of(context).textTheme.bodyMedium;
    final seen = look;
    if (seen == null) return ProseText(strings('legal.monitoring.notYet'), style: quiet);

    final withheld = (seen['findings_withheld'] as num?)?.toInt() ?? 0;
    final gaps = gapsOf(seen).length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 2,
      children: [
        if (isUnfinished(seen))
          ProseText(
            saidOf(strings, seen['state']) ?? '',
            style: plain?.copyWith(color: colors.negative, fontWeight: FontWeight.w500),
          )
        else if (lookState(seen) == 'running')
          ProseText(saidOf(strings, seen['state']) ?? '', style: plain),
        if (!brief)
          for (final finding in rowsOf(seen['findings'])) ...[
            ProseText(findingLine(strings, finding), style: plain),
            for (final said in saidOfEach(strings, finding)) ProseText(said, style: quiet),
          ],
        if (isOneSentence(seen)) ProseText(emptyHanded(strings, seen), style: quiet),
        if (withheld > 0)
          ProseText(strings.plural('legal.monitoring.withheld', withheld), style: quiet),
        if (!brief && gaps > 0)
          ProseText(
            strings.plural('legal.monitoring.couldNotSee', gaps),
            style: plain?.copyWith(color: colors.warning),
          ),
      ],
    );
  }
}

/// One subject for one entity: the last look in full, and every look before it to open.
class SubjectScreen extends StatelessWidget {
  const SubjectScreen({super.key, required this.desk, required this.subject, this.row});

  final Desk desk;

  /// The server's code for it, or for one of the [passes].
  final String subject;

  /// Its line in the list it was opened from. A link brings none, and it is asked for.
  final Json? row;

  Future<Json> _line() async {
    if (row case final known?) return known;
    if (passes.contains(subject)) return const {};

    final all = rowsOf((await LooksRepository(desk.auth.api).subjects(desk.entityId))['data']);

    return all.firstWhere(
      (one) => mapOf(one['subject'])['code'] == subject,
      orElse: () => const {},
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.modules.monitoring'),
      load: () => LooksRepository(desk.auth.api).looks(desk.entityId, subject),
      words: _line,
      open: (_) => SubjectScreen(desk: desk, subject: subject),
      notFound: (
        title: strings('legal.monitoring.none'),
        body: strings('legal.monitoring.noneBody'),
      ),
      regions: (context, answer, line) {
        final looks = rowsOf(answer['data']);
        final total = (mapOf(answer['meta'])['total'] as num?)?.toInt() ?? looks.length;
        final name = passes.contains(subject)
            ? _passName(strings, subject)
            : saidOf(strings, line['subject']);

        return [
          if (name != null)
            RecordHead(
              title: name,
              lines: [
                if (looks.firstOrNull case final last?) ?_whose(strings, last),
                // What comes round without being watched has no rhythm of its own to speak of.
                if (line.isNotEmpty) _turnOf(context, line),
              ],
            ),
          if (looks.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 28),
              child: StateBlock(
                state: LoadState.empty,
                title: strings('legal.monitoring.none'),
                body: strings('legal.monitoring.noneBody'),
              ),
            )
          else ...[
            ..._partsOf(context, desk, looks.first),
            if (looks.length > 1)
              _Earlier(desk: desk, name: name ?? '', looks: looks.sublist(1), total: total),
          ],
        ];
      },
    );
  }
}

/// One look in full: what it found and where to read it, what it could not see, and who was told.
///
/// A notice written, an attempt to deliver it and a delivery confirmed are three counts, because one
/// of them is not proof of the next.
List<Widget> _partsOf(BuildContext context, Desk desk, Json look) {
  final strings = Strings.of(context);
  final text = Theme.of(context).textTheme;
  final gaps = gapsOf(look);
  final told = mapOf(look['told']);
  final why = saidOf(strings, look['why']);
  final withheld = (look['findings_withheld'] as num?)?.toInt() ?? 0;

  return [
    Panel(
      title: strings('legal.monitoring.whatItFound'),
      rows: [
        if (why != null) PanelRow(children: [ProseText(why, style: text.bodyLarge)]),
        for (final finding in rowsOf(look['findings']))
          PanelRow(
            onTap: switch (finding['link']) {
              final String link => linkerOf(context, desk)(link),
              _ => null,
            },
            children: [
              ProseText(findingLine(strings, finding), style: text.bodyLarge),
              for (final said in saidOfEach(strings, finding))
                ProseText(said, style: text.bodySmall),
              if (mapOf(finding['company'])['name'] case final company?)
                Text(named(company), style: text.bodySmall),
            ],
          ),
        if (!isUnfinished(look) && (foundBy(look) == 0 || isOneSentence(look) || withheld > 0))
          PanelRow(children: [_LookResult(look, brief: true)]),
      ],
    ),
    if (gaps.isNotEmpty)
      Panel(
        title: strings('legal.monitoring.whatItMissed'),
        rows: [
          for (final gap in gaps)
            PanelRow(children: [ProseText(gapLine(strings, gap), style: text.bodyLarge)]),
        ],
      ),
    if (((told['notices'] as num?) ?? 0) > 0)
      FigureStrip(
        title: strings('legal.monitoring.whoWasTold'),
        figures: [
          for (final (words, count) in [
            (strings('legal.monitoring.people'), told['people']),
            (strings('legal.monitoring.notices'), told['notices']),
            (strings('legal.monitoring.attempts'), told['attempts']),
            (strings('legal.monitoring.receipts'), told['receipts']),
          ])
            StripFigure(words, counted(count as num?), kind: MetricKind.count),
        ],
      )
    else
      Panel(
        title: strings('legal.monitoring.whoWasTold'),
        rows: [
          PanelRow(
            children: [ProseText(strings('legal.monitoring.nobodyTold'), style: text.bodyMedium)],
          ),
        ],
      ),
    Panel(
      title: strings('legal.monitoring.about'),
      rows: [
        PanelRow(
          children: [
            Fact(
              strings('legal.monitoring.started'),
              isolated(formatsOf(context).dateTime(look['started_at'] as String?)),
            ),
            Fact(strings('legal.monitoring.why'), saidOf(strings, look['cause']) ?? ''),
            Fact(strings('legal.monitoring.state'), saidOf(strings, look['state']) ?? ''),
            Fact(strings('legal.monitoring.companies'), booksRead(strings, look)),
            // Only a look at the law can put a changed text to a model.
            if (mapOf(look['subject'])['code'] == 'regulatory_changes')
              Fact(strings('legal.monitoring.research'), saidOf(strings, look['research']) ?? ''),
          ],
        ),
      ],
    ),
  ];
}

/// Every look before the last, the latest first.
class _Earlier extends StatefulWidget {
  const _Earlier({
    required this.desk,
    required this.name,
    required this.looks,
    required this.total,
  });

  final Desk desk;

  /// What was looked at.
  final String name;
  final List<Json> looks;

  /// How many looks there were in all. The server hands on fifty.
  final int total;

  @override
  State<_Earlier> createState() => _EarlierState();
}

class _EarlierState extends State<_Earlier> {
  static const _first = 7;
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final cut = !_all && widget.looks.length > _first + 1;
    final shown = widget.looks.length + 1;

    return Panel(
      title: strings('legal.monitoring.earlier'),
      rows: [
        for (final look in cut ? widget.looks.take(_first) : widget.looks)
          PanelRow(
            onTap: () => openPage<void>(
              context,
              _LookScreen(desk: widget.desk, name: widget.name, look: look),
            ),
            children: [
              Text(isolated(formats.date(look['started_at'] as String?)), style: text.titleSmall),
              _LookResult(look),
            ],
          ),
        if (cut)
          PanelRow(
            children: [
              LinkText(
                strings('legal.monitoring.showAll', {'n': formats.count(shown)}),
                onTap: () => setState(() => _all = true),
              ),
            ],
          )
        else if (widget.total > shown)
          PanelRow(
            children: [
              ProseText(
                strings('legal.monitoring.latestOnly', {
                  'shown': formats.count(shown),
                  'total': formats.count(widget.total),
                }),
                style: text.bodySmall,
              ),
            ],
          ),
      ],
    );
  }
}

/// A look before the last, which came with the list it was opened from.
class _LookScreen extends StatelessWidget {
  const _LookScreen({required this.desk, required this.name, required this.look});

  final Desk desk;
  final String name;
  final Json look;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('legal.modules.monitoring'))),
    body: SectionedPage(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          RecordHead(
            title: name,
            lines: [
              ?_whose(Strings.of(context), look),
              isolated(formatsOf(context).date(look['started_at'] as String?)),
            ],
          ),
          ..._partsOf(context, desk, look),
        ],
      ),
    ),
  );
}
