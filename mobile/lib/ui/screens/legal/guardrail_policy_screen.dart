/// One policy: what it says, whether it is in force, what it would have done, and what it said
/// before.
///
/// Whoever may agree to a proposal does it here, over the words they agree to. Writing one, putting
/// it in force and ending it belong to the web, and the page says so to whoever may do them.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'guardrail_pieces.dart';
import 'paper_pieces.dart';

class GuardrailPolicyScreen extends StatelessWidget {
  const GuardrailPolicyScreen({super.key, required this.desk, required this.id});

  final GuardrailDesk desk;
  final int id;

  /// The policy, what this reader may do about it, and the request somebody has to answer, which
  /// says who may answer it.
  Future<Json> _read() async {
    final answer = await desk.guardrails.policy(id);
    final policy = mapOf(answer['data']);
    final approval = mapOf(mapOf(policy['proposed'])['approval']);

    return {
      ...policy,
      'may': mapOf(answer['meta']),
      if (approval['status'] == 'pending')
        'request': mapOf((await desk.approvals.approval(idOf(approval['id'])))['data']),
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<GuardrailWords>(
      title: strings('legal.guardrail.title'),
      load: _read,
      words: desk.guardrails.words,
      open: (id) => GuardrailPolicyScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.guardrail.notHere'),
        body: strings('legal.guardrail.notHereBody'),
      ),
      regions: _parts,
    );
  }

  List<Widget> _parts(BuildContext context, Json policy, GuardrailWords words) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    final now = mapOrNull(policy['in_force']);
    final proposed = mapOrNull(policy['proposed']);
    final versions = rowsOf(policy['versions']);
    final latest = proposed ?? now ?? versions.first;
    final live = latest['state'] == 'live';

    return [
      if (mapOrNull(policy['cannot_run_because']) case final why?)
        NoteBox(tone: Urgency.warning, title: t('cannotRun'), lines: [labelOf(strings, why, '')]),
      RecordHead(
        title: policyTitle(strings, now ?? latest),
        lines: [policyIsOf(strings, words, mapOf(policy['about']))],
      ),
      _Standing(words, policy, latest: latest, posture: (now ?? latest)['posture']),
      if (proposed != null && policy['state'] != 'ended')
        _Proposal(desk, words, policy, proposed: proposed),
      _Words(words, now: now ?? (proposed == null ? latest : null), proposed: proposed),
      _About(words, mapOf(policy['about'])),
      if (latest['ends_policy'] != true && policy['cannot_run_because'] == null)
        _TryIt(desk, words, version: idOf(latest['id']), live: live),
      if (versions.length > 1) _Versions(words, versions),
      if (mapOf(policy['may'])['may_write'] == true)
        ProseText(t('onTheWeb'), style: Theme.of(context).textTheme.bodySmall),
    ];
  }
}

/// What it does, where it stands, and the three acts that bring words into force: written, agreed
/// to, put in force. Nothing changes until the last of them.
class _Standing extends StatelessWidget {
  const _Standing(this.words, this.policy, {required this.latest, required this.posture});

  final GuardrailWords words;
  final Json policy;
  final Json latest;
  final Object? posture;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final approval = mapOf(latest['approval']);
    final live = latest['state'] == 'live';

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              OutcomeChip(words, 'posture', posture),
              OutcomeChip(words, 'policy_state', policy['state']),
            ],
          ),
          for (final (key, said, by, at) in [
            ('written', 'done', latest['proposed_by'], latest['proposed_at']),
            (
              'agreed',
              approval['status'] == 'approved' || live
                  ? 'done'
                  : approval['status'] == 'rejected'
                  ? 'refused'
                  : 'waits',
              approval['decided_by'],
              approval['decided_at'],
            ),
            (
              'inForce',
              live ? 'done' : 'waits',
              latest['put_in_force_by'],
              latest['in_force_from'],
            ),
          ])
            _Step(
              strings('legal.guardrail.steps.$key.$said'),
              said: said,
              by: nameOf(strings, by),
              at: at == null ? null : formatsOf(context).dateTime('$at'),
            ),
        ],
      ),
    );
  }
}

