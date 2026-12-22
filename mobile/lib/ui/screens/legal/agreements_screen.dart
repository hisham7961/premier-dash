/// What related parties agreed: loans, shared costs, fees, royalties and dividends, and whether the
/// file behind each is complete.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'agreement_acts.dart';
import 'agreement_screen.dart';
import 'compliance_pieces.dart' show StateChip;
import 'dated_records.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';

class AgreementsScreen extends StatelessWidget {
  const AgreementsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    title: Strings.of(context)('legal.crossBorder.tabs.agreements'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () => CrossBorderRepository(auth.api, subject.entityId).agreements(),
        panel: true,
        rows: 5,
        builder: (context, answer) => _Agreements(
          answer,
          auth: auth,
          filters: filters,
          entity: subject.entityId,
          currency: subject.entity['functional_currency'],
        ),
      ),
    ],
  );
}

class _Agreements extends StatelessWidget {
  const _Agreements(
    this.answer, {
    required this.auth,
    required this.filters,
    required this.entity,
    required this.currency,
  });

  final Json answer;
  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final Object? currency;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final meta = mapOf(answer['meta']);
    final agreements = rowsOf(answer['data']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        LeadFigure(
          label: said('lead'),
          metric: counted(meta['to_review']),
          kind: MetricKind.count,
          scope: [
            for (final line in [
              strings.plural('legal.crossBorder.agreement.outOf', agreements.length),
              if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
              if (meta['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
              inLanguage(strings, meta['note'], meta['note_ar']) ?? '',
            ])
              if (line.isNotEmpty) ProseText(line, style: small),
          ],
        ),
        Panel(
          title: said('list'),
          rows: [
            if (agreements.isEmpty) NothingYet(said('none')),
            for (final one in agreements)
              RecordRow(
                title: isolated('${one['title']}'),
                end: agreementChip(strings, one),
                lines: [
                  together(strings, [
                    strings('legal.crossBorder.agreement.kind.${one['kind']}'),
                    agreementParty(strings, one),
                  ]),
                  [
                    strings('legal.crossBorder.agreement.side.${one['our_side']}'),
                    together(strings, [
                      for (final term in termsOf(strings, one['terms']).take(2)) term.value,
                    ]),
                  ].where((words) => words.isNotEmpty).join(': '),
                  periodOf(context, one),
                  if (listOf(one['missing']).isNotEmpty)
                    '${said('notOnFile')}: ${together(strings, [for (final purpose in listOf(one['missing'])) strings('legal.crossBorder.agreement.purpose.$purpose')])}',
                ],
                onTap: () => openAndReturn(
                  context,
                  AgreementScreen(
                    auth: auth,
                    filters: filters,
                    entity: entity,
                    id: idOf(one['id']),
                  ),
                ),
              ),
          ],
          foot: auth.may('legal.manage_obligations')
              ? ActRow([
                  AgreementActs(context, auth, entity).record(currency),
                ], done: (_) => SectionedPage.refresh(context))
              : null,
        ),
      ],
    );
  }
}

Widget agreementChip(Strings strings, Json one) => StateChip(
  strings('legal.crossBorder.agreement.status.${one['status']}'),
  one['status'] == 'documented' ? Signal.positive : Signal.warning,
);

/// Whom it was made with. A cost can be shared among several, and then it is with none of them.
String agreementParty(Strings strings, Json one) => one['party'] == null
    ? strings('legal.crossBorder.agreement.nobody')
    : partyName(strings, one['party']);
