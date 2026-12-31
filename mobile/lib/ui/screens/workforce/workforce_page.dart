/// A page of the AI Workforce Center: its title, the center's navigation, which office is in view, and its
/// regions. `README.md` beside this file shows how a page is put together.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/workforce/workforce_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/workforce_view.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/office_time.dart';
import '../../widgets/states.dart';
import '../center/center_frame.dart';
import '../center/title_of_whom.dart' show HeadChoice;
import 'closed_office.dart';
import 'office_bar.dart';
import 'workforce_modules.dart';
import 'workforce_nav.dart';

/// What a list can be narrowed to that one office has and no other.
const _ofOneOffice = {
  'department',
  'department_id',
  'deployment',
  'deployment_id',
  'employee',
  'knowledge_id',
  'made_by',
  'order',
  'person',
  'project',
  'reviewer',
  'role',
  'run',
  'who',
};

/// What a page is about: whom it asks from, and which office that is.
class OfficeSubject {
  const OfficeSubject._(
    this.desk,
    this._office, {
    required this.isNarrowed,
    required this.way,
    this.isAnother = false,
  });

  /// Hand it to the repository of the page. It knows whose records are asked for and what the page is
  /// narrowed to.
  final WorkforceDesk desk;
  final Map<String, dynamic>? _office;

  /// `{id, kind, name, name_ar, companies, state, may}`. Only on a page about an office.
  Map<String, dynamic> get office => _office!;

  bool get isGroup => WorkforceView.isGroup(_office);

  /// Something is left out by what the page is narrowed to, so an empty answer does not say that nothing is
  /// on record.
  final bool isNarrowed;

  /// Which way a page that can be drawn as an office is read.
  final OfficeWay way;

  /// Another office was chosen since the page was opened.
  final bool isAnother;

  /// Of what a link or the reader narrowed the page to, what holds for the office in view. Another office takes
  /// along no department, role, work or chosen person.
  Map<String, String> stillFor(Map<String, String> narrowed) => !isAnother
      ? narrowed
      : {
          for (final MapEntry(:key, :value) in narrowed.entries)
            if (!_ofOneOffice.contains(key) || value == 'me' || value == 'nobody') key: value,
        };
}

class WorkforcePage extends StatefulWidget {
  const WorkforcePage({
    super.key,
    required this.page,
    required this.auth,
    required this.filters,
    required this.regions,
    this.title,
    this.actions = const [],
    this.floatingAction,
    this.foot,
    this.isAForm = false,
    this.hasSides = false,
  });

  /// Its id. Whom it is about and what it takes stand in its row (`pages/<piece>.dart`).
  final String page;
  final AuthController auth;
  final FiltersController filters;

  /// The parts of the page. Each loads by itself (`AsyncSection`), and all of them are made anew when the
  /// office, a filter the page takes or the way it is read change.
  final List<Widget> Function(BuildContext context, OfficeSubject subject) regions;

  /// The name of the record it is about. The name of the page otherwise.
  final String? title;
  final List<Widget> actions;
  final Widget? floatingAction;
  final Widget? foot;

  /// Something is written on it. It stays with the office it was begun in as a record does, and neither the office
  /// nor what the page is narrowed to can be changed under what was typed.
  final bool isAForm;

  /// Its regions stand in `Sides`: what leads and waits on one side, the rest beside it.
  final bool hasSides;

  @override
  State<WorkforcePage> createState() => _WorkforcePageState();
}

class _WorkforcePageState extends State<WorkforcePage> {
  late final WorkforceModule _module = workforceModule(widget.page)!;

  /// The office a record belongs to. It stays with it, whatever is chosen on a page over this one.
  String? _own;

  /// The office the page was opened in, and whether another one was chosen since.
  Object? _opened;
  bool _isAnother = false;

  WorkforceView get _view => widget.filters.workforce;

  bool get _staysPut =>
      (_module.isRecord || widget.isAForm) && _module.whose == Whose.office && !_view.wasRefused;

  Map<String, dynamic>? get _office => _own == null ? _view.office : _view.officeCalled(_own);

  @override
  void initState() {
    super.initState();
    _view.addListener(_onView);
    // The days and the company chosen for the whole app are part of what is in view.
    widget.filters.addListener(_onView);
    widget.filters.legal.addListener(_onView);
  }

  @override
  void dispose() {
    _view.removeListener(_onView);
    widget.filters.removeListener(_onView);
    widget.filters.legal.removeListener(_onView);
    super.dispose();
  }

  void _onView() {
    if (mounted) setState(() {});
  }

