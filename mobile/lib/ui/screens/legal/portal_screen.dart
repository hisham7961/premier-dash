/// Where an adviser from outside starts: what waits for their opinion, what they asked for, what
/// they are engaged for and which pages of the center that opens to them. Behind it are their own
/// lists, each whole.
///
/// They work for one business at a time. What the one opened to them is not open in the next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/records.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide daysOf;
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'advice_screens.dart';
import 'adviser_pieces.dart';
import 'area_pieces.dart' show SmallWords;
import 'asked_pieces.dart' show askedAndSaid;
import 'assigned_pieces.dart';
import 'compliance_pieces.dart';
import 'compliance_reports.dart';
import 'document_screen.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart';
import 'portal_acts.dart';
import 'portal_lists.dart';
import 'portal_pieces.dart';
import 'portal_room_screen.dart';
import 'searched_list.dart' show PagedRows;

/// An adviser turns to another business that engaged them. Nothing that was chosen or read for the
/// one carries over to the next.
void workUnder(AuthController auth, FiltersController filters, int entity) {
  final reader = auth.user;
  if (reader == null || !reader.fromOutside || reader.engagedBy == entity) return;

  filters.legal.reset();
  auth.workFor(entity);
}

class PortalScreen extends StatefulWidget {
  const PortalScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  /// What an address of the web's opens here: one of the lists, one question, or the start.
  static Widget pageAt(
    String address, {
    required AuthController auth,
    required FiltersController filters,
  }) {
    final desk = Desk(
      auth: auth,
      filters: filters,
      entity: mapOf(auth.user?.engagement?['entity']),
    );
    final Uri(:path, :queryParameters) = Uri.parse(address);
    final [question, room] = [
      for (final list in const ['reviews', 'rooms'])
        RegExp('^/legal/portal/$list/(\\d+)\$').firstMatch(path)?[1],
    ];
    final reports = auth.user?.givenReports ?? const [];

    return switch (PortalPart.at(path)) {
      final part? => PortalPartScreen(desk: desk, part: part),
      _ when question != null => ReviewScreen(desk: desk, id: int.parse(question)),
      _ when room != null => PortalRoomScreen(desk: desk, id: int.parse(room)),
      _ when path == '/legal/portal/reports' && reports.isNotEmpty => PortalReportsScreen(
        desk: desk,
        begins: queryParameters['report'],
      ),
      _ => PortalScreen(auth: auth, filters: filters),
    };
  }

  @override
  State<PortalScreen> createState() => _PortalScreenState();
}

class _PortalScreenState extends State<PortalScreen> {
  bool _asked = false;

  SessionUser? get _reader => widget.auth.user;
  Json get _engagement => mapOf(_reader?.engagement);
  bool get _stands => _engagement['state'] == 'standing';
  Desk get _desk =>
      Desk(auth: widget.auth, filters: widget.filters, entity: mapOf(_engagement['entity']));

  /// Empty where the engagement does not stand today. What it is instead is in the session.
  Future<Json> _load() async {
    // Signing in has just said what they are engaged for. After that it is asked again, because an
    // engagement can end while its pages are open.
    if (_asked) await widget.auth.reread();
    _asked = true;
    if (!_stands) return const {};

    try {
      return await portalOf(_desk).show();
    } on ApiException {
      // Being refused had the session read again: what became of the engagement is in it.
      if (_stands) rethrow;

      return const {};
    }
  }

