/// What a person does with a decision that is written down: asks a second person to put it on
/// record, enters what an authority did about it, takes either back, and says what it replaced and
/// what it led to.
///
/// Asking and carrying out are two acts by two people. Nothing here lets one stand for the other.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'company_forms.dart';
import 'company_words.dart';
import 'decision_forms.dart';
import 'decision_screen.dart';

/// Writes a decision down and opens it on its own page, where it is put on record. Answers with
/// true once that page is closed, so that the one beneath it is read again.
Future<Object?> writeAndOpen(
  BuildContext context,
  RecordForms forms, {
  List<String>? kinds,
  Json held = const {},
  Json like = const {},
}) async {
  final draft = await forms.writeDecision(context, kinds: kinds, held: held, like: like);
  if (draft == null || !context.mounted) return null;

  sayDone(context, Strings.of(context)('legal.decision.saved'));
  await openPage<void>(context, DecisionScreen(desk: forms.desk, id: idOf(mapOf(draft)['id'])));

  return true;
}

/// What somebody asked to enter can only come of a decision, and none like it is on record. Says so,
/// and leads on to writing one of this [kind].
Future<Object?> decideFirst(
  BuildContext context,
  RecordForms forms, {
  required String title,
  required String why,
  required String kind,
}) async {
  final goes = await forms.sure(
    context,
    title: title,
    body: why,
    action: Strings.of(context)('legal.decision.write'),
    send: () async => true,
  );
  if (goes == null || !context.mounted) return null;

  return writeAndOpen(context, forms, kinds: [kind]);
}

extension DecisionActs on RecordForms {
  /// Says that a second person was asked, and what the server adds to that.
  Future<Object?> _asked(BuildContext context, String title, Future<Object?> request) async {
    final answer = await request;
    if (answer == null || !context.mounted) return answer;

    final strings = Strings.of(context);
    final said = _noticed(strings, answer);
    if (said.isEmpty) {
      sayDone(context, strings('legal.shared.asked'));
    } else {
      await tell(context, title, [strings('legal.shared.asked'), ...said]);
    }

    return answer;
  }

  /// What the reader has to know about something that was done all the same.
  static List<String> _noticed(Strings strings, Object answer) => [
    for (final reason in rowsOf(mapOf(mapOf(answer)['meta'])['reasons'])) textIn(strings, reason),
  ];

  // ─── A draft ───

  Future<Object?> askToRecord(BuildContext context, Json act) {
    final strings = Strings.of(context);
    final title = strings('legal.decision.askTitle');

    return _asked(
      context,
      title,
      sure(
        context,
        title: title,
        about: decisionTitle(strings, act),
        body: strings('legal.decision.askBody'),
        action: strings('legal.shared.askApproval'),
        send: () => desk.record.askToRecord(idOf(act['id'])),
      ),
    );
  }

  Future<Object?> putOnRecord(BuildContext context, Json act) {
    final strings = Strings.of(context);

    return sure(
      context,
      title: strings('legal.decision.recordTitle'),
      about: decisionTitle(strings, act),
      body: strings('legal.decision.recordBody'),
      action: strings('legal.decision.record'),
      send: () =>
          desk.record.recordDecision(idOf(act['id']), idOf(mapOf(act['asked'])['approval_id'])),
    );
  }

  /// Takes the draft away, and says so once it is gone.
  Future<Object?> discardDecision(BuildContext context, Json act) async {
    final strings = Strings.of(context);
    final gone = await sure(
      context,
      title: strings('legal.decision.discard'),
      about: decisionTitle(strings, act),
      body: strings('legal.decision.discardBody'),
      action: strings('legal.decision.discard'),
      danger: true,
      send: () => desk.record.discardDecision(idOf(act['id'])),
    );
    if (gone != null && context.mounted) sayDone(context, strings('legal.decision.discarded'));

    return gone;
  }

  // ─── What an authority did ───

  /// Enters what an authority did. It counts once a second person has held it against the document.
  Future<Object?> askToAttest(BuildContext context, Json act) async {
    final lists = mapOf((await desk.record.decisionKinds())['meta']);
    if (!context.mounted) return null;

    final strings = Strings.of(context);
    final title = strings('legal.decision.proof.title');
    final isRegistered = answered('outcome', const {'registered'});
    final standing = [
      for (final proof in rowsOf(act['registrations']))
        if (proof['outcome'] == 'registered' && proof['withdrawn_at'] == null)
          if (!isReplaced(act, proof)) proof,
    ];

    return _asked(
      context,
      title,
      showSheet<Object>(
        context,
        BoxSheet(
          title: title,
          about: decisionTitle(strings, act),
          body: strings('legal.decision.proof.body'),
          action: strings('legal.shared.askApproval'),
          boxes: [
            Box.choice(
              'outcome',
              strings('legal.decision.proof.outcome'),
              required: true,
              choices: [
                for (final outcome in const ['filed', 'registered', 'refused', 'withdrawn'])
                  Choice(outcome, strings('legal.decision.outcome.$outcome')),
              ],
            ),
            Box.words('external_party', strings('legal.decision.proof.party'), required: true),
            Box.day('filed_on', strings('legal.decision.proof.filed'), required: true),
            Box.day(
              'registered_on',
              strings('legal.decision.proof.registered'),
              required: true,
              when: isRegistered,
            ),
            Box.words(
              'authority_reference',
              strings('legal.decision.proof.reference'),
              required: true,
              when: isRegistered,
            ),
            Box.choice(
              'instrument_kind',
              strings('legal.decision.proof.instrument'),
              required: true,
              when: isRegistered,
              choices: [
                for (final kind in listOf(lists['instruments']))
                  Choice('$kind', strings('legal.decision.instrument.$kind')),
              ],
            ),
            if (standing.isNotEmpty)
              Box.choice(
                'supersedes_registration_id',
                strings('legal.decision.proof.replaces'),
                hint: strings('legal.decision.proof.replacesHint'),
                when: isRegistered,
                choices: [
                  for (final proof in standing)
                    Choice(
                      '${proof['id']}',
                      together(strings, [
                        proof['external_party'] as String?,
                        proof['authority_reference'] as String?,
                      ]),
                      sent: idOf(proof['id']),
                    ),
                ],
              ),
            Box.choice(
              'requirement',
              strings('legal.decision.proof.requirement'),
              required: true,
              choices: [
                for (final need in listOf(lists['requirements']))
                  Choice('$need', strings('legal.governance.requirement.$need')),
              ],
            ),
            Box.words(
              'requirement_basis',
              strings('legal.decision.proof.basis'),
              hint: strings('legal.decision.proof.basisHint'),
              required: true,
              when: answered('requirement', const {'not_required'}),
            ),
            paper(strings),
          ],
          held: {'requirement': act['default_requirement']},
          send: (said) => desk.record.askToAttest(idOf(act['id']), said),
        ),
      ),
    );
  }

