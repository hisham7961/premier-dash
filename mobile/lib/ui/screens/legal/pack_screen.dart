/// One subject of one place's law: its versions, and one of them open with the way it still has to
/// go, its rules, what came of trying it out and what it would change for the reader's companies.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart' show chooseOne;
import 'compliance_pieces.dart' show FactRow, RowTile, RowsCard;
import 'cost_of_change.dart';
import 'forms_of_company.dart';
import 'law_pieces.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'rule_pairs.dart';
import 'searched_list.dart' show bringIntoView;
import 'source_pieces.dart' show SourceRights;
import 'version_acts.dart';

class PackScreen extends StatelessWidget {
  const PackScreen({super.key, required this.desk, required this.id, this.version, this.rule});

  final Desk desk;
  final int id;

  /// The version a link names. Otherwise the one being prepared, or the one in force.
  final int? version;

  /// The rule a link was about: its row is brought into view.
  final int? rule;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.trail.pack'),
      load: () async => mapOf((await desk.rules.subject(id))['data']),
      words: () async => true,
      open: (id) => PackScreen(desk: desk, id: id),
      notFound: (title: strings('legal.law.packNotHere'), body: strings('legal.place.notHereBody')),
      regions: (context, subject, _) => [
        _Subject(desk: desk, subject: subject, asked: version, rule: rule),
      ],
    );
  }
}

class _Subject extends StatefulWidget {
  const _Subject({
    required this.desk,
    required this.subject,
    required this.asked,
    required this.rule,
  });

  final Desk desk;
  final Json subject;
  final int? asked;
  final int? rule;

  @override
  State<_Subject> createState() => _SubjectState();
}

class _SubjectState extends State<_Subject> {
  late int? _open = _first();

  List<Json> get _versions => rowsOf(widget.subject['versions']);

  /// The version the open one is held against, where the reader chose another than the server did.
  int? _against;

  /// A version that was just made, opened as soon as the page has it.
  int? _made;

  /// Read again whenever something on the page was changed.
  int _round = 0;

  @override
  void didUpdateWidget(_Subject old) {
    super.didUpdateWidget(old);
    if (identical(old.subject, widget.subject)) return;
    _round++;
    bool isHere(int? version) => _versions.any((one) => idOf(one['id']) == version);
    if (_made case final made? when isHere(made)) {
      _open = made;
      _against = null;
      _made = null;
    }
    if (!isHere(_open)) _open = _first();
  }

  /// Reads the page again, and opens the version that was made where one was.
  Future<void> _changed(Object answer) async {
    if (answer is int) _made = answer;
    await RecordPage.of(context).again();
  }

  void _show(int version) => setState(() {
    _open = version;
    _against = null;
  });

  Json? get _live => _versions.where((one) => one['is_active'] == true).firstOrNull;

