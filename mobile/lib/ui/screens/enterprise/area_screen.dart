/// One of the nine areas of the center. The server says whether it is open to this reader and what stands in
/// it; while nothing does, the page says why and where the first step is. The tower shows the other areas and
/// the companies as well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show together;
import '../../../models/json.dart';
import '../../../models/papers.dart' show inLanguage;
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../../../data/enterprise/views_repository.dart';
import '../../../models/enterprise_view.dart';
import '../center/purposes.dart' show purposes;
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

  /// Which pages it has did not come: the areas and the companies came with the center, and stand by themselves then.
  bool _isUntold = false;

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
      hasSides: true,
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
    // The areas and the companies stand with the page that speaks of them, and under the first where it tells nothing.
    final tells = isReady ? _question.view : null;
    final isFirst = area == enterpriseAreas.first;

    return [
      if (isReady) _pages(subject) else _state(context, strings, subject, own),
      if (isFirst &&
          (tells == null
              ? !isReady || _isUntold || (_question.offered?.isEmpty ?? false)
              : tells == 'tower.areas'))
        _areas(context, strings, areas),
      if (isFirst &&
          (tells == null
              ? !isReady || _isUntold || (_question.offered?.isEmpty ?? false)
              : tells == 'tower.companies'))
        _companies(context, strings, listOf(subject.center['companies']).map(mapOf)),
      ?_besides(context, strings),
    ];
  }

  Widget _pages(EnterpriseSubject subject) {
    final views = ViewsRepository(subject.desk, filters.enterprise.lastAnswers);

    return AsyncSection<List<ViewHead>>(
      initial: _question.offered,
      load: () async {
        try {
          final offered = await views.offered(area);
          if (mounted && _isUntold) setState(() => _isUntold = false);
          _question.learnOffered(subject.desk.companies, offered);

          return offered;
        } catch (_) {
          if (mounted) setState(() => _isUntold = true);
          rethrow;
        }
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
        // What it is about is told also to whoever may not open it.
        body: [
          ?_said(strings, own['about']),
          ?inLanguage(strings, mapOf(own['needs'])['en'], mapOf(own['needs'])['ar']),
        ].join('\n'),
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

    return LeadWords(
      t('emptyTitle'),
      name: _said(strings, own['title']) ?? '',
      about: [
        ?_said(strings, own['about']),
        for (final MapEntry(key: why, value: names) in waits.entries)
          t(why, {'companies': together(strings, names)}),
      ].join('\n'),
      act: toIntegrations == null
          ? null
          : Act(t('toIntegrations'), onPressed: toIntegrations, kind: ActKind.main),
    );
  }

  /// The pages of their own that belong here too, each where this reader may open it.
  Widget? _besides(BuildContext context, Strings strings) {
    final rows = [
      for (final page in pagesWithin(_pageOf(area)))
        if (enterpriseLink(context, page.address, auth: auth, filters: filters) case final open?)
          EntryRow(
            name: strings(page.label),
            about: switch (purposes[page.page]) {
              final said? => strings(said),
              null => null,
            },
            goesOn: true,
            onTap: open,
          ),
    ];

    return rows.isEmpty
        ? null
        : RowPanel(title: strings('enterprise.base.area.besides'), children: rows);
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

  /// The usual state has no word: what is empty or closed says so, and stands first.
  Widget _areas(BuildContext context, Strings strings, List<Map<String, dynamic>> areas) {
    final others = [
      for (final isUsual in const [false, true])
        for (final row in areas)
          if (row['key'] != area && (row['state'] == 'ready') == isUsual) row,
    ];

    return RowPanel(
      title: strings('enterprise.base.tower.areas'),
      children: [
        for (final row in others)
          () {
            final open = switch (enterpriseModule(_pageOf('${row['key']}'))) {
              final page? => enterpriseLink(context, page.address, auth: auth, filters: filters),
              null => null,
            };

            return EntryRow(
              name: _said(strings, row['title']) ?? '',
              about: _said(strings, row['about']),
              state: row['state'] == 'ready'
                  ? null
                  : NewsMark(
                      strings(
                        'enterprise.base.tower.${row['state'] == 'empty' ? 'empty' : 'locked'}',
                      ),
                    ),
              goesOn: open != null,
              onTap: open,
            );
          }(),
      ],
    );
  }

  /// Those it works for first, each with its systems. The others are one line of names for each state.
  Widget _companies(
    BuildContext context,
    Strings strings,
    Iterable<Map<String, dynamic>> companies,
  ) {
    const working = {'on', 'stopped'};
    final names = <String, List<String>>{};
    for (final row in companies) {
      if (working.contains(row['state'])) continue;
      final word = strings('enterprise.base.tower.${row['state'] == 'off' ? 'off' : 'locked'}');
      (names[word] ??= []).add(isolated(legalEntityName(strings, row)));
    }

    return RowPanel(
      title: strings('enterprise.base.tower.companies'),
      children: [
        for (final row in companies)
          if (working.contains(row['state']))
            EntryRow(
              name: isolated(legalEntityName(strings, row)),
              about: row['sources'] == null ? null : _systems(strings, row),
              state: row['state'] == 'stopped'
                  ? NewsMark(strings('enterprise.base.tower.stopped'), news: News.watch)
                  : null,
            ),
        for (final MapEntry(key: word, value: those) in names.entries)
          EntryRow(name: word, about: together(strings, those)),
      ],
    );
  }
}
