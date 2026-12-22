/// The documents one closing rests on, who reviews and signs it, and the file for an auditor.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'compliance_pieces.dart' show StateChip;
import 'market_pieces.dart' show NothingYet, RecordRow;
import 'paper_pieces.dart';
import 'signing_pieces.dart';

class ClosingPapers extends StatelessWidget {
  const ClosingPapers({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final acts = ClosingActs(context, desk, one);
    final may = mapOf(one['may'])['work'] == true;
    String said(String key, [Json? args]) => strings('legal.closing.documents.$key', args);
    Future<void> changed(Object _) => SectionedPage.refresh(context);

    return AsyncSection<List<Json>>(
      load: () => desk.closing.documents(idOf(one['id'])),
      builder: (context, papers) => Panel(
        title: said('title'),
        rows: [
          if (papers.isEmpty) NothingYet(said('none')),
          for (final paper in papers)
            RecordRow(
              title: paper['withheld'] == true ? said('withheld') : isolated('${paper['name']}'),
              quiet: paper['withheld'] == true,
              lines: [
                if (paper['withheld'] != true) ...[
                  acts.stepName(paper['item_key']),
                  if (paper['set_aside'] == true) said('setAside'),
                  said('about', {
                    'size': isolated(formats.fileSize((paper['bytes'] as num?)?.toInt())),
                    'name': named(paper['attached_by']),
                    'date': isolated(formats.date('${paper['attached_at'] ?? ''}')),
                  }),
                ],
              ],
              children: [
                if (paper['withheld'] != true)
                  ActRow([
                    if (paper['set_aside'] != true)
                      RecordAct(
                        said('download'),
                        () => shareFile(
                          context,
                          desk,
                          desk.closing.documentFile(idOf(paper['id'])),
                          '${paper['name']}',
                        ),
                      ),
                    if (may) acts.remove(paper),
                  ], done: changed),
              ],
            ),
        ],
        foot: may ? ActRow([acts.attach], done: changed) : null,
      ),
    );
  }
}

/// Who reviews it, everything that was asked and signed on it, and the package.
class ClosingSignatures extends StatelessWidget {
  const ClosingSignatures({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final approval = mapOf(mapOf(one['readiness'])['approval']);
    final reviewer = mapOrNull(approval['reviewer']);
    final chain = rowsOf(approval['chain']);
    String said(String key, [Json? args]) => strings('legal.closing.signing.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        Panel(
          title: said('reviewer'),
          rows: [
            RecordRow(
              title: reviewer == null ? said('nobody') : named(reviewer['name']),
              quiet: reviewer == null,
              lines: [
                reviewer == null
                    ? said('nobodyNote')
                    : said('named', {
                        'name': named(reviewer['assigned_by']),
                        'date': isolated(formats.dateTime('${reviewer['assigned_at'] ?? ''}')),
                      }),
              ],
            ),
          ],
          foot: mapOf(one['may'])['work'] == true
              ? ActRow([ClosingActs(context, desk, one).nameReviewer])
              : null,
        ),
        Panel(
          title: said('chain'),
          rows: [
            if (chain.isEmpty) NothingYet(said('noChain')),
            for (final row in chain)
              SignatureRow(
                row,
                words: 'legal.closing.signing',
                name: said('${row['operation']}'.endsWith('approve') ? 'approval' : 'review'),
                stands: row['binds_current_state'] == true,
              ),
          ],
        ),
        AsyncSection<Json>(
          // What can be made, and what still matches, follow from how the period stands.
          key: ValueKey('${one['status']}/${one['source_fingerprint']}/${chain.length}'),
          title: strings('legal.closing.packages.title'),
          load: () => desk.closing.packages(idOf(one['id'])),
          builder: (context, answer) => _Packages(answer, desk: desk, one: one),
        ),
      ],
    );
  }
}

/// The file a closing is handed to an auditor in, and every one made so far.
class _Packages extends StatelessWidget {
  const _Packages(this.answer, {required this.desk, required this.one});

  final Json answer;
  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final kinds = rowsOf(answer['may_be_made']);
    final made = rowsOf(answer['packages']);
    String said(String key, [Json? args]) => strings('legal.closing.packages.$key', args);
    String label(Json row) => inLanguage(strings, row['label'], row['label_ar']) ?? '';

    // A close of a month is no annual report, and nobody has to be told that.
    final not = [
      for (final kind in kinds)
        if (listOf(kind['problems']).isNotEmpty && !listOf(kind['problems']).contains('not_a_year'))
          said('not', {
            'what': label(kind),
            'why': [
              for (final why in rowsOf(kind['details'])) ?inLanguage(strings, why['en'], why['ar']),
            ].join(' '),
          }),
    ];
    final ready = [
      for (final kind in kinds)
        if (listOf(kind['problems']).isEmpty)
          RecordAct(
            said('make.${kind['kind']}'),
            () => desk.closing.makePackage(idOf(one['id']), '${kind['kind']}'),
          ),
    ];

    return Panel(
      title: said('title'),
      note: said('note'),
      rows: [
        if (made.isEmpty) NothingYet(said('none')),
        for (final row in made) _package(context, strings, row, label(row)),
      ],
      foot: not.isEmpty && ready.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                for (final words in not) ProseText(words, style: small),
                if (ready.isNotEmpty) ActRow(ready, done: (_) => SectionedPage.refresh(context)),
              ],
            ),
    );
  }

  Widget _package(BuildContext context, Strings strings, Json row, String label) {
    final formats = formatsOf(context);
    final stands = row['stands'] == true;
    String said(String key, [Json? args]) => strings('legal.closing.packages.$key', args);

    return RecordRow(
      title: label,
      end: StateChip(
        said(stands ? 'stands' : 'overtaken'),
        stands ? Signal.positive : Signal.warning,
      ),
      lines: [
        said('made', {
          'name': named(row['made_by']),
          'date': isolated(formats.dateTime('${row['made_at'] ?? ''}')),
          'language': said('inLanguage.${row['language']}'),
          'size': isolated(formats.fileSize((row['bytes'] as num?)?.toInt())),
        }),
        inLanguage(strings, row['overtaken_because'], row['overtaken_because_ar']),
        if (stands && row['made_from_approved_figures'] != true) said('unapproved'),
        if (row['kept'] != true) said('gone'),
        if (row['withheld'] == true) said('withheld'),
      ],
      children: [
        if (row['download_url'] != null)
          ActRow([
            RecordAct(
              said('download'),
              () => shareFile(
                context,
                desk,
                desk.closing.packageFile(idOf(row['id'])),
                '${row['kind']}.zip',
              ),
            ),
          ]),
      ],
    );
  }
}
