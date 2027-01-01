/// One decision of a company's bodies: what was decided and, apart from it, what an authority did.
///
/// What a person may do about either is in `decision_acts.dart`. Asking and carrying out are two
/// acts by two people, so what somebody asked for stands on the page until it is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'company_forms.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_acts.dart';
import 'decision_dividend.dart';
import 'decision_forms.dart';
import 'decision_lead.dart';
import 'market_pieces.dart' show ApprovalStep;
import 'paper_pieces.dart';

// ─── A decision in words ───

/// The word for how far a decision has come. What a body decided and what an authority did about it
/// are two things, and no word here lets the first stand for the second.
Standing decisionStanding(Strings strings, Json act) {
  final stage = mapOf(act['stage']);
  final named = nameOf(strings, stage) ?? '';

  if (act['record_state'] != 'recorded') {
    return (
      label: named,
      mark: const {'proposed', 'agreed'}.contains(stage['key']) ? Mark.info : Mark.none,
    );
  }

  return switch (mapOf(act['effect'])['state']) {
    'registered' => (label: strings('legal.decision.registered'), mark: Mark.good),
    'refused' => (label: strings('legal.decision.refused'), mark: Mark.bad),
    'awaiting_registration' => (label: strings('legal.decision.notRegistered'), mark: Mark.warning),
    _ => (label: named, mark: Mark.none),
  };
}

String decisionTitle(Strings strings, Json act) =>
    titleOf(strings, act) ?? strings('legal.decision.titleWithheld');

String decisionKind(Strings strings, Json act) => strings('legal.governance.kind.${act['kind']}');

String? decidedWhen(Strings strings, Json act) =>
    dayIn(strings, act['decided_on']) ??
    (act['decided_on_is_unknown'] == true ? strings('legal.governance.decisionDateUnknown') : null);

/// It takes an earlier authority back and gives none.
bool takesBack(Json act) => act['kind'] == revocation;

/// The currency an amount was written in, where a kind of decision holds more than one.
const _currencyOf = <String, String>{
  'limit_amount': 'limit_currency',
  'consideration_amount': 'consideration_currency',
};

/// Everything a decision says: a line for each detail, or several where it holds a list. An amount
/// carries its currency, which then needs no line of its own.
List<({String label, List<String> says, bool isList})> decisionDetails(
  Strings strings,
  Json act,
  Map<Object?, String> holders,
) {
  final details = rowsOf(act['details']);
  final values = {for (final detail in details) '${detail['key']}': detail['value']};
  String currencyOf(Json detail) => _currencyOf[detail['key']] ?? 'currency';
  final beside = {
    for (final detail in details)
      if (detail['type'] == 'amount') currencyOf(detail),
  };

  String line(Json detail, Object? row) {
    if (row is! Map) return '$row';
    if (detail['type'] == 'changes') {
      final field = rowsOf(detail['choices'])
          .where((choice) => choice['key'] == row['field'])
          .firstOrNull;

      return '${nameOf(strings, field) ?? row['field']}: ${named(row['to'])}';
    }

    return together(strings, [
      named(row['name'] ?? holders[row['holding_id']] ?? strings('legal.record.nameWithheld')),
      row['capacity'] as String? ??
          (row['represented_by'] == null
              ? null
              : strings('legal.decision.representedBy', {'who': named(row['represented_by'])})),
    ]);
  }

  List<String> says(Json detail) {
    final value = detail['value'];
    if (value is List) return [for (final row in value) line(detail, row)];

    final said =
        nameOf(strings, detail['named']) ??
        fieldText(strings, detail, value, all: {'currency': values[currencyOf(detail)]});

    return [?said];
  }

  return [
    for (final detail in details)
      // Who was present, when they were called and the documents have a place of their own.
      if (!const {'attendance', 'documents'}.contains(detail['type']) &&
          detail['key'] != 'notice_on' &&
          !beside.contains(detail['key']))
        if (says(detail) case final lines when lines.isNotEmpty)
          (
            label: nameOf(strings, detail) ?? '${detail['key']}',
            says: lines,
            isList: detail['value'] is List,
          ),
  ];
}

