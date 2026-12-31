/// The rooms of papers one business shares with somebody who has no account here, or every one the
/// reader may open: which are open, for whom and until when.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide daysOf;
import '../../widgets/primitives.dart' show ProseText;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart';
import 'data_room_acts.dart';
import 'data_room_screen.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedRows;

class DataRoomsScreen extends StatefulWidget {
  const DataRoomsScreen({super.key, required this.auth, required this.filters, this.document});

  final AuthController auth;
  final FiltersController filters;

  /// Only the rooms this paper is in, for whoever comes from its page.
  final int? document;

  @override
  State<DataRoomsScreen> createState() => _DataRoomsScreenState();
}

class _DataRoomsScreenState extends State<DataRoomsScreen> {
  final _lists = <String, GlobalKey<AsyncSectionState<Json>>>{};

  /// The list on the screen. It belongs to what it was asked of: one key for all of them would carry the
  /// rooms of the company read before under the name of the next.
  GlobalKey<AsyncSectionState<Json>>? _rooms;
  Desk? _desk;

  Future<void> _open(BuildContext context, Desk desk, Json room) async {
    await desk.openUnder(
      context,
      room,
      (desk) => DataRoomScreen(desk: desk, id: idOf(room['id'])),
      title: Strings.of(context)('legal.modules.dataRoom'),
    );
    await _rooms?.currentState?.refresh();
  }

  Future<void> _make(BuildContext context) async {
    final (desk, read) = (_desk, _rooms?.currentState?.value);
    if (desk == null || read == null) return;

    final made = await showSheet<Json>(context, roomSheet(context, desk, mapOf(read['meta'])));
    if (made != null && context.mounted) await _open(context, desk, made);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.dataRoom,
      title: strings('legal.modules.dataRoom'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      several: true,
      follows: const {ViewPart.form},
      floatingAction: MainButton(
        strings('legal.room.make.title'),
        () => _desk == null || _rooms?.currentState?.value == null ? null : () => _make(context),
      ),
      regions: (context, subject) {
        final desk = _desk = deskOf(subject, widget.auth, widget.filters);
        _rooms = _lists.putIfAbsent('${desk.listed}/${subject.view}', GlobalKey.new);
        Future<Json> page(int page) =>
            roomsOf(desk).list(page: page, document: widget.document, view: subject.view);

        return [
          AsyncSection<Json>(
            key: _rooms,
            load: () => page(1),
            rows: 5,
            builder: (context, first) => desk.every
                ? Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      EachCompany(
                        mapOf(first['meta']),
                        desk: desk,
                        figures: [
                          for (final (words, count, tone) in const [
                            ('legal.room.openNow', 'open', null),
                            ('legal.room.preparing', 'preparing', null),
                            ('legal.adviser.waitsForApproval', 'waiting', Urgency.warning),
                          ])
                            (label: strings(words), count: (counts) => counts[count], tone: tone),
                        ],
                      ),
                      _list(context, desk, first, page, const {}),
                    ],
                  )
                : _ofOne(context, desk, first, page),
          ),
          // Clear of the button that floats over the last row.
          const SizedBox(height: 50),
        ];
      },
    );
  }

  /// The rooms of one company: what is open now by what closes first, what waits for somebody, and the rest.
  Widget _ofOne(BuildContext context, Desk desk, Json first, Future<Json> Function(int page) page) {
    final strings = Strings.of(context);
    final meta = mapOf(first['meta']);
    final rooms = rowsOf(first['data']);
    final open = [
      for (final room in rooms)
        if (room['state'] == 'open') room,
    ]..sort((a, b) => '${a['until']}'.compareTo('${b['until']}'));
    final waiting = [
      for (final room in rooms)
        if (room['waits_for_approval'] == true && room['state'] != 'open') room,
    ];
    final told = {
      for (final room in [...open, ...waiting]) idOf(room['id']),
    };
    if (rooms.isEmpty) return _list(context, desk, first, page, const {});

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        HeldTogether(
          above: (grip) => _OpenNow(
            open,
            today: '${meta['today'] ?? ''}',
            grip: grip,
            row: (room) => _room(context, desk, room, isStateTold: true),
          ),
          below: waiting.isEmpty
              ? null
              : (grip) => HeldPart(
                  grip: grip,
                  // Who may agree alone can open it now. For anybody else it waits for another person.
                  rank: meta['agrees_alone'] == true ? Rank.signal : Rank.usual,
                  title: strings('legal.adviser.waitsForApproval'),
                  children: [
                    for (final room in waiting) _room(context, desk, room, isStateTold: true),
                  ],
                ),
        ),
        if (told.length < rooms.length || ((meta['last_page'] as num?) ?? 1) > 1)
          _list(context, desk, first, page, told),
      ],
    );
  }

  /// The rooms but for those that are [told] already.
  Widget _list(
    BuildContext context,
    Desk desk,
    Json first,
    Future<Json> Function(int page) page,
    Set<int> told,
  ) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.room.$key');

    if (rowsOf(first['data']).isEmpty) {
      return Tile(
        rank: desk.every ? Rank.usual : Rank.lead,
        child: Builder(
          builder: (context) => Text(
            t(widget.document == null ? 'none' : 'noneWithPaper'),
            style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.4),
          ),
        ),
      );
    }

    return RowPanel(
      title: told.isEmpty ? strings('legal.modules.dataRoom') : t('others'),
      about: widget.document != null
          ? t('withPaper')
          : desk.every
          ? t('subtitle')
          : null,
      children: [
        PagedRows(
          first: first,
          page: page,
          row: (row) =>
              told.contains(idOf(row['id'])) ? const SizedBox.shrink() : _room(context, desk, row),
        ),
      ],
    );
  }

  Widget _room(BuildContext context, Desk desk, Json row, {bool isStateTold = false}) {
    final strings = Strings.of(context);
    final papers = (row['papers'] as num?)?.toInt() ?? 0;
    final links = (row['links_standing'] as num?)?.toInt() ?? 0;
    final waits = row['waits_for_approval'] == true && row['released_at'] == null;

    return EntryRow(
      name: '${row['name'] ?? ''}',
      state: isStateTold
          ? null
          : waits
          ? NewsMark(strings('legal.adviser.waitsForApproval'), news: News.watch)
          : NewsMark(nameOf(strings, row['state_label']) ?? '', isQuiet: true),
      about: [
        ?desk.whose(strings, row),
        '${row['recipient'] ?? ''}',
        daysOf(context, row),
        together(strings, [
          papers == 0
              ? strings('legal.room.holdsNothing')
              : strings.plural('legal.room.holds', papers),
          if (roomIsLive(row))
            links == 0
                ? strings('legal.room.noLinkOpens')
                : strings.plural('legal.room.linkCount', links),
        ]),
      ].join('\n'),
      goesOn: true,
      onTap: () => _open(context, desk, row),
    );
  }
}

