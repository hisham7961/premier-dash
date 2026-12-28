/// The rooms of papers one business shares with somebody who has no account here, or every one the
/// reader may open: which are open, for whom and until when.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart';
import 'compliance_pieces.dart';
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
                      _list(context, desk, first, page),
                    ],
                  )
                : _list(context, desk, first, page),
          ),
          // Clear of the button that floats over the last row.
          const SizedBox(height: 50),
        ];
      },
    );
  }

  Widget _list(BuildContext context, Desk desk, Json first, Future<Json> Function(int page) page) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.room.$key');

    if (rowsOf(first['data']).isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          body: t(widget.document == null ? 'none' : 'noneWithPaper'),
        ),
      );
    }

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
            child: ProseText(
              t(widget.document == null ? 'subtitle' : 'withPaper'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
          PagedRows(first: first, page: page, row: (row) => _room(context, desk, row)),
        ],
      ),
    );
  }

  Widget _room(BuildContext context, Desk desk, Json row) {
    final strings = Strings.of(context);
    final papers = (row['papers'] as num?)?.toInt() ?? 0;
    final links = (row['links_standing'] as num?)?.toInt() ?? 0;

    return RowTile(
      title: isolated('${row['name'] ?? ''}'),
      company: desk.whose(strings, row),
      quiet: const {'over', 'ended'}.contains(row['state']),
      chips: [roomState(strings, row, waits: row['waits_for_approval'] == true)],
      lines: [
        isolated('${row['recipient'] ?? ''}'),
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
      ],
      onTap: () => _open(context, desk, row),
    );
  }
}
