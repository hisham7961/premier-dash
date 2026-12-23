/// One duty: how it stands and why, by when, on what evidence, under which rule, and who has it.
///
/// The status is worked out from the record and is never typed here. What a person can do is record
/// evidence, decide on it, ask for another reading of it, and say how far the work has come.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'duty_evidence.dart';
import 'duty_part.dart';
import 'duty_pieces.dart';
import 'duty_work.dart';
import 'law_pieces.dart';
import 'legal_links.dart';
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';

class DutyScreen extends StatelessWidget {
  const DutyScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.duty.duty'),
      load: () => DutiesRepository(desk.auth.api).duty(id),
      words: () async => true,
      open: (id) => DutyScreen(desk: desk, id: id),
      notFound: (title: strings('legal.duty.notHere'), body: strings('legal.duty.notHereBody')),
      regions: (context, answer, _) => _Duty(context, desk, answer).parts,
      next: (context, answer, _) => _Duty(context, desk, answer).next,
    );
  }
}

/// The parts of the page, in the order somebody asks about a duty.
class _Duty extends DutyPart {
  _Duty(super.context, super.desk, super.answer);

  late final evidence = DutyEvidence(this);
  late final inHand = DutyWork(this);

  List<Widget> get parts => [
    RecordHead(
      title: saidOf(strings, duty['title']) ?? '',
      lines: [
        placeAndPeriod(
          strings,
          inLanguage(strings, duty['jurisdiction_name'], duty['jurisdiction_name_ar']),
          duty['period_key'],
        ),
        named(inLanguage(strings, duty['legal_entity'], duty['legal_entity_ar'])),
      ],
    ),
    if (duty['from_the_officer'] case final trace?)
      OfficerMark(trace, link: linkerOf(context, desk)),
    _stands(),
    _due(),
    if (rowsOf(duty['missing']) case final missing when missing.isNotEmpty)
      MissingPieces(missing, title: w('needed'), link: linkerOf(context, desk)),
    evidence.panel(),
    _rules(),
    inHand.work(),
    inHand.judgement(),
    FoldedParts([
      (
        title: w('history.title'),
        said: null,
        children: [_History(key: ObjectKey(answer), desk: desk, id: id)],
      ),
    ]),
    ExplainNotes([
      saidOf(strings, meta['boundary']),
      if (duty['due_on'] != null) w('noShift'),
    ], title: w('workedOut')),
  ];

  /// Without accepted evidence a duty is never shown as met, so that is what one waits for.
  RecordAct? get next => mayWork && !settled && rowsOf(duty['evidence']).isEmpty
      ? RecordAct.asking(w('evidence.add'), () => evidence.sheet(), primary: true)
      : null;

  // ─── How it stands, and by when ───

  Widget _stands() {
    final override = mapOf(status['override']);
    final judged = override['state'] == 'in_force';

    return Panel(
      title: w('statusLabel'),
      rows: [
        PanelRow(
          children: [
            Text(
              strings('legal.status.${status['status']}'),
              style: textTheme.headlineSmall?.copyWith(
                color: statusTone(context, status['status']) ?? colors.text,
              ),
            ),
            ProseText(
              judged
                  ? [
                      w('judgedInstead', {
                        'name': named(override['requested_by']),
                        'date': dayOf(override['decided_at']),
                        'reason': quoted(override['reason']),
                      }),
                      w('wouldBe', {
                        'status': strings('legal.status.${status['worked_out_status']}'),
                      }),
                      if (override['until'] != null)
                        w('judgedUntil', {'date': dayOf(override['until'])}),
                    ].join(' ')
                  : saidOf(strings, status['because']) ?? '',
              style: textTheme.bodyLarge,
            ),
            if (status['since'] != null) quiet(w('since', {'date': dayOf(status['since'])})),
          ],
        ),
      ],
    );
  }

