/// A page of the connectivity center: its title, the center's navigation, what is in view, and its regions.
/// `README.md` beside this file shows how a page is put together.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/enterprise/enterprise_desk.dart';
import '../../../theme/app_theme.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show together;
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/strategy_view.dart';
import '../../kit/signs.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/metrics.dart' show Notice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../center/center_frame.dart';
import '../legal/legal_view.dart' show ChoiceCell;
import '../strategy/closed_center.dart';
import '../strategy/view_bar.dart';
import 'enterprise_modules.dart';
import 'enterprise_nav.dart';

/// What a page is about: whom it asks from, and which company or companies that is.
class EnterpriseSubject {
  const EnterpriseSubject._(this.desk, this.companies, this.center, this.record);

  /// Hand it to the repository of the page. It knows whose records are asked for and what the page is
  /// narrowed to.
  final EnterpriseDesk desk;

  /// The company read, or the several beside one another, each as the center has it: `{id, name, name_ar,
  /// state, sources, …}`. None on a page of the installation.
  final List<Map<String, dynamic>> companies;

  /// The center as this reader has it, with its `areas`. Empty on a page of the installation.
  final Map<String, dynamic> center;

  /// Whose the record of this page is (`RecordSection`).
  final RecordOf record;

  bool get isOfSeveral => companies.length > 1;
}

/// Whose the record of a page is, as it was read last, for as long as the page is open.
class RecordOf {
  RecordOf(this._choose);

  final void Function(int company) _choose;
  Map<String, dynamic>? company;

  void seeAgain() => _choose(idOf(company?['id']));
}

class EnterprisePage extends StatefulWidget {
  const EnterprisePage({
    super.key,
    required this.page,
    required this.auth,
    required this.filters,
    required this.regions,
    this.title,
    this.actions = const [],
    this.floatingAction,
    this.foot,
    this.asks,
    this.hasSides = false,
  });

  /// Its id. Whom it is about and what it takes stand in its row (`pages/<piece>.dart`).
  final String page;
  final AuthController auth;
  final FiltersController filters;

  /// The parts of the page. Each loads by itself (`AsyncSection`), and all of them are made anew when
  /// the company, the companies or a filter the page takes change.
  final List<Widget> Function(BuildContext context, EnterpriseSubject subject) regions;

  /// The name of the record it is about. The name of the page otherwise.
  final String? title;
  final List<Widget> actions;
  final Widget? floatingAction;
  final Widget? foot;

  /// What stands beneath the company in place of the usual choice of days, on a page that has more to choose
  /// and keeps it in one sheet.
  final List<ChoiceCell> Function(BuildContext context)? asks;

  /// Its regions stand in two columns (`Sides`) where the window has room for them.
  final bool hasSides;

  @override
  State<EnterprisePage> createState() => _EnterprisePageState();
}

class _EnterprisePageState extends State<EnterprisePage> {
  static const _words = ClosedWords(
    settings: '/enterprise/settings',
    own: {
      'closed.offTitle': 'enterprise.base.closed.offTitle',
      'closed.offBody': 'enterprise.base.closed.offBody',
      'closed.notPermittedTitle': 'enterprise.base.closed.notPermittedTitle',
      'closed.notPermittedBody': 'enterprise.base.closed.notPermittedBody',
    },
  );

  late final EnterpriseModule _module = enterpriseModule(widget.page)!;

  StrategyView get _view => widget.filters.enterprise;

  late final _record = RecordOf(
    (company) => _view.chooseCompany(company, alone: _module.about != About.company),
  );

  /// Where this page stands. A record opened out of its list is read under one company, and what is
  /// chosen there is not chosen here.
  late final int _depth;

  @override
  void initState() {
    super.initState();
    _depth = _view.depth;
    _view.addListener(_onView);
    // The days, the currency and the companies chosen for the whole app are part of what is in view.
    widget.filters.addListener(_onView);
  }

  @override
  void dispose() {
    _view.removeListener(_onView);
    widget.filters.removeListener(_onView);
    super.dispose();
  }

  void _onView() {
    if (_view.depth == _depth && mounted) setState(() {});
  }

