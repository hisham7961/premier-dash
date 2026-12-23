/// One policy: what it says, whether it is in force, what it would have done, and what it said
/// before.
///
/// Nothing changes by being written. It is written, somebody agrees to exactly those words, and then
/// somebody puts it in force: three acts, and the page shows which is next to whoever may do it.
/// What is in force stays in force until the last of them. Going back and ending are proposals too.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'guardrail_pieces.dart';
import 'guardrail_policy_form.dart';
import 'guardrail_trial.dart';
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
    final id = idOf(policy['id']);
    final mayWrite = mapOf(policy['may'])['may_write'] == true;
    // Only one proposal can wait, and only what is in force can be gone back from or ended.
    final settled = mayWrite && now != null && proposed == null;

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
      _Words(
        words,
        now: now ?? (proposed == null ? latest : null),
        proposed: proposed,
        change: mayWrite && policy['state'] != 'ended'
            ? RecordAct(
                t('change'),
                () => openPage<int>(context, GuardrailPolicyForm(desk: desk, id: id)),
              )
            : null,
      ),
      PolicyAbout(words, mapOf(policy['about'])),
      if (latest['ends_policy'] != true && policy['cannot_run_because'] == null)
        TryPolicy(
          words,
          about: '${latest['id']}',
          ask: (days) => desk.guardrails.tryVersion(idOf(latest['id']), days),
          note: t(live ? 'tryNow' : 'tryProposed'),
          live: live,
        ),
      if (versions.length > 1)
        _Versions(
          words,
          versions,
          backTo: (version) =>
              settled &&
                  version['id'] != now['id'] &&
                  version['in_force_from'] != null &&
                  version['ends_policy'] != true
              ? RecordAct.asking(t('acts.goBack.act'), () => _goBackTo(context, id, version))
              : null,
        ),
      if (settled && policy['state'] == 'in_force')
        ActRow([RecordAct.asking(t('acts.end.act'), () => _end(context, id), quiet: true)]),
    ];
  }

  Widget _goBackTo(BuildContext page, int id, Json version) => _actOn(
    page,
    'goBack',
    said: {'n': isolated(formatsOf(page).count(version['version_number'] as num?))},
    asks: [FormAsk.words('note', Strings.of(page)('legal.guardrail.note'), lines: 2)],
    send: (answers) => desk.guardrails.goBack(
      id,
      version: version['version_number'],
      note: _typed(answers['note']),
    ),
  );

  Widget _end(BuildContext page, int id) {
    final strings = Strings.of(page);

    return _actOn(
      page,
      'end',
      asks: [
        FormAsk.words(
          'reason',
          strings('legal.guardrail.why'),
          hint: strings('legal.guardrail.whyHint'),
          lines: 3,
          required: true,
        ),
      ],
      wrong: (_, answers) =>
          isAReason('${answers['reason'] ?? ''}') ? null : strings('legal.guardrail.whyHint'),
      send: (answers) => desk.guardrails.end(id, reason: '${answers['reason']}'.trim()),
    );
  }
}

/// One act on a policy. What it comes to is said before it is done, and what became of it after.
Widget _actOn(
  BuildContext page,
  String how, {
  Json said = const {},
  List<FormAsk> asks = const [],
  String? Function(String name, Json answers)? wrong,
  required Future<Object?> Function(Json answers) send,
}) {
  final strings = Strings.of(page);

  return FormSheet(
    title: strings('legal.guardrail.acts.$how.act'),
    body: strings('legal.guardrail.acts.$how.does', said),
    action: strings('legal.guardrail.acts.$how.act'),
    danger: const {'refuse', 'finish', 'end'}.contains(how),
    asks: (_) => asks,
    wrong: wrong,
    send: (answers) async {
      await send(answers);
      if (page.mounted) sayDone(page, strings('legal.guardrail.acts.$how.done'));

      return true;
    },
  );
}

String? _typed(Object? words) => switch ('${words ?? ''}'.trim()) {
  '' => null,
  final said => said,
};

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
    final mayWrite = mapOf(policy['may'])['may_write'] == true;
    final next = proposed['ends_policy'] == true ? 'finish' : 'activate';
    final acts = [
      if (request != null) ...[
        if (mayDecide) ...[
          RecordAct.asking(
            t('acts.agree.act'),
            () => _decide(context, 'agree', request),
            primary: true,
          ),
          RecordAct.asking(t('acts.refuse.act'), () => _decide(context, 'refuse', request)),
        ],
        if (mine)
          RecordAct.asking(t('acts.withdraw.act'), () => _decide(context, 'withdraw', request)),
      ] else if (approval['status'] == 'approved' && mayWrite)
        RecordAct.asking(t('acts.$next.act'), () => _putInForce(context, next), primary: true),
    ];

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
      action: acts.isEmpty
          ? null
          : Padding(padding: const EdgeInsets.only(top: 6), child: ActRow(acts)),
    );
  }

  /// Agreeing to it, refusing it, or taking it back.
  Widget _decide(BuildContext page, String how, Json request) {
    final strings = Strings.of(page);
    final qualified = how == 'agree' && request['needs_a_stated_qualification'] == true;

    return _actOn(
      page,
      how,
      asks: [
        // A claim about who decided, so it is typed and never read off a role.
        if (qualified)
          FormAsk.words('qualification', strings('legal.approval.qualification'), required: true),
        FormAsk.words('note', strings('legal.guardrail.note'), lines: 2),
      ],
      send: (answers) {
        final id = idOf(request['id']);
        final seen = '${request['payload_digest']}';
        final note = _typed(answers['note']);

        return switch (how) {
          'agree' => desk.approvals.approveRequest(
            id,
            seenDigest: seen,
            note: note,
            qualification: _typed(answers['qualification']),
          ),
          'refuse' => desk.approvals.rejectRequest(id, seenDigest: seen, note: note),
          _ => desk.approvals.withdrawRequest(id, note: note),
        };
      },
    );
  }

  /// Carrying out what was agreed to. A proposal that ends the policy takes it out of force.
  Widget _putInForce(BuildContext page, String how) =>
      _actOn(page, how, send: (_) => desk.guardrails.putInForce(idOf(proposed['id'])));
}

/// What a policy says, and what somebody proposes that it should say instead.
///
/// Whoever agrees agrees to these words, so every one of them is here. One that would change is
/// given twice and marked; the others are the same in both.
class _Words extends StatelessWidget {
  const _Words(this.words, {required this.now, required this.proposed, required this.change});

  final GuardrailWords words;
  final Json? now;
  final Json? proposed;

  /// Proposing other words, for whoever may.
  final RecordAct? change;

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
      foot: change == null ? null : ActRow([change]),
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

/// Every version, the newest first, and when each was in force.
class _Versions extends StatelessWidget {
  const _Versions(this.words, this.versions, {required this.backTo});

  final GuardrailWords words;
  final List<Json> versions;

  /// Proposing what a version said, or null where it cannot be gone back to.
  final RecordAct? Function(Json version) backTo;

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
              if (backTo(version) case final back?) ActRow([back]),
            ],
          ),
      ],
    );
  }
}
