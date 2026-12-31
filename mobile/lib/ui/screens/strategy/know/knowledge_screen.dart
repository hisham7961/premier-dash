/// What the center knows about a company: the profile, what waits to be confirmed, and its versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/words.dart';
import 'brands_drawn.dart' show leading;
import 'fact_screen.dart';
import 'know_parts.dart';
import 'known_drawn.dart';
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

class _Known extends StatefulWidget {
  const _Known(this.desk);

  final KnowDesk desk;

  @override
  State<_Known> createState() => _KnownState();
}

/// Which part of the profile is looked at, and the way from the drawing to its words.
mixin _Reads<T extends StatefulWidget> on State<T> {
  String? part;
  String? open;
  final keys = <String, GlobalKey>{};

  GlobalKey keyOf(String section) => keys.putIfAbsent(section, GlobalKey.new);

  void choose(String section) => setState(() => part = section);

  void read(String section) {
    keyOf(section);
    setState(() => open = section);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (keys[section]?.currentContext case final there?) {
        Scrollable.ensureVisible(
          there,
          alignment: 0.1,
          duration: MediaQuery.disableAnimationsOf(there) ? Duration.zero : Time.slow,
        );
      }
    });
  }
}

class _KnownState extends State<_Known> with _Reads {
  /// Where each of what waits is answered, the heaviest first.
  static const _ways = {
    'conflicts': '/strategy/knowledge?tab=waiting&state=conflicts',
    'facts': '/strategy/knowledge?tab=waiting&state=proposed',
    'brands': '/strategy/brands?state=proposed',
    'offers': '/strategy/brands?tab=offers&state=proposed',
    'assets': '/strategy/assets?state=proposed',
    'version': '/strategy/knowledge?tab=version',
  };

  @override
  Widget build(BuildContext context) {
    final desk = widget.desk;

    return AsyncSection<Json>(
      key: const ValueKey('known'),
      load: desk.repository.profile,
      rows: 8,
      panel: true,
      shape: const LeadShape(),
      builder: (context, profile) {
        final waiting = mapOf(mapOf(profile['how'])['waiting']);
        final waits = [
          for (final MapEntry(:key, value: way) in _ways.entries)
            if (key == 'version' ? mapOf(profile['changes_since'])['count'] : waiting[key]
                case final int count when count > 0)
              (key, count, way),
        ];

        return PartsBelow(spacing: Space.two, [
          leading(
            context,
            (grip) => KnownLead(
              profile,
              desk: desk,
              chosen: part,
              onChoose: choose,
              onRead: read,
              grip: grip,
            ),
            waits.isEmpty ? null : (grip) => KnownWaits(waits, desk: desk, grip: grip),
          ),
          SectionStatements(
            desk: desk,
            sections: mapOf(profile['sections']),
            withheld: listOf(profile['withheld']),
            how: rowsOf(mapOf(profile['how'])['sections']),
            open: open,
            keys: {for (final one in desk.words.optionsOf('sections')) one.$1: keyOf(one.$1)},
            foot: desk.words.mayWrite
                ? PartsBelow([
                    ActBar(
                      firm: false,
                      others: [
                        PageAct.asking(
                          desk.strings('strategy.know.knowledge.add'),
                          (context) => addStatement(context, desk),
                        ),
                      ],
                    ),
                    const EnteredOnTheWeb(),
                  ])
                : null,
          ),
          KnownFor(profile, desk: desk),
        ]);
      },
    );
  }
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
      spacing: Space.two,
      children: [
        AsyncSection<Json>(
          load: desk.repository.draft,
          rows: 4,
          panel: true,
          shape: const LeadShape(),
          builder: (context, draft) {
            final count = rowsOf(draft['changes']).length;

            return leading(
              context,
              (grip) => Tile(
                rank: Rank.lead,
                grip: grip,
                title: t('next'),
                child: Builder(
                  builder: (context) => PartsBelow([
                    DifferenceRows(
                      words: desk.words,
                      changes: rowsOf(draft['changes']),
                      hidden: draft['hidden'],
                    ),
                    if ((shareOf(draft['hidden']) ?? 0) > 0 && desk.words.mayWrite)
                      ProseText(t('somebodyElse')),
                    AboveGrip(grip, child: ProseText(t('nextNote'), style: context.type.bodySmall)),
                  ]),
                ),
              ),
              draft['may_make'] != true
                  ? null
                  : (grip) => Tile(
                      rank: Rank.signal,
                      grip: grip,
                      child: Builder(
                        builder: (context) => PartsBelow([
                          BesideGrip(
                            grip,
                            child: Text(
                              strings('strategy.know.standing.waiting'),
                              style: context.type.titleSmall,
                            ),
                          ),
                          ProseText(
                            strings.plural('strategy.know.standing.waits.version', count),
                            style: context.type.titleLarge,
                          ),
                          ActBar(
                            first: PageAct.asking(t('make'), (context) => _make(context, draft)),
                          ),
                        ]),
                      ),
                    ),
            );
          },
        ),
        CenterList(
          title: t('all'),
          ask: (_, page) => desk.repository.versions(page),
          none: (_, {required isNarrowed}) => t('none'),
          row: (one) => Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.four),
            child: EntryRow(
              name: t('number', {'n': formats.count(shareOf(one['version']))}),
              about: desk.words.byAndAt(one['made_by'], one['made_at']),
              under: one['note'] as String?,
              goesOn: true,
              onTap: () => desk.open(
                context,
                VersionScreen(auth: desk.auth, filters: desk.filters, number: idOf(one['version'])),
              ),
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

class _VersionScreenState extends State<VersionScreen> with _Reads {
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
          builder: (context, one) => PartsBelow(spacing: Space.two, [
            Tile(
              rank: Rank.lead,
              title: desk.strings('strategy.know.versions.all'),
              child: Builder(
                builder: (context) => PartsBelow(spacing: Space.three, [
                  PartsBelow(spacing: Space.one, [
                    Text(number(one['version']), style: context.type.headlineMedium),
                    if (one['note'] case final String note)
                      ProseText(note, style: context.type.titleSmall),
                    if (desk.words.byAndAt(one['made_by'], one['made_at']) case final made?)
                      ProseText(made, style: context.type.bodySmall),
                  ]),
                  PartsDrawn(
                    words: desk.words,
                    sections: mapOf(one['sections']),
                    withheld: listOf(one['withheld']),
                    chosen: part,
                    onChoose: choose,
                    onRead: read,
                  ),
                ]),
              ),
            ),
            if (one['against'] != null)
              Tile(
                title: t('against', {'n': formats.count(shareOf(one['against']))}),
                child: PartsBelow([
                  if (before.length > 1)
                    ChoiceField(
                      label: t('compareWith'),
                      value: '${one['against']}',
                      choices: before,
                      required: true,
                      onChanged: (chosen) => setState(() => _against = chosen),
                    ),
                  DifferenceRows(
                    words: desk.words,
                    changes: rowsOf(one['changes']),
                    hidden: one['hidden'],
                  ),
                ]),
              ),
            SectionStatements(
              desk: desk,
              sections: mapOf(one['sections']),
              withheld: listOf(one['withheld']),
              version: idOf(one['version']),
              open: open,
              keys: {for (final one in desk.words.optionsOf('sections')) one.$1: keyOf(one.$1)},
            ),
          ]),
        ),
      ];
    },
  );
}