  Widget _due() {
    final due = duty['due_on'];
    final from = mapOrNull(duty['due_from']);
    final by = mapOf(duty['due_by_rule']);
    final version = mapOf(duty['due_by_version'])['version_label'];
    final dayOff = mapOf(duty['due_day']);
    final away = due is String && !settled
        ? howFar(strings, daysBetween('${meta['today']}', due))
        : null;
    // Why there is no date: the first piece that stops one, in the words of that piece.
    final undated = rowsOf(duty['missing'])
        .where((piece) => piece['stops'] == 'date')
        .map((piece) => saidOf(strings, piece['why']))
        .firstOrNull;
    final next = [
      for (final one in rowsOf(duty['next_dates']))
        if (one['due_on'] != null)
          one['moved_from'] == null
              ? dayOf(one['due_on'])
              : w('nextMoved', {'date': dayOf(one['due_on']), 'from': dayOf(one['moved_from'])}),
    ];

    return Panel(
      title: w('due'),
      rows: [
        PanelRow(
          children: [
            Text(
              due is String ? formatsOf(context).date(due) : w('noDate'),
              style: textTheme.headlineSmall?.copyWith(color: due == null ? colors.muted : null),
            ),
            if (away != null)
              SaidText((text: away, tone: duty['is_overdue'] == true ? Urgency.danger : null))
            else if (due == null && undated != null)
              ProseText(undated, style: textTheme.bodyMedium),
            if (saidOf(strings, dayOff['says']) case final said?) quiet(said),
          ],
        ),
        PanelRow(
          children: [
            if (from != null)
              Fact(
                w('countedFrom'),
                together(strings, [
                  saidOf(strings, from['anchor']),
                  if (from['on'] != null) dayOf(from['on']),
                ]),
              ),
            if (inLanguage(strings, by['title'], by['title_ar']) case final rule?)
              Fact(
                w('datedBy'),
                version == null
                    ? isolated(rule)
                    : w('datedByVersion', {
                        'rule': isolated(rule),
                        'version': isolated('$version'),
                      }),
              ),
            if (mapOrNull(dayOff['moved_from']) case final moved?)
              Fact(w('movedFrom'), together(strings, [?_dayOffOf(moved), dayOf(moved['on'])])),
            // When it comes back, as far as an approved rule reaches.
            if (next.isNotEmpty)
              Fact(w('next'), together(strings, next))
            else if (duty['is_place_switched_off'] == true)
              Fact(w('next'), w('nextNone')),
            Fact(w('stage'), w('stages.${duty['lifecycle_state']}')),
          ],
        ),
      ],
    );
  }

  /// The day off a date was moved from, by the name of the holiday where it has one.
  String? _dayOffOf(Json moved) {
    final day = mapOf(moved['day']);

    return switch (day['code']) {
      'holiday' => named(nameOf(strings, day['holiday'])),
      'weekend' => saidOf(strings, day),
      _ => null,
    };
  }

  // ─── Whether it applies, and which rules and texts say so ───