  Future<Object?> askToWithdrawProof(BuildContext context, Json act, Json proof) {
    final strings = Strings.of(context);
    final title = strings('legal.decision.back.proof');

    return _asked(
      context,
      title,
      because(
        context,
        title: title,
        about: together(strings, [
          strings('legal.decision.outcome.${proof['outcome']}'),
          proof['external_party'] as String?,
        ]),
        body: strings('legal.decision.back.proofBody'),
        action: strings('legal.shared.askApproval'),
        danger: false,
        send: (said) => desk.record.askToWithdrawProof(idOf(act['id']), idOf(proof['id']), said),
      ),
    );
  }

  // ─── What it came to ───

  Future<Object?> askToWithdraw(BuildContext context, Json act) {
    final strings = Strings.of(context);
    final title = strings('legal.decision.back.title');

    return _asked(
      context,
      title,
      because(
        context,
        title: title,
        about: decisionTitle(strings, act),
        body: strings('legal.decision.back.body'),
        action: strings('legal.shared.askApproval'),
        danger: false,
        send: (said) => desk.record.askToWithdraw(idOf(act['id']), said),
      ),
    );
  }

  /// Does what a second person agreed to. The [request] holds the words, so nothing is typed again.
  Future<Object?> carryOut(BuildContext context, Json act, Json request) async {
    final strings = Strings.of(context);
    final does = '${request['does']}';
    final (id, approval) = (idOf(act['id']), idOf(request['approval_id']));
    final title = strings('legal.decision.request.$does');

    final answer = await sure(
      context,
      title: title,
      about: decisionTitle(strings, act),
      body: strings('legal.decision.carryOut.$does'),
      action: title,
      danger: does != 'attest',
      send: () => switch (does) {
        'attest' => desk.record.attest(id, approval),
        'withdraw' => desk.record.withdrawDecision(id, approval),
        _ => desk.record.withdrawProof(id, idOf(request['registration_id']), approval),
      },
    );
    if (answer == null || !context.mounted) return answer;

    // Whether what was registered changed the company's own record, and why where it did not.
    final applied = mapOrNull(mapOf(mapOf(answer)['meta'])['applied']);
    final said = [
      if (applied != null) textIn(strings, applied),
      for (final reason in rowsOf(applied?['reasons'])) textIn(strings, reason),
      ..._noticed(strings, answer),
    ];
    if (said.isNotEmpty) await tell(context, title, said);

    return answer;
  }

  /// Says that [act] stands in the place of the decision it was written to replace.
  Future<Object?> markReplaced(BuildContext context, Json act) {
    final strings = Strings.of(context);

    return because(
      context,
      title: strings('legal.decision.replaced.title'),
      about: decisionTitle(strings, mapOf(act['supersedes'])),
      body: strings('legal.decision.replaced.body'),
      action: strings('legal.decision.replaced.action'),
      danger: false,
      send: (said) =>
          desk.record.markReplaced(idOf(mapOf(act['supersedes'])['id']), idOf(act['id']), said),
    );
  }

  /// Names the one thing a decision to expand led to: a planned company, a place or a registration.
  Future<Object?> nameWhatItLedTo(BuildContext context, Json act) async {
    final (places, registrations) = (desk.record.places(), desk.record.registrations());
    await Future.wait([places, registrations]);
    final (kept, registered) = (
      rowsOf((await places)['data']),
      rowsOf((await registrations)['data']),
    );
    if (!context.mounted) return null;

    final strings = Strings.of(context);
    Choice one(String vehicle, Json row, String? name) => Choice(
      '$vehicle:${row['id']}',
      name ?? '${row['id']}',
      sent: {'vehicle': vehicle, 'id': idOf(row['id'])},
    );

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.decision.led.title'),
        about: decisionTitle(strings, act),
        body: strings('legal.decision.led.body'),
        action: strings('app.save'),
        boxes: [
          Box.choice(
            'outcome',
            strings('legal.decision.led.what'),
            required: true,
            choices: [
              for (final company in desk.companies)
                if (company['kind'] == 'planned')
                  one('planned_entity', company, nameOf(strings, company)),
              for (final place in kept) one('establishment', place, nameOf(strings, place)),
              for (final row in registered)
                one('registration', row, registrationName(strings, row)),
            ],
          ),
        ],
        send: (said) => desk.record.ledTo(idOf(act['id']), mapOf(said['outcome'])),
      ),
    );
  }
}
