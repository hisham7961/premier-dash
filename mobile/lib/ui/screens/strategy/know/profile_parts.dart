/// What the profile of a company says: how complete it is, each of its parts, and what changed in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/words.dart';
import 'fact_screen.dart';
import 'know_parts.dart';
import 'know_words.dart';
import 'known_drawn.dart';
import 'statement_form.dart';

/// The papers a statement can rest on. It can be written without one, so a list that is closed to its writer
/// or did not come stands in the way of nothing.
Future<List<Json>> papersFor(KnowDesk desk) async {
  try {
    return await desk.repository.papers();
  } on ApiException {
    return const [];
  }
}

/// Asks for a statement about the company, keeps it, and reads the page again.
Future<void> addStatement(BuildContext context, KnowDesk desk, {String? section}) async {
  final papers = await papersFor(desk);
  if (!context.mounted) return;
  final said = await askStatement(
    context,
    StatementForm(desk.words, section: section, papers: papers),
    send: desk.repository.say,
  );
  if (said != null && context.mounted) {
    await settledOn(context, desk.strings('strategy.know.form.added'));
  }
}

/// The parts of a profile or of a version, and those with nothing in them. Where they say much, a part
/// is opened by whoever wants to read it.
class SectionStatements extends StatelessWidget {
  const SectionStatements({
    super.key,
    required this.desk,
    required this.sections,
    required this.withheld,
    this.how,
    this.version,
    this.open,
    this.keys = const {},
    this.foot,
  });

  /// The part that was chosen in the drawing stands open; where each of them stands, for the way to it.
  final String? open;
  final Map<String, GlobalKey> keys;
  final Widget? foot;

  final KnowDesk desk;

  /// `{section: [statement]}`.
  final Json sections;
  final List<Object?> withheld;

  /// `[{section, open, may_be_none}]`. Null for a version, of which it is not told.
  final List<Json>? how;

  /// The version it is of. Null for what holds now, which is what can be changed.
  final int? version;

  bool get _may => version == null && desk.words.mayWrite;

  Json _howOf(String section) => {
    for (final one in how ?? const <Json>[])
      if (one['section'] == section) ...one,
  };

  Future<void> _find(BuildContext context, String section, Json statement) async {
    final Json answer;
    try {
      answer = await desk.repository.list('facts', {'state': 'confirmed', 'section': section}, 1);
    } on ApiException {
      if (context.mounted) sayDone(context, desk.strings('strategy.know.knowledge.notFound'));

      return;
    }
    if (!context.mounted) return;
    final found = rowsOf(answer['data'])
        .where((one) => one['key'] == statement['key'] && one['market'] == statement['market'])
        .firstOrNull;
    if (found == null) {
      sayDone(context, desk.strings('strategy.know.knowledge.notThereNow'));
    } else {
      await desk.open(
        context,
        FactScreen(auth: desk.auth, filters: desk.filters, id: idOf(found['id'])),
      );
    }
  }

  /// By whose word it stands, of which day, and whether it may be used outside.
  String _standsBy(Json one) {
    final strings = desk.strings;

    return desk.words.together([
      amidLine(strings('strategy.parts.standing.${one['standing'] ?? 'unknown'}')),
      if (one['on'] case final String day)
        amidLine(
          strings('strategy.parts.fresh.asOf', {
            'day': Formats(strings.locale.languageCode).dayInList(day),
          }),
        ),
      if (one['is_public'] == true) amidLine(strings('strategy.know.sections.isPublic')),
    ]);
  }

