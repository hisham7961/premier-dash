/// The Virtual Headquarters. In the middle of it is the house itself, as a picture or as a light plan, with its
/// floors over it, whoever was chosen beneath it, and how everybody stands. The management view is the same as a
/// list. Everything comes from one answer of the server and is followed while somebody looks.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/office_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/papers.dart' show Json, Urgency, inLanguage;
import '../../../../state/app_state.dart';
import '../../../../state/workforce_view.dart';
import '../../../office/hq_colors.dart';
import '../../../office/office_session.dart';
import '../../../office/office_stage.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'figure_card.dart';
import 'office_list.dart';
import 'office_pieces.dart';
import 'office_plan.dart';
import 'office_words.dart';

class OfficeScreen extends StatelessWidget {
  const OfficeScreen({super.key, required this.auth, required this.filters, this.at});

  final AuthController auth;
  final FiltersController filters;

  /// Where in the house a link leads: a floor, `house` or `houses`.
  final String? at;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.office',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [_Office(subject, auth: auth, filters: filters, at: at)],
  );
}

class _Office extends StatefulWidget {
  const _Office(this.subject, {required this.auth, required this.filters, this.at});

  final OfficeSubject subject;
  final AuthController auth;
  final FiltersController filters;
  final String? at;

  @override
  State<_Office> createState() => _OfficeState();
}

class _OfficeState extends State<_Office> with TickerProviderStateMixin, WidgetsBindingObserver {
  late final OfficeSession _session = OfficeSession(
    OfficeRepository(widget.subject.desk),
    widget.filters.workforce,
    idOf(widget.subject.office['id']),
    this,
    at: widget.at,
  );
  final _stage = GlobalKey<OfficeStageState>();
  final _panel = GlobalKey();
  final _full = GlobalKey<OfficeStageState>();

  bool _isAwake = true;
  bool _isSeen = true;

  /// Counted up whenever the office has to be asked for from the beginning.
  int _beginning = 0;

