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
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'advice_screens.dart';
import 'adviser_pieces.dart';
import 'assigned_pieces.dart';
import 'compliance_pieces.dart';
import 'compliance_reports.dart';
import 'document_screen.dart';
import 'legal_modules.dart';
import 'legal_view.dart' show ChoiceCell;
import 'main_button.dart';
import 'paper_pieces.dart';
import 'portal_acts.dart';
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
    if (_asked) await widget.auth.renewEngagements();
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
        appBar: AppBar(title: ScreenTitle(strings('legal.portal.title'))),
        body: SectionedPage(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              if ((_reader?.engagements.length ?? 0) > 1)
                Card(
                  clipBehavior: Clip.antiAlias,
                  child: ChoiceCell(
                    label: strings('legal.portal.which'),
                    value: isolated(nameOf(strings, _engagement['entity']) ?? ''),
                    onTap: () => _choose(strings),
                  ),
                ),
              // Named by whose engagement it is, so that nothing of one business stands under the
              // name of another while the next answer is on its way.
              AsyncSection<Json>(
                key: ValueKey(_reader?.engagedBy),
                load: _load,
                rows: 5,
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
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: t('nothingYet'),
          body: t('nothingYetBody'),
        ),
      );
    }

    final purpose = '${engagement['purpose'] ?? ''}';
    // Where there are several, the business is named in the choice above, and once is enough.
    final chosenAbove = purpose.isNotEmpty && (desk.auth.user?.engagements.length ?? 0) > 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        RecordHead(
          title: chosenAbove ? purpose : nameOf(strings, engagement['entity']) ?? '',
          lines: [fieldAndDays(context, engagement), if (!chosenAbove) isolated(purpose)],
        ),
        if (start.isEmpty)
          EngagementStanding(engagement, forTheAdviser: true)
        else
          ..._standing(context),
      ],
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
    final reader = desk.auth.user!;
    final pages = <(String, Widget Function())>[
      for (final group in legalNavigation(
        reader.can,
        off: reader.partsOff,
        engagedFor: reader.engagedFor,
        given: reader.givenPages,
      ).values)
        for (final module in group)
          (strings('legal.modules.${module.name}'), () => module.screen(desk.auth, desk.filters)),
      // They belong to two parts of the center. With both turned off there is nothing to ask.
      if ((reader.givenReports ?? const []).isNotEmpty &&
          !const {'controls', 'technology'}.every(reader.partsOff.contains))
        (t('tabs.reports'), () => PortalReportsScreen(desk: desk)),
    ];
    final contacts = rowsOf(start['contacts']);

    return [
      AssignedToYou(desk: desk, given: rowsOf(start['assigned'])),
      FirstFew(
        count: reviews.length,
        most: 4,
        builder: (context, shown, more) => RowsCard(
          title: t('lead.label'),
          note: reviews.isEmpty ? null : saidIn(strings, mapOf(start['meta'])['verdicts']),
          empty: t('lead.nothing'),
          rows: [
            for (final row in reviews.take(shown))
              ReviewTile(
                row,
                own: true,
                onTap: () => _open(context, ReviewScreen(desk: desk, id: idOf(row['id']))),
              ),
          ],
          foot: more,
        ),
      ),
      FirstFew(
        count: live.length,
        most: 4,
        builder: (context, shown, more) => RowsCard(
          title: t('requests.title'),
          note: live.isEmpty ? t('requests.noneOpen') : null,
          action: (
            t('ask.title'),
            () async {
              final done = await showSheet<Object>(context, askForSheet(context, desk));
              if (done != null && context.mounted) await SectionedPage.refresh(context);
            },
          ),
          rows: [
            for (final row in live.take(shown))
              RequestTile(
                row,
                waitsOn: 'answered',
                onTap: () => _open(context, RequestScreen(desk: desk, id: idOf(row['id']))),
              ),
          ],
          foot: more,
        ),
      ),
      if (pages.isNotEmpty)
        FirstFew(
          count: pages.length,
          most: 6,
          builder: (context, shown, more) => RowsCard(
            title: t('pages.title'),
            note: t('pages.body'),
            rows: [
              for (final (title, page) in pages.take(shown))
                RowTile(title: title, onTap: () => _open(context, page())),
            ],
            foot: more,
          ),
        ),
      RowsCard(
        title: t('kept.title'),
        rows: [
          for (final part in PortalPart.values)
            RowTile(
              title: t('tabs.${part.name}'),
              lines: [t('about.${part.name}')],
              onTap: () => _open(context, PortalPartScreen(desk: desk, part: part)),
            ),
        ],
      ),
      TermsPanel(start, choices: mapOf(mapOf(start['meta'])['choices']), forTheAdviser: true),
      _signature(context),
      if (contacts.isNotEmpty)
        Panel(
          title: t('contacts'),
          note: t('contactsNote'),
          rows: [
            PanelRow(
              children: [for (final one in contacts) ProseText(isolated('${one['name'] ?? ''}'))],
            ),
          ],
        ),
    ];
  }

  /// The licence their name would stand on, and what a signature waits for all the same.
  Widget _signature(BuildContext context) {
    final strings = Strings.of(context);
    final licence = mapOrNull(start['signs_as']);
    final waits = [for (final one in rowsOf(start['cannot_sign'])) ?saidIn(strings, one)];

    return Panel(
      title: strings('legal.portal.sign.title'),
      note: strings(licence == null ? 'legal.portal.sign.none' : 'legal.portal.sign.body'),
      rows: [
        if (licence != null) PanelRow(children: [ProseText(licenceLine(context, licence))]),
        if (waits.isNotEmpty) PanelRow(children: [for (final line in waits) ProseText(line)]),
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
      appBar: AppBar(title: ScreenTitle(strings('legal.portal.tabs.reports'))),
      body: SectionedPage(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [
            RecordHead(title: nameOf(strings, desk.entity) ?? ''),
            ReportsPanel(
              ComplianceDesk(
                auth: desk.auth,
                filters: desk.filters,
                workspace: LegalModule.controls,
                entity: desk.entity,
              ),
              begins: begins,
            ),
          ],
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
    final read = _section.currentState?.value;
    if (read == null) return;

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
      appBar: AppBar(title: ScreenTitle(strings('legal.portal.tabs.${_part.name}'))),
      floatingActionButton: switch (_add) {
        (final words, final sheet)? => MainButton(
          strings(words),
          () => _section.currentState?.value == null ? null : () => _press(sheet),
        ),
        null => null,
      },
      body: SectionedPage(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [
            RecordHead(
              title: nameOf(strings, _desk.entity) ?? '',
              lines: [strings('legal.portal.about.${_part.name}')],
            ),
            AsyncSection<Json>(key: _section, load: _load, rows: 5, builder: _list),
            // Clear of the button that floats over the last row.
            if (_add != null) const SizedBox(height: 50),
          ],
        ),
      ),
    );
  }

  Widget _list(BuildContext context, Json read) {
    final strings = Strings.of(context);
    if (_part == PortalPart.log) return _log(context, read);

    final rows = rowsOf(read['data']);
    if (rows.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          body: strings(switch (_part) {
            PortalPart.notes => 'legal.adviser.note.none',
            _ => 'legal.portal.${_part.name}.none',
          }),
        ),
      );
    }

    final note = switch (_part) {
      PortalPart.reviews => saidIn(strings, mapOf(read['meta'])['verdicts']),
      PortalPart.notes => strings('legal.portal.notesBody'),
      _ => null,
    };

    return FirstFew(
      count: rows.length,
      most: 12,
      builder: (context, shown, more) => Card(
        clipBehavior: Clip.antiAlias,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (note != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                child: ProseText(note, style: Theme.of(context).textTheme.bodySmall),
              ),
            for (final (at, row) in rows.take(shown).indexed) ...[
              if (at > 0 || note != null) const Divider(),
              _row(context, row),
            ],
            if (more.isNotEmpty) ...[
              const Divider(),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: more),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _log(BuildContext context, Json first) {
    final strings = Strings.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
            child: ProseText(
              strings('legal.portal.log'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
          PagedRows(
            first: first,
            page: (page) => portalOf(_desk).log(page: page),
            row: (row) => Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: adviserLogTile(strings, row),
            ),
            empty: StateBlock(state: LoadState.empty, body: strings('legal.adviser.log.none')),
          ),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final id = idOf(row['id']);

    return switch (_part) {
      PortalPart.reviews => ReviewTile(
        row,
        own: true,
        onTap: () => _open(ReviewScreen(desk: _desk, id: id)),
      ),
      PortalPart.requests => RequestTile(
        row,
        waitsOn: 'answered',
        onTap: () => _open(RequestScreen(desk: _desk, id: id)),
      ),
      PortalPart.notes => NoteTile(
        row,
        done: (_) async => _section.currentState?.refresh(),
        acts: [
          // How it is marked decides who reads it, and is changed by whoever wrote it.
          if (row['mine'] == true &&
              mapOf(_section.currentState?.value?['meta'])['may_mark'] == true)
            RecordAct(
              strings('legal.adviser.note.${row['privileged'] == true ? 'unmark' : 'mark'}'),
              () async {
                await portalOf(_desk).mark(id, privileged: row['privileged'] != true);

                return true;
              },
              quiet: true,
            ),
        ],
      ),
      _ => _paper(context, row),
    };
  }

  /// A paper: whose it is, and the ways to it that this engagement leaves open.
  Widget _paper(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final id = idOf(row['id']);
    final readable = _desk.auth.user?.engagedIn('documents') ?? false;

    return RowTile(
      title: isolated(titleOf(strings, row) ?? strings('legal.document.nameWithheld')),
      lines: [
        labelOf(strings, row['classification_label'], ''),
        strings('legal.portal.papers.${row['brought_by_you'] == true ? 'brought' : 'given'}', {
          'date': isolated(formatsOf(context).date('${row['at'] ?? ''}')),
        }),
        if (row['has_file'] != true)
          strings('legal.portal.papers.noFile')
        else if (row['held'] case final String shut)
          strings('legal.portal.papers.shut.$shut')
        else if (row['may_download'] != true)
          strings('legal.portal.papers.noCopies'),
      ],
      onTap: readable ? () => _open(DocumentScreen(desk: _desk, id: id)) : null,
      children: [
        if (row['may_download'] == true)
          ActRow([
            RecordAct(
              strings('legal.portal.papers.take'),
              () => shareFile(context, _desk, portalOf(_desk).paperFile(id)),
              quiet: true,
            ),
          ], done: (_) async {}),
      ],
    );
  }
}