  /// What it is about and what it says; what is known of it besides, what it rests on and the way to change it open
  /// under it.
  Widget _statement(BuildContext context, String section, Json one, {String? usual}) {
    final (strings, words) = (desk.strings, desk.words);
    final said = words.of(one, section: section);
    final standsBy = _standsBy(one);
    final says = said.text ?? strings('strategy.parts.notKnown');
    // Where its name is that of the part it lies in, what it says is its name.
    final isNamed = said.title != words.nameOf('sections', section);
    final name = isNamed ? isolated(said.title) : says;
    final about = [if (isNamed) says, if (standsBy != usual) atStart(standsBy)].join('\n');
    final notes = words.together([
      ...said.notes,
      countryName(strings, one['market']),
      languageName(strings, one['language']),
    ]);
    final hasEvidence = listOf(one['evidence_ids']).isNotEmpty;
    final mayChange = _may && writtenSections.contains(section);
    if (notes.isEmpty && !hasEvidence && !mayChange) {
      return EntryRow(name: name, about: about.isEmpty ? null : about);
    }

    return FoldRow(
      name: name,
      about: about.isEmpty ? null : about,
      within: (context) => PartsBelow(spacing: Space.one, [
        if (notes.isNotEmpty) ListNote(notes),
        if (hasEvidence)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(
              strings('strategy.parts.evidence.open'),
              onPressed: () => showEvidence(
                context,
                what: said.title,
                load: () => desk.repository.evidence(section, one, version: version),
              ),
            ),
          ),
        if (mayChange)
          ActBar(
            firm: false,
            first: PageAct.asking(
              strings('strategy.know.sections.change'),
              (context) => _find(context, section, one),
            ),
          ),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final words = desk.words;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.sections.$key', args);
    final all = words.optionsOf('sections');
    List<Json> rowsIn(String section) => rowsOf(sections[section]);
    // So few statements that they can be read as they stand.
    final isShort = [for (final one in all) ...rowsIn(one.$1)].length <= 12;
    (String, VoidCallback)? add(String section, String name) =>
        _may && writtenSections.contains(section) && !withheld.contains(section)
        ? (name, () => addStatement(context, desk, section: section))
        : null;

    (String, VoidCallback)? leadOf(String section) =>
        add(section, t('add')) ??
        switch (registersOf[section]) {
          (path: _, :final page) when version == null => switch (desk.tap(context, page)) {
            final open? => (t('toRegister'), open),
            null => null,
          },
          _ => null,
        };
    String saysOf(String section) => withheld.contains(section)
        ? 'withheld'
        : _howOf(section)['may_be_none'] == true
        ? 'mayBeNone'
        : 'missing';

    Widget? lead(String section) {
      final act = leadOf(section);

      return act == null
          ? null
          : Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(act.$1, onPressed: act.$2),
            );
    }

    Widget written(String section, String name, List<Json> rows) {
      final open = listOf(_howOf(section)['open']);
      final usual = usualOf([for (final one in rows) _standsBy(one)]);

      return FoldRow(
        key: ValueKey((section, this.open == section)),
        name: name,
        figureText: formatsOf(context).count(rows.length),
        about: open.isEmpty ? null : [for (final kind in open) t('open.$kind')].join(' '),
        isOpen: isShort || this.open == section,
        within: (context) => PartsBelow([
          // By whose word most of them stand is said once, and a row says it only where it is another.
          if (usual != null) ListNote(atStart(usual)),
          FewRows(most: 6, isUnderHead: false, [
            for (final one in rows) _statement(context, section, one, usual: usual),
          ]),
          ?lead(section),
        ]),
      );
    }

    final bare = [
      for (final one in all)
        if (rowsIn(one.$1).isEmpty) one,
    ];
    final isLacking = bare.any(
      (one) => !withheld.contains(one.$1) && _howOf(one.$1)['may_be_none'] != true,
    );

    final missing = bare.where((one) => saysOf(one.$1) == 'missing').length;

    return RowPanel(
      title: t('title'),
      foot: foot,
      children: [
        for (final (section, name, _) in all)
          if (rowsIn(section) case final rows when rows.isNotEmpty)
            KeyedSubtree(key: keys[section], child: written(section, name, rows)),
        if (bare.isNotEmpty)
          FoldRow(
            key: ValueKey(('bare', bare.any((one) => one.$1 == open))),
            name: t('emptyTitle'),
            figureText: formatsOf(context).count(bare.length),
            // What is still to be written stands open; what a company may well have none of does not.
            isOpen: isLacking && _may || bare.any((one) => one.$1 == open),
            within: (context) => PartsBelow([
              // What nearly all of them say is said once, and what can be done about one is done on its row.
              if (missing > 1) ListNote(t('missing')),
              for (final (section, name, _) in bare)
                KeyedSubtree(
                  key: keys[section],
                  child: switch (leadOf(section)) {
                    final act => EntryRow(
                      name: name,
                      about: switch (saysOf(section)) {
                        'missing' when missing > 1 => null,
                        final says => t(says),
                      },
                      figure: act == null ? null : Text(act.$1, style: context.type.bodySmall),
                      goesOn: act != null,
                      onTap: act?.$2,
                    ),
                  },
                ),
            ]),
          ),
      ],
    );
  }
}

/// What is otherwise than before: what was said, and what is said now.
class DifferenceRows extends StatelessWidget {
  const DifferenceRows({
    super.key,
    required this.words,
    required this.changes,
    required this.hidden,
  });

