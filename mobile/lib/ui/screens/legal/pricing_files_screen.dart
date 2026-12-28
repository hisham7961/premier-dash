/// The files that explain what related parties charge one another, and which of them nobody has
/// approved.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'pricing_acts.dart';
import 'pricing_file_screen.dart';

class PricingFilesScreen extends StatelessWidget {
  const PricingFilesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    page: 'legal.transfer-pricing',
    title: Strings.of(context)('legal.crossBorder.tabs.pricing'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () =>
            CrossBorderRepository(auth.api, subject.entityId).pricingFiles(subject.period.span),
        panel: true,
        rows: 5,
        builder: (context, answer) => _Files(
          answer,
          auth: auth,
          filters: filters,
          entity: subject.entityId,
          period: subject.period,
        ),
      ),
    ],
  );
}

class _Files extends StatelessWidget {
  const _Files(
    this.answer, {
    required this.auth,
    required this.filters,
    required this.entity,
    required this.period,
  });

  final Json answer;
  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final FilingPeriod period;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final meta = mapOf(answer['meta']);
    // A version that was replaced is reached from the one that replaced it.
    final files = [
      for (final file in rowsOf(answer['data']))
        if (file['state'] != 'superseded') file,
    ];
    String said(String key) => strings('legal.crossBorder.pricing.$key');
    void open(Object? id) => openAndReturn(
      context,
      PricingFileScreen(auth: auth, filters: filters, entity: entity, id: idOf(id)),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: said('lead'),
          metric: counted(files.where((file) => file['state'] == 'draft').length),
          kind: MetricKind.count,
          scope: [
            for (final line in [
              strings.plural('legal.crossBorder.pricing.outOf', files.length),
              if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
              inLanguage(strings, meta['note'], meta['note_ar']) ?? '',
            ])
              if (line.isNotEmpty) ProseText(line, style: small),
          ],
        ),
        Panel(
          title: said('list'),
          rows: [
            if (files.isEmpty) NothingYet(said('none')),
            for (final file in files)
              RecordRow(
                title: pricingName(strings, file),
                end: StateChip(
                  strings('legal.crossBorder.pricing.state.${file['state']}'),
                  pricingSignal(file['state']),
                ),
                lines: [
                  inTurn([
                    partyName(strings, file['party']),
                    strings('legal.crossBorder.pricing.version', {'n': file['version']}),
                  ]),
                  formatsOf(context).range('${file['period_from']}', '${file['period_to']}'),
                  file['method'] == null
                      ? '${said('methodLabel')}: ${said('notStated')}'
                      : together(strings, [
                          strings('legal.crossBorder.pricing.method.${file['method']}'),
                          measured(file['tested_result'], file['range_unit']),
                        ]),
                ],
                onTap: () => open(file['id']),
              ),
          ],
          foot: auth.may('tax.prepare_calculations')
              ? ActRow([
                  PricingActs(context, auth, filters, entity).draft(period),
                ], done: (answer) async => open(mapOf(answer)['id']))
              : null,
        ),
      ],
    );
  }
}

/// What a file is about: the agreement it prices, or the kind of thing the two dealt in, which is
/// also what is said of an agreement whose name this reader is not told.
String pricingName(Strings strings, Json file) => switch (mapOf(file['arrangement'])['title']) {
  final String name when name.isNotEmpty => named(name),
  _ => strings('legal.crossBorder.pricing.category.${file['category']}'),
};