/// One of the three acts: done, refused, or still to come. The mark repeats what the words say.
class _Step extends StatelessWidget {
  const _Step(this.words, {required this.said, required this.by, required this.at});

  final String words;
  final String said;
  final String? by;
  final String? at;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final (icon, color) = switch (said) {
      'done' => (Icons.check_circle_rounded, colors.positive),
      'refused' => (Icons.cancel_rounded, colors.negative),
      _ => (Icons.radio_button_unchecked_rounded, colors.subtle),
    };

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 10,
      children: [
        ExcludeSemantics(child: Icon(icon, size: 18, color: color)),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 1,
            children: [
              Text(words, style: theme.textTheme.labelLarge),
              if (said != 'waits')
                ProseText(
                  together(Strings.of(context), [named(by), if (at != null) isolated(at!)]),
                  style: theme.textTheme.bodySmall,
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Where a proposal stands, what has to happen before anything changes, and answering it.
class _Proposal extends StatelessWidget {
  const _Proposal(this.desk, this.words, this.policy, {required this.proposed});

  final GuardrailDesk desk;
  final GuardrailWords words;
  final Json policy;
  final Json proposed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    final approval = mapOf(proposed['approval']);
    final request = mapOrNull(policy['request']);
    final mayDecide = request?['may_decide'] == true;
    final mine = request?['is_mine'] == true;

    return NoteBox(
      tone: Urgency.info,
      lines: [
        switch (approval['status']) {
          'pending' => words.sentence(
            strings,
            mapOf(approval['needs'])['qualification'] == true
                ? 'enforcement_waits'
                : 'policy_waits',
          ),
          'approved' => t('agreedAndWaits'),
          _ => t('notAgreedTo'),
        },
        if (request != null && !mayDecide)
          t(
            mine && request['needs_a_second_person'] == true
                ? 'waitsForAnother'
                : 'waitsForSomebody',
          ),
      ],
      action: request == null || !(mayDecide || mine)
          ? null
          : Padding(
              padding: const EdgeInsets.only(top: 6),
              child: ActRow([
                if (mayDecide) ...[
                  RecordAct.asking(
                    t('acts.agree.act'),
                    () => _decide(context, 'agree', request),
                    primary: true,
                  ),
                  RecordAct.asking(t('acts.refuse.act'), () => _decide(context, 'refuse', request)),
                ],
                if (mine)
                  RecordAct.asking(
                    t('acts.withdraw.act'),
                    () => _decide(context, 'withdraw', request),
                  ),
              ]),
            ),
    );
  }

  Widget _decide(BuildContext page, String how, Json request) {
    final strings = Strings.of(page);
    final qualified = how == 'agree' && request['needs_a_stated_qualification'] == true;

    return FormSheet(
      title: strings('legal.guardrail.acts.$how.act'),
      body: strings('legal.guardrail.acts.$how.does'),
      action: strings('legal.guardrail.acts.$how.act'),
      danger: how == 'refuse',
      asks: (_) => [
        // A claim about who decided, so it is typed and never read off a role.
        if (qualified)
          FormAsk.words('qualification', strings('legal.approval.qualification'), required: true),
        FormAsk.words('note', strings('legal.guardrail.note'), lines: 2),
      ],
      send: (answers) async {
        final id = idOf(request['id']);
        final seen = '${request['payload_digest']}';
        final note = _typed(answers['note']);

        await switch (how) {
          'agree' => desk.approvals.approveRequest(
            id,
            seenDigest: seen,
            note: note,
            qualification: _typed(answers['qualification']),
          ),
          'refuse' => desk.approvals.rejectRequest(id, seenDigest: seen, note: note),
          _ => desk.approvals.withdrawRequest(id, note: note),
        };
        if (page.mounted) sayDone(page, strings('legal.guardrail.acts.$how.done'));

        return true;
      },
    );
  }

  static String? _typed(Object? words) => switch ('${words ?? ''}'.trim()) {
    '' => null,
    final said => said,
  };
}

/// What a policy says, and what somebody proposes that it should say instead.
///
/// Whoever agrees agrees to these words, so every one of them is here. One that would change is
/// given twice and marked; the others are the same in both.
class _Words extends StatelessWidget {
  const _Words(this.words, {required this.now, required this.proposed});

  final GuardrailWords words;
  final Json? now;
  final Json? proposed;

  Map<String, String> _says(Strings strings, Json version) => {
    'title': policyTitle(strings, version),
    'does': version['ends_policy'] == true
        ? strings('legal.guardrail.stopsApplying')
        : words.word(strings, 'posture', version['posture']),
    'trigger': words.word(strings, 'trigger', version['trigger']),
    for (final column in situations.keys) column: words.word(strings, 'behaviour', version[column]),
    'escalates': switch (version['escalate_after_hours']) {
      final num hours => strings.plural('legal.guardrail.afterHours', hours.toInt()),
      _ => strings('legal.guardrail.never'),
    },
    'rationale': '${version['rationale'] ?? ''}',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    final before = now == null ? null : _says(strings, now!);
    final after = proposed == null ? null : _says(strings, proposed!);
    // One that ends the policy says that and gives its reason; the rest would describe what is over.
    final lines = proposed?['ends_policy'] == true
        ? const ['does', 'rationale']
        : ['title', 'does', 'trigger', ...situations.keys, 'escalates', 'rationale'];

    // The reason is a paragraph somebody wrote, and reads from its own side of the page.
    Widget value(String key, String said) => key == 'rationale'
        ? QuoteText(said)
        : Text(isolated(said), style: theme.textTheme.bodyLarge);

    return Panel(
      title: t('whatItSays'),
      rows: [
        for (final key in lines)
          PanelRow(
            children: [
              FigureRow(
                start: Text(
                  situations.containsKey(key)
                      ? words.word(strings, 'situation', situations[key])
                      : t('says.$key'),
                  style: theme.textTheme.bodySmall,
                ),
                end: before != null && after != null && before[key] != after[key]
                    ? StatusChip(t('changes'), tone: PremierColors.of(context).info)
                    : const SizedBox.shrink(),
              ),
              if (before != null && after != null && before[key] != after[key]) ...[
                Text(t('inForceNow'), style: theme.textTheme.labelMedium),
                value(key, before[key]!),
                Text(t('proposedWords'), style: theme.textTheme.labelMedium),
                value(key, after[key]!),
              ] else
                value(key, (after ?? before)![key]!),
            ],
          ),
      ],
    );
  }
}

/// What a policy is about: which operations, and what narrows it further.
class _About extends StatelessWidget {
  const _About(this.words, this.about);

  final GuardrailWords words;
  final Json about;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    return Panel(
      title: t('about'),
      rows: [
        PanelRow(
          children: [
            Fact(t('whose'), policyIsOf(strings, words, about)),
            Fact(t('operation'), policyCovers(strings, words, about)),
            if (mapOrNull(about['rule_version'])?['label'] case final label?)
              Fact(t('rule'), named(label)),
            if (words.maybe(strings, 'violation_type', about['violation_type']) case final kind?)
              Fact(t('breachKind'), kind),
            if (words.maybe(strings, 'severity_threshold', about['severity']) case final how?)
              Fact(t('breachSeverity'), how),
            if (nameOf(strings, about['jurisdiction']) case final place?)
              Fact(t('place'), named(place)),
            if (about['activity'] ?? about['activity_code'] case final activity?)
              Fact(t('activity'), named(activity)),
          ],
        ),
      ],
    );
  }
}

/// Every version, the newest first, and when each was in force.
class _Versions extends StatelessWidget {
  const _Versions(this.words, this.versions);

  final GuardrailWords words;
  final List<Json> versions;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);
    String at(Object? moment) => isolated(formatsOf(context).dateTime('$moment'));
    String number(Object? n) => isolated(formatsOf(context).count(n as num?));

    String when(Json version) => switch ((version['in_force_from'], version['in_force_until'])) {
      (null, _) => t('neverInForce'),
      (final from, null) => t('from', {'on': at(from)}),
      (final from, final until) => t('between', {'from': at(from), 'until': at(until)}),
    };

    return Panel(
      title: t('versions'),
      rows: [
        for (final version in versions)
          PanelRow(
            children: [
              FigureRow(
                start: Text(
                  isolated(policyTitle(strings, version)),
                  style: theme.textTheme.labelLarge,
                ),
                end: version['ends_policy'] == true
                    ? StatusChip(t('stopsApplying'))
                    : OutcomeChip(words, 'posture', version['posture']),
              ),
              ProseText(
                [
                  t('versionNumber', {'n': number(version['version_number'])}),
                  if (version['restores_version'] case final restored?)
                    t('restores', {'n': number(restored)}),
                  when(version),
                ].join(' '),
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
      ],
    );
  }
}

// ─── Trying it ───

/// What a policy would have done: to each operation if it were tried now, and to everything that
/// was really done over the days somebody chooses. It decides nothing and holds nothing.
class _TryIt extends StatefulWidget {
  const _TryIt(this.desk, this.words, {required this.version, required this.live});

  final GuardrailDesk desk;
  final GuardrailWords words;
  final int version;

  /// The words tried are the ones in force, so there is nothing to compare them with.
  final bool live;

  @override
  State<_TryIt> createState() => _TryItState();
}

class _TryItState extends State<_TryIt> {
  static const _lengths = [30, 90, 365];
  int _days = 90;
  bool _asked = false;

  @override
  void didUpdateWidget(_TryIt old) {
    super.didUpdateWidget(old);
    // An answer about other words is taken away with them.
    if (widget.version != old.version) _asked = false;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    return Panel(
      title: t('tryTitle'),
      note: t(widget.live ? 'tryNow' : 'tryProposed'),
      rows: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              SegmentedButton<int>(
                segments: [
                  for (final days in _lengths)
                    ButtonSegment(
                      value: days,
                      label: Text(strings.plural('legal.guardrail.days', days)),
                    ),
                ],
                selected: {_days},
                showSelectedIcon: false,
                onSelectionChanged: (chosen) => setState(() => _days = chosen.first),
              ),
              if (!_asked)
                OutlinedButton(
                  onPressed: () => setState(() => _asked = true),
                  child: Text(t('try')),
                ),
            ],
          ),
        ),
        if (_asked)
          AsyncSection<Json>(
            key: ValueKey('${widget.version}/$_days'),
            load: () => widget.desk.guardrails.tryVersion(widget.version, _days),
            rows: 4,
            builder: (context, answer) =>
                _Tried(widget.words, mapOf(answer['data']), live: widget.live),
          ),
      ],
    );
  }
}