// ─── The page ───

class DecisionScreen extends StatelessWidget {
  const DecisionScreen({super.key, required this.desk, required this.id, this.onWritten});

  final CompanyDesk desk;
  final int id;

  /// Asks the page this one was opened from again, once something was written.
  final Future<void> Function()? onWritten;

  /// The decision, and what the company's owners are called: a transfer names a holding by number.
  Future<(Json, Map<Object?, String>)> _load() async {
    final (act, facts) = (desk.record.decision(id), desk.record.facts());
    await Future.wait([act, facts]);

    return (
      await act,
      {
        for (final fact in await facts)
          if (fact['fact_key'] == 'shareholder' && fact['masked'] != true)
            fact['id'] as Object?: '${mapOf(fact['value'])['name']}',
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CompanyPage<(Json, Map<Object?, String>)>(
      desk: desk,
      title: strings('legal.governance.title'),
      load: _load,
      notFound: (
        title: strings('legal.decision.notHere'),
        body: strings('legal.decision.notHereBody'),
      ),
      regions: (context, read) => _regions(context, read.$1, read.$2),
    );
  }

  List<Widget> _regions(BuildContext context, Json act, Map<Object?, String> holders) {
    final strings = Strings.of(context);
    final forms = RecordForms(desk);
    Future<void> written() => Future.wait([SectionedPage.refresh(context), ?onWritten?.call()]);

    final below = belowOf(desk, act);
    final requests = [
      // Taking the decision itself back comes before what an authority did about it.
      for (final request in rowsOf(act['requests']))
        if (request['does'] == 'withdraw') request,
      for (final request in rowsOf(act['requests']))
        if (request['does'] != 'withdraw') request,
    ];
    final dividend = mapOrNull(act['dividend']);
    final acts = _DecisionSteps(forms, act, written: written, gone: onWritten);

    _What words(Cuts? grip) =>
        _What(act, holders, grip: grip, acts: acts.behind(context), written: written);
    _Request request(Json one, [Cuts? grip]) =>
        _Request(forms, act, one, grip: grip, written: written);
    final payments = dividend == null
        ? null
        : DividendPayments(
            forms,
            act,
            onWritten: written,
            isOffered: below == DecisionBelow.payment,
          ).panel(context);
    final answers = act['record_state'] == 'drafted'
        ? null
        : _Answers(forms, act, written: written);

    final next = <Widget>[
      for (final one in requests.skip(below == DecisionBelow.request ? 1 : 0)) request(one),
      if (below != DecisionBelow.words) words(null),
      if (dividend != null && below != DecisionBelow.owners)
        DividendOwners(desk, dividend, isNoted: below == DecisionBelow.payment),
      if (mapOrNull(act['meeting']) case final meeting?) _Meeting(meeting, told: toldInLead(act)),
      ...bareTogether([
        ?payments,
        if (answers != null && below != DecisionBelow.answer) answers.panel(context),
      ]),
      ?_near(context, act, written),
    ];

    return [
      HeldTogether(
        beneath: [...next.take(1)],
        above: (grip) => DecidedLead(act, grip: grip, acts: acts.onward(context), written: written),
        below: (grip) => switch (below) {
          DecisionBelow.draft => acts.draft(context, grip),
          DecisionBelow.request => request(requests.first, grip),
          DecisionBelow.replaced => HeldPart(
            grip: grip,
            rank: Rank.signal,
            title: strings('legal.folder.nextStep'),
            children: [
              ProseText(strings('legal.decision.replaced.body')),
              ActRow([
                RecordAct(
                  strings('legal.decision.replaced.action'),
                  () => forms.markReplaced(context, act),
                  primary: true,
                ),
              ], done: (_) => written()),
            ],
          ),
          DecisionBelow.answer => _Awaited(forms, act, grip: grip, written: written),
          DecisionBelow.payment => PaymentDue(forms, act, grip: grip, written: written),
          DecisionBelow.owners => DividendOwners(desk, dividend!, grip: grip),
          DecisionBelow.words => words(grip),
        },
      ),
      ...next.skip(1),
    ];
  }

  /// What it replaced, what it was taken under and what came of it, each opening on its own page.
  Widget? _near(BuildContext context, Json act, Future<void> Function() written) {
    final strings = Strings.of(context);
    final outcome = mapOrNull(act['outcome']);
    final near = [
      for (final key in const ['supersedes', 'ended_by', 'superseded_by', 'authorised_by'])
        if (mapOrNull(act[key]) case final other?)
          (key == 'supersedes' && takesBack(act) ? 'ends' : key, other),
      for (final other in rowsOf(act['carried_out_by'])) ('carried_out_by', other),
    ];
    if (outcome == null && near.isEmpty) return null;

    return RowPanel(
      title: strings('legal.decision.near.title'),
      children: [
        if (outcome != null)
          EntryRow(
            name: outcome['withheld'] == true
                ? strings('legal.shared.withheld')
                : isolated(nameOf(strings, outcome) ?? ''),
            about: strings('legal.decision.led.done'),
          ),
        for (final (key, other) in near)
          EntryRow(
            name: isolated(titleOf(strings, other) ?? decisionKind(strings, other)),
            about: strings('legal.decision.near.$key'),
            goesOn: true,
            onTap: () => openPage<void>(
              context,
              DecisionScreen(desk: desk, id: idOf(other['id']), onWritten: written),
            ),
          ),
      ],
    );
  }
}

/// What a person may do about a decision, each act where its consequence is read: a draft goes to a second person on the
/// signal, what a decision leads to stands with the lead, and what ends it under its words.
class _DecisionSteps {
  const _DecisionSteps(this.forms, this.act, {required this.written, this.gone});

  final RecordForms forms;
  final Json act;
  final Future<void> Function() written;

  /// Asks the page beneath again once there is nothing left to show on this one.
  final Future<void> Function()? gone;

  bool get _isDraft => act['record_state'] == 'drafted';
  bool get _mayChange => act['record_state'] == 'recorded' && forms.desk.mayWrite;

  Future<Object?> _discard(BuildContext context) async {
    if (await forms.discardDecision(context, act) == null || !context.mounted) return null;

    Navigator.of(context).pop();
    await gone?.call();

    return null;
  }

  /// A draft is put on record once a second person has agreed to the words it has now.
  Widget draft(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final desk = forms.desk;
    final asked = mapOf(act['asked']);
    final approval = asked['is_this_version'] == true
        ? {'id': asked['approval_id'], 'status': asked['status']}
        : null;
    final isWaiting = approval?['status'] == 'pending';

    return HeldPart(
      grip: grip,
      // While the second person reads it there is nothing here for this reader to do.
      rank: desk.mayWrite && !isWaiting ? Rank.signal : Rank.usual,
      title: strings('legal.folder.nextStep'),
      children: [
        if (!isWaiting)
          ProseText(strings('legal.decision.${approval == null ? 'askBody' : 'recordBody'}')),
        ApprovalStep(
          auth: desk.auth,
          filters: desk.filters,
          approval: approval,
          may: desk.mayWrite,
          ask: RecordAct(
            strings('legal.shared.askApproval'),
            () => forms.askToRecord(context, act),
            primary: true,
          ),
          carryOut: RecordAct(
            strings('legal.decision.record'),
            () => forms.putOnRecord(context, act),
            primary: true,
          ),
          done: (_) => written(),
        ),
      ],
    );
  }

  /// What comes of a decision that stands.
  List<RecordAct> onward(BuildContext context) {
    final strings = Strings.of(context);

    return [
      if (_mayChange && act['kind'] == 'expansion_decision' && act['outcome'] == null)
        RecordAct(strings('legal.decision.led.title'), () => forms.nameWhatItLedTo(context, act)),
      if (_mayChange && act['kind'] == 'shareholder_meeting')
        RecordAct(
          strings('legal.decision.resolution'),
          () => writeAndOpen(
            context,
            forms,
            held: {
              'authorising_act_id': act['id'],
              'decision_mode': 'meeting',
              for (final key in const ['decided_on', 'decided_by_body']) key: ?act[key],
            },
          ),
        ),
    ];
  }

  /// What changes its words or ends it.
  List<RecordAct> behind(BuildContext context) {
    final strings = Strings.of(context);

    return [
      if (_isDraft && forms.desk.mayWrite) ...[
        if (act['masked'] != true)
          RecordAct(strings('legal.record.change'), () => forms.reviseDecision(context, act)),
        RecordAct(strings('legal.decision.discard'), () => _discard(context), quiet: true),
      ],
      if (_mayChange && !takesBack(act) && act['masked'] != true)
        RecordAct(
          strings('legal.decision.replace'),
          () => writeAndOpen(
            context,
            forms,
            kinds: ['${act['kind']}'],
            held: {'supersedes_act_id': act['id']},
            like: act,
          ),
        ),
      // Once somebody has asked for it to be taken back, that request has a place of its own.
      if (_mayChange && !rowsOf(act['requests']).any((request) => request['does'] == 'withdraw'))
        RecordAct(
          strings('legal.decision.back.title'),
          () => forms.askToWithdraw(context, act),
          quiet: true,
        ),
    ];
  }
}

/// What a second person was asked about a decision on record, until it is done: to enter what an
/// authority did, to take one of those back, or to take the decision itself back.
class _Request extends StatelessWidget {
  const _Request(this.forms, this.act, this.request, {this.grip, required this.written});

  final RecordForms forms;
  final Json act;
  final Json request;
  final Cuts? grip;
  final Future<void> Function() written;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final desk = forms.desk;
    final does = '${request['does']}';
    final says = mapOrNull(request['says']);
    // Whoever enters or takes back what an authority did says that it acted.
    final may = desk.mayWrite && (does == 'withdraw' || desk.may('legal.approve_actions'));
    final step = RecordAct(
      strings('legal.decision.request.$does'),
      () => forms.carryOut(context, act, request),
      primary: true,
    );

    return HeldPart(
      grip: grip,
      rank: grip != null && may && request['status'] != 'pending' ? Rank.signal : Rank.usual,
      title: strings('legal.decision.request.$does'),
      children: [
        if (request['reason'] case final String reason)
          Pairs([(strings('legal.shared.why'), isolated(reason))]),
        if (says != null)
          Pairs([
            for (final line in <RecordLine>[
              (
                label: strings('legal.decision.proof.outcome'),
                value: strings('legal.decision.outcome.${says['outcome']}'),
              ),
              ...saidByProof(strings, act, says),
            ])
              if (line.value case final value?) (line.label, isolated(value)),
          ]),
        ApprovalStep(
          auth: desk.auth,
          filters: desk.filters,
          approval: {'id': request['approval_id'], 'status': request['status']},
          may: may,
          ask: step,
          carryOut: step,
          done: (_) => written(),
        ),
      ],
    );
  }
}

/// Whether a later answer took the place of this [proof] of [act]. One that was taken back since
/// gives the place back.
bool isReplaced(Json act, Json proof) => rowsOf(act['registrations']).any(
  (later) => later['supersedes_registration_id'] == proof['id'] && later['withdrawn_at'] == null,
);

/// What an authority did about [act], as it was entered or as somebody asked for it to be.
List<RecordLine> saidByProof(Strings strings, Json act, Json proof) => [
  (label: strings('legal.decision.proof.party'), value: proof['external_party'] as String?),
  (label: strings('legal.decision.proof.filed'), value: dayIn(strings, proof['filed_on'])),
  (
    label: strings('legal.decision.proof.registered'),
    value: dayIn(strings, proof['registered_on']),
  ),
  (
    label: strings('legal.decision.proof.reference'),
    value: proof['authority_reference'] as String?,
  ),
  (
    label: strings('legal.decision.proof.instrument'),
    value: proof['instrument_kind'] == null
        ? null
        : strings('legal.decision.instrument.${proof['instrument_kind']}'),
  ),
  for (final before in rowsOf(act['registrations']))
    if (before['id'] == proof['supersedes_registration_id'])
      (
        label: strings('legal.decision.proof.replaces'),
        value: before['authority_reference'] as String?,
      ),
  (
    label: strings('legal.decision.proof.requirement'),
    value: proof['requirement'] == null
        ? null
        : together(strings, [
            strings('legal.governance.requirement.${proof['requirement']}'),
            proof['requirement_basis'] as String?,
          ]),
  ),
];

/// What it says: who decided it and how, and its words, the longest of them first.
class _What extends StatelessWidget {
  const _What(this.act, this.holders, {this.grip, required this.acts, required this.written});

