/// A page of the Strategic Intelligence Center: its title, the center's navigation, what is in view,
/// and its regions. `README.md` beside this file shows how a page is put together.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/strategy/strategy_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/strategy_view.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/states.dart';
import '../center/center_frame.dart';
import '../center/title_of_whom.dart' show HeadChoice;
import 'closed_center.dart';
import 'saved_views.dart';
import 'several_companies.dart' show mayCompare;
import 'strategy_modules.dart';
import 'strategy_nav.dart';
import 'view_bar.dart';

/// What a page is about: whom it asks from, and which company or companies that is.
class StrategySubject {
  const StrategySubject._(this.desk, this.companies, {required this.isNarrowed});

  /// Hand it to the repository of the page. It knows whose records are asked for and what the page is
  /// narrowed to.
  final StrategyDesk desk;

  /// The company read, or the several beside one another: `{id, name, name_ar, …}`. None on a page of
  /// the installation.
  final List<Map<String, dynamic>> companies;

  /// Something is left out by what the page is narrowed to, so an empty answer does not say that nothing
  /// is on record.
  final bool isNarrowed;

  bool get isOfAGroup => desk.isOfAGroup;

  Map<String, dynamic> get company => companies.single;
}

class StrategyPage extends StatefulWidget {
  const StrategyPage({
    super.key,
    required this.page,
    required this.auth,
    required this.filters,
    required this.regions,
    this.title,
    this.actions = const [],
    this.floatingAction,
    this.foot,
    this.hasSides = false,
  });

  /// Its id. Whom it is about and what it takes stand in its row (`pages/<piece>.dart`).
  final String page;
  final AuthController auth;
  final FiltersController filters;

  /// The parts of the page. Each loads by itself (`AsyncSection`), and all of them are made anew when
  /// the company, the companies or a filter the page takes change.
  final List<Widget> Function(BuildContext context, StrategySubject subject) regions;

  /// The name of the record it is about. The name of the page otherwise.
  final String? title;
  final List<Widget> actions;
  final Widget? floatingAction;
  final Widget? foot;

  /// Its pieces stand in [Sides], so a window that is wide enough gives it the room of two columns.
  final bool hasSides;

  @override
  State<StrategyPage> createState() => _StrategyPageState();
}

class _StrategyPageState extends State<StrategyPage> {
  late final StrategyModule _module = strategyModule(widget.page)!;

  StrategyView get _view => widget.filters.strategy;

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

  Future<Map<String, dynamic>> _companies() async {
    final answer = await StrategyCenterRepository(widget.auth.api).companies();
    // A link can name a company none of whose books is on the screen.
    widget.filters.bringIntoView(_view.remember(answer));
    // The head and the row of the pages say whose records these are.
    if (mounted) setState(() {});

    return answer;
  }

  /// Several companies at once are a permission of their own, and the server refuses them whatever is
  /// asked.
  bool get _mayCompare =>
      _module.about != About.company && _module.about != About.center && mayCompare(widget.auth);

  /// Whose records are read, once that is known: the head says it, and the row of the pages offers what else is chosen.
  bool get _isOfSomebody =>
      _module.about != About.center &&
      _view.kept?['is_on'] == true &&
      _view.companies.isNotEmpty &&
      (widget.auth.user?.opens(_module.page) ?? false);

  List<int> get _group => _mayCompare ? _view.group : const <int>[];

  Map<String, dynamic>? get _company => _view.companyFor(widget.filters.companyIds);

  HeadChoice _whose(BuildContext context) {
    final strings = Strings.of(context);
    final (company, group) = (_company, _group);

    return (
      label: strings('strategy.web.view.company'),
      value: companiesInView(strings, _view, about: _module.about, company: company, group: group),
      onTap: _view.companies.length > 1 || company == null
          ? () => chooseCompany(
              context,
              _view,
              filters: widget.filters,
              about: _module.about,
              compares: _mayCompare,
              company: company,
              group: group,
            )
          : null,
    );
  }

  Widget _nav([List<Widget> marks = const []]) => StrategyNav(
    current: _module,
    auth: widget.auth,
    filters: widget.filters,
    marks: marks,
    isNamedAbove: widget.title == null,
  );

  Widget _bar() => ViewBar(
    about: _module.about,
    takes: _module.takes,
    view: _view,
    compares: _mayCompare,
    auth: widget.auth,
    filters: widget.filters,
    company: _company,
    group: _group,
    row: _nav,
    choices: (company) =>
        StrategyViewRepository(StrategyDesk.ofCompany(widget.auth.api, company)).choices(),
    saved: (company, {required several}) => SavedViews(
      module: _module,
      auth: widget.auth,
      filters: widget.filters,
      company: company,
      several: several,
    ),
  );

  @override
  Widget build(BuildContext context) => CenterFrame(
    title: widget.title ?? Strings.of(context)(_module.label),
    auth: widget.auth,
    page: _module.page,
    whose: _isOfSomebody ? _whose(context) : null,
    nav: _isOfSomebody ? _bar() : _nav(),
    actions: widget.actions,
    floatingAction: widget.floatingAction,
    foot: widget.foot,
    hasSides: widget.hasSides,
    body: (context) => _module.about == About.center
        ? _parts(
            context,
            StrategySubject._(
              StrategyDesk.ofTheCenter(widget.auth.api),
              const [],
              isNarrowed: false,
            ),
          )
        : AsyncSection<Map<String, dynamic>>(
            initial: _view.kept,
            load: _companies,
            rows: 4,
            panel: true,
            isFrame: true,
            builder: _within,
          ),
  );

  Widget _within(BuildContext context, Map<String, dynamic> answer) {
    // Another answer can have come since, on a page that was opened over this one.
    final directory = _view.directory ?? answer;
    if (directory['is_on'] != true) {
      return ClosedCenter.off(auth: widget.auth, filters: widget.filters);
    }
    if (_view.companies.isEmpty) return const ClosedCenter.none();

    final (company, group) = (_company, _group);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (group.isNotEmpty)
          _of(context, (view) => StrategyDesk.ofGroup(widget.auth.api, _view.asked, view: view), [
            for (final row in _view.companies)
              if (group.contains(row['id'])) row,
          ])
        else if (_module.about == About.group)
          ClosedCenter.choose(auth: widget.auth, filters: widget.filters)
        else if (company == null)
          const ClosedCenter.refused()
        else if (company['closed'] != null)
          ClosedCenter.part(company)
        else if (company['is_on'] != true)
          ClosedCenter.offFor(company, auth: widget.auth, filters: widget.filters)
        else
          _of(
            context,
            (view) => StrategyDesk.ofCompany(widget.auth.api, idOf(company['id']), view: view),
            [company],
          ),
      ],
    );
  }

  Widget _of(
    BuildContext context,
    StrategyDesk Function(Map<String, String> view) deskOf,
    List<Map<String, dynamic>> companies,
  ) {
    final takes = takenBy(_module.takes, several: companies.length > 1);

    return _parts(
      context,
      StrategySubject._(
        deskOf(_view.query(takes)),
        companies,
        isNarrowed: takes.any((filter) => filter.isKeptHere && _view.chosen(filter) != null),
      ),
    );
  }

  /// Named by what the page is about, so that nothing below outlives it: one company's figures never
  /// stand under another's name, and an answer to what was in view before is nobody's.
  Widget _parts(BuildContext context, StrategySubject subject) => Column(
    key: ValueKey('${subject.desk}'),
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: widget.regions(context, subject),
  );
}