  /// Back on a record whose office is no longer the one in view: what is opened from here is of the
  /// office of the record.
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final isCurrent = ModalRoute.of(context)?.isCurrent ?? true;
    if (!isCurrent || _own == null || _own == keyOfOffice(_view.office)) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted && (ModalRoute.of(context)?.isCurrent ?? true)) _view.choose(_own!);
    });
  }

  Future<Map<String, dynamic>> _offices() async {
    final answer = await WorkforceCenterRepository(widget.auth.api).offices();
    _view.remember(answer);
    if (_staysPut) _own ??= keyOfOffice(_view.office);
    // The head and the row of the pages say whose records these are.
    if (mounted) setState(() {});

    return answer;
  }

  @override
  Widget build(BuildContext context) => OfficeTime(
    clock: PlaceClock.of(_module.whose == Whose.office ? mapOf(_office)['clock'] : null),
    child: _frame(context),
  );

  /// Whose records are read is known, and it is one office: the head says which under the name of the page.
  bool get _isNamed =>
      _module.whose != Whose.center &&
      _view.isOn &&
      _office != null &&
      !_view.wasRefused &&
      (widget.auth.user?.opens(_module.page) ?? false);

  HeadChoice _whose(BuildContext context) {
    final strings = Strings.of(context);

    return (
      label: strings('workforce.shell.bar.office'),
      value: officeTold(strings, _office!),
      onTap: !widget.isAForm && mayChooseOffice(_module, widget.auth, _view)
          ? () => chooseOffice(
              context,
              module: _module,
              auth: widget.auth,
              filters: widget.filters,
              office: _office,
            )
          : null,
    );
  }

  Widget _nav([List<Widget> marks = const []]) => WorkforceNav(
    current: _module,
    auth: widget.auth,
    filters: widget.filters,
    marks: marks,
    isNamedAbove: widget.title == null,
  );

  Widget _frame(BuildContext context) => CenterFrame(
    title: widget.title ?? Strings.of(context)(_module.label),
    auth: widget.auth,
    page: _module.page,
    whose: _isNamed && _module.whose == Whose.office ? _whose(context) : null,
    nav: _isNamed
        ? OfficeBar(
            row: _nav,
            module: _module,
            auth: widget.auth,
            filters: widget.filters,
            office: _module.whose == Whose.office ? _office : null,
            isFixed: widget.isAForm,
          )
        : _nav(),
    actions: widget.actions,
    floatingAction: widget.floatingAction,
    foot: widget.foot,
    hasSides: widget.hasSides,
    body: (context) => _module.whose == Whose.center
        ? _parts(
            context,
            OfficeSubject._(
              WorkforceDesk.ofTheCenter(widget.auth.api),
              null,
              isNarrowed: false,
              way: _view.way,
            ),
          )
        : AsyncSection<Map<String, dynamic>>(
            initial: _view.kept,
            load: _offices,
            rows: 4,
            panel: true,
            isFrame: true,
            builder: (context, _) => _within(context),
          ),
  );

  Widget _within(BuildContext context) {
    if (_staysPut) _own ??= keyOfOffice(_view.office);
    final ofAnOffice = _module.whose == Whose.office;
    final office = _office;
    final why = whyClosed(_view, office, ofAnOffice: ofAnOffice);
    final takes = widget.isAForm ? const <WorkforceFilter>{} : _module.takes;
    final query = _view.query(takes);
    if (ofAnOffice && office?['id'] != null) {
      _isAnother = _isAnother || office!['id'] != (_opened ??= office['id']);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (why != null)
          ClosedOffice(why, office: office, auth: widget.auth, filters: widget.filters)
        else ...[
          if (ofAnOffice && HeldNote.isHeld(office!))
            HeldNote(office, auth: widget.auth, filters: widget.filters),
          _parts(
            context,
            OfficeSubject._(
              ofAnOffice
                  ? WorkforceDesk.ofOffice(widget.auth.api, idOf(office!['id']), view: query)
                  : WorkforceDesk.ofMine(widget.auth.api, view: query),
              ofAnOffice ? office : null,
              isNarrowed: takes.any((filter) => _view.chosen(filter) != null),
              way: _view.way,
              isAnother: _isAnother,
            ),
          ),
        ],
      ],
    );
  }

  /// Named by what the page is about, so that nothing below outlives it: the records of one office never
  /// stand under the name of another, and an answer to what was in view before is nobody's.
  Widget _parts(BuildContext context, OfficeSubject subject) => Column(
    key: ValueKey('${subject.desk}${_module.isDrawn ? subject.way.name : ''}'),
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: widget.regions(context, subject),
  );
}