/// Which rooms somebody outside can come into today, the one that closes first by the days it has left.
class _OpenNow extends StatelessWidget {
  const _OpenNow(this.open, {required this.today, required this.row, this.grip});

  /// By the day they close, the first of them first.
  final List<Json> open;

  /// The day it is where the rooms are.
  final String today;
  final Widget Function(Json room) row;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        final next = open.firstOrNull;
        final now = DateTime.tryParse(today);
        final from = DateTime.tryParse('${next?['from']}');
        final until = DateTime.tryParse('${next?['until']}');
        final left = now == null || until == null ? null : until.difference(now).inDays;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              strings('legal.room.openNow'),
              beside: Text(formats.count(open.length), style: FigureSize.head.style(context)),
            ),
            if (next == null)
              Text(
                strings('legal.room.noneOpen'),
                style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.4),
              )
            else ...[
              if (left != null && left >= 0)
                Text(
                  left == 0
                      ? strings('legal.room.closesInZero')
                      : strings.plural('legal.room.closesIn', left),
                  style: context.type.headlineLarge,
                ),
              if (from != null && until != null && until.isAfter(from))
                InHue(
                  (hues) => hues.sky,
                  child: LifeLine(
                    from: from,
                    to: until,
                    on: now,
                    starts: formats.date('${next['from']}'),
                    ends: formats.date('${next['until']}'),
                  ),
                ),
              // One that is held here stands with its days, the others under it.
              for (final room in open) row(room),
            ],
            AboveGrip(
              grip,
              child: ProseText(
                strings('legal.room.subtitle'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            ),
          ],
        );
      },
    ),
  );
}