  final Json act;
  final Map<Object?, String> holders;
  final Cuts? grip;
  final List<RecordAct> acts;
  final Future<void> Function() written;

  /// Longer than this it is read as a sentence and is no answer beside a small name.
  static const _sentence = 34;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final told = toldInLead(act);
    final details = decisionDetails(strings, {
      ...act,
      'details': [
        for (final detail in rowsOf(act['details']))
          if (!told.contains(detail['key'])) detail,
      ],
    }, holders);
    final papers = rowsOf(act['documents']);
    final lines = <RecordLine>[
      if (act['decided_by_body'] case final body?)
        (
          label: strings('legal.governance.decidedBy'),
          value: together(strings, [
            strings('legal.governance.body.$body'),
            act['body_detail'] as String?,
          ]),
        ),
      if (act['decision_mode'] case final mode?)
        (label: strings('legal.decision.form.mode'), value: strings('legal.decision.mode.$mode')),
      if (!told.contains('decided_on'))
        (label: strings('legal.governance.decidedOn'), value: decidedWhen(strings, act)),
      if (!told.contains('operative_from'))
        (
          label: strings('legal.decision.form.${takesBack(act) ? 'endsFrom' : 'from'}'),
          value: dayIn(strings, act['operative_from']),
        ),
      if (!told.contains('operative_to'))
        (label: strings('legal.decision.form.to'), value: dayIn(strings, act['operative_to'])),
      (label: strings('legal.decision.form.minutes'), value: act['minute_reference'] as String?),
      (label: strings('legal.record.whyOver'), value: act['settled_reason'] as String?),
    ];
    final (long, short) = (
      [
        for (final detail in details)
          if (!detail.isList && detail.says.single.length > _sentence) detail,
      ],
      [
        for (final detail in details)
          if (!detail.isList && detail.says.single.length <= _sentence) detail,
      ],
    );

