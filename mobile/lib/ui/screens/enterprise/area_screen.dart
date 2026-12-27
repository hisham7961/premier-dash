/// One of the nine areas of the center. The server says whether it is open to this reader and what stands in
/// it; while nothing does, the page says why and where the first step is. The tower shows the other areas and
/// the companies as well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal, together;
import '../../../models/json.dart';
import '../../../models/papers.dart' show inLanguage;
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../../../data/enterprise/views_repository.dart';
import '../../../models/enterprise_view.dart';
import '../legal/compliance_pieces.dart';
import 'enterprise_links.dart';
import 'enterprise_modules.dart';
import 'enterprise_page.dart';
import 'views/view_filters.dart';
import 'views/view_page.dart';
import 'views/view_question.dart';

/// A number of the answer, and none where it says none.
int countOf(Object? said) => said is num ? said.toInt() : 0;

class AreaScreen extends StatefulWidget {
  const AreaScreen(
    this.area, {
    super.key,
    required this.auth,
    required this.filters,
    this.said = const {},
  });

  /// One of [enterpriseAreas].
  final String area;
  final AuthController auth;
  final FiltersController filters;

  /// What the link says that led here: a page of the area, and what it is narrowed to.
  final Map<String, String> said;

  @override
  State<AreaScreen> createState() => _AreaScreenState();
}

class _AreaScreenState extends State<AreaScreen> {
  late final _question = ViewQuestion(widget.filters, widget.said, area: area);

  String get area => widget.area;
  AuthController get auth => widget.auth;
  FiltersController get filters => widget.filters;

  @override
  void dispose() {
    _question.dispose();
    super.dispose();
  }

  static String? _said(Strings strings, Object? sentence) =>
      inLanguage(strings, mapOf(sentence)['text'], mapOf(sentence)['text_ar']);

