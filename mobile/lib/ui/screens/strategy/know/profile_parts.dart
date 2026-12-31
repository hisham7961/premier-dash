/// What the profile of a company says: how complete it is, each of its parts, and what changed in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/strategy_view.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import 'fact_screen.dart';
import 'know_parts.dart';
import 'know_words.dart';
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

/// How much of the profile is written, what waits for somebody, and what it is enough for.
class ProfileStanding extends StatelessWidget {
  const ProfileStanding(this.profile, {super.key, required this.desk});

  final Json profile;
  final KnowDesk desk;

  static const _ways = {
    'conflicts': '/strategy/knowledge?tab=waiting&state=conflicts',
    'facts': '/strategy/knowledge?tab=waiting&state=proposed',
    'brands': '/strategy/brands?state=proposed',
    'offers': '/strategy/brands?tab=offers&state=proposed',
    'assets': '/strategy/assets?state=proposed',
  };

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final formats = Formats(strings.locale.languageCode);
    final theme = Theme.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.standing.$key', args);
    final how = mapOf(profile['how']);
    final version = mapOrNull(profile['version']);
    final since = mapOf(profile['changes_since']);
    final books = StrategyView.booksOf(desk.subject.company).length;
    final old = listOf(how['old']).length;
    final waits = {
      for (final MapEntry(:key) in _ways.entries) key: mapOf(how['waiting'])[key],
      'version': since['count'],
    };
    final gaps = [
      for (final gap in rowsOf(how['gaps']))
        if (gap['kind'] != 'missing') gap,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          title: t('title'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              Text(
                shareText(how['percent']) ?? strings('strategy.parts.notKnown'),
                style: theme.textTheme.headlineMedium,
              ),
              ProseText(
                t('parts', {
                  'there': formats.count(shareOf(how['sections_there'])),
                  'of': formats.count(shareOf(how['sections_asked'])),
                }),
                style: theme.textTheme.bodyMedium,
              ),
              for (final line in [
                version == null
                    ? t('noVersion')
                    : t('version', {
                        'n': formats.count(shareOf(version['version'])),
                        'day': formats.date('${version['made_at']}'),
                        'name': isolated('${mapOf(version['made_by'])['name'] ?? t('nobody')}'),
                      }),
                mapOf(profile['company'])['is_planned'] == true
                    ? t('planned')
                    : books == 0
                    ? t('noBooks')
                    : strings.plural('strategy.know.standing.books', books),
                if ((shareOf(since['hidden']) ?? 0) > 0) t('hidden'),
                if (old > 0) strings.plural('strategy.know.standing.old', old),
              ])
                ProseText(line, style: theme.textTheme.bodySmall),
            ],
          ),
        ),
        RowsCard(
          title: t('waiting'),
          empty: t('nothingWaits'),
          rows: [
            for (final MapEntry(:key, value: count) in waits.entries)
              if (count is int && count > 0)
                RowTile(
                  title: strings.plural('strategy.know.standing.waits.$key', count),
                  lines: [t('why.$key')],
                  onTap: desk.tap(context, _ways[key] ?? '/strategy/knowledge?tab=version'),
                ),
          ],
        ),
        if (rowsOf(profile['doubles']) case final doubles when doubles.isNotEmpty)
          RowsCard(
            title: t('doubles'),
            rows: [
              for (final one in doubles)
                RowTile(
                  title: t('double.${one['by']}', {'number': isolated('${one['number']}')}),
                  lines: [t('doubleNote')],
                  children: [
                    for (final (index, id) in listOf(one['ids']).indexed)
                      if (desk.tap(context, '/strategy/brands?tab=offers&offer=$id')
                          case final open?)
                        LinkLine(t('doubleOpen', {'n': formats.count(index + 1)}), open),
                  ],
                ),
            ],
          ),
        if (gaps.isNotEmpty)
          SectionCard(title: strings('strategy.parts.gaps'), child: SaidLines(gaps)),
        Folded(
          title: t('readyFor'),
          flush: true,
          children: [
            for (final one in rowsOf(how['ready_for']))
              RowTile(
                title: desk.words.nameOf('purposes', one['purpose']) ?? '',
                chips: [
                  StateChip(t('ready.${one['state']}'), switch (one['state']) {
                    'ready' => Signal.positive,
                    'exploratory' => Signal.warning,
                    _ => Signal.danger,
                  }),
                ],
                lines: sentencesOf(strings, one['gaps']),
              ),
          ],
        ),
      ],
    );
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
  });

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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (all.any((one) => rowsIn(one.$1).isNotEmpty))
          RowsCard(
            title: t('title'),
            rows: [
              for (final (section, name, _) in all)
                if (rowsIn(section) case final rows when rows.isNotEmpty)
                  Folded(
                    title: name,
                    open: isShort,
                    subtitle: ProseText(
                      [
                        strings.plural('strategy.know.sections.count', rows.length),
                        for (final kind in listOf(_howOf(section)['open'])) t('open.$kind'),
                      ].join(' '),
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                    flush: true,
                    children: [
                      if (add(section, t('add')) ??
                              switch (registersOf[section]) {
                                (path: _, :final page) when _may => switch (desk.tap(
                                  context,
                                  page,
                                )) {
                                  final open? => (t('toRegister'), open),
                                  null => null,
                                },
                                _ => null,
                              }
                          case (final label, final act))
                        Align(
                          alignment: AlignmentDirectional.centerStart,
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 8),
                            child: TextButton(onPressed: act, child: Text(label)),
                          ),
                        ),
                      FewRows(most: 6, [
                        for (final one in rows)
                          if (words.of(one, section: section) case final said)
                            StatementTile(
                              title: said.title,
                              note: words.together([
                                ...said.notes,
                                countryName(strings, one['market']),
                                languageName(strings, one['language']),
                                if (one['is_public'] == true) t('isPublic'),
                              ]),
                              says: {
                                'text': said.text,
                                'standing': one['standing'],
                                'as_of': one['on'],
                                'evidence': listOf(one['evidence_ids']).isNotEmpty,
                              },
                              onEvidence: (_) => showEvidence(
                                context,
                                what: said.title,
                                load: () =>
                                    desk.repository.evidence(section, one, version: version),
                              ),
                              acts: [
                                if (_may && writtenSections.contains(section))
                                  PageAct.asking(
                                    t('change'),
                                    (context) => _find(context, section, one),
                                  ),
                              ],
                            ),
                      ]),
                    ],
                  ),
            ],
          ),
        RowsCard(
          title: t('emptyTitle'),
          empty: '',
          rows: [
            for (final (section, name, _) in all)
              if (rowsIn(section).isEmpty)
                RowTile(
                  title: name,
                  quiet: withheld.contains(section),
                  lines: [
                    withheld.contains(section)
                        ? t('withheld')
                        : _howOf(section)['may_be_none'] == true
                        ? t('mayBeNone')
                        : t('missing'),
                  ],
                  action:
                      add(section, t('add')) ??
                      switch (registersOf[section]) {
                        (path: _, :final page) => switch (desk.tap(context, page)) {
                          final open? => (t('toRegister'), open),
                          null => null,
                        },
                        _ => null,
                      },
                ),
          ],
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
                'says': now,
                'before': words.nameOf('standings', before['standing']) ?? '',
                'after': words.nameOf('standings', after['standing']) ?? '',
              }),
            ]
          : [
              t('was', {'says': was}),
              t('is', {'says': now}),
            ];
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FewRows(
          [
            for (final one in changes)
              RowTile(
                title: words
                    .of(
                      mapOrNull(one['after']) ?? mapOrNull(one['before']) ?? const {},
                      section: one['section'],
                    )
                    .title,
                chips: [
                  StateChip(
                    t('what.${one['what']}'),
                    one['what'] == 'added' ? Signal.positive : Signal.none,
                  ),
                ],
                lines: says(one),
              ),
          ],
          most: 12,
          isUnderHead: false,
        ),
        if (isHidden || changes.isEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
            child: ProseText(
              t(isHidden ? 'hidden' : 'none'),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ),
      ],
    );
  }
}