    return HeldPart(
      grip: grip,
      title: strings(
        act['record_state'] == 'drafted' ? 'legal.decision.whatDraft' : 'legal.decision.what',
      ),
      children: [
        for (final detail in long)
          _Named(detail.label, [
            ProseText(isolated(detail.says.single), style: context.type.titleMedium),
          ]),
        if (short.isNotEmpty)
          Pairs([for (final detail in short) (detail.label, isolated(detail.says.single))]),
        for (final detail in details)
          if (detail.isList)
            _Named(detail.label, [
              for (final (index, said) in detail.says.indexed)
                ProseText(
                  detail.says.length == 1 ? said : '${index + 1}. $said',
                  style: context.type.bodyLarge,
                ),
            ]),
        if (act['masked'] == true) SaidInstead(strings('legal.decision.masked')),
        Pairs([
          for (final line in lines)
            if (line.value case final value?) (line.label, isolated(value)),
        ]),
        if (papers.isNotEmpty)
          _Named(strings('legal.decision.papers'), [
            for (final paper in papers)
              Text(isolated(paperName(strings, paper) ?? ''), style: context.type.bodyLarge),
          ]),
        if (acts.isNotEmpty) ActRow(acts, done: (_) => written()),
      ],
    );
  }
}

/// A small name over what is said under it.
class _Named extends StatelessWidget {
  const _Named(this.name, this.says);

