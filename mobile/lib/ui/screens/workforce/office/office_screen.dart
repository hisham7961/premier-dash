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
import '../../../kit/kit.dart' hide openPage, SignMark;
import '../../../office/hq_colors.dart';
import '../../../office/office_session.dart';
import '../../../office/office_stage.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show NoteBox;
import '../../legal/legal_links.dart';
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'figure_card.dart';
import 'office_list.dart';
import 'office_people.dart';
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
    hasSides: true,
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
    // The picture has its place, in the shape it comes in, before anybody is in it.
    shape: const Shape(height: 380, radius: Corner.tile),
    load: _session.begin,
    builder: (context, _) {
      final picture = _session.picture;
      if (picture == null) return const SizedBox.shrink();

      return LayoutBuilder(builder: (context, box) => _page(context, picture, box.maxWidth));
    },
  );

  Widget _page(BuildContext context, OfficePicture picture, double wide) {
    final strings = Strings.of(context);
    final ways = [
      for (final (act, to) in const [
        ('arrange', '/workforce/rooms'),
        ('meet', '/workforce/meetings'),
      ])
        if (picture.may(act))
          if (_opens(to) case final open?)
            WordLink(
              act == 'arrange'
                  ? strings('workforce.phone.office.toTheRooms')
                  : officeSay(strings, 'may.meet'),
              onPressed: open,
            ),
    ];
    final old = [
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
                WordLink(officeSay(strings, 'again'), onPressed: _session.watch.again),
              ],
            ),
          ),
        ),
    ];
    if (picture.isEmpty) {
      final studio = picture.figures.isEmpty ? _opens('/workforce/studio') : null;

      return _column([
        ...old,
        LeadWords(
          officeSay(strings, picture.figures.isEmpty ? 'nobodyYet' : 'beingBuilt'),
          name: officeSay(strings, 'counts.label'),
          act: studio == null
              ? null
              : FilledButton(onPressed: studio, child: Text(officeSay(strings, 'toStudio'))),
          below: ways.isEmpty ? null : Wrap(spacing: Space.four, children: ways),
        ),
      ]);
    }

    final withheld = [
      if (_session.figures.any((one) => one['is_withheld'] == true))
        QuietWords(officeSay(strings, 'withheld')),
    ];
    final isWide = wide >= Sides.from;
    final isGripping = !isWide && !_session.showsHouses && Gripping.isFor(context);
    // What leads, and beside it or gripping into it whoever was chosen, or else whoever needs somebody.
    Widget lead(Widget Function(Cuts? grip) above) => isGripping
        ? Gripping(
            share: 0.56,
            isBeside: false,
            above: above,
            below: (grip) => KeyedSubtree(key: _panel, child: _chosen(strings, grip)),
          )
        : above(null);
    final beside = [
      if (!isGripping) KeyedSubtree(key: _panel, child: _chosen(strings, null)),
      if (_session.picked == null) MeetingsNow(_session),
    ];
    if (!_isDrawn) {
      final standing = lead(
        (grip) => HowAllStand(_session, rank: Rank.lead, lead: AtWorkNow(picture), grip: grip),
      );
      final list = OfficeList(_session);

      return _column([
        ...old,
        if (isWide) _beside([standing, ...beside], [list]) else ...[standing, ...beside, list],
        ...withheld,
        if (ways.isNotEmpty) Wrap(spacing: Space.four, children: ways),
      ]);
    }

    // As high as the picture is at this width, with air around it for the names, and never the whole screen.
    final across = isWide ? (wide - Space.two) * 5 / 8 : wide;
    final floors = _session.house?.floors.length ?? 0;
    final high = (_session.floor == null ? 60 + floors * across * 0.14 : 70 + across).clamp(
      200.0,
      (MediaQuery.sizeOf(context).height * 0.6).clamp(340.0, 720.0),
    );
    final stage = lead(
      (grip) => _stand(
        context,
        _stage,
        high,
        grip: grip,
        houses: _session.showsHouses
            ? HousesCard(
                load: OfficeRepository(widget.subject.desk).houses,
                here: 'o${picture.officeId}',
                onOpen: _enter,
              )
            : null,
      ),
    );
    if (_session.showsHouses) return _column([...old, stage]);

    return _column([
      ...old,
      if (isWide)
        _beside([stage, HowAllStand(_session)], [...beside, RoomsHere(_session, ways: ways)])
      else ...[
        stage,
        ...beside,
        HowAllStand(_session),
        RoomsHere(_session, ways: ways),
      ],
      ...withheld,
    ]);
  }

  static Widget _beside(List<Widget> main, List<Widget> side, {bool isEven = false}) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.two,
    children: [
      Expanded(flex: 5, child: _column(main)),
      Expanded(flex: isEven ? 5 : 3, child: _column(side)),
    ],
  );

  static Widget _column(List<Widget> children) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: children,
  );

  Widget _chosen(Strings strings, Cuts? grip) {
    final session = _session;
    if (session.figure != null) {
      return FigureCard(
        session,
        key: ValueKey(session.picked),
        subject: widget.subject,
        auth: widget.auth,
        filters: widget.filters,
        opens: _opens,
        grip: grip,
      );
    }
    if (session.room != null) {
      return RoomCard(session, key: ValueKey(session.picked), opens: _opens, grip: grip);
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
        grip: grip,
      );
    }

    return NeedsSomebody(session, grip: grip);
  }

  // ── The picture and what one looks at it with ────────────────────────────

  Widget _stand(
    BuildContext context,
    GlobalKey<OfficeStageState> stage,
    double? high, {
    Cuts? grip,
    Widget? houses,
  }) {
    final strings = Strings.of(context);
    final colors = HqColors.of(Theme.of(context).brightness);
    final isFull = high == null;

    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: ShapeDecoration(
        color: colors.paper,
        shape: grip == null
            ? RoundedRectangleBorder(borderRadius: BorderRadius.circular(isFull ? 0 : Corner.tile))
            : CutCorner(Directionality.of(context), cuts: grip),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(20, 10, 8, 4),
            child: Row(
              children: [
                // Over all houses no number of one of them stands as if it were the sum.
                Expanded(
                  child: houses == null
                      ? AtWorkNow(_session.picture!)
                      : Padding(
                          padding: const EdgeInsets.symmetric(vertical: Space.three),
                          child: Text(
                            officeSay(strings, 'houses.title'),
                            style: context.type.titleLarge,
                          ),
                        ),
                ),
                if (houses == null) ..._sights(strings),
              ],
            ),
          ),
          FloorsRow(_session, hasHouses: _hasHouses && !isFull),
          if (houses != null)
            Padding(padding: const EdgeInsets.all(Space.two), child: houses)
          else ...[
            if (_session.isWithoutPictures)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                // The press goes under its words where the letters are too large for both.
                child: Wrap(
                  spacing: Space.three,
                  runSpacing: Space.two,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    QuietWords(officeSay(strings, 'stage.trouble.files_missing')),
                    Again(strings('app.retry'), onPressed: _session.bringPictures),
                  ],
                ),
              ),
            if (_session.isPlan)
              isFull
                  ? Expanded(
                      child: SingleChildScrollView(
                        padding: const EdgeInsets.all(12),
                        child: _plan(),
                      ),
                    )
                  : Padding(padding: const EdgeInsets.all(10), child: _plan())
            else if (isFull)
              Expanded(child: _picture(strings, stage))
            else
              SizedBox(height: high, child: _picture(strings, stage)),
            _tools(strings, stage, grip),
          ],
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

  Widget _tools(Strings strings, GlobalKey<OfficeStageState> stage, Cuts? grip) {
    final session = _session;
    void step(int by) {
      if (session.isPlan) {
        setState(() => _near = (_near + by * 0.5).clamp(1, 3));
      } else {
        stage.currentState?.nearer(by);
      }
    }

    final keys = [
      _key(strings, 'nearer', Signs.add, () => step(1)),
      _key(strings, 'further', Signs.remove, () => step(-1)),
      _key(strings, 'whole', Signs.target, () {
        if (session.isPlan) return setState(() => _near = 1);
        stage.currentState?.whole();
      }),
      // The plan and the picture stand for one another. Where the pictures are missing there is no choice.
      if (!session.isWithoutPictures)
        _key(
          strings,
          session.isPlan ? 'model' : 'plan',
          session.isPlan ? Signs.box : Signs.map,
          () => session.change(plan: !session.isPlan),
        ),
    ];

    return Semantics(
      container: true,
      label: officeSay(strings, 'tools.label'),
      child: Padding(
        padding: EdgeInsetsDirectional.fromSTEB(6, 4, 6 + (grip?.bottomEnd?.width ?? 0), 6),
        child: Row(
          mainAxisAlignment: grip == null ? MainAxisAlignment.center : MainAxisAlignment.start,
          children: [
            for (final key in keys)
              if (grip == null) key else Expanded(child: key),
          ],
        ),
      ),
    );
  }

  /// What is shown of the people, and how large, at the head of the picture.
  List<Widget> _sights(Strings strings) => [
    _key(
      strings,
      'names',
      Signs.badge,
      () => _session.change(names: !_session.showsNames),
      isOn: _session.showsNames,
    ),
    _key(
      strings,
      'round',
      _session.isOnRound ? Signs.pause : Signs.play,
      _session.picture?.round.isEmpty ?? true
          ? null
          : () {
              if (_session.isOnRound) {
                _session
                  ..stopRound()
                  ..change();
              } else {
                _session.startRound();
              }
            },
      isOn: _session.isOnRound,
    ),
    if (_session.isFull)
      _key(strings, 'leave', Signs.shrink, () => Navigator.of(context).maybePop())
    else
      _key(strings, 'full', Signs.grow, _openFull),
  ];

  Widget _key(
    Strings strings,
    String key,
    IconData icon,
    VoidCallback? onTap, {
    bool isOn = false,
  }) => IconButton(
    onPressed: onTap,
    isSelected: isOn,
    icon: Icon(icon, size: 22),
    tooltip: officeSay(strings, 'tools.$key'),
    style: IconButton.styleFrom(
      foregroundColor: isOn ? context.shades.onBone : context.shades.text,
      backgroundColor: isOn ? context.shades.bone : null,
      minimumSize: const Size(44, 48),
      padding: EdgeInsets.zero,
      shape: const CircleBorder(),
    ),
  );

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
                        Expanded(child: _stand(context, _full, null)),
                        if (_session.figure ?? _session.room case final Json chosen)
                          ConstrainedBox(
                            constraints: BoxConstraints(
                              maxHeight: math.min(260, MediaQuery.sizeOf(context).height * 0.3),
                            ),
                            child: SingleChildScrollView(
                              child: RowSides(18, child: _brief(context, chosen)),
                            ),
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
      ? EntryRow(
          name: labelOf(Strings.of(context), chosen),
          about: manyOf(
            Strings.of(context),
            _session.picture!.countOf('rooms', '${chosen['id']}'),
            'atWorkOf',
          ),
          onTap: () => Navigator.of(context).maybePop(),
        )
      : PersonTile(chosen, onTap: () => Navigator.of(context).maybePop());
}
