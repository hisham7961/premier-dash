/// Where a company owes tax: the approved rules are asked, and an adviser's conclusion is recorded
/// once somebody with the authority has approved those very words.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'paper_pieces.dart';

/// What is asked of a country. A treaty is asked about a supplier, from what was withheld.
const askedOfACountry = ['tax_residence', 'economic_nexus'];

class StandingActs {
  StandingActs(BuildContext context, AuthController auth, int entity)
    : strings = Strings.of(context),
      asking = Asking(context, auth),
      api = TaxRepository(auth.api, entity);

  final Strings strings;
  final Asking asking;
  final TaxRepository api;

  Future<Object?> _done(Future<Json> answer, String said) async {
    await answer;

    return strings(said);
  }

  /// [question] is the one it opens on, which may be changed there.
  RecordAct ask({String? question, bool isMain = false}) => RecordAct.asking(
    strings('legal.taxRegister.standing.ask'),
    primary: isMain,
    () => ReadySheet<List<Choice>>(
      load: asking.places,
      builder: (context, places) => AskSheet(
        title: strings('legal.taxRegister.standing.ask'),
        body: strings('legal.taxRegister.standing.askBody'),
        action: strings('legal.crossBorder.answer.ask'),
        held: {'question': question ?? askedOfACountry.first},
        asks: (_) => [
          FormAsk.choice(
            'question',
            strings('legal.taxRegister.standing.question'),
            asking.named(askedOfACountry, 'legal.crossBorder.answer.question'),
            required: true,
          ),
          pickAsk(
            'jurisdiction_id',
            strings('legal.shared.country'),
            choices: places,
            required: true,
          ),
        ],
        send: (body) => _done(api.ask(body), 'legal.crossBorder.answer.asked'),
      ),
    ),
  );

  /// Whether a supplier may claim a treaty's rate, for what this bill was for and from its day.
  RecordAct askTreaty(Json line, {bool isMain = false}) => RecordAct.asking(
    strings('legal.taxWork.withholding.ask'),
    primary: isMain,
    () => AskSheet(
      title: strings('legal.taxWork.withholding.ask'),
      about: switch (mapOf(line['supplier'])) {
        {'name_withheld': true} => null,
        final supplier => named(supplier['name']),
      },
      body: strings('legal.taxWork.withholding.askBody'),
      action: strings('legal.crossBorder.answer.ask'),
      held: {
        'payment_kind': mapOf(line['paid_for'])['key'],
        'covers_from': mapOf(line['document'])['date'],
      },
      asks: (_) => [
        FormAsk.choice(
          'payment_kind',
          strings('legal.taxWork.withholding.paymentKind'),
          asking.named(paymentKinds, 'legal.crossBorder.payment'),
          required: true,
        ),
        FormAsk.day('covers_from', strings('legal.taxWork.withholding.from'), required: true),
      ],
      send: (body) => _done(
        api.ask({
          'question': 'treaty_entitlement',
          'partner_id': mapOf(line['supplier'])['id'],
          ...body,
        }),
        'legal.crossBorder.answer.asked',
      ),
    ),
  );

  RecordAct askConclusion(Json answer, {bool isMain = false}) => RecordAct.asking(
    strings('legal.shared.askApproval'),
    primary: isMain,
    () => AskSheet(
      title: strings('legal.crossBorder.presence.askConclusion'),
      body: strings('legal.crossBorder.presence.askConclusionIntro'),
      action: strings('legal.shared.ask'),
      asks: (_) => [
        FormAsk.choice('conclusion', strings('legal.crossBorder.presence.conclusionLabel'), [
          for (final says in const ['not_established', 'established'])
            (says, conclusionText(strings, answer['question'], says), null),
        ], required: true),
        FormAsk.words(
          'why',
          strings('legal.crossBorder.presence.reasons'),
          lines: 4,
          required: true,
        ),
      ],
      send: (body) =>
          _done(api.conclude(idOf(answer['id']), 'conclusion-request', body), 'legal.shared.asked'),
    ),
  );

  /// The approval is for certain words, so those are the ones recorded and nobody types them again.
  RecordAct conclude(Json answer) {
    final approval = mapOf(answer['approval']);
    final asked = mapOf(approval['asked']);
    final action = strings('legal.crossBorder.presence.conclude');

    return RecordAct.asking(
      action,
      () => AskSheet(
        title: action,
        body: strings('legal.crossBorder.presence.concludeIntro', {
          'what': conclusionText(strings, answer['question'], asked['conclusion']),
          'why': named(asked['why']),
        }),
        action: action,
        send: (_) async {
          await api.conclude(idOf(answer['id']), 'conclusion', {
            'conclusion': asked['conclusion'],
            'why': asked['why'],
            'approval_id': approval['id'],
          });

          return true;
        },
      ),
      primary: true,
    );
  }
}