  final String name;
  final List<Widget> says;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      Text(name, style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
      ...says,
    ],
  );
}

/// Who was there, how much of the company they held, and whether that was enough. Where no approved
/// rule says how much is enough, that is what it says.
class _Meeting extends StatelessWidget {
  const _Meeting(this.meeting, {required this.told});

  final Json meeting;

  /// What the lead says already.
  final Set<String> told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.decision.meeting.$key');
    final represented = mapOf(meeting['represented']);
    final present = rowsOf(meeting['attendance']);

    /// The answer, and beneath it why there is none where there is none.
    Widget answered(String key, Object? answer) => _Named(w(key), [
      ProseText(textIn(strings, answer), style: context.type.titleSmall),
      if (textIn(strings, mapOf(answer)['because']) case final why when why.isNotEmpty)
        ProseText(why, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
    ]);

    return HeldPart(
      title: w('title'),
      children: [
        if (!told.contains('notice_on'))
          Pairs([
            (w('held'), dayIn(strings, meeting['held_on']) ?? strings('legal.record.notRecorded')),
            (
              w('notice'),
              meeting['notice_on'] == null
                  ? strings('legal.record.none')
                  : '${dayIn(strings, meeting['notice_on'])} '
                        '(${strings.plural('legal.decision.meeting.days', (meeting['notice_days'] as num).toInt())})',
            ),
          ]),
        if (shareText(represented['percentage']) == null)
          answered('represented', {
            'text': w('notKnown'),
            'text_ar': w('notKnown'),
            'because': represented['because'],
          }),
        answered('quorum', meeting['quorum']),
        answered('inTime', meeting['notice']),
        _Named(w('present'), [
          if (present.isEmpty) Text(strings('legal.record.none'), style: context.type.bodyLarge),
          for (final one in present)
            EntryRow(
              name: isolated(_nameOf(strings, one)),
              about: one['represented_by'] == null
                  ? null
                  : strings('legal.decision.representedBy', {'who': named(one['represented_by'])}),
              figureText: shareText(one['percentage']),
            ),
        ]),
      ],
    );
  }

