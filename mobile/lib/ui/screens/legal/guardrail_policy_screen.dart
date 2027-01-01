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
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show gripped;
import 'guardrail_gate.dart';
import 'guardrail_pieces.dart';
import 'guardrail_policy_form.dart';
import 'guardrail_trial.dart';
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart';
import 'place_parts.dart';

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
    // What holds and waits for nobody says whom and what it stops before how it came to hold.
    final isSettled = live && proposed == null && policy['state'] == 'in_force';

    return [
      if (mapOrNull(policy['cannot_run_because']) case final why?)
        NoteBox(tone: Urgency.warning, title: t('cannotRun'), lines: [labelOf(strings, why, '')]),
      Sides([
        ...gripped(
          context,
          above: (grip) => _lead(context, strings, policy, words, now ?? latest, grip),
          below: (grip) => isSettled
              ? PolicyAbout(words, mapOf(policy['about']), grip: grip)
              : _Standing(desk, words, policy, latest: latest, grip: grip),
        ),
        if (!isSettled) Aside(PolicyAbout(words, mapOf(policy['about']))),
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
        if (isSettled) Aside(_Standing(desk, words, policy, latest: latest, isFolded: true)),
        if (latest['ends_policy'] != true && policy['cannot_run_because'] == null)
          Aside(
            TryPolicy(
              words,
              about: '${latest['id']}',
              ask: (days) => desk.guardrails.tryVersion(idOf(latest['id']), days),
              note: t(live ? 'tryNow' : 'tryProposed'),
              live: live,
            ),
          ),
      ]),
      if (versions.length > 1)
        _Versions(
          words,
          versions,
          name: policyTitle(strings, now ?? latest),
          backTo: (version) =>
              settled &&
                  version['id'] != now['id'] &&
                  version['in_force_from'] != null &&
                  version['ends_policy'] != true
              ? RecordAct.asking(t('acts.goBack.act'), () => _goBackTo(context, id, version))
              : null,
        ),
      if (settled && policy['state'] == 'in_force')
        ActRow([
          RecordAct.asking(
            t('acts.end.act'),
            () => _end(context, id, policyTitle(strings, now)),
            quiet: true,
          ),
        ]),
    ];
  }

  Widget _lead(
    BuildContext context,
    Strings strings,
    Json policy,
    GuardrailWords words,
    Json says,
    Cuts? grip,
  ) => AtTheGate(
    name: policyTitle(strings, says),
    about: words.word(strings, 'policy_state', policy['state']),
    at: atGateOf(says['ends_policy'] == true ? null : says['posture']),
    isPlan: policy['state'] != 'in_force',
    says: says['ends_policy'] == true
        ? strings('legal.guardrail.stopsApplying')
        : words.word(strings, 'posture', says['posture']),
    because: [
      if (says['ends_policy'] != true) strings('legal.guardrail.doesWhat.${says['posture']}'),
    ],
    grip: grip,
  );

  Widget _goBackTo(BuildContext page, int id, Json version) => _actOn(
    page,
    'goBack',
    about: policyTitle(Strings.of(page), version),
    said: {'n': isolated(formatsOf(page).count(version['version_number'] as num?))},
    asks: [FormAsk.words('note', Strings.of(page)('legal.guardrail.note'), lines: 2)],
    send: (answers) => desk.guardrails.goBack(
      id,
      version: version['version_number'],
      note: _typed(answers['note']),
    ),
  );

  Widget _end(BuildContext page, int id, String about) {
    final strings = Strings.of(page);

    return _actOn(
      page,
      'end',
      about: about,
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
  required String about,
  Json said = const {},
  List<FormAsk> asks = const [],
  String? Function(String name, Json answers)? wrong,
  required Future<Object?> Function(Json answers) send,
}) {
  final strings = Strings.of(page);

  return FormSheet(
    title: strings('legal.guardrail.acts.$how.act'),
    about: named(about),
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

/// The three acts that bring words into force: written, agreed to, put in force. Nothing changes until the last of
/// them, and the one that is next stands under them, on the signal where this reader may do it.
class _Standing extends StatelessWidget {
  const _Standing(
    this.desk,
    this.words,
    this.policy, {
    required this.latest,
    this.grip,
    this.isFolded = false,
  });

  /// Nothing is to be done about it: a line that says since when it holds, and opens on who wrote it and agreed.
  final bool isFolded;

  final GuardrailDesk desk;
  final GuardrailWords words;
  final Json policy;
  final Json latest;
  final Cuts? grip;

  /// What somebody proposes and nobody has settled.
  Json? get _waits => policy['state'] == 'ended' ? null : mapOrNull(policy['proposed']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (isFolded) {
      return Tile(
        padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
        child: FoldRow(
          name: strings('legal.guardrail.state'),
          about: together(strings, [
            strings('legal.guardrail.steps.inForce.done'),
            if (latest['in_force_from'] case final from?) formatsOf(context).date('$from'),
          ]),
          isAboutKept: false,
          within: (context) => _way(context, strings),
        ),
      );
    }
    final acts = _acts(context, strings);
    final isMine = acts.any((act) => act.primary);

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.guardrail.state'))),
            _way(context, strings),
            for (final said in _said(strings)) ProseText(said, style: context.type.bodyMedium),
            if (acts.isNotEmpty) ActRow(acts),
          ],
        ),
      ),
    );
  }

  Widget _way(BuildContext context, Strings strings) {
    final approval = mapOf(latest['approval']);
    final live = latest['state'] == 'live';

    return TimeLine([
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
        ('inForce', live ? 'done' : 'waits', latest['put_in_force_by'], latest['in_force_from']),
      ])
        Happening(
          at == null || said == 'waits' ? '' : formatsOf(context).dateTime('$at'),
          strings('legal.guardrail.steps.$key.$said'),
          about: said == 'waits' ? null : named(nameOf(strings, by)).ifAny,
          isNotYet: said == 'waits',
          saysSo: true,
        ),
    ]);
  }

  Json? get _request => mapOrNull(policy['request']);

  /// Where a proposal stands, and what has to happen before anything changes.
  List<String> _said(Strings strings) {
    String t(String key) => strings('legal.guardrail.$key');
    final proposed = _waits;
    if (proposed == null) return const [];

    final approval = mapOf(proposed['approval']);
    final request = _request;

    return [
      switch (approval['status']) {
        'pending' => words.sentence(
          strings,
          mapOf(approval['needs'])['qualification'] == true ? 'enforcement_waits' : 'policy_waits',
        ),
        'approved' => t('agreedAndWaits'),
        _ => t('notAgreedTo'),
      },
      if (request != null && request['may_decide'] != true)
        t(
          request['is_mine'] == true && request['needs_a_second_person'] == true
              ? 'waitsForAnother'
              : 'waitsForSomebody',
        ),
    ];
  }

  List<RecordAct> _acts(BuildContext context, Strings strings) {
    String t(String key) => strings('legal.guardrail.$key');
    final proposed = _waits;
    if (proposed == null) return const [];

    final request = _request;
    final mayWrite = mapOf(policy['may'])['may_write'] == true;
    final next = proposed['ends_policy'] == true ? 'finish' : 'activate';

    return [
      if (request != null) ...[
        if (request['may_decide'] == true) ...[
          RecordAct.asking(
            t('acts.agree.act'),
            () => _decide(context, 'agree', request),
            primary: true,
          ),
          RecordAct.asking(t('acts.refuse.act'), () => _decide(context, 'refuse', request)),
        ],
        if (request['is_mine'] == true)
          RecordAct.asking(t('acts.withdraw.act'), () => _decide(context, 'withdraw', request)),
      ] else if (mapOf(proposed['approval'])['status'] == 'approved' && mayWrite)
        RecordAct.asking(
          t('acts.$next.act'),
          () => _putInForce(context, next, idOf(proposed['id'])),
          primary: true,
        ),
    ];
  }

  /// Agreeing to it, refusing it, or taking it back.
  Widget _decide(BuildContext page, String how, Json request) {
    final strings = Strings.of(page);
    final qualified = how == 'agree' && request['needs_a_stated_qualification'] == true;

    return _actOn(
      page,
      how,
      about: _name(page),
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
  Widget _putInForce(BuildContext page, String how, int version) =>
      _actOn(page, how, about: _name(page), send: (_) => desk.guardrails.putInForce(version));

  String _name(BuildContext page) =>
      policyTitle(Strings.of(page), mapOrNull(policy['in_force']) ?? latest);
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
    String t(String key) => strings('legal.guardrail.$key');

    final before = now == null ? null : _says(strings, now!);
    final after = proposed == null ? null : _says(strings, proposed!);
    // One that ends the policy says that and gives its reason; the rest would describe what is over.
    final lines = proposed?['ends_policy'] == true
        ? const ['does', 'rationale']
        : ['title', 'does', 'trigger', ...situations.keys, 'escalates', 'rationale'];

    final said = (after ?? before)!;
    bool isNew(String key) => before != null && after != null && before[key] != after[key];
    String nameOfLine(String key) => situations.containsKey(key)
        ? words.word(strings, 'situation', situations[key])
        : t('says.$key');
    // The head of the page says its name and what it does; here they stand only where they would change.
    final still = [
      for (final key in lines)
        if (!isNew(key) && key != 'title' && key != 'does') key,
    ];

    return RowPanel(
      title: t('whatItSays'),
      foot: change == null ? null : ActRow([change]),
      children: [
        for (final key in lines)
          if (isNew(key))
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.three),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Headline(nameOfLine(key), beside: NewsMark(t('changes'), news: News.watch)),
                  Pairs([(t('inForceNow'), before![key]!), (t('proposedWords'), after![key]!)]),
                ],
              ),
            ),
        if (still.contains('rationale') && said['rationale']!.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(nameOfLine('rationale'), style: context.type.bodySmall),
                QuoteText(said['rationale']!),
              ],
            ),
          ),
        Pairs([
          for (final key in still)
            if (key != 'rationale' && !situations.containsKey(key))
              (nameOfLine(key), isolated(said[key]!)),
        ]),
        if (still.any(situations.containsKey))
          FoldRow(
            name: t('situations'),
            // Whoever agrees agrees to these words as well, so they stand open while somebody has to.
            isOpen: proposed != null,
            within: (context) => Pairs([
              for (final key in still)
                if (situations.containsKey(key)) (nameOfLine(key), said[key]!),
            ]),
          ),
      ],
    );
  }
}

