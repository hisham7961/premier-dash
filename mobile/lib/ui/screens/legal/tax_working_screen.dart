/// A working somebody kept. Its figures are the ones it was kept with, whatever the books and the
/// rules say now; it is done again from its own steps each time it is opened, and says whether it
/// still comes to them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/file_needs.dart';
import '../../widgets/primitives.dart';
import 'paper_pieces.dart';
import 'tax_working_pieces.dart';

class TaxWorkingScreen extends StatelessWidget {
  const TaxWorkingScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  KeptWorkingRepository get _api => KeptWorkingRepository(auth.api);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.taxWork.working.kept'),
      load: () async => mapOf((await _api.opened(id))['data']),
      words: () async => true,
      notFound: (
        title: strings('legal.taxWork.working.missingTitle'),
        body: strings('legal.taxWork.working.missingBody'),
      ),
      open: (id) => TaxWorkingScreen(auth: auth, filters: filters, id: id),
      regions: (context, kept, _) => _regions(context, kept),
    );
  }

  List<Widget> _regions(BuildContext context, Json kept) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final entity = nameOf(strings, kept['legal_entity']) ?? '';
    final working = mapOf(kept['working']);
    final company = Desk(
      auth: auth,
      filters: filters,
      entity: const {},
    ).companies.where((one) => one.id == kept['company_id']).firstOrNull?.displayName;
    final moved = mapOf(kept['again']).values
        .where((again) => mapOf(again)['agrees'] != true)
        .length;
    String said(String key) => strings('legal.taxWork.working.$key');

    return [
      RecordHead(title: keptName(context, kept), lines: [said('keptSubtitle')]),
      LeadFigure(
        label: said('lead'),
        metric: resultOf(working),
        answer: [
          ProseText(
            moved == 0 ? said('agrees') : strings.plural('legal.taxWork.working.disagrees', moved),
            style: theme.textTheme.bodyMedium?.copyWith(
              color: moved == 0 ? null : PremierColors.of(context).negative,
              fontWeight: moved == 0 ? null : FontWeight.w600,
            ),
          ),
          if (kept['may_export'] == true && !auth.fromOutside) ...[
            ProseText(said('workpaperBody'), style: theme.textTheme.bodySmall),
            ActRow([_workpaper(context, said('workpaper'))]),
          ] else
            FileNeeds(kept['export_needs']),
        ],
        scope: [
          Fact(said('entity'), named(entity)),
          Fact(strings('legal.filing.books'), named(company ?? entity)),
          ProseText(keptBy(context, kept), style: theme.textTheme.bodySmall),
        ],
      ),
      WorkingBody(working: working, company: company ?? entity, rules: rowsOf(kept['rules'])),
    ];
  }

  /// Made by the server from what this reader is shown, and handed to the phone to open or keep.
  /// Making it files nothing.
  RecordAct _workpaper(BuildContext context, String label) => RecordAct(label, () async {
    final made = mapOf((await _api.makeWorkpaper(id))['data']);
    if (!context.mounted) return null;

    return shareFile(
      context,
      Desk(auth: auth, filters: filters, entity: const {}),
      '/exports/download/${Uri.parse('${made['download_url']}').pathSegments.lastOrNull}',
      'tax-workpaper-$id.${made['format']}',
    );
  });
}
