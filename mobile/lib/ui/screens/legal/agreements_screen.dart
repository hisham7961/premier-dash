/// What related parties agreed: loans, shared costs, fees, royalties and dividends, and whether the
/// file behind each is complete.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'agreement_acts.dart';
import 'agreement_screen.dart';
import 'compliance_pieces.dart' show StateChip;
import 'dated_records.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedList;

class AgreementsScreen extends StatelessWidget {
  const AgreementsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    page: 'legal.agreements',
    title: Strings.of(context)('legal.crossBorder.tabs.agreements'),
    auth: auth,
    filters: filters,
    entity: true,
    several: true,
    follows: const {ViewPart.form},
    regions: (context, subject) {
      final desk = deskOf(subject, auth, filters);
      final agreements = CrossBorderRepository(auth.api, desk.listed).agreements;

      return [
        AsyncSection<Json>(
          load: () => agreements(subject.view),
          panel: true,
          rows: 5,
          builder: (context, answer) => _Agreements(
            answer,
            desk: desk,
            page: (page) => agreements({...subject.view, 'page': page}),
          ),
        ),
      ];
    },
  );
}

class _Agreements extends StatelessWidget {
  const _Agreements(this.answer, {required this.desk, required this.page});

  final Json answer;
  final Desk desk;

  /// A further page of them, where they are of several companies. One company's come all at once.
  final Future<Json> Function(int page) page;

  AuthController get auth => desk.auth;

  Future<void> _open(BuildContext context, Json one) async {
    await desk.openUnder(
      context,
      one,
      (desk) => AgreementScreen(
        auth: desk.auth,
        filters: desk.filters,
        entity: desk.entityId,
        id: idOf(one['id']),
      ),
      title: Strings.of(context)('legal.crossBorder.tabs.agreements'),
    );
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final meta = mapOf(answer['meta']);
    final agreements = rowsOf(answer['data']);
    String said(String key) => strings('legal.crossBorder.agreement.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (desk.every) ...[
          EachCompany(
            meta,
            desk: desk,
            figures: [
              (label: said('lead'), count: (counts) => counts['to_review'], tone: Urgency.warning),
              (label: said('list'), count: (counts) => counts['count'], tone: null),
            ],
          ),
          for (final line in _beside(strings, meta)) ProseText(line, style: small),
        ] else
          LeadFigure(
            label: said('lead'),
            metric: counted(meta['to_review']),
            kind: MetricKind.count,
            scope: [
              for (final line in [
                strings.plural('legal.crossBorder.agreement.outOf', agreements.length),
                ..._beside(strings, meta),
              ])
                ProseText(line, style: small),
            ],
          ),
        if (desk.every)
          PagedList(
            title: said('list'),
            first: answer,
            page: page,
            row: (one) => _agreement(context, one),
            none: said('none'),
          )
        else
          Panel(
            title: said('list'),
            rows: [
              if (agreements.isEmpty) NothingYet(said('none')),
              for (final one in agreements) _agreement(context, one),
            ],
            foot: auth.may('legal.manage_obligations')
                ? ActRow([
                    AgreementActs(
                      context,
                      auth,
                      desk.entityId,
                    ).record(desk.entity['functional_currency']),
                  ], done: (_) => SectionedPage.refresh(context))
                : null,
          ),
      ],
    );
  }

  /// What is not shown of them, and what the list stands on.
  static List<String> _beside(Strings strings, Json meta) => [
    if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
    if (meta['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
    ?inLanguage(strings, meta['note'], meta['note_ar']),
  ];

  Widget _agreement(BuildContext context, Json one) {
    final strings = Strings.of(context);

    return RecordRow(
      title: isolated(agreementName(strings, one)),
      company: desk.whose(strings, one),
      end: agreementChip(strings, one),
      lines: [
        together(strings, [
          if (one['title_withheld'] != true)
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
          '${strings('legal.crossBorder.agreement.notOnFile')}: ${together(strings, [for (final purpose in listOf(one['missing'])) strings('legal.crossBorder.agreement.purpose.$purpose')])}',
      ],
      onTap: () => _open(context, one),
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
