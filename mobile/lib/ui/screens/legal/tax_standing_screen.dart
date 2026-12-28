/// Whether a company is resident in a country, owes tax there through its dealings, or pays a
/// supplier a treaty protects: what the approved rules indicate, and what an adviser concluded.
///
/// A rule that indicates nothing has not said that nothing is owed, so only a conclusion is an
/// answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'answer_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'presence_screen.dart';
import 'register_at_rest.dart';
import 'tax_pieces.dart';
import 'tax_standing_acts.dart';
import 'tax_withholding_screen.dart';

class TaxStandingScreen extends StatelessWidget {
  const TaxStandingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxRegistrations,
    page: 'legal.taxStanding',
    title: Strings.of(context)('legal.taxRegister.tabs.standing'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        AsyncSection<Json>(
          rows: 5,
          panel: true,
          load: desk.api.registrations,
          builder: (context, answer) => _Standing(desk, answer),
        ),
      ];
    },
  );
}

class _Standing extends StatelessWidget {
  const _Standing(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  /// One heading for each country with every question asked of it.
  List<({String name, List<Json> answers})> _places(Strings strings, List<Json> answers) {
    final places = <Object, ({String name, List<Json> answers})>{};
    for (final one in answers) {
      final place = mapOrNull(one['jurisdiction']);
      places
          .putIfAbsent(
            place?['id'] as Object? ?? 0,
            () => (
              name: nameOf(strings, place) ?? strings('legal.taxRegister.standing.nowhere'),
              answers: [],
            ),
          )
          .answers
          .add(one);
    }

    return places.values.toList();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final meta = mapOf(answer['meta']);
    final acts = StandingActs(context, desk.auth, desk.entity);
    final answers = rowsOf(mapOf(answer['data'])['determinations']);
    final suppliers = answers.where((one) => one['question'] == 'treaty_entitlement').toList();
    final places = _places(
      strings,
      answers.where((one) => one['question'] != 'treaty_entitlement').toList(),
    );
    final open = answers.where((one) => mapOrNull(one['conclusion']) == null).length;
    // Turned off, the register is read and takes no new question.
    final rests = restsFor(desk.subject.entity, LegalModule.taxRegistrations);
    String said(String key) => strings('legal.taxRegister.standing.$key');
    Future<void> done(Object what) => settled(context, what);

    Widget row(Json one) => AnswerRow(
      question: '${one['question']}',
      answer: one,
      below: [
        if (mapOrNull(one['conclusion']) == null)
          ApprovalStep(
            auth: desk.auth,
            filters: desk.filters,
            approval: mapOrNull(one['approval']),
            may: !rests && meta['may_conclude'] == true,
            ask: acts.askConclusion(one),
            carryOut: acts.conclude(one),
            done: done,
          ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: said('lead'),
          standing: answers.isEmpty
              ? said('none')
              : open > 0
              ? strings.plural('legal.taxRegister.standing.open', open)
              : said('done'),
          signal: answers.isEmpty
              ? Signal.none
              : open > 0
              ? Signal.warning
              : Signal.positive,
          why: answers.isEmpty
              ? said('noneWhy')
              : inLanguage(strings, meta['standing_note'], meta['standing_note_ar']),
          answer: [
            if (!rests && meta['may_ask'] == true) ActRow([acts.ask()], done: done),
          ],
          facts: [
            Fact(strings('legal.shared.asOf'), formats.date('${meta['as_of']}')),
            Fact(said('asked'), formats.count(answers.length)),
            Fact(said('concluded'), formats.count(answers.length - open)),
          ],
        ),
        for (final place in places)
          Panel(
            title: place.name,
            rows: [for (final one in place.answers) row(one)],
            foot:
                desk.desk.opens('corporate') &&
                    desk.desk.opensWhole('corporate_file') &&
                    place.answers.any((one) => one['question'] == 'permanent_establishment')
                ? LinkText(
                    said('presence'),
                    onTap: () => openAndReturn(
                      context,
                      PresenceScreen(auth: desk.auth, filters: desk.filters),
                    ),
                  )
                : null,
          ),
        if (suppliers.isNotEmpty)
          Panel(
            title: said('suppliers'),
            rows: [
              for (final one in suppliers)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                      child: ProseText(switch (mapOf(one['supplier'])['name']) {
                        final name? => named(name),
                        _ => said('supplier'),
                      }, style: Theme.of(context).textTheme.titleMedium),
                    ),
                    row(one),
                  ],
                ),
            ],
            foot: desk.auth.opens(LegalModule.otherTaxes)
                ? LinkText(
                    said('withholding'),
                    onTap: () => openAndReturn(
                      context,
                      TaxWithholdingScreen(auth: desk.auth, filters: desk.filters),
                    ),
                  )
                : null,
          ),
      ],
    );
  }
}