  static String _pageOf(String area) =>
      area == enterpriseAreas.first ? 'enterprise' : 'enterprise.$area';

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: _question,
    builder: (context, _) => EnterprisePage(
      page: _pageOf(area),
      auth: auth,
      filters: filters,
      asks: _hasPages(filters.enterprise.directory)
          ? (context) => asksOf(context, _question, _question.offered ?? const [])
          : null,
      regions: _regions,
    ),
  );

  /// Where nothing stands in the area there is nothing to ask of it.
  bool _hasPages(Map<String, dynamic>? center) =>
      listOf(center?['areas'])
          .map(mapOf)
          .any((one) => one['key'] == area && one['state'] == 'ready');

  List<Widget> _regions(BuildContext context, EnterpriseSubject subject) {
    final strings = Strings.of(context);
    final areas = listOf(subject.center['areas']).map(mapOf).toList();
    final own = areas.where((one) => one['key'] == area).firstOrNull;
    final isReady = own?['state'] == 'ready';
    _question.isAbout(subject.desk.companies);
    // What the page is about says more than what the whole area is.
    final about = isReady ? _question.head?.about?.of(strings) : _said(strings, own?['about']);

    return [
      if (about != null) ProseText(about),
      if (isReady) _pages(subject) else _state(context, strings, subject, own),
      ?_besides(context, strings),
      if (area == enterpriseAreas.first) ...[
        _areas(context, strings, areas),
        _companies(strings, listOf(subject.center['companies']).map(mapOf)),
      ],
    ];
  }

  Widget _pages(EnterpriseSubject subject) {
    final views = ViewsRepository(subject.desk, filters.enterprise.lastAnswers);

    return AsyncSection<List<ViewHead>>(
      initial: _question.offered,
      load: () async {
        final offered = await views.offered(area);
        _question.learnOffered(subject.desk.companies, offered);

        return offered;
      },
      rows: 6,
      panel: true,
      builder: (context, offered) => _question.view == null
          ? StateBlock(
              state: LoadState.empty,
              title: Strings.of(context)('enterprise.base.area.emptyTitle'),
            )
          : ViewPage(question: _question, views: views, auth: auth, filters: filters),
    );
  }

  Widget _state(
    BuildContext context,
    Strings strings,
    EnterpriseSubject subject,
    Map<String, dynamic>? own,
  ) {
    String t(String key, [Map<String, Object?>? args]) =>
        strings('enterprise.base.area.$key', args);
    if (own == null) return StateBlock(state: LoadState.empty, title: t('missing'));
    if (own['state'] == 'closed') {
      return StateBlock(
        state: LoadState.forbidden,
        title: t('closed'),
        body: inLanguage(strings, mapOf(own['needs'])['en'], mapOf(own['needs'])['ar']),
      );
    }
    // Each thing it waits for is said of the companies it is true of, and of no other.
    final waits = {
      for (final why in const ['noSource', 'notActive', 'noView'])
        why: [
          for (final row in subject.companies)
            if (_waitsFor(row) == why) isolated(legalEntityName(strings, row)),
        ],
    }..removeWhere((_, names) => names.isEmpty);
    final toIntegrations = area == 'integrations' || waits.keys.every((why) => why == 'noView')
        ? null
        : enterpriseLink(context, '/enterprise/integrations', auth: auth, filters: filters);

    return Column(
      spacing: 12,
      children: [
        StateBlock(
          state: LoadState.empty,
          title: t('emptyTitle'),
          body: [
            for (final MapEntry(key: why, value: names) in waits.entries)
              t(why, {'companies': together(strings, names)}),
          ].join(' '),
        ),
        if (toIntegrations != null)
          OutlinedButton(onPressed: toIntegrations, child: Text(t('toIntegrations'))),
      ],
    );
  }

  /// The pages of their own that belong here too, each where this reader may open it.
  Widget? _besides(BuildContext context, Strings strings) {
    final rows = [
      for (final page in pagesWithin(_pageOf(area)))
        if (enterpriseLink(context, page.address, auth: auth, filters: filters) case final open?)
          RowTile(title: strings(page.label), onTap: open),
    ];

    return rows.isEmpty
        ? null
        : RowsCard(title: strings('enterprise.base.area.besides'), rows: rows);
  }

  /// The first thing that is missing before something of this company can stand here.
  static String _waitsFor(Map<String, dynamic> row) => switch (row) {
    _ when countOf(row['sources']) == 0 => 'noSource',
    _ when countOf(row['sources_active']) == 0 => 'notActive',
    _ => 'noView',
  };

  /// What was given to a company, and how much of it stands behind an active account: only that can be read.
  static String _systems(Strings strings, Map<String, dynamic> row) {
    final (given, active) = (countOf(row['sources']), countOf(row['sources_active']));
    if (given == 0) return strings('enterprise.base.tower.noSource');

    return strings.plural('enterprise.base.tower.sources', given, {
      'active': active == 0
          ? strings('enterprise.base.tower.noneActive')
          : strings.plural('enterprise.base.tower.active', active),
    });
  }

  Widget _areas(BuildContext context, Strings strings, List<Map<String, dynamic>> areas) {
    StateChip chip(Object? state) => switch (state) {
      'ready' => StateChip(strings('enterprise.base.tower.ready'), Signal.positive),
      'empty' => StateChip(strings('enterprise.base.tower.empty'), Signal.none),
      _ => StateChip(strings('enterprise.base.tower.locked'), Signal.none),
    };

    return RowsCard(
      title: strings('enterprise.base.tower.areas'),
      rows: [
        for (final row in areas)
          if (row['key'] != area)
            RowTile(
              title: _said(strings, row['title']) ?? '',
              chips: [chip(row['state'])],
              lines: [?_said(strings, row['about'])],
              onTap: switch (enterpriseModule(_pageOf('${row['key']}'))) {
                final page? => enterpriseLink(context, page.address, auth: auth, filters: filters),
                null => null,
              },
            ),
      ],
    );
  }

  Widget _companies(Strings strings, Iterable<Map<String, dynamic>> companies) {
    StateChip chip(Object? state) => switch (state) {
      'on' => StateChip(strings('enterprise.base.tower.on'), Signal.positive),
      'stopped' => StateChip(strings('enterprise.base.tower.stopped'), Signal.warning),
      'off' => StateChip(strings('enterprise.base.tower.off'), Signal.none),
      _ => StateChip(strings('enterprise.base.tower.locked'), Signal.none),
    };

    return RowsCard(
      title: strings('enterprise.base.tower.companies'),
      rows: [
        for (final row in companies)
          RowTile(
            title: isolated(legalEntityName(strings, row)),
            chips: [chip(row['state'])],
            lines: [
              // What is closed to this reader says nothing of its systems, which is not the same as none.
              if (row['sources'] != null) _systems(strings, row),
            ],
          ),
      ],
    );
  }
}