  Future<void> _choose(Strings strings) async {
    final chosen = await showChoiceSheet<int>(
      context,
      title: strings('legal.portal.which'),
      value: _reader?.engagedBy,
      choices: [
        for (final row in _reader?.engagements ?? const <Json>[])
          (
            idOf(mapOf(row['entity'])['id']),
            isolated(nameOf(strings, row['entity']) ?? ''),
            together(strings, [
              nameOf(strings, row['discipline_label']),
              nameOf(strings, row['state_label']),
            ]),
          ),
      ],
    );
    if (chosen != null) workUnder(widget.auth, widget.filters, chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListenableBuilder(
      listenable: widget.auth,
      builder: (context, _) => Scaffold(
        appBar: HeadBar(title: ScreenTitle(strings('legal.portal.title'))),
        body: SectionedPage(
          padding: pageRoom(context, hasSides: true),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if ((_reader?.engagements.length ?? 0) > 1)
                ScopeLine([
                  ScopePick(
                    label: strings('legal.portal.which'),
                    value: isolated(nameOf(strings, _engagement['entity']) ?? ''),
                    onTap: () => _choose(strings),
                  ),
                ]),
              // Named by whose engagement it is, so that nothing of one business stands under the
              // name of another while the next answer is on its way.
              AsyncSection<Json>(
                key: ValueKey(_reader?.engagedBy),
                load: _load,
                rows: 5,
                panel: true,
                // It can end while a page behind this one is open, after this was asked.
                builder: (context, start) =>
                    _Start(desk: _desk, engagement: _engagement, start: _stands ? start : const {}),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Start extends StatelessWidget {
  const _Start({required this.desk, required this.engagement, required this.start});

  final Desk desk;

  /// As the session has it, with the business it is for.
  final Json engagement;

  /// What `GET …/portal/entities/{entity}` answered. Empty while the engagement does not stand.
  final Json start;

  Future<void> _open(BuildContext context, Widget page) async {
    await openPage<void>(context, page);
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.portal.$key', args);

    if (engagement.isEmpty) {
      return Blank(title: t('nothingYet'), body: t('nothingYetBody'));
    }
    if (start.isEmpty) return ClosedHouse(engagement);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: _standing(context),
    );
  }

  List<Widget> _standing(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.portal.$key', args);
    final reviews = rowsOf(start['reviews']);
    final requests = rowsOf(start['requests']);
    // What was answered waits for them, and what was not waits for the business.
    final live = [
      for (final row in requests)
        if (row['state'] == 'answered') row,
      for (final row in requests)
        if (row['state'] != 'answered') row,
    ];
    // One whose record went, or whose assignment ran out, is open still and is no answer of theirs any more.
    final first = reviews.where((row) => row['may_answer'] != false).firstOrNull;
    final others = [
      for (final row in reviews)
        if (row != first) row,
    ];
    final verdicts = saidIn(strings, mapOf(start['meta'])['verdicts']);
    void question(Json row) => _open(context, ReviewScreen(desk: desk, id: idOf(row['id'])));

    // The house as the session names it, with what went between the two.
    final held = {...engagement, ...start};

    return askedAndSaid(
      context,
      first: (grip) => first == null
          ? HouseLead(held, grip: grip)
          : WantsAnswer(first, grip: grip, onOpen: () => question(first), note: verdicts),
      second: first == null ? null : (grip) => HouseLead(held, grip: grip, isFirst: false),
      // What they were given to read stands under what is wanted of them.
      isUnderFirst: (at) => at == (others.isNotEmpty ? 2 : 1),
      under: [
        if (others.isNotEmpty)
          RowPanel(
            title: t(first == null ? 'tabs.reviews' : 'wants.then'),
            children: [
              ShortList([
                for (final row in others) AskedRow(row, onTap: () => question(row)),
              ], first: 3),
            ],
          ),
        _wishes(context, live),
        AssignedToYou(desk: desk, given: rowsOf(start['assigned']), pages: _pages(context)),
        _soFar(context),
        _terms(context),
      ],
    );
  }

  Widget _wishes(BuildContext context, List<Json> live) {
    final strings = Strings.of(context);

    return RowPanel(
      title: strings('legal.portal.requests.title'),
      about: live.isEmpty ? strings('legal.portal.requests.noneOpen') : null,
      foot: ActRow([
        RecordAct.asking(
          strings('legal.portal.ask.title'),
          () => askForSheet(context, desk),
          quiet: true,
        ),
      ], done: (_) => SectionedPage.refresh(context)),
      children: [
        if (live.isNotEmpty)
          ShortList([
            for (final row in live)
              WishRow(
                row,
                onTap: () => _open(context, RequestScreen(desk: desk, id: idOf(row['id']))),
              ),
          ], first: 3),
      ],
    );
  }

  /// The pages of the center that this engagement opens, each with the address it has on the web.
  List<OpenPage> _pages(BuildContext context) {
    final strings = Strings.of(context);
    final reader = desk.auth.user!;

    return [
      for (final group in legalNavigation(reader).values)
        for (final module in group)
          (
            name: strings('legal.modules.${module.name}'),
            address: module.address,
            open: () => _open(context, module.screen(desk.auth, desk.filters)),
          ),
      // They belong to two parts of the center. With both turned off there is nothing to ask.
      if ((reader.givenReports ?? const []).isNotEmpty &&
          !const {'controls', 'technology'}.every(reader.partsOff.contains))
        (
          name: strings('legal.portal.tabs.reports'),
          address: '/legal/portal/reports',
          open: () => _open(context, PortalReportsScreen(desk: desk)),
        ),
    ];
  }

  /// Their own lists, each by what it holds.
  Widget _soFar(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: strings('legal.portal.kept.title'),
      children: [
        for (final part in PortalPart.values)
          EntryRow(
            lead: Icon(part.sign, size: 20),
            name: strings('legal.portal.tabs.${part.name}'),
            about: strings('legal.portal.about.${part.name}'),
            goesOn: true,
            onTap: () => _open(context, PortalPartScreen(desk: desk, part: part)),
          ),
      ],
    );
  }

  /// What is looked up once: whom to ask, what may be opened to them, and what they sign on.
  Widget _terms(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.portal.$key', args);
    final contacts = rowsOf(start['contacts']);
    final licence = mapOrNull(start['signs_as']);
    final waits = [for (final one in rowsOf(start['cannot_sign'])) ?saidIn(strings, one)];
    final choices = mapOf(mapOf(start['meta'])['choices']);
    final kinds = [
      for (final (list, given) in const [('areas', 'areas'), ('categories', 'opens')])
        for (final (key, _, _) in offered(strings, choices[list]))
          listOf(start[given]).contains(key),
      start['copies'] == true,
    ];
    final opened = kinds.where((one) => one).length;

    return RowPanel(
      children: [
        if (contacts.isNotEmpty)
          EntryRow(
            name: t('contacts'),
            about: t('contactsNote'),
            beneath: Text(
              formatsOf(context)
                  .list([for (final one in contacts) isolated('${one['name'] ?? ''}')]),
              style: context.type.titleSmall,
            ),
          ),
        FoldRow(
          name: t('sign.title'),
          about: licence == null ? t('sign.none') : licenceLine(context, licence),
          state: waits.isEmpty ? null : NewsMark(t('cannotSign'), news: News.watch),
          isOpen: waits.isNotEmpty,
          within: (context) => SmallWords([if (licence != null) t('sign.body'), ...waits]),
        ),
        FoldRow(
          name: t('scope'),
          about: t('scopeCount', {
            'open': isolated('$opened'),
            'closed': isolated('${kinds.length - opened}'),
          }),
          within: (context) => TermsPanel(start, choices: choices, isFolded: true, isLed: true),
        ),
      ],
    );
  }
}

/// What the registers of the business hold, asked as a report, where one was given by its name.
class PortalReportsScreen extends StatelessWidget {
  const PortalReportsScreen({super.key, required this.desk, this.begins});

  final Desk desk;

  /// The report its address names.
  final String? begins;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.portal.tabs.reports'))),
      body: SectionedPage(
        padding: pageRoom(context, hasSides: true),
        child: ReportsPanel(
          ComplianceDesk(
            auth: desk.auth,
            filters: desk.filters,
            workspace: LegalModule.controls,
            entity: desk.entity,
          ),
          begins: begins,
          isGiven: true,
        ),
      ),
    );
  }
}

/// The adviser's own lists.
enum PortalPart {
  reviews,
  requests,
  notes,
  papers,
  log;

  IconData get sign => switch (this) {
    reviews => Signs.help,
    requests => Signs.send,
    notes => Signs.pencil,
    papers => Signs.paper,
    log => Signs.clock,
  };

  /// The list an address of the web opens on.
  static PortalPart? at(String address) =>
      values.where((one) => address == '/legal/portal/${one.name}').firstOrNull;
}

/// One of the adviser's lists: all that was ever asked of them, all they ever asked for, their notes,
/// the papers that passed between them and the business, and what they did.
class PortalPartScreen extends StatefulWidget {
  const PortalPartScreen({super.key, required this.desk, required this.part});

  final Desk desk;
  final PortalPart part;

  @override
  State<PortalPartScreen> createState() => _PortalPartScreenState();
}

class _PortalPartScreenState extends State<PortalPartScreen> {
  final _section = GlobalKey<AsyncSectionState<Json>>();

  Desk get _desk => widget.desk;
  PortalPart get _part => widget.part;

  Future<Json> _load() => switch (_part) {
    PortalPart.reviews => portalOf(_desk).reviews(),
    PortalPart.requests => portalOf(_desk).requests(),
    PortalPart.notes => portalOf(_desk).notes(),
    PortalPart.papers => portalOf(_desk).papers(),
    PortalPart.log => portalOf(_desk).log(),
  };

  /// What can be added to the list, once it is there: how a note may be marked and which files are
  /// taken arrive with it.
  (String, Widget Function(Json meta))? get _add => switch (_part) {
    PortalPart.requests => ('legal.portal.ask.title', (_) => askForSheet(context, _desk)),
    PortalPart.notes => ('legal.adviser.note.write', (meta) => ownNoteSheet(context, _desk, meta)),
    PortalPart.papers => ('legal.portal.papers.bring', (meta) => bringSheet(context, _desk, meta)),
    PortalPart.reviews || PortalPart.log => null,
  };

  Future<void> _press(Widget Function(Json meta) sheet) async {
    // To ask for something takes nothing from the list. What the other two need comes with it, so it is asked for again.
    if (_section.currentState?.value == null && _part != PortalPart.requests) {
      await _section.currentState?.refresh();
      if (!mounted || _section.currentState?.value == null) return;
    }
    final read = _section.currentState?.value ?? const {};

    final done = await showSheet<Object>(context, sheet(mapOf(read['meta'])));
    if (done != null && mounted) await _section.currentState?.refresh();
  }

  Future<void> _open(Widget page) async {
    await openPage<void>(context, page);
    if (mounted) await _section.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.portal.tabs.${_part.name}'))),
      extendBody: true,
      bottomNavigationBar: switch (_add) {
        (final words, final sheet)? => ThumbBar([
          Doing(
            strings(words),
            _part == PortalPart.notes ? Signs.pencil : Signs.add,
            () => _press(sheet),
          ),
        ], isMain: _part != PortalPart.requests),
        null => null,
      },
      body: Builder(
        builder: (context) => SectionedPage(
          padding: pageRoom(
            context,
            hasSides: true,
            below: _add == null ? 28 : 28 + MediaQuery.paddingOf(context).bottom,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              // Whoever is engaged by more than one business reads here whose list it is.
              if ((_desk.auth.user?.engagements.length ?? 0) > 1)
                ScopeLine([
                  ScopePick(
                    label: strings('legal.portal.which'),
                    value: isolated(nameOf(strings, _desk.entity) ?? ''),
                    onTap: null,
                  ),
                ]),
              AsyncSection<Json>(
                key: _section,
                load: _load,
                rows: 5,
                panel: true,
                builder: (context, read) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: _list(context, read),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  List<Widget> _list(BuildContext context, Json read) {
    final strings = Strings.of(context);
    if (_part == PortalPart.log) return [_log(context, read)];

    final rows = rowsOf(read['data']);
    if (rows.isEmpty) {
      return [
        Blank(
          title: strings(
            _part == PortalPart.notes
                ? 'legal.adviser.note.none'
                : 'legal.portal.${_part.name}.none',
          ),
          body: strings('legal.portal.about.${_part.name}'),
          sign: _part.sign,
        ),
      ];
    }

    return switch (_part) {
      PortalPart.reviews => questionsAsked(
        context,
        read,
        onOpen: (row) => _open(ReviewScreen(desk: _desk, id: idOf(row['id']))),
      ),
      PortalPart.requests => wishesAsked(
        context,
        rows,
        onOpen: (row) => _open(RequestScreen(desk: _desk, id: idOf(row['id']))),
      ),
      PortalPart.notes => [
        NoteTalk(
          rows,
          done: (_) async => _section.currentState?.refresh(),
          actsOf: (note) => [
            // How it is marked decides who reads it, and is changed by whoever wrote it.
            if (note['mine'] == true && mapOf(read['meta'])['may_mark'] == true)
              RecordAct(
                strings('legal.adviser.note.${note['privileged'] == true ? 'unmark' : 'mark'}'),
                () async {
                  await portalOf(_desk)
                      .mark(idOf(note['id']), privileged: note['privileged'] != true);

                  return true;
                },
                quiet: true,
              ),
          ],
        ),
      ],
      _ => _papers(context, rows),
    };
  }

  Widget _log(BuildContext context, Json first) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final me = _desk.auth.user?.name;
    final total = (mapOf(first['meta'])['total'] as num?)?.toInt() ?? 0;

    return PagedRows(
      first: first,
      page: (page) => portalOf(_desk).log(page: page),
      row: (row) => LogByDay([row], adviser: me),
      together: (rows) => rows.isEmpty
          ? null
          : Sides.led([
              Tile(
                title: strings('legal.portal.logged.title'),
                about: [
                  strings('legal.portal.log'),
                  // The drawing holds the lines read so far, and says so while there are older ones.
                  if (total > rows.length)
                    strings('legal.timeline.cut', {
                      'shown': formats.count(rows.length),
                      'total': formats.count(total),
                    }),
                ].join('\n'),
                rank: Rank.lead,
                child: LoggedDays(rows, me: me),
              ),
              Tile(child: LogByDay(rows, adviser: me)),
            ]),
      empty: Blank(
        title: strings('legal.adviser.log.none'),
        body: strings('legal.portal.log'),
        sign: _part.sign,
      ),
    );
  }

  /// By who brought them: what the business gave leads, for that is what the adviser came for.
  List<Widget> _papers(BuildContext context, List<Json> rows) {
    final strings = Strings.of(context);
    Widget side(String name, {required bool isMine, Rank rank = Rank.usual}) {
      final own = [
        for (final row in rows)
          if ((row['brought_by_you'] == true) == isMine) row,
      ];

      return RowPanel(
        title: strings('legal.portal.sides.$name'),
        rank: rank,
        children: [
          if (own.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: ProseText(strings('legal.portal.sides.noneTheirs')),
            )
          else
            ShortList([for (final row in own) _paper(context, row)], first: 8),
        ],
      );
    }

    return [
      Sides([
        side('theirs', isMine: false, rank: Rank.lead),
        if (rows.any((row) => row['brought_by_you'] == true)) Aside(side('mine', isMine: true)),
      ]),
    ];
  }

  /// A paper: whose it is, and the ways to it that this engagement leaves open.
  Widget _paper(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final id = idOf(row['id']);

    final way = _desk.intoRecord(
      'legal.document',
      id,
      () => _open(DocumentScreen(desk: _desk, id: id)),
    );

    return EntryRow(
      lead: HueMark((hues) => row['brought_by_you'] == true ? hues.orchid : hues.sky),
      name: isolated(titleOf(strings, row) ?? strings('legal.document.nameWithheld')),
      about: together(strings, [
        labelOf(strings, row['classification_label'], ''),
        amidLine(
          strings('legal.portal.papers.${row['brought_by_you'] == true ? 'brought' : 'given'}', {
            'date': isolated(formatsOf(context).dayInList('${row['at'] ?? ''}')),
          }),
        ),
      ]),
      beneath: row['has_file'] != true
          ? ProseText(strings('legal.portal.papers.noFile'))
          : row['held'] is String
          ? ProseText(strings('legal.portal.papers.shut.${row['held']}'))
          : row['may_download'] != true
          ? ProseText(strings('legal.portal.papers.noCopies'))
          : ActRow([
              RecordAct(
                strings('legal.portal.papers.take'),
                () => shareFile(context, _desk, portalOf(_desk).paperFile(id)),
                quiet: true,
              ),
            ], done: (_) async {}),
      goesOn: way != null,
      onTap: way,
    );
  }
}