  static String _nameOf(Strings strings, Json one) {
    if (one['name'] case final String name) return name;
    final holding = mapOf(one['holding']);

    return holding['masked'] == true || holding.isEmpty
        ? strings('legal.record.nameWithheld')
        : '${mapOf(holding['value'])['name']}';
  }
}

/// What an authority did, each time somebody entered it. This, and not the decision, is what has
/// effect in law.
class _Answers {
  const _Answers(this.forms, this.act, {required this.written});

  final RecordForms forms;
  final Json act;
  final Future<void> Function() written;

  static RecordRow _row(Strings strings, Json act, Json proof) {
    final registered = proof['outcome'] == 'registered';
    final party = proof['external_party'] as String?;
    // Why an answer no longer speaks for the authority.
    final over = proof['withdrawn_at'] != null
        ? strings('legal.decision.proof.taken')
        : isReplaced(act, proof)
        ? strings('legal.governance.state.superseded')
        : null;

    return RecordRow(
      record: proof,
      // The authority is named where it registered the decision, which is what a reader looks for.
      name: registered && party != null
          ? strings('legal.governance.registeredWithAuthority', {'party': named(party)})
          : strings('legal.decision.outcome.${proof['outcome']}'),
      about: together(strings, [
        if (!registered) party,
        dayIn(strings, proof['registered_on'] ?? proof['filed_on']),
      ]),
      // The name says what it did already; only what changed since stands beside it.
      standing: over != null
          ? (label: over, mark: Mark.none)
          : registered
          ? (label: strings('legal.decision.outcome.registered'), mark: Mark.good)
          : null,
      lines: [
        ...saidByProof(strings, act, proof),
        (
          label: strings('legal.record.paper'),
          value: paperName(strings, mapOrNull(proof['evidence'])),
        ),
        (label: strings('legal.record.whyOver'), value: proof['withdrawal_reason'] as String?),
      ],
    );
  }