  Future<Map<String, dynamic>> _center() async {
    final last = _view.directory;
    final Map<String, dynamic> answer;
    try {
      answer = await EnterpriseCenterRepository(widget.auth.api).center();
    } on ApiException catch (cause) {
      // Out of reach a page opens on what was open last. What it shows then says itself how old it is.
      if (!cause.isOffline || last == null) rethrow;
      widget.filters.bringIntoView(_view.remember(last));

      return last;
    }
    // A link can name a company none of whose books is on the screen.
    widget.filters.bringIntoView(_view.remember(answer));

    return answer;
  }

  /// Several companies at once are a permission of their own, and the server refuses them whatever is
  /// asked.
  bool get _mayCompare =>
      _module.about == About.either && (widget.auth.user?.can('reports.view_combined') ?? false);

  @override
  Widget build(BuildContext context) => CenterFrame(
    title: widget.title ?? Strings.of(context)(_module.label),
    auth: widget.auth,
    page: _module.page,
    nav: EnterpriseNav(current: _module, auth: widget.auth, filters: widget.filters),
    actions: widget.actions,
    floatingAction: widget.floatingAction,
    foot: widget.foot,
    hasSides: widget.hasSides,
    body: (context) => _module.about == About.center
        ? _parts(
            context,
            EnterpriseSubject._(
              EnterpriseDesk.ofTheCenter(widget.auth.api),
              const [],
              const {},
              _record,
            ),
          )
        : AsyncSection<Map<String, dynamic>>(
            initial: _view.kept,
            load: _center,
            rows: 4,
            panel: true,
            isFrame: true,
            builder: _within,
          ),
  );

  /// The server says who may turn all of it, and who a company.
  static bool _mayTurn(Map<String, dynamic> one) => listOf(one['may']).contains('turn');

  Widget _within(BuildContext context, Map<String, dynamic> answer) {
    // Another answer can have come since, on a page that was opened over this one.
    final center = _view.directory ?? answer;
    if (center['is_on'] != true) {
      return ClosedCenter.off(
        auth: widget.auth,
        filters: widget.filters,
        words: _words,
        turns: _mayTurn(center),
      );
    }
    if (_view.companies.isEmpty) return const ClosedCenter.none();

    final group = _mayCompare ? _view.group : const <int>[];
    final company = _view.companyFor(widget.filters.companyIds);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ViewBar(
          about: _module.about,
          takes: _module.takes,
          view: _view,
          compares: _mayCompare,
          auth: widget.auth,
          filters: widget.filters,
          company: company,
          group: group,
          asks: widget.asks,
        ),
        if (group.isNotEmpty)
          _of(context, center, _view.asked, [
            for (final row in _view.companies)
              if (group.contains(row['id'])) row,
          ])
        else if (company == null)
          const ClosedCenter.refused()
        else if (company['closed'] == 'not_permitted')
          ClosedCenter.notPermitted(company, words: _words)
        else if (company['closed'] != null)
          ClosedCenter.part(company)
        else if (company['is_on'] != true)
          ClosedCenter.offFor(
            company,
            auth: widget.auth,
            filters: widget.filters,
            words: _words,
            turns: _mayTurn(company),
          )
        else
          _of(context, center, [idOf(company['id'])], [company]),
      ],
    );
  }

  Widget _of(
    BuildContext context,
    Map<String, dynamic> center,
    List<int> asked,
    List<Map<String, dynamic>> companies,
  ) {
    final takes = takenBy(_module.takes, several: companies.length > 1);

    return _parts(
      context,
      EnterpriseSubject._(
        EnterpriseDesk.ofCompanies(widget.auth.api, asked, view: _view.query(takes)),
        companies,
        center,
        _record,
      ),
    );
  }

  /// Named by what the page is about, so that nothing below outlives it: one company's figures never
  /// stand under another's name, and an answer to what was in view before is nobody's.
  Widget _parts(BuildContext context, EnterpriseSubject subject) {
    final strings = Strings.of(context);
    final stopped = [
      for (final row in subject.companies)
        if (row['is_paused'] == true) isolated(legalEntityName(strings, row)),
    ];

    return Column(
      key: ValueKey('${subject.desk}'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // What is shown is what was there when somebody stopped the work of the company.
        if (stopped.isNotEmpty)
          Notice(
            tone: PremierColors.of(context).warning,
            icon: Signs.pause,
            title: strings('enterprise.base.tower.stopped'),
            body: strings.plural('enterprise.base.area.stopped', stopped.length, {
              'companies': together(strings, stopped),
            }),
          ),
        ...widget.regions(context, subject),
      ],
    );
  }
}
