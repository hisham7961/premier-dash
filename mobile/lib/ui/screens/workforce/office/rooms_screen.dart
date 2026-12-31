/// The house of an office as it stands and who sits where in it. Whoever may arrange it gives somebody another desk
/// here. The walls and the furniture are arranged on the web (`workforceWebOnly`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/office_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/arranged.dart';
import '../../../../models/office/plan.dart' show Furniture;
import '../../../../models/papers.dart' show Json, inLanguage, rowsOf, together;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, FormStep, openPage;
import '../../../office/office_kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show SearchField;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/academy_words.dart' show WayOn;
import '../parts/moments.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'house_parts.dart';
import 'office_pieces.dart' show QuietWords;
import 'office_words.dart';

class RoomsScreen extends StatelessWidget {
  const RoomsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.rooms',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      _House(
        OfficeRepository(office.desk),
        opens: (link) => workforceLink(context, link, auth: auth, filters: filters),
      ),
    ],
  );
}

class _House extends StatefulWidget {
  const _House(this.office, {required this.opens});
  final OfficeRepository office;
  final VoidCallback? Function(String link) opens;

  @override
  State<_House> createState() => _HouseState();
}

class _HouseState extends State<_House> {
  late Furniture _furniture;

  /// What an act gave back holds until the next answer.
  Json? _changed;

  Future<Json> _load() async {
    _furniture = await OfficeKit.kinds();
    final house = await widget.office.layout();
    _changed = null;
    return house;
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 6,
    panel: true,
    load: _load,
    builder: (context, asked) {
      final strings = Strings.of(context);
      final house = _changed ?? asked;
      if (mapOf(house['may'])['arrange'] != true) {
        return StateBlock(
          state: LoadState.forbidden,
          title: arrangeSay(strings, 'rooms.notYours'),
          body: arrangeSay(strings, 'rooms.notYoursBody'),
        );
      }
      final layout = mapOrNull(house['layout']);
      if (layout == null) {
        return SectionCard(
          title: arrangeSay(strings, 'rooms.stands'),
          child: ProseText(arrangeSay(strings, 'rooms.none')),
        );
      }

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          _stands(context, house, layout),
          _Seats(
            house: house,
            layout: layout,
            furniture: _furniture,
            office: widget.office,
            onChanged: (now) => setState(() => _changed = now),
          ),
        ],
      );
    },
  );

  Widget _stands(BuildContext context, Json house, Json layout) {
    final strings = Strings.of(context);
    final version = mapOf(house['version']);
    final draft = mapOrNull(house['draft']);
    final names = namesOf(context, layout);
    final formats = formatsOf(context);

    // The house itself comes first, then what made it so, then what waits.
    return Tile(
      title: arrangeSay(strings, 'rooms.stands'),
      about: sizeOfVersion(context, version),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          HouseSheets(layout, label: arrangeSay(strings, 'rooms.stands')),
          if (draft != null)
            NoteBox(
              lines: [
                arrangeSay(strings, 'rooms.draft', {
                  'when': momentOf(context, draft['updated_at']),
                }),
              ],
            ),
          for (final one in rowsOf(house['empty_rooms']))
            QuietWords(
              arrangeSay(strings, 'rooms.empty', {
                'room': isolated(names['${one['room']}'] ?? labelOf(strings, one)),
                'since': formats.date(one['since'] as String?),
                'until': formats.date(one['until'] as String?),
              }),
            ),
          for (final one in rowsOf(house['told']))
            QuietWords(
              together(strings, [
                inLanguage(strings, one['text'], one['text_ar']) ?? '',
                if (one['at'] != null) momentOf(context, one['at']),
              ]),
            ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(versionSays(context, version), style: context.type.bodyMedium),
              if (version['note'] case final String note) QuietWords(isolated(note)),
              if (widget.opens('/workforce/rooms/versions') case final open?)
                WayOn(arrangeSay(strings, 'pages.versions'), open),
            ],
          ),
          QuietWords(strings('workforce.phone.office.arrangeOnWeb')),
        ],
      ),
    );
  }
}

/// Who sits where, and how somebody gets another desk: a free one, that of somebody else, who then takes theirs, or
/// whichever the office chooses again. It holds at once, without a draft.
class _Seats extends StatefulWidget {
  const _Seats({
    required this.house,
    required this.layout,
    required this.furniture,
    required this.office,
    required this.onChanged,
  });

  final Json house;
  final Json layout;
  final Furniture furniture;
  final OfficeRepository office;
  final void Function(Json house) onChanged;

  @override
  State<_Seats> createState() => _SeatsState();
}

class _SeatsState extends State<_Seats> {
  static const _byItself = 'office';
  String _term = '';

  String _called(BuildContext context, Desk desk, Map<String, String> names) =>
      arrangeSay(Strings.of(context), 'seats.desk', {
        'room': isolated(names[desk.room] ?? ''),
        'n': countOf(context, desk.n),
        'floor': isolated(names[desk.floor] ?? ''),
      });