  /// Whether somebody asked for this one to be taken back already.
  bool _isGoing(int proof) => rowsOf(act['requests'])
      .any((request) => request['does'] == 'withdraw_proof' && request['registration_id'] == proof);

  bool get mayWrite => forms.desk.mayWrite && act['record_state'] == 'recorded';

  List<RecordAct?> actsOf(BuildContext context, RecordRow row) => [
    if (mayWrite && forms.desk.may('legal.approve_actions') && !_isGoing(row.id))
      RecordAct(
        Strings.of(context)('legal.decision.back.proof'),
        () => forms.askToWithdrawProof(context, act, row.record),
        quiet: true,
      ),
  ];

  List<RecordRow> rows(Strings strings, {required bool isOver}) => [
    for (final proof in rowsOf(act['registrations']))
      if ((proof['withdrawn_at'] != null) == isOver) _row(strings, act, proof),
  ];

  RecordAct? enter(BuildContext context, {bool primary = false}) => mayWrite
      ? RecordAct(
          Strings.of(context)('legal.decision.proof.add'),
          () => forms.askToAttest(context, act),
          primary: primary,
        )
      : null;

  RecordPanel panel(BuildContext context) {
    final strings = Strings.of(context);
    final standing = rows(strings, isOver: false);
    final earlier = rows(strings, isOver: true);

    return RecordPanel(
      title: strings('legal.decision.proof.section'),
      // With nothing in it the sentence of the lead has said it.
      note: standing.isEmpty && earlier.isEmpty
          ? null
          : strings('legal.decision.proof.sectionBody'),
      rows: standing,
      earlier: earlier,
      empty: strings('legal.governance.noAuthorityRecord'),
      onWritten: written,
      acts: (row) => actsOf(context, row),
      foot: enter(context),
    );
  }
}

/// An authority still has to act before the decision has effect: how far that came, and the way to enter what it did.
class _Awaited extends StatelessWidget {
  const _Awaited(this.forms, this.act, {this.grip, required this.written});

  final RecordForms forms;
  final Json act;
  final Cuts? grip;
  final Future<void> Function() written;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final answers = _Answers(forms, act, written: written);
    final standing = answers.rows(strings, isOver: false);
    final earlier = answers.rows(strings, isOver: true);
    // One that is asked for already waits for a second person, and is shown for itself.
    final isAsked = rowsOf(act['requests']).any((request) => request['does'] == 'attest');
    final enter = answers.enter(context, primary: !isAsked);

    return HeldPart(
      grip: grip,
      rank: enter == null || isAsked ? Rank.usual : Rank.signal,
      title: strings('legal.decision.proof.section'),
      about: strings('legal.decision.proof.sectionBody'),
      children: [
        if (standing.isEmpty)
          ProseText(strings('legal.governance.noAuthorityRecord'))
        else
          for (final row in standing)
            RecordFold(
              row,
              acts: answers.actsOf(context, row).nonNulls.toList(),
              onWritten: written,
            ),
        if (earlier.isNotEmpty)
          FoldRow(
            name: strings.plural('legal.record.earlier', earlier.length),
            within: within([for (final row in earlier) RecordFold(row)]),
          ),
        if (enter != null) ActRow([enter], done: (_) => written()),
      ],
    );
  }
}
