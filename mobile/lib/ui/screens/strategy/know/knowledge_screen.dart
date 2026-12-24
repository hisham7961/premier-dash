/// What the center knows about a company: the profile, what waits to be confirmed, and its versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import 'fact_screen.dart';
import 'know_parts.dart';
import 'profile_parts.dart';

class KnowledgeScreen extends StatefulWidget {
  const KnowledgeScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<KnowledgeScreen> createState() => _KnowledgeScreenState();
}

class _KnowledgeScreenState extends State<KnowledgeScreen> {
  static const _tabs = ['known', 'waiting', 'version'];

  late String _tab = switch (widget.at['tab']) {
    final named? when _tabs.contains(named) => named,
    _ => widget.at['state'] == null ? 'known' : 'waiting',
  };

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.knowledge',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) => [
      CenterTabs(
        tabs: [for (final tab in _tabs) (tab, desk.strings('strategy.know.knowledge.tabs.$tab'))],
        value: _tab,
        onChanged: (tab) => setState(() => _tab = tab),
      ),
      ...switch (_tab) {
        'waiting' => [FactList(desk: desk, start: widget.at)],
        'version' => [ProfileVersions(desk)],
        _ => [_Known(desk)],
      },
    ],
  );
}

class _Known extends StatelessWidget {
  const _Known(this.desk);

  final KnowDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: const ValueKey('known'),
    load: desk.repository.profile,
    rows: 8,
    panel: true,
    builder: (context, profile) {
      final strings = desk.strings;
      String t(String key) => strings('strategy.know.knowledge.$key');
      final hasChanges = (shareOf(mapOf(profile['changes_since'])['count']) ?? 0) > 0;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          ProfileStanding(profile, desk: desk),
          if (profile['version'] == null)
            SectionCard(
              title: t('firstTitle'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 8,
                children: [
                  ProseText(t(hasChanges ? 'firstReady' : 'firstEmpty')),
                  if (desk.tap(context, '/strategy/onboarding') case final open?)
                    LinkLine(t('toOnboarding'), open),
                  if (hasChanges)
                    if (desk.tap(context, '/strategy/knowledge?tab=version') case final open?)
                      LinkLine(t('toDraft'), open),
                ],
              ),
            ),
          if (desk.words.mayWrite)
            ActBar(
              firm: false,
              others: [PageAct.asking(t('add'), (context) => addStatement(context, desk))],
            ),
          SectionStatements(
            desk: desk,
            sections: mapOf(profile['sections']),
            withheld: listOf(profile['withheld']),
            how: rowsOf(mapOf(profile['how'])['sections']),
          ),
          if (desk.words.mayWrite) const EnteredOnTheWeb(),
        ],
      );
    },
  );
}

/// What the next version would change, and those that were made.
class ProfileVersions extends StatelessWidget {
  const ProfileVersions(this.desk, {super.key});

  final KnowDesk desk;

  Future<void> _make(BuildContext context, Json draft) async {
    String t(String key) => desk.strings('strategy.know.versions.$key');
    final made = await showSheet<bool>(
      context,
      FormSheet(
        title: t('makeTitle'),
        body: t('makeBody'),
        action: t('make'),
        asks: (_) => [FormAsk.words('note', t('note'), hint: t('noteHint'), lines: 3)],
        send: (answers) async {
          final note = '${answers['note'] ?? ''}'.trim();
          await desk.repository.makeVersion(draft['seal'], note: note.isEmpty ? null : note);

          return true;
        },
      ),
    );
    if (!context.mounted) return;
    // What waits can have changed while the question stood open, so it is read again either way.
    if (made == true) {
      await settledOn(context, t('made'));
    } else {
      await SectionedPage.refresh(context);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.versions.$key', args);

    return Column(
      key: const ValueKey('versions'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        AsyncSection<Json>(
          load: desk.repository.draft,
          rows: 4,
          builder: (context, draft) => RowsCard(
            title: t('next'),
            note: t('nextNote'),
            head: [
              DifferenceRows(
                words: desk.words,
                changes: rowsOf(draft['changes']),
                hidden: draft['hidden'],
              ),
              if ((shareOf(draft['hidden']) ?? 0) > 0 && desk.words.mayWrite)
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  child: ProseText(t('somebodyElse')),
                ),
            ],
            foot: [
              if (draft['may_make'] == true)
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
                  child: ActBar(
                    first: PageAct.asking(t('make'), (context) => _make(context, draft)),
                  ),
                ),
            ],
          ),
        ),
        CenterList(
          title: t('all'),
          ask: (_, page) => desk.repository.versions(page),
          none: (_, {required isNarrowed}) => t('none'),
          row: (one) => RowTile(
            title: t('number', {'n': formats.count(shareOf(one['version']))}),
            lines: [desk.words.byAndAt(one['made_by'], one['made_at']), one['note'] as String?],
            onTap: () => desk.open(
              context,
              VersionScreen(auth: desk.auth, filters: desk.filters, number: idOf(one['version'])),
            ),
          ),
        ),
      ],
    );
  }
}

/// A version as it was made, and what it changed against another.
class VersionScreen extends StatefulWidget {
  const VersionScreen({super.key, required this.auth, required this.filters, required this.number});

  final AuthController auth;
  final FiltersController filters;
  final int number;

  @override
  State<VersionScreen> createState() => _VersionScreenState();
}

class _VersionScreenState extends State<VersionScreen> {
  String? _against;

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.knowledge',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) {
      final formats = formatsOf(context);
      String t(String key, [Map<String, Object?>? args]) =>
          desk.strings('strategy.know.versions.$key', args);
      String number(Object? n) => t('number', {'n': formats.count(shareOf(n))});
      final before = [
        for (var n = widget.number - 1; n > 0 && n >= widget.number - 50; n--)
          ('$n', number(n), null as String?),
      ];

      return [
        RecordSection(
          key: ValueKey(_against),
          load: () => desk.repository.version(
            widget.number,
            against: _against == null ? null : int.parse(_against!),
          ),
          builder: (context, one) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              PageHead(
                title: number(one['version']),
                lines: [desk.words.byAndAt(one['made_by'], one['made_at']), one['note'] as String?],
              ),
              if (one['against'] != null)
                RowsCard(
                  title: t('against', {'n': formats.count(shareOf(one['against']))}),
                  head: [
                    if (before.length > 1)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                        child: ChoiceField(
                          label: t('compareWith'),
                          value: '${one['against']}',
                          choices: before,
                          required: true,
                          onChanged: (chosen) => setState(() => _against = chosen),
                        ),
                      ),
                    DifferenceRows(
                      words: desk.words,
                      changes: rowsOf(one['changes']),
                      hidden: one['hidden'],
                    ),
                  ],
                ),
              SectionStatements(
                desk: desk,
                sections: mapOf(one['sections']),
                withheld: listOf(one['withheld']),
                version: idOf(one['version']),
              ),
            ],
          ),
        ),
      ];
    },
  );
}