/// Every version, the newest first, and when each was in force.
class _Versions extends StatelessWidget {
  const _Versions(this.words, this.versions, {required this.name, required this.backTo});

  final GuardrailWords words;
  final List<Json> versions;

  /// What the policy is called today. A version of another name says its own.
  final String name;

  /// Proposing what a version said, or null where it cannot be gone back to.
  final RecordAct? Function(Json version) backTo;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);
    String at(Object? moment) => isolated(formatsOf(context).dateTime('$moment'));
    String number(Object? n) => isolated(formatsOf(context).count(n as num?));

    String when(Json version) => switch ((version['in_force_from'], version['in_force_until'])) {
      (null, _) => t('neverInForce'),
      (final from, null) => t('from', {'on': at(from)}),
      (final from, final until) => t('between', {'from': at(from), 'until': at(until)}),
    };

    return Tile(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: PartOfPlace(
        name: t('versions'),
        stands: formatsOf(context).count(versions.length),
        child: Padding(
          padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.four),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final version in versions)
                EntryRow(
                  lead: GateMark(
                    atGateOf(version['ends_policy'] == true ? null : version['posture']),
                    isPlan: version['state'] != 'live',
                  ),
                  name: strings('legal.contractText.version', {
                    'n': number(version['version_number']),
                  }),
                  about: [
                    version['ends_policy'] == true
                        ? t('stopsApplying')
                        : words.word(strings, 'posture', version['posture']),
                    if (policyTitle(strings, version) case final said when said != name)
                      named(said),
                    if (version['restores_version'] case final restored?)
                      t('restores', {'n': number(restored)}),
                    when(version),
                  ].join('\n'),
                  beneath: switch (backTo(version)) {
                    final back? => ActRow([back]),
                    null => null,
                  },
                ),
            ],
          ),
        ),
      ),
    );
  }
}