  static Json _whose(Json seat) => {
    ...mapOf(seat['who']),
    if (seat['look'] != null) 'look': seat['look'],
  };
  static Somebody? _who(Json seat) => Somebody.from(_whose(seat));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = namesOf(context, widget.layout);
    final desks = {for (final one in desksOf(widget.layout, widget.furniture)) one.seat: one};
    final seats = [
      for (final one in rowsOf(widget.house['seats']))
        if (one['who'] != null) one,
    ];
    final taken = {
      for (final one in seats)
        if (one['seat'] != null) '${one['seat']}': one,
    };
    final free = desks.keys.where((seat) => !taken.containsKey(seat)).length;
    String where(Json one) => switch (desks[one['seat']]) {
      final desk? => _called(context, desk, names),
      null => arrangeSay(strings, 'seats.none'),
    };
    final shown = [
      for (final one in seats)
        if (plainWords('${_who(one)?.name(strings)} ${where(one)}').contains(plainWords(_term)))
          one,
    ];

    return Tile(
      title: arrangeSay(strings, 'seats.heading'),
      about: together(strings, [
        strings.plural('workforce.arrange.people', seats.length, {
          'n': countOf(context, seats.length),
        }),
        if (free > 0)
          strings.plural('workforce.arrange.seats.free', free, {'n': countOf(context, free)})
        else
          arrangeSay(strings, 'seats.noFree'),
      ]),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (seats.isEmpty)
            ProseText(arrangeSay(strings, 'seats.nobody'))
          else
            // What a press does is said once, and not by a button in every row.
            QuietWords(strings('workforce.phone.office.pressForDesk')),
          if (seats.length > 8)
            SearchField(
              label: arrangeSay(strings, 'seats.find'),
              hint: '',
              value: _term,
              onChanged: (term) => setState(() => _term = term),
            ),
          if (seats.isNotEmpty && shown.isEmpty) ProseText(arrangeSay(strings, 'seats.noneFound')),
          FirstFew(
            count: shown.length,
            most: shown.length == 9 ? 9 : 8,
            builder: (context, count, more) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in shown.take(count)) _row(one, where(one), desks, taken, names),
                ...more,
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Somebody with what they are here and, on a line of its own, their desk. That it is an AI employee is the shape
  /// and the mark of the face, and is heard.
  Widget _row(
    Json one,
    String where,
    Map<String, Desk> desks,
    Map<String, Json> taken,
    Map<String, String> names,
  ) {
    final strings = Strings.of(context);
    final who = _who(one);

    return Semantics(
      label: who?.being(strings),
      hint: arrangeSay(strings, 'seats.title', {'name': who?.name(strings) ?? ''}),
      child: EntryRow(
        name: who?.name(strings) ?? strings('workforce.parts.nobody'),
        about: [
          ?who?.title(strings),
          together(strings, [
            where,
            if (one['by_hand'] == true) arrangeSay(strings, 'seats.byHand'),
          ]),
        ].join('\n'),
        lead: who == null ? null : WhoFace(who),
        goesOn: true,
        onTap: () => _another(one, where, desks, taken, names),
      ),
    );
  }

  Future<void> _another(
    Json one,
    String where,
    Map<String, Desk> desks,
    Map<String, Json> taken,
    Map<String, String> names,
  ) async {
    final strings = Strings.of(context);
    final who = '${one['key']}';
    final now = await showSheet<Json>(
      context,
      FormSheet(
        title: arrangeSay(strings, 'seats.title', {
          'name': isolated(_who(one)?.name(strings) ?? ''),
        }),
        // Where they sit now: the row it was opened from lies under the sheet.
        about: where,
        body: arrangeSay(strings, 'seats.body'),
        action: arrangeSay(strings, 'seats.give'),
        asks: (_) => [
          FormAsk.choice('seat', arrangeSay(strings, 'seats.which'), [
            (_byItself, arrangeSay(strings, 'seats.byOffice'), null),
            // What is free comes before what somebody would have to leave.
            for (final desk in desks.values)
              if (!taken.containsKey(desk.seat))
                (desk.seat, _called(context, desk, names), arrangeSay(strings, 'seats.isFree')),
            for (final desk in desks.values)
              if (taken[desk.seat] case final other? when other['key'] != one['key'])
                (desk.seat, _called(context, desk, names), _who(other)?.told(strings)),
          ], required: true),
        ],
        send: (answers) {
          final seat = '${answers['seat']}';
          final other = taken[seat];

          return other != null
              ? widget.office.exchange(who, '${other['key']}')
              : widget.office.seat(who, seat == _byItself ? null : seat);
        },
      ),
    );
    if (now == null || !mounted) return;
    sayDone(context, arrangeSay(strings, 'seats.given'));
    if (now['layout'] != null) {
      widget.onChanged(now);
    } else {
      await SectionedPage.refresh(context);
    }
  }
}