class _Tried extends StatelessWidget {
  const _Tried(this.words, this.answer, {required this.live});

  final GuardrailWords words;
  final Json answer;
  final bool live;

  /// What came of it, in a sentence or two.
  String _said(BuildContext context, Json past) {
    final strings = Strings.of(context);
    final period = formatsOf(context).range('${past['from']}', '${past['to']}') ?? '';
    final count = (past['looked_at'] as num?)?.toInt() ?? 0;
    final different = (past['different'] as num?)?.toInt() ?? 0;
    if (count == 0) return strings('legal.guardrail.nothingDone', {'period': period});

    final lookedAt = strings.plural('legal.guardrail.lookedAt', count, {'period': period});
    if (live) return lookedAt;

    return '$lookedAt '
        '${different == 0 ? strings('legal.guardrail.noneDifferent') : strings.plural('legal.guardrail.different', different)}';
  }

  /// The ones somebody would want to read: answered otherwise than today, or stopped as things are.
  List<Json> _listed(Json past) => [
    for (final one in rowsOf(past['answers']))
      if (live || one['before'] != one['effect']) one,
  ];

  /// What the assistant looked up is counted and never listed, and a long list stops somewhere.
  int _unlisted(Json past, List<Json> listed) {
    if (live) return (past['not_listed'] as num?)?.toInt() ?? 0;
    final shown = {for (final one in listed) (one['at'], one['operation'], '${one['summary']}')};

    return max(0, ((past['different'] as num?)?.toInt() ?? 0) - shown.length);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.guardrail.$key');

    final now = rowsOf(answer['now']);
    final past = mapOf(answer['past']);
    final listed = _listed(past);
    final unlisted = _unlisted(past, listed);
    final leftOut = (past['left_out'] as num?)?.toInt() ?? 0;

    String whose(Json one) {
      final companies = namesOf(context, rowsOf(one['companies']));

      return companies.isEmpty ? named(nameOf(strings, one['entity'])) : companies;
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          child: Text(t('ifNow'), style: theme.textTheme.bodySmall),
        ),
        if (now.isEmpty)
          PanelRow(children: [ProseText(t('reachesNobody'), style: theme.textTheme.bodyMedium)])
        else
          for (final (index, one) in now.indexed) ...[
            if (index > 0) const Divider(),
            PanelRow(
              children: [
                FigureRow(
                  start: Text(
                    words.operation(strings, one['operation']),
                    style: theme.textTheme.labelLarge,
                  ),
                  end: OutcomeChip(words, 'would', one['effect']),
                ),
                ProseText(whose(one), style: theme.textTheme.bodySmall),
              ],
            ),
          ],
        const Divider(),
        PanelRow(
          children: [
            ProseText(_said(context, past), style: theme.textTheme.bodyMedium),
            if (leftOut > 0)
              ProseText(
                strings.plural('legal.guardrail.leftOut', leftOut),
                style: theme.textTheme.bodySmall,
              ),
          ],
        ),
        for (final one in rowsOf(past['by_operation'])) ...[
          const Divider(),
          PanelRow(
            children: [
              FigureRow(
                start: Text(
                  words.operation(strings, one['operation']),
                  style: theme.textTheme.labelLarge,
                ),
                end: Counted(t('howMany'), formats.count(one['looked_at'] as num?)),
              ),
              if (!live) Fact(t('asThingsAre'), countsIn(context, words, 'would', one['now'])),
              Fact(t('withThisPolicy'), countsIn(context, words, 'would', one['tried'])),
            ],
          ),
        ],
        if (listed.isNotEmpty || unlisted > 0) ...[
          const Divider(),
          FoldedPart(
            title: t(live ? 'whichStopped' : 'whichDifferent'),
            children: [
              for (final one in listed)
                Padding(
                  padding: const EdgeInsets.only(top: 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 3,
                    children: [
                      FigureRow(
                        start: Text(words.subject(strings, one), style: theme.textTheme.labelLarge),
                        end: OutcomeChip(words, 'would', one['effect']),
                      ),
                      ProseText(
                        together(strings, [
                          isolated(formats.dateTime('${one['at']}')),
                          if (!live)
                            '${t('asThingsAre')}: ${words.word(strings, 'would', one['before'])}',
                        ]),
                        style: theme.textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
              if (unlisted > 0)
                Padding(
                  padding: const EdgeInsets.only(top: 10),
                  child: ProseText(
                    strings.plural('legal.guardrail.notListed', unlisted),
                    style: theme.textTheme.bodySmall,
                  ),
                ),
            ],
          ),
        ],
        const Divider(),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
          child: ProseText(
            words.sentence(strings, 'dry_run_changes_nothing'),
            style: theme.textTheme.bodySmall,
          ),
        ),
        const Divider(),
        FoldedPart(
          title: strings('hint.workedOut'),
          children: [
            for (final key in const [
              'dry_run_reads_today',
              'dry_run_ignores_arrivals',
              'dry_run_counts_the_assistant',
            ])
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: ProseText(words.sentence(strings, key), style: theme.textTheme.bodySmall),
              ),
          ],
        ),
      ],
    );
  }
}
