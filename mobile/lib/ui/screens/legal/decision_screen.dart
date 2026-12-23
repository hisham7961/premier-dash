/// One decision of a company's bodies: what was decided and, apart from it, what an authority did.
///
/// What a person may do about either is in `decision_acts.dart`. Asking and carrying out are two
/// acts by two people, so what somebody asked for stands on the page until it is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_forms.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_acts.dart';
import 'decision_dividend.dart';
import 'decision_forms.dart';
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

bool _takesBack(Json act) => act['kind'] == revocation;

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
      regions: (context, read) {
        final (act, holders) = read;
        final forms = RecordForms(desk);
        final requests = rowsOf(act['requests']);
        Future<void> written() => Future.wait([SectionedPage.refresh(context), ?onWritten?.call()]);

        return [
          _Head(forms, act, written: written, gone: onWritten),
          for (final request in requests)
            if (request['does'] == 'withdraw') _Request(forms, act, request, written: written),
          _What(act, holders),
          if (mapOrNull(act['dividend']) case final dividend?) ...[
            DividendOwners(desk, dividend),
            DividendPayments(forms, act, onWritten: written),
          ],
          if (mapOrNull(act['meeting']) case final meeting?) _Meeting(meeting),
          if (act['record_state'] != 'drafted') _Answers(forms, act, written: written),
          for (final request in requests)
            if (request['does'] != 'withdraw') _Request(forms, act, request, written: written),
          ?_near(context, act, written),
        ];
      },
    );
  }

  /// What it replaced, what it was taken under and what came of it, each opening on its own page.
  Widget? _near(BuildContext context, Json act, Future<void> Function() written) {
    final strings = Strings.of(context);
    final outcome = mapOrNull(act['outcome']);
    final near = [
      for (final key in const ['supersedes', 'ended_by', 'superseded_by', 'authorised_by'])
        if (mapOrNull(act[key]) case final other?)
          (key == 'supersedes' && _takesBack(act) ? 'ends' : key, other),
      for (final other in rowsOf(act['carried_out_by'])) ('carried_out_by', other),
    ];
    if (outcome == null && near.isEmpty) return null;

    return Panel(
      title: strings('legal.decision.near.title'),
      rows: [
        if (outcome != null)
          PanelRow(
            children: [
              Fact(
                strings('legal.decision.led.done'),
                outcome['withheld'] == true
                    ? strings('legal.shared.withheld')
                    : isolated(nameOf(strings, outcome) ?? ''),
              ),
            ],
          ),
        for (final (key, other) in near)
          PanelRow(
            onTap: () => openPage<void>(
              context,
              DecisionScreen(desk: desk, id: idOf(other['id']), onWritten: written),
            ),
            children: [
              Text(
                strings('legal.decision.near.$key'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
              Text(
                isolated(titleOf(strings, other) ?? decisionKind(strings, other)),
                style: Theme.of(context).textTheme.titleSmall,
              ),
            ],
          ),
      ],
    );
  }
}

/// How far it has come, and whether it has effect in law, before anything it says, and what may be
/// done about it now.
class _Head extends StatelessWidget {
  const _Head(this.forms, this.act, {required this.written, this.gone});

  final RecordForms forms;
  final Json act;
  final Future<void> Function() written;

  /// Asks the page beneath again once there is nothing left to show on this one.
  final Future<void> Function()? gone;

  Future<Object?> _discard(BuildContext context) async {
    if (await forms.discardDecision(context, act) == null || !context.mounted) return null;

    Navigator.of(context).pop();
    await gone?.call();

    return null;
  }

  /// A draft is put on record once a second person has agreed to the words it has now.
  Widget _draft(BuildContext context, Strings strings) {
    final desk = forms.desk;
    final asked = mapOf(act['asked']);

    return ApprovalStep(
      auth: desk.auth,
      filters: desk.filters,
      approval: asked['is_this_version'] == true
          ? {'id': asked['approval_id'], 'status': asked['status']}
          : null,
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
      others: [
        if (desk.mayWrite) ...[
          if (act['masked'] != true)
            RecordAct(strings('legal.record.change'), () => forms.reviseDecision(context, act)),
          RecordAct(strings('legal.decision.discard'), () => _discard(context), quiet: true),
        ],
      ],
      done: (_) => written(),
    );
  }

  List<RecordAct> _recorded(BuildContext context, Strings strings) => [
    if (!_takesBack(act) && mapOf(act['supersedes'])['record_state'] == 'recorded')
      RecordAct(
        strings('legal.decision.replaced.action'),
        () => forms.markReplaced(context, act),
        primary: true,
      ),
    if (act['kind'] == 'expansion_decision' && act['outcome'] == null)
      RecordAct(strings('legal.decision.led.title'), () => forms.nameWhatItLedTo(context, act)),
    if (act['kind'] == 'shareholder_meeting')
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
    if (!_takesBack(act) && act['masked'] != true)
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
    if (!rowsOf(act['requests']).any((request) => request['does'] == 'withdraw'))
      RecordAct(
        strings('legal.decision.back.title'),
        () => forms.askToWithdraw(context, act),
        quiet: true,
      ),
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            header: true,
            child: Text(isolated(decisionTitle(strings, act)), style: theme.textTheme.titleLarge),
          ),
          FigureRow(
            start: Text(decisionKind(strings, act), style: theme.textTheme.bodyMedium),
            end: StandingChip(decisionStanding(strings, act)),
          ),
          ProseText(textIn(strings, act['effect']), style: theme.textTheme.bodyLarge),
          if (act['record_state'] == 'drafted')
            _draft(context, strings)
          else if (act['record_state'] == 'recorded' && forms.desk.mayWrite)
            ActRow(_recorded(context, strings), done: (_) => written()),
        ],
      ),
    );
  }
}