  int? _first() {
    final shown =
        _versions.where((one) => idOf(one['id']) == widget.asked).firstOrNull ??
        _versions.where((one) => mapOf(one['path'])['next'] != null).firstOrNull ??
        _live ??
        _versions.firstOrNull;

    return shown == null ? null : idOf(shown['id']);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final subject = widget.subject;
    final place = mapOf(subject['jurisdiction']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RecordHead(title: titleIn(strings, subject) ?? '', lines: [nameOf(strings, place)]),
        LeadFigure(
          label: strings('legal.place.standing'),
          statement: saidOf(strings, subject['standing']),
          answer: [
            if (subject['test_only'] == true)
              Caution(strings('legal.law.invented'), strings('legal.law.inventedMeans')),
          ],
          scope: [
            ProseText(saidOf(strings, subject['topic_name']) ?? '', style: small),
            if (_live case final live?) ProseText(versionLine(strings, live), style: small),
          ],
        ),
        RowsCard(
          title: strings('legal.source.versions'),
          empty: strings('legal.law.noVersions'),
          rows: [for (final version in _versions) _versionRow(context, strings, version)],
          foot: [
            if (widget.desk.keepsSources)
              ActRow([
                newVersion(
                  strings,
                  widget.desk,
                  subject,
                  from: _versions.where((one) => idOf(one['id']) == _open).firstOrNull,
                ),
              ], done: _changed),
          ],
        ),
        if (_open case final open?)
          AsyncSection<Json>(
            key: ValueKey((open, _against, _round)),
            rows: 6,
            panel: true,
            load: () => widget.desk.rules.version(idOf(subject['id']), open, against: _against),
            builder: (context, answer) => _Version(
              desk: widget.desk,
              subject: subject,
              detail: mapOf(answer['data']),
              held: _versions.firstWhere((one) => idOf(one['id']) == open),
              rule: widget.rule,
              others: [
                for (final one in _versions)
                  if (idOf(one['id']) != open) one,
              ],
              onAgainst: (other) => setState(() => _against = other),
              done: _changed,
            ),
          ),
        ExplainNotes([
          strings('legal.law.howApproved'),
          strings('legal.law.howTried'),
          strings('legal.law.howBack'),
        ], title: strings('legal.law.howTitle')),
      ],
    );
  }

  Widget _versionRow(BuildContext context, Strings strings, Json version) {
    final next = mapOrNull(mapOf(version['path'])['next']);
    final withdrawn = version['withdrawn_at'] != null;
    final isOpen = idOf(version['id']) == _open;

    return RowTile(
      title: isolated('${version['version_label']}'),
      quiet: withdrawn,
      chips: [
        StatusChip(
          withdrawn ? strings('legal.law.withdrawn') : saidOf(strings, version['worded']) ?? '',
          tone: withdrawn ? null : standingTone(context, version['status']),
        ),
      ],
      lines: [
        version['effective_from'] == null
            ? strings('legal.law.noDay')
            : daysCovered(strings, version['effective_from'], version['effective_to']),
        strings.plural('legal.law.rules', (version['rule_versions_count'] as num?)?.toInt() ?? 0),
        if (next != null) saidOf(strings, next),
        if (isOpen && _versions.length > 1) strings('legal.law.shownBelow'),
      ],
      onTap: isOpen ? null : () => _show(idOf(version['id'])),
    );
  }
}

/// One version, in the parts that answer: what is left to do, what is in it, what it changes.
class _Version extends StatelessWidget {
  const _Version({
    required this.desk,
    required this.subject,
    required this.detail,
    required this.held,
    required this.rule,
    required this.others,
    required this.onAgainst,
    required this.done,
  });

  final Desk desk;
  final Json subject;
  final Json detail;

  /// The version as the subject lists it, with who withdrew it and why.
  final Json held;
  final int? rule;