  final KnowWords words;

  /// `[{section, what, key, before, after}]`.
  final List<Json> changes;

  /// How many of them this reader may not see.
  final Object? hidden;

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.changes.$key', args);
    final isHidden = (shareOf(hidden) ?? 0) > 0;

    List<String> says(Json one) {
      final (before, after) = (mapOrNull(one['before']), mapOrNull(one['after']));
      String line(Json statement) => words.line(statement, section: one['section']);
      if (one['what'] != 'changed' || before == null || after == null) {
        return [line(after ?? before ?? const {})];
      }
      final (was, now) = (line(before), line(after));

      // The same words can stand on something else now: a paper instead of somebody's word.
      return was == now
          ? [
              t('restsOtherwise', {
                // The sentence goes on behind them, so a stop of their own is left to it.
                'says': now.replaceFirst(RegExp(r'[.](?=\u2069*$)'), ''),
                'before': words.nameOf('standings', before['standing']) ?? '',
                'after': amidLine(words.nameOf('standings', after['standing'])),
              }),
            ]
          : [
              t('was', {'says': was}),
              t('is', {'says': now}),
            ];
    }

    return PartsBelow([
      FewRows(most: 12, isUnderHead: false, [
        for (final one in changes)
          Builder(
            builder: (context) {
              final lines = says(one);

              return Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.three,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(top: Space.one),
                      // Whole where it is new, an outline where it is gone.
                      child: Stone(
                        wordOf(
                          mapOf(mapOrNull(one['after']) ?? mapOrNull(one['before']))['standing'],
                        ),
                        isSettled: one['what'] != 'removed',
                      ),
                    ),
                    Expanded(
                      child: PartsBelow(spacing: Space.one, [
                        NameAndFigure(
                          least: 80,
                          way: Directionality.of(context),
                          children: [
                            ProseText(
                              words
                                  .of(
                                    mapOrNull(one['after']) ?? mapOrNull(one['before']) ?? const {},
                                    section: one['section'],
                                  )
                                  .title,
                              style: context.type.titleSmall,
                            ),
                            Text(t('what.${one['what']}'), style: context.type.bodySmall),
                          ],
                        ),
                        for (final (at, line) in lines.indexed)
                          ProseText(
                            line,
                            style: at == lines.length - 1
                                ? context.type.bodyMedium
                                : context.type.bodySmall,
                          ),
                      ]),
                    ),
                  ],
                ),
              );
            },
          ),
      ]),
      if (isHidden || changes.isEmpty)
        ProseText(t(isHidden ? 'hidden' : 'none'), style: context.type.bodyMedium),
    ]);
  }
}