/// What a second person was asked about a decision on record, until it is done: to enter what an
/// authority did, to take one of those back, or to take the decision itself back.
class _Request extends StatelessWidget {
  const _Request(this.forms, this.act, this.request, {required this.written});

  final RecordForms forms;
  final Json act;
  final Json request;
  final Future<void> Function() written;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final desk = forms.desk;
    final does = '${request['does']}';
    final says = mapOrNull(request['says']);
    final step = RecordAct(
      strings('legal.decision.request.$does'),
      () => forms.carryOut(context, act, request),
      primary: true,
    );

    return Panel(
      title: strings('legal.decision.request.$does'),
      rows: [
        PanelRow(
          children: [
            if (says != null)
              for (final line in <RecordLine>[
                (
                  label: strings('legal.decision.proof.outcome'),
                  value: strings('legal.decision.outcome.${says['outcome']}'),
                ),
                ..._saidByProof(strings, act, says),
              ])
                if (line.value case final value?) Fact(line.label, isolated(value)),
            if (request['reason'] case final String reason)
              Fact(strings('legal.shared.why'), isolated(reason)),
            ApprovalStep(
              auth: desk.auth,
              filters: desk.filters,
              approval: {'id': request['approval_id'], 'status': request['status']},
              // Whoever enters or takes back what an authority did says that it acted.
              may: desk.mayWrite && (does == 'withdraw' || desk.may('legal.approve_actions')),
              ask: step,
              carryOut: step,
              done: (_) => written(),
            ),
          ],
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
List<RecordLine> _saidByProof(Strings strings, Json act, Json proof) => [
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

class _What extends StatelessWidget {
  const _What(this.act, this.holders);

  final Json act;
  final Map<Object?, String> holders;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final details = decisionDetails(strings, act, holders);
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
      (label: strings('legal.governance.decidedOn'), value: decidedWhen(strings, act)),
      (
        label: strings('legal.decision.form.${_takesBack(act) ? 'endsFrom' : 'from'}'),
        value: dayIn(strings, act['operative_from']),
      ),
      (label: strings('legal.decision.form.to'), value: dayIn(strings, act['operative_to'])),
      (label: strings('legal.decision.form.minutes'), value: act['minute_reference'] as String?),
      (label: strings('legal.record.whyOver'), value: act['settled_reason'] as String?),
      for (final detail in details)
        if (!detail.isList) (label: detail.label, value: detail.says.single),
    ];

    return Panel(
      title: strings(
        act['record_state'] == 'drafted' ? 'legal.decision.whatDraft' : 'legal.decision.what',
      ),
      rows: [
        PanelRow(
          children: [
            for (final line in lines)
              if (line.value case final value?) Fact(line.label, isolated(value)),
          ],
        ),
        for (final detail in details)
          if (detail.isList)
            PanelRow(
              children: [
                Text(detail.label, style: theme.textTheme.titleSmall),
                for (final (index, said) in detail.says.indexed)
                  ProseText(
                    detail.says.length == 1 ? said : '${index + 1}. $said',
                    style: theme.textTheme.bodyMedium,
                  ),
              ],
            ),
        if (rowsOf(act['documents']) case final papers when papers.isNotEmpty)
          PanelRow(
            children: [
              Text(strings('legal.decision.papers'), style: theme.textTheme.titleSmall),
              for (final paper in papers)
                Text(isolated(paperName(strings, paper) ?? ''), style: theme.textTheme.bodyMedium),
            ],
          ),
        if (act['masked'] == true) SaidInstead(strings('legal.decision.masked')),
      ],
    );
  }
}

/// Who was there, how much of the company they held, and whether that was enough. Where no approved
/// rule says how much is enough, that is what it says.
class _Meeting extends StatelessWidget {
  const _Meeting(this.meeting);

  final Json meeting;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final represented = mapOf(meeting['represented']);
    final present = rowsOf(meeting['attendance']);

    /// The answer, and beneath it why there is none where there is none.
    Fact answered(String key, Object? answer) => Fact(
      strings('legal.decision.meeting.$key'),
      textIn(strings, answer),
      note: switch (textIn(strings, mapOf(answer)['because'])) {
        '' => null,
        final why => why,
      },
    );

    return Panel(
      title: strings('legal.decision.meeting.title'),
      rows: [
        PanelRow(
          children: [
            Fact(
              strings('legal.decision.meeting.held'),
              dayIn(strings, meeting['held_on']) ?? strings('legal.record.notRecorded'),
              quiet: meeting['held_on'] == null,
            ),
            Fact(
              strings('legal.decision.meeting.notice'),
              meeting['notice_on'] == null
                  ? strings('legal.record.none')
                  : '${dayIn(strings, meeting['notice_on'])} '
                        '(${strings.plural('legal.decision.meeting.days', (meeting['notice_days'] as num).toInt())})',
              quiet: meeting['notice_on'] == null,
            ),
            if (shareText(represented['percentage']) case final share?)
              Fact(strings('legal.decision.meeting.represented'), share)
            else
              Fact(
                strings('legal.decision.meeting.represented'),
                strings('legal.decision.meeting.notKnown'),
                note: textIn(strings, represented['because']),
                quiet: true,
              ),
            answered('quorum', meeting['quorum']),
            answered('inTime', meeting['notice']),
          ],
        ),
        PanelRow(
          children: [
            Text(strings('legal.decision.meeting.present'), style: theme.textTheme.titleSmall),
            if (present.isEmpty)
              Text(strings('legal.record.none'), style: theme.textTheme.bodyMedium),
            for (final one in present)
              Fact(
                isolated(_nameOf(strings, one)),
                shareText(one['percentage']) ?? '',
                note: one['represented_by'] == null
                    ? null
                    : strings('legal.decision.representedBy', {
                        'who': named(one['represented_by']),
                      }),
              ),
          ],
        ),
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
class _Answers extends StatelessWidget {
  const _Answers(this.forms, this.act, {required this.written});

  final RecordForms forms;
  final Json act;
  final Future<void> Function() written;

  static const _marks = <String, Mark>{
    'registered': Mark.good,
    'refused': Mark.bad,
    'filed': Mark.info,
  };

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
      standing: (
        label: over ?? strings('legal.decision.outcome.${proof['outcome']}'),
        mark: over == null ? _marks[proof['outcome']] ?? Mark.none : Mark.none,
      ),
      lines: [
        ..._saidByProof(strings, act, proof),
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final proofs = rowsOf(act['registrations']);
    final desk = forms.desk;
    final mayWrite = desk.mayWrite && act['record_state'] == 'recorded';
    final mayTakeBack = mayWrite && desk.may('legal.approve_actions');

    return RecordPanel(
      title: strings('legal.decision.proof.section'),
      note: strings('legal.decision.proof.sectionBody'),
      rows: [
        for (final proof in proofs)
          if (proof['withdrawn_at'] == null) _row(strings, act, proof),
      ],
      earlier: [
        for (final proof in proofs)
          if (proof['withdrawn_at'] != null) _row(strings, act, proof),
      ],
      empty: strings('legal.governance.noAuthorityRecord'),
      onWritten: written,
      acts: (row) => [
        if (mayTakeBack && !_isGoing(row.id))
          RecordAct(
            strings('legal.decision.back.proof'),
            () => forms.askToWithdrawProof(context, act, row.record),
            quiet: true,
          ),
      ],
      foot: mayWrite
          ? RecordAct(strings('legal.decision.proof.add'), () => forms.askToAttest(context, act))
          : null,
    );
  }
}