  /// What it can be held against: every other version of the subject.
  final List<Json> others;
  final ValueChanged<int> onAgainst;
  final Future<void> Function(Object answer) done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final version = mapOf(detail['version']);
    final label = named(version['version_label']);
    final summary = inLanguage(strings, version['summary'], version['summary_ar']);
    final rules = rowsOf(detail['rules']);
    final acts = VersionActs(context, desk, subject, detail);
    final path = mapOrNull(detail['path']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (summary != null) ProseText(summary, style: theme.textTheme.bodyMedium),
        if (held['withdrawn_at'] case final String at)
          NoteBox(
            title: strings('legal.law.withdrawnOn', {
              'date': isolated(formatsOf(context).date(at)),
            }),
            lines: [isolated('${held['withdrawal_reason'] ?? ''}')],
          ),
        if (version['status_note'] case final String note)
          NoteBox(title: saidOf(strings, version['worded']), lines: [isolated(note)]),
        if (path != null)
          PathCard(
            desk: desk,
            title: strings('legal.law.pathOf', {'name': label}),
            path: path,
            acts: acts.steps,
            others: acts.others(inForce: held['is_active'] == true),
            done: done,
          )
        else
          ActRow(acts.others(inForce: held['is_active'] == true), done: done),
        RowsCard(
          title: strings('legal.place.rules'),
          action: acts.mayWrite
              ? (
                  strings('legal.law.writeRule'),
                  () async {
                    await acts.writeRule();
                    if (context.mounted) await done(true);
                  },
                )
              : null,
          empty: strings('legal.law.noRulesInIt'),
          rows: [
            for (final one in rules)
              if (rule != null && idOf(one['rule_id']) == rule)
                _InView(child: _rule(context, strings, one))
              else
                _rule(context, strings, one),
          ],
        ),
        if (rowsOf(detail['forms_of_company']) case final forms when forms.isNotEmpty)
          Panel(
            title: strings('legal.place.form.title'),
            rows: formRows(context, desk, forms, inForce: false),
          ),
        if (mapOrNull(detail['compared_with']) case final other?)
          _Changes(
            desk: desk,
            changes: rowsOf(detail['changes']),
            other: other,
            onChoose: others.length > 1 ? () => _choose(context, strings, other) : null,
          )
        else if (others.isNotEmpty)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton(
              onPressed: () => _choose(context, strings),
              child: Text(strings('legal.law.compareWith')),
            ),
          ),
        _Tried(
          desk: desk,
          run: mapOrNull(detail['tried_out']),
          act: acts.mayWrite && rules.isNotEmpty
              ? ActRow([acts.tryOut(again: true)], done: done)
              : null,
        ),
        if (subject['test_only'] != true && rules.isNotEmpty)
          _Effect(desk: desk, subject: idOf(subject['id']), version: idOf(version['id'])),
        RulePairs(desk: desk, subject: idOf(subject['id']), rules: rules, done: done),
      ],
    );
  }

  Future<void> _choose(BuildContext context, Strings strings, [Json? now]) async {
    final chosen = await chooseOne(
      context,
      title: strings('legal.law.compareWith'),
      chosen: now == null ? null : '${now['id']}',
      choices: [
        for (final one in others) ('${one['id']}', versionLine(strings, one), null as String?),
      ],
    );
    if (chosen != null) onAgainst(int.parse(chosen.$1));
  }

  Widget _rule(BuildContext context, Strings strings, Json rule) {
    final cases = (rule['cases'] as num?)?.toInt() ?? 0;

    return RowTile(
      title: isolated(titleIn(strings, rule) ?? ''),
      chips: [
        StatusChip(
          saidOf(strings, rule['standing']) ?? '',
          tone: standingTone(context, mapOf(rule['standing'])['code']),
        ),
      ],
      lines: [
        together(strings, [
          saidOf(strings, rule['kind']),
          cases > 0 ? strings.plural('legal.law.cases', cases) : strings('legal.law.noCasesYet'),
        ]),
        if (rule['provenance'] == 'ai_proposed')
          strings('legal.law.byModel', {'sure': '${sureness(rule['confidence'])}%'}),
        if (rule['next'] != null) saidOf(strings, rule['next']),
      ],
      onTap: intoRule(context, desk, rule['version_id']),
    );
  }
}

/// The row a link was about, scrolled to and marked once it is drawn.
class _InView extends StatefulWidget {
  const _InView({required this.child});

  final Widget child;

  @override
  State<_InView> createState() => _InViewState();
}

class _InViewState extends State<_InView> {
  final GlobalKey _row = GlobalKey();

  @override
  void initState() {
    super.initState();
    bringIntoView(_row);
  }

  @override
  Widget build(BuildContext context) => Material(
    key: _row,
    color: PremierColors.of(context).brand.withValues(alpha: 0.10),
    child: widget.child,
  );
}

/// What this version says that the one it is held against does not, rule by rule and in words.
class _Changes extends StatelessWidget {
  const _Changes({required this.desk, required this.changes, required this.other, this.onChoose});

  final Desk desk;
  final List<Json> changes;
  final Json other;

  /// Picks another version to hold it against. Null where there is no other.
  final VoidCallback? onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final moved = [
      for (final row in changes)
        if (mapOf(row['change'])['code'] != 'same') row,
    ];
    final same = changes.length - moved.length;

