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
import '../../kit/kit.dart';
import '../../widgets/file_needs.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'tax_pieces.dart' show sentenceOf;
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
      hasSides: true,
      open: (id) => TaxWorkingScreen(auth: auth, filters: filters, id: id),
      regions: (context, kept, _) => _regions(context, kept),
    );
  }

  List<Widget> _regions(BuildContext context, Json kept) {
    final strings = Strings.of(context);
    final entity = nameOf(strings, kept['legal_entity']) ?? '';
    final working = mapOf(kept['working']);
    final company = Desk(
      auth: auth,
      filters: filters,
      entity: const {},
    ).companies.where((one) => one.id == kept['company_id']).firstOrNull?.displayName;
    final again = mapOf(kept['again']);
    final moved = {
      for (final MapEntry(:key, :value) in again.entries)
        if (mapOf(value)['agrees'] != true) key,
    };
    final mayExport = kept['may_export'] == true && !auth.fromOutside;
    final rules = rowsOf(kept['rules']);
    String said(String key) => strings('legal.taxWork.working.$key');

    return [
      ...gripped(
        context,
        above: (grip) => _lead(context, kept, working, grip, isSame: moved.isEmpty && mayExport),
        // What no longer comes out the same goes before the paper that would carry it.
        below: moved.isNotEmpty
            ? (grip) =>
                  _Moved(working, moved, grip: grip, needs: mayExport ? null : kept['export_needs'])
            : mayExport
            ? _paper
            : (grip) => _Same(grip: grip, needs: kept['export_needs']),
      ),
      if (moved.isNotEmpty && mayExport) _paper(null),
      ...workingParts(context, working),
      if (rules.isNotEmpty) Aside(RulesBehind(rules)),
      Aside(
        Tile(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Pairs([
                (said('entity'), named(entity)),
                (strings('legal.filing.books'), named(company ?? entity)),
              ]),
              SmallWords([keptBy(context, kept), said('keptSubtitle')]),
            ],
          ),
        ),
      ),
    ];
  }

  /// What it was kept with, over the way there.
  Widget _lead(BuildContext context, Json kept, Json working, Cuts? grip, {required bool isSame}) {
    final strings = Strings.of(context);
    final none = working['refused'] ?? working['not_applicable'];
    String said(String key) => strings('legal.taxWork.working.$key');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              strings('legal.taxWork.kind.${kept['kind']}'),
              about: together(strings, [
                isolated(formatsOf(context).range('${kept['from']}', '${kept['to']}') ?? ''),
                if (nameOf(strings, kept['place']) case final place?) isolated(place),
              ]),
            ),
            if (none == null)
              WorkingAnswer(working)
            else
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  LeadWord(said(working['refused'] == null ? 'notApplicable' : 'refused')),
                  ProseText(sentenceOf(strings, none) ?? '', style: context.type.bodyMedium),
                ],
              ),
            AboveGrip(grip, child: isSame ? SmallWords([said('agrees')]) : null),
          ],
        ),
      ),
    );
  }

  /// A file for whoever prepares the return, with what it is for.
  Widget _paper(Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String said(String key) => strings('legal.taxWork.working.$key');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(said('workpaper'))),
            ProseText(said('workpaperBody'), style: context.type.bodyMedium),
            ActRow([_workpaper(context, said('workpaper'))], fill: true),
          ],
        );
      },
    ),
  );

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
  }, primary: true);
}

/// Done again it does not come to the same: how many figures moved, and which.
class _Moved extends StatelessWidget {
  const _Moved(this.working, this.moved, {required this.grip, required this.needs});

  final Json working;
  final Set<String> moved;
  final Cuts? grip;

  /// Why this reader can take no file of it, where that is so.
  final Object? needs;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.coral,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.books.complete.differs'))),
            Text(
              strings.plural('legal.taxWork.working.disagrees', moved.length),
              style: context.type.bodyLarge,
            ),
            SmallWords([
              for (final line in rowsOf(working['lines']))
                if (moved.contains(line['key']))
                  inLanguage(strings, line['label'], line['label_ar']),
            ]),
            FileNeeds(needs),
          ],
        );
      },
    ),
  );
}

/// It still comes to the same, for a reader who can take no file of it.
class _Same extends StatelessWidget {
  const _Same({required this.grip, required this.needs});

  final Cuts? grip;
  final Object? needs;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.teal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(Strings.of(context)('legal.books.complete.agrees'))),
          Text(Strings.of(context)('legal.taxWork.working.agrees'), style: context.type.bodyLarge),
          FileNeeds(needs),
        ],
      ),
    ),
  );
}
