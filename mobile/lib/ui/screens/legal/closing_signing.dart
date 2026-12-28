/// The documents one closing rests on, who takes which part of it, what was signed, and the file for an
/// auditor.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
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
                  if (paper['awaits_a_scan'] == true) said('waits'),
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
                    if (paper['set_aside'] != true && paper['awaits_a_scan'] != true)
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

/// Who takes which part, everything that was asked and signed on it, and the package.
class ClosingSignatures extends StatelessWidget {
  const ClosingSignatures({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final chain = chainOf(mapOf(one['readiness']));
    final acts = ClosingActs(context, desk, one);
    String said(String key) => strings('legal.closing.signing.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _Shares(one, acts: acts),
        Panel(
          title: said('chain'),
          rows: [
            if (chain.isEmpty) NothingYet(said('noChain')),
            for (final row in chain)
              SignatureRow(
                row,
                words: 'legal.closing.signing',
                name: inLanguage(strings, row['label'], row['label_ar']) ?? '${row['operation']}',
                stands: coversTheFigures(row) ? row['binds_current_state'] == true : null,
                acts: [if (acts.mayTakeBack(row)) acts.takeBack(idOf(row['id']), row['about'])],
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

/// Who prepares, reviews and approves one period: who did it, who could, and why this reader may not.
///
/// A name here is an answer to "whom do I ask", so the parts still to come name everybody who could
/// take them, and one that nobody is left for says that instead.
class _Shares extends StatelessWidget {
  const _Shares(this.one, {required this.acts});

  final Json one;
  final ClosingActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Panel(
      title: strings('legal.closing.parts.title'),
      note: strings('legal.closing.parts.note'),
      rows: [for (final part in rowsOf(one['steps'])) _share(context, strings, part)],
    );
  }

  Widget _share(BuildContext context, Strings strings, Json part) {
    String said(String key, [Json? args]) => strings('legal.closing.parts.$key', args);
    final step = '${part['step']}';
    final state = '${part['state']}';
    final done = state == 'done';
    final by = [for (final who in rowsOf(part['done_by'])) who['name']];

    return RecordRow(
      title: said(step),
      end: StateChip(said('state.$state'), switch (state) {
        'done' => Signal.positive,
        'now' => Signal.info,
        _ => Signal.none,
      }),
      lines: [
        if (by.isNotEmpty)
          said(step == 'approve' && !done ? 'first' : 'done.$step', {'names': someOf(strings, by)}),
        if (!done) ...[
          if (((part['takes'] as num?) ?? 1) > 1 && by.isEmpty) said('takesTwo'),
          _whoIsLeft(context, strings, part),
          _kept(strings, part),
        ],
      ],
      children: [
        if (step == 'review' && !done && mapOf(one['may'])['work'] == true)
          ActRow([acts.nameReviewer]),
      ],
    );
  }

  String _whoIsLeft(BuildContext context, Strings strings, Json part) {
    String said(String key, [Json? args]) => strings('legal.closing.parts.$key', args);
    final reviewer = mapOrNull(mapOf(mapOf(one['readiness'])['approval'])['reviewer']);
    final could = listOf(part['could']);

    if (part['step'] == 'review' && reviewer != null) {
      return said('named', {
        'name': named(reviewer['name']),
        'by': named(reviewer['assigned_by']),
        'date': isolated(formatsOf(context).date('${reviewer['assigned_at'] ?? ''}')),
      });
    }

    return could.isEmpty ? said('nobody') : said('could', {'names': someOf(strings, could)});
  }

  /// What keeps this reader from it. That they have another part in the period is told beforehand; that
  /// they lack the permission only once it is somebody's turn.
  String? _kept(Strings strings, Json part) {
    final why = mapOrNull(part['why_not']);
    final told = part['state'] == 'now' || '${why?['code']}'.startsWith('you_');

    return why == null || !told ? null : inLanguage(strings, why['en'], why['ar']);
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
    // Which version of the period its figures are, once there has been more than one.
    String name(Json row) => row['version'] == null || ((one['version'] as num?) ?? 1) <= 1
        ? label(row)
        : said('ofVersion', {
            'what': label(row),
            'n': isolated(formatsOf(context).count(row['version'] as num)),
          });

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
        for (final row in made) _package(context, strings, row, name(row)),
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
        if (row['withheld'] == true)
          [said('withheld'), ?saidOf(strings, row['withheld_because'])].join('. '),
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