    return RowsCard(
      title: strings('legal.law.whatChanges'),
      action: switch (onChoose) {
        final choose? => (strings('legal.law.compareWith'), choose),
        null => null,
      },
      note: '${strings('legal.law.heldAgainst')} ${named(other['version_label'])}',
      empty: strings('legal.law.saysTheSame'),
      rows: [
        for (final row in moved)
          RowTile(
            title: isolated(titleIn(strings, row) ?? ''),
            chips: [
              StatusChip(
                saidOf(strings, row['change']) ?? '',
                tone: switch (mapOf(row['change'])['code']) {
                  'added' => colors.info,
                  'changed' => colors.warning,
                  'removed' => colors.negative,
                  _ => null,
                },
              ),
            ],
            lines: [saidOf(strings, row['kind'])],
            onTap: intoRule(context, desk, row['version_id'] ?? row['was_version_id']),
            children: [if (rowsOf(row['differs']).isNotEmpty) DifferenceLines(row['differs'])],
          ),
      ],
      foot: [
        if (moved.isNotEmpty && same > 0)
          ProseText(
            strings.plural('legal.law.sameRules', same),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
    );
  }
}

/// The last time the whole version was tried out: whether it still covers what the version says,
/// each case that came out wrong, and the rules nobody wrote a case for.
class _Tried extends StatelessWidget {
  const _Tried({required this.desk, required this.run, required this.act});

  final Desk desk;
  final Json? run;

  /// Trying it out again. Null for somebody who only reads it.
  final Widget? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final run = this.run;
    int n(Object? number) => (number as num?)?.toInt() ?? 0;
    String count(int number) => formatsOf(context).count(number);

    if (run == null) {
      return Panel(
        title: strings('legal.law.triedOut'),
        note: strings('legal.law.triedOutNote'),
        rows: [NothingYet(strings('legal.law.neverTried'))],
        foot: act,
      );
    }

    final verdict = run['is_current'] == true ? '${run['verdict']}' : 'outdated';
    final (right, wrong) = (n(run['cases_passed']), n(run['cases_failed']));

    return Panel(
      title: strings('legal.law.triedOut'),
      note: strings('legal.law.triedOutNote'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(
                strings('legal.law.verdict.$verdict'),
                tone: switch (verdict) {
                  'passed' => colors.positive,
                  'failed' => colors.negative,
                  _ => colors.warning,
                },
              ),
            ),
            FactRow(
              strings('legal.law.triedBy'),
              value: strings('legal.law.byOn', {
                'name': named(run['ran_by']),
                'date': isolated(formatsOf(context).dateTime('${run['ran_at'] ?? ''}')),
              }),
            ),
            FactRow(
              strings('legal.law.casesRight'),
              value: strings('legal.source.comparedOf', {
                'n': count(right),
                'total': count(right + wrong),
              }),
            ),
            if (n(run['rules_without_cases']) case final without when without > 0)
              FactRow(strings('legal.law.withoutCases'), value: isolated(count(without))),
          ],
        ),
        for (final rule in rowsOf(run['results']))
          if ([
                for (final one in rowsOf(rule['cases']))
                  if (one['passed'] != true) one,
              ]
              case final failed when failed.isNotEmpty) ...[
            PanelRow(
              onTap: intoRule(context, desk, rule['version_id']),
              children: [
                Text(isolated(titleIn(strings, rule) ?? ''), style: theme.textTheme.titleMedium),
                ProseText(
                  strings.plural('legal.law.casesWrong', failed.length),
                  style: theme.textTheme.bodySmall,
                ),
              ],
            ),
            for (final one in failed) CaseRow(one),
          ],
      ],
      foot: act,
    );
  }
}

/// What the version would change for the reader's companies. Worked out when it is asked for and
/// kept nowhere, each company on its own, with nothing added up across them.
class _Effect extends StatefulWidget {
  const _Effect({required this.desk, required this.subject, required this.version});

  final Desk desk;
  final int subject;
  final int version;

  @override
  State<_Effect> createState() => _EffectState();
}

class _EffectState extends State<_Effect> with Acts {
  Json? _found;
  bool _nobody = false;