  /// Several rules can ask for one filing. Each is shown with what it answered on its own and the
  /// texts it quotes, so a filing two laws agree on is told from one that rests on a single text.
  Widget _rules() {
    final lines = rowsOf(duty['contributions']);
    final trust = mapOf(meta['rule_trust']);
    // The paper or the licence behind a duty no rule produced, or what set the rule off.
    final from = saidOf(strings, duty['came_from']);

    String rule(Object? one) {
      final read = mapOf(one);

      return inLanguage(strings, read['title'], read['title_ar']) ?? '${read['key'] ?? ''}';
    }

    return Panel(
      title: w('applies'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(
                w('applicability.${duty['applicability']}'),
                tone: duty['applicability'] == 'exempt' ? colors.positive : null,
              ),
            ),
            if (saidOf(strings, duty['applies_because']) case final why?)
              ProseText(why, style: textTheme.bodyMedium),
            if (_addedBy case final who?) quiet(who),
            // What somebody wrote about why it applies. A note that only repeats what it came from is
            // not said twice.
            if (duty['basis_given'] ?? (from == null ? duty['manual_provenance'] : null)
                case final why?)
              quiet(quoted(why)),
            if (from != null)
              switch (legalLink(
                context,
                mapOf(duty['came_from'])['link'] as String?,
                auth: desk.auth,
                filters: desk.filters,
              )) {
                final open? => LinkText(from, onTap: open),
                null => quiet(from),
              },
            // Whose periods these are, where an authority gave this company its own.
            if (mapOrNull(duty['period_given']) case final given?) ...[
              quiet(saidOf(strings, given) ?? ''),
              if (legalLink(
                    context,
                    given['link'] as String?,
                    auth: desk.auth,
                    filters: desk.filters,
                  )
                  case final open?)
                LinkText(w('openEntity'), onTap: open),
            ],
          ],
        ),
        for (final line in lines)
          PanelRow(
            children: [
              if (mapOrNull(line['rule_version']) case final version?)
                LinkText(
                  isolated(rule(line['rule'])),
                  onTap: desk.into('rules', () => openRule(context, desk, version['id'])),
                )
              else
                Text(isolated(rule(line['rule'])), style: textTheme.labelLarge),
              if (lines.length > 1)
                if (saidOf(strings, line['applies_because']) case final why?) quiet(why),
              quiet(
                [
                  w('version', {'version': mapOf(line['rule_version'])['version_label'] ?? ''}),
                  if (_textsOf(line) case final texts when texts.isNotEmpty)
                    w('readFrom', {'texts': formatsOf(context).list(texts)}),
                ].join('. '),
              ),
              if (mapOrNull(line['trace_in_words']) case final trace?)
                FoldedPart(title: w('howAnswered'), inset: 0, children: [ConditionTree(trace)]),
            ],
          ),
        for (final one in rowsOf(duty['exceptions']))
          PanelRow(
            children: [
              Text(isolated(rule(one['rule'])), style: textTheme.labelLarge),
              quiet(
                [
                  w(one['is_full'] == true ? 'exemptionFull' : 'exemptionPart'),
                  if (one['effective_from'] != null)
                    w('from', {'date': dayOf(one['effective_from'])}),
                ].join('. '),
              ),
            ],
          ),
        if ([
              ?saidOf(strings, status['rule_approval_state']),
              ?saidOf(strings, trust['verification']),
              if (trust['is_stale'] == true) w('trustStale'),
              if (trust['has_undecided_change'] == true) w('trustChange'),
            ]
            case final standing when standing.isNotEmpty)
          PanelRow(children: [quiet(standing.join(' '))]),
      ],
    );
  }

  /// Who put it there, for one that a rule did not find by itself. Nobody recorded a duty that was
  /// read off the company's own record.
  String? get _addedBy {
    final by = duty['recorded_by'];
    if (const {
      'came_with_a_list',
      'added_and_found_by_a_rule_since',
    }.contains(mapOf(duty['how_it_came'])['code'])) {
      return together(strings, [
        saidOf(strings, duty['how_it_came']),
        if (by != null) named(by),
        if (duty['recorded_at'] != null) dayOf(duty['recorded_at']),
      ]);
    }

    return by != null && duty['origin'] == 'manual' ? w('byHand', {'name': named(by)}) : null;
  }

  List<String> _textsOf(Json line) => {
    for (final source in rowsOf(line['sources']))
      ?switch ((
        source['article_note'],
        nameOf(strings, mapOf(source['source_version'])['source']),
      )) {
        (final Object article, final String text) => w('textAt', {
          'article': named(article),
          'text': named(text),
        }),
        (_, final String text) => named(text),
        (final Object article, _) => named(article),
        _ => null,
      },
  }.toList();
}

/// Every answer this duty has had, latest first, asked for when somebody opens it.
///
/// What an answer was worked out from is kept with it. Working it out again runs that same rule on
/// those same readings and says whether it still gives the answer on record.
class _History extends StatefulWidget {
  const _History({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  State<_History> createState() => _HistoryState();
}

class _HistoryState extends State<_History> with Acts {
  /// What came of working one out again, by its number.
  final _found = <int, String>{};

  DutiesRepository get _duties => DutiesRepository(widget.desk.auth.api);

  Future<void> _again(int evaluation) => act(() async {
    final answer = await _duties.again(widget.id, evaluation);
    if (!mounted) return;
    final said = saidOf(Strings.of(context), answer['said']);
    if (said != null) setState(() => _found[evaluation] = said);
  });

  @override
  Widget build(BuildContext context) => AsyncSection<List<Json>>(
    rows: 2,
    load: () => _duties.history(widget.id),
    builder: (context, rows) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, row) in rows.indexed) ...[
          if (index > 0) const Divider(height: 20),
          ..._one(row),
        ],
        if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
      ],
    ),
  );

  List<Widget> _one(Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context).textTheme;
    final id = idOf(row['id']);

    return [
      ProseText(
        strings('legal.duty.history.on', {
          'status': strings('legal.status.${row['status']}'),
          'date': isolated(formats.date('${row['judged_on']}')),
        }),
        style: theme.labelLarge,
      ),
      if (saidOf(strings, row['because']) case final why?) ProseText(why, style: theme.bodySmall),
      ProseText(
        together(strings, [
          strings('legal.duty.history.cause.${row['cause']}'),
          if (row['caused_by'] != null) named(row['caused_by']),
          isolated(formats.dateTime('${row['evaluated_at']}')),
        ]),
        style: theme.bodySmall,
      ),
      if (_found[id] case final said?)
        Semantics(
          liveRegion: true,
          child: Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ProseText(said, style: theme.bodyMedium),
          ),
        )
      else
        LinkText(strings('legal.duty.history.again'), onTap: () => _again(id)),
    ];
  }
}