  bool get _isDrawn => widget.subject.way == OfficeWay.office;
  bool get _hasHouses =>
      widget.filters.workforce.offices.where((one) => one['state'] != 'off').length > 1;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _session
      ..addListener(_onSession)
      ..gone.addListener(_onGone);
    if (_isDrawn) _session.bringPictures();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _isSeen = TickerMode.valuesOf(context).enabled;
    _look();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _isAwake = state == AppLifecycleState.resumed || state == AppLifecycleState.inactive;
    _look();
  }

  void _look() => _session.look(
    isOn: _isAwake && _isSeen,
    moves: _isDrawn && !MediaQuery.disableAnimationsOf(context),
  );

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    // The full screen is a page of its own over this one, and stands on nothing without it.
    if (_fullPage != null) WidgetsBinding.instance.addPostFrameCallback((_) => _leaveFull());
    _session
      ..removeListener(_onSession)
      ..gone.removeListener(_onGone)
      ..dispose();
    super.dispose();
  }

  void _onSession() {
    if (!mounted) return;
    setState(() {
      if (_session.watch.isClosed && !_wasClosed) _beginning++;
      _wasClosed = _session.watch.isClosed;
    });
    // What happened to the office, and what can be done, is said on the page beneath.
    if (_wasClosed) _leaveFull();
  }

  bool _wasClosed = false;

  /// Whoever was chosen is gone to in the picture, and the first lines about them come into view under it.
  void _onGone() {
    final id = _session.gone.value;
    if (id == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      (_session.isFull ? _full : _stage).currentState?.goTo(id);
      final panel = _panel.currentContext;
      if (panel == null || _session.isFull || _session.isOnRound) return;
      Scrollable.ensureVisible(
        panel,
        alignment: 0.66,
        duration: MediaQuery.disableAnimationsOf(context)
            ? Duration.zero
            : const Duration(milliseconds: 260),
        alignmentPolicy: ScrollPositionAlignmentPolicy.explicit,
      );
    });
  }

  VoidCallback? _opens(String? link) =>
      legalLink(context, link, auth: widget.auth, filters: widget.filters);

  void _enter(Json house) {
    _session.showsHouses = false;
    if ('o${_session.picture?.officeId}' != house['id']) _opens(house['to'] as String?)?.call();
  }

  @override
  Widget build(BuildContext context) => AsyncSection<OfficePicture>(
    key: ValueKey(_beginning),
    rows: 8,
    panel: true,
    load: _session.begin,
    builder: (context, _) {
      final picture = _session.picture;
      if (picture == null) return const SizedBox.shrink();

      return LayoutBuilder(builder: (context, box) => _page(context, picture, box.maxWidth));
    },
  );

  Widget _page(BuildContext context, OfficePicture picture, double wide) {
    final strings = Strings.of(context);
    final counts = picture.counts;
    final links = [
      for (final (act, to) in const [
        ('arrange', '/workforce/rooms'),
        ('meet', '/workforce/meetings'),
      ])
        if (picture.may(act))
          if (_opens(to) case final open?)
            TextButton(
              onPressed: open,
              style: TextButton.styleFrom(
                padding: const EdgeInsetsDirectional.only(end: 16),
                alignment: AlignmentDirectional.centerStart,
              ),
              child: Text(
                act == 'arrange'
                    ? strings('workforce.phone.office.toTheRooms')
                    : officeSay(strings, 'may.meet'),
              ),
            ),
    ];
    final head = [
      Wrap(
        alignment: WrapAlignment.spaceBetween,
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: 8,
        children: [
          if (!picture.isEmpty)
            ProseText(
              officeSay(strings, 'now', {
                'n': counts['at_work'],
                'of': (counts['employees'] as num) + (counts['people'] as num),
              }),
              style: Theme.of(context).textTheme.titleMedium,
            ),
          Wrap(children: links),
        ],
      ),
      if (_session.watch.isOld)
        Semantics(
          liveRegion: true,
          child: NoteBox(
            tone: Urgency.warning,
            lines: [officeSay(strings, 'old')],
            action: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SinceWhen(asOf: picture.asOf, asOfThere: picture.asOfThere, isStale: true),
                TextButton(
                  onPressed: _session.watch.again,
                  child: Text(officeSay(strings, 'again')),
                ),
              ],
            ),
          ),
        ),
    ];
    if (picture.isEmpty) {
      final studio = picture.figures.isEmpty ? _opens('/workforce/studio') : null;

      return _column([
        ...head,
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              ProseText(officeSay(strings, picture.figures.isEmpty ? 'nobodyYet' : 'beingBuilt')),
              if (studio != null) LinkText(officeSay(strings, 'toStudio'), onTap: studio),
            ],
          ),
        ),
      ]);
    }

    final withheld = [
      if (_session.figures.any((one) => one['is_withheld'] == true))
        QuietWords(officeSay(strings, 'withheld')),
    ];
    if (!_isDrawn) {
      return _column([
        ...head,
        CountsCard(_session),
        if (_session.picked != null) KeyedSubtree(key: _panel, child: _chosen(strings)),
        OfficeList(_session),
        ...withheld,
      ]);
    }

    final isWide = wide >= 860;
    // As high as the picture is at this width, with air around it for the names, and never the whole screen.
    final across = isWide ? (wide - 14) * 5 / 8 : wide;
    final floors = _session.house?.floors.length ?? 0;
    final high = (_session.floor == null ? 84 + floors * across * 0.14 : 70 + across).clamp(
      200.0,
      (MediaQuery.sizeOf(context).height * 0.66).clamp(360.0, 720.0),
    );
    final main = [
      FloorsRow(_session, hasHouses: _hasHouses),
      if (_session.showsHouses)
        HousesCard(
          load: OfficeRepository(widget.subject.desk).houses,
          here: 'o${picture.officeId}',
          onOpen: _enter,
        )
      else
        _stand(context, _stage, high),
    ];
    final side = [KeyedSubtree(key: _panel, child: _chosen(strings)), RoomsHere(_session)];

    return _column([
      ...head,
      if (isWide)
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 14,
          children: [
            Expanded(flex: 5, child: _column(main)),
            Expanded(flex: 3, child: _column(side)),
          ],
        )
      else ...[
        ...main,
        ...side,
      ],
      CountsCard(_session),
      ...withheld,
    ]);
  }

  static Widget _column(List<Widget> children) =>
      Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 14, children: children);

  Widget _chosen(Strings strings) {
    final session = _session;
    if (session.figure != null) {
      return FigureCard(
        session,
        key: ValueKey(session.picked),
        subject: widget.subject,
        auth: widget.auth,
        filters: widget.filters,
        opens: _opens,
      );
    }
    if (session.room != null) {
      return RoomCard(session, key: ValueKey(session.picked), opens: _opens);
    }
    if (session.counted case final standing? when _isDrawn) {
      return PeopleCard(
        key: ValueKey(standing),
        title: officeSay(strings, 'standings.${standing.name}'),
        people: [
          for (final one in session.figures)
            if (standing.holds(one)) one,
        ],
        none: officeSay(strings, 'counts.nobody'),
        session: session,
        onClose: session.close,
      );
    }
    if (!_isDrawn) return const SizedBox.shrink();

    return PeopleCard(
      title: officeSay(strings, 'needs.title'),
      people: needsSomebody(session.figures),
      none: officeSay(strings, 'needs.none'),
      session: session,
      most: 6,
      children: [MeetingsNow(session)],
    );
  }

  // ── The picture and what one looks at it with ────────────────────────────

  Widget _stand(BuildContext context, GlobalKey<OfficeStageState> stage, double? high) {
    final strings = Strings.of(context);
    final colors = HqColors.of(Theme.of(context).brightness);

    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: colors.paper,
        borderRadius: BorderRadius.circular(high == null ? 0 : 18),
        border: high == null ? null : Border.all(color: colors.plateEdge),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (_session.isWithoutPictures)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
              child: Row(
                children: [
                  Expanded(child: QuietWords(officeSay(strings, 'stage.trouble.files_missing'))),
                  TextButton(onPressed: _session.bringPictures, child: Text(strings('app.retry'))),
                ],
              ),
            ),
          if (_session.isPlan)
            high == null
                ? Expanded(
                    child: SingleChildScrollView(padding: const EdgeInsets.all(12), child: _plan()),
                  )
                : Padding(padding: const EdgeInsets.all(10), child: _plan())
          else if (high == null)
            Expanded(child: _picture(strings, stage))
          else
            SizedBox(height: high, child: _picture(strings, stage)),
          _tools(strings, colors, stage),
        ],
      ),
    );
  }

  double _near = 1;
  Widget _plan() => OfficePlan(_session, near: _near);

  Widget _picture(Strings strings, GlobalKey<OfficeStageState> stage) {
    final session = _session;
    final (kit, house, life, picture) = (session.kit, session.house, session.life, session.picture);
    if (kit == null || house == null || life == null || picture == null) {
      return const Skeleton(height: 400);
    }

    return OfficeStage(
      key: stage,
      kit: kit,
      house: house,
      life: life,
      picture: picture,
      floor: session.floor,
      name: isolated(inLanguage(strings, picture.office['name'], picture.office['name_ar']) ?? ''),
      label: officeSay(strings, 'model.label'),
      nameOf: (id) => nameIn(strings, picture, id),
      countOf: (count) => manyOf(strings, count),
      chosen: session.picked,
      only: session.onlyRooms,
      showsNames: session.showsNames,
      onChoose: (id) => id == null ? session.close() : session.choose(id),
      onFloor: session.go,
    );
  }

  Widget _tools(Strings strings, HqColors colors, GlobalKey<OfficeStageState> stage) {
    final session = _session;
    void step(int by) {
      if (session.isPlan) {
        setState(() => _near = (_near + by * 0.5).clamp(1, 3));
      } else {
        stage.currentState?.nearer(by);
      }
    }

    Widget one(String key, IconData icon, VoidCallback? onTap, {bool isOn = false}) => IconButton(
      onPressed: onTap,
      isSelected: isOn,
      icon: Icon(icon, size: 22),
      tooltip: officeSay(strings, 'tools.$key'),
      style: IconButton.styleFrom(
        foregroundColor: isOn ? colors.onTeal : colors.ink,
        backgroundColor: isOn ? colors.teal : null,
        minimumSize: const Size(44, 44),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );

    return Container(
      decoration: BoxDecoration(
        color: colors.card,
        border: Border(top: BorderSide(color: colors.line)),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
      child: Semantics(
        container: true,
        label: officeSay(strings, 'tools.label'),
        child: Wrap(
          alignment: WrapAlignment.spaceBetween,
          children: [
            one('nearer', Icons.add_rounded, () => step(1)),
            one('further', Icons.remove_rounded, () => step(-1)),
            one('whole', Icons.fit_screen_outlined, () {
              if (session.isPlan) return setState(() => _near = 1);
              stage.currentState?.whole();
            }),
            one(
              'names',
              Icons.badge_outlined,
              () => session.change(names: !session.showsNames),
              isOn: session.showsNames,
            ),
            one(
              'round',
              session.isOnRound ? Icons.pause_rounded : Icons.play_arrow_rounded,
              session.picture?.round.isEmpty ?? true
                  ? null
                  : () {
                      if (session.isOnRound) {
                        session
                          ..stopRound()
                          ..change();
                      } else {
                        session.startRound();
                      }
                    },
              isOn: session.isOnRound,
            ),
            // The plan and the picture stand for one another. Where the pictures are missing there is no choice.
            if (!session.isWithoutPictures)
              one(
                session.isPlan ? 'model' : 'plan',
                session.isPlan ? Icons.view_in_ar_rounded : Icons.map_outlined,
                () => session.change(plan: !session.isPlan),
              ),
            if (session.isFull)
              one('leave', Icons.close_fullscreen_rounded, () => Navigator.of(context).maybePop())
            else
              one('full', Icons.open_in_full_rounded, _openFull),
          ],
        ),
      ),
    );
  }

  Route<void>? _fullPage;

  void _leaveFull() {
    final page = _fullPage;
    _fullPage = null;
    if (page != null && page.isActive) page.navigator?.removeRoute(page);
  }

  Future<void> _openFull() async {
    _session.change(full: true);
    // The page beneath goes on being followed, so it is not covered in the eyes of the app.
    await Navigator.of(context).push(
      _fullPage = PageRouteBuilder<void>(
        opaque: false,
        fullscreenDialog: true,
        pageBuilder: (context, _, _) => ListenableBuilder(
          listenable: _session,
          builder: (context, _) => _session.picture == null
              ? const SizedBox.shrink()
              : Scaffold(
                  backgroundColor: HqColors.of(Theme.of(context).brightness).paper,
                  body: SafeArea(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Padding(
                          padding: const EdgeInsets.all(8),
                          child: FloorsRow(_session, hasHouses: false),
                        ),
                        Expanded(child: _stand(context, _full, null)),
                        if (_session.figure ?? _session.room case final Json chosen)
                          ConstrainedBox(
                            constraints: BoxConstraints(
                              maxHeight: math.min(260, MediaQuery.sizeOf(context).height * 0.3),
                            ),
                            child: SingleChildScrollView(child: _brief(context, chosen)),
                          ),
                      ],
                    ),
                  ),
                ),
        ),
      ),
    );
    _fullPage = null;
    if (mounted) _session.change(full: false);
  }

  /// Whoever is chosen in the full screen, in a line that leads to the whole of it.
  Widget _brief(BuildContext context, Json chosen) => _session.figure == null
      ? RowTile(
          title: labelOf(Strings.of(context), chosen),
          lines: [
            manyOf(
              Strings.of(context),
              _session.picture!.countOf('rooms', '${chosen['id']}'),
              'atWorkOf',
            ),
          ],
          onTap: () => Navigator.of(context).maybePop(),
        )
      : PersonTile(chosen, onTap: () => Navigator.of(context).maybePop());
}