  /// Several companies in one answer are for whoever may see them side by side.
  Future<void> _look() => act(() async {
    final scope = widget.desk.filters.legal;
    final companies = widget.desk.filters.companyIds;
    final entities = rowsOf(
      (scope.directoryFor(companies) ??
          await LegalRepository(widget.desk.auth.api).entities())['data'],
    );
    final asked = [
      for (final row
          in widget.desk.auth.may('reports.view_combined') ? entities : [?scope.entityIn(entities)])
        idOf(row['id']),
    ];

    final found = asked.isEmpty
        ? null
        : mapOf((await widget.desk.rules.effect(widget.subject, widget.version, asked))['data']);
    if (mounted) {
      setState(() {
        _found = found;
        _nobody = asked.isEmpty;
      });
    }
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final found = _found;
    final looked = (found?['looked_at'] as num?)?.toInt() ?? 0;
    final moved = rowsOf(found?['moved']);

    return Panel(
      title: strings('legal.law.effect'),
      note: strings('legal.law.effectNote'),
      rows: [
        if (_nobody) NothingYet(strings('legal.frame.noEntity')),
        if (found != null)
          PanelRow(
            children: [
              ProseText(
                looked > 0
                    ? strings.plural('legal.law.effectLooked', looked)
                    : strings('legal.law.effectNobody'),
                style: theme.textTheme.bodyMedium,
              ),
              if (looked > 0 && moved.isEmpty)
                ProseText(strings('legal.law.effectNone'), style: theme.textTheme.bodyMedium),
            ],
          ),
        for (final one in moved) _company(context, strings, one),
        if (refusals.isNotEmpty)
          Padding(padding: const EdgeInsets.all(16), child: RefusalNote(refusals)),
      ],
      foot: found != null || _nobody
          ? null
          : Align(
              alignment: AlignmentDirectional.centerStart,
              child: OutlinedButton(
                onPressed: busy ? null : _look,
                child: Text(strings('legal.law.effectAsk')),
              ),
            ),
    );
  }

  Widget _company(BuildContext context, Strings strings, Json one) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    String day(Object? value) => isolated(formatsOf(context).date(value as String?));

    return PanelRow(
      children: [
        Text(isolated(nameOf(strings, one['entity']) ?? ''), style: theme.textTheme.titleMedium),
        for (final duty in rowsOf(one['duties'])) ...[
          const SizedBox(height: 4),
          FigureRow(
            start: Text(
              isolated(titleIn(strings, mapOf(duty['rule'])) ?? ''),
              style: theme.textTheme.bodyLarge,
            ),
            end: StatusChip(
              saidOf(strings, duty['move']) ?? '',
              tone: switch (mapOf(duty['move'])['code']) {
                'begins' || 'becomes_unknown' || 'withheld' => PremierColors.of(context).warning,
                'date_moves' || 'on_other_terms' => PremierColors.of(context).info,
                _ => null,
              },
            ),
          ),
          if (duty['due_was'] != null && duty['due_now'] != null)
            ProseText(
              strings('legal.law.dayMoves', {
                'was': day(duty['due_was']),
                'now': day(duty['due_now']),
              }),
              style: small,
            ),
          // What nobody recorded, and what is on record and not for this reader to see.
          for (final (words, part) in [
            ('legal.law.missing', duty['missing']),
            ('legal.law.withheld', duty['withheld']),
          ])
            if ([for (final what in rowsOf(part)) named(saidOf(strings, what))] case final things
                when things.isNotEmpty)
              ProseText(strings(words, {'what': formatsOf(context).list(things)}), style: small),
        ],
        // What each tax would have come to on this company's own records, and on nobody else's.
        if (mapOrNull(one['figure']) case final figure?) ...[
          FigureStrip(
            figures: [
              StripFigure(
                strings('legal.law.effectMoney', {
                  'period':
                      formatsOf(context).range(
                        mapOf(figure['period'])['from'] as String?,
                        mapOf(figure['period'])['to'] as String?,
                      ) ??
                      '',
                }),
                Metric.from(figure['total']),
                signed: true,
              ),
            ],
          ),
          CostParts(figure),
        ],
      ],
    );
  }
}
