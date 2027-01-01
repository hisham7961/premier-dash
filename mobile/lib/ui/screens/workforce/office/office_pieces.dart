/// The parts beside the picture of an office: whoever is in it as rows, its rooms, its floors, its houses, and how
/// everybody stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/papers.dart' show Json, amidLine, inLanguage, rowsOf, together;
import '../../../kit/kit.dart' hide Figure, SignMark;
import '../../../office/office_session.dart';
import '../../../office/plan_drawing.dart';
import '../../../office/sign_mark.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/faced_row.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import 'office_words.dart';

/// Where a link leads for this reader, or null.
typedef Opens = VoidCallback? Function(String? link);

/// Somebody of the picture as a row that chooses them: face, name, how they stand and what they are at.
class PersonTile extends StatelessWidget {
  const PersonTile(
    this.figure, {
    super.key,
    required this.onTap,
    this.place,
    this.isChosen = false,
    this.isFull = false,
    this.isStateSaid = false,
    this.isKindSaid = false,
    this.isWhySaid = false,
    this.usualSince,
  });

  final Figure figure;
  final VoidCallback onTap;

  /// Where they sit, said in the management view.
  final String? place;
  final bool isChosen;

  /// With everything the list of the management view says.
  final bool isFull;

  /// The list has said over it how they stand, or for all of them whether they are employees or colleagues.
  final bool isStateSaid;
  final bool isKindSaid;

  /// And why, where it is the same for all who stand alike.
  final bool isWhySaid;

  /// Since when most of the list stand as they do. It is said once, under the list.
  final Object? usualSince;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(figure);
    if (who == null) return const SizedBox.shrink();
    final doing = mapOrNull(figure['doing']);
    final why = saidIn(strings, figure['why']);
    final steps = saidIn(strings, doing?['steps_said']);
    final since = figure['since'];

    return Semantics(
      selected: isChosen,
      child: FacedRow(
        name: isolated(who.name(strings)),
        who: who,
        states: [
          if (!isStateSaid)
            Row(
              mainAxisSize: MainAxisSize.min,
              spacing: 6,
              children: [
                SignMark(signOf(figure)),
                Flexible(
                  child: ProseText(
                    saidIn(strings, figure['said']) ?? '',
                    style: context.type.bodyMedium,
                  ),
                ),
              ],
            ),
        ],
        lines: [
          // What they are at is what tells one from the next; why they wait stands under it.
          if (isFull)
            ?switch (doingOf(strings, figure)) {
              final words? => isolated(words),
              null => null,
            }
          else if (doing?['title'] ?? why case final String words)
            isolated(words),
          if (isFull && !isWhySaid) why,
          steps,
          together(strings, [
            if (!isKindSaid) who.being(strings),
            if (isFull) place ?? officeSay(strings, 'list.noPlace'),
            if (isFull && since != null && since != usualSince)
              amidLine(sinceInList(context, since)),
          ]),
        ],
        onTap: onTap,
      ),
    );
  }
}

/// Since when, as a row of a list says it.
String sinceInList(BuildContext context, Object? since) => Strings.of(context)(
  'workforce.parts.when.since',
  {'when': formatsOf(context).momentInList('$since')},
);

/// [all] as they come, those beside each other of whom [of] says the same taken together.
List<(String, List<Figure>)> alike(Iterable<Figure> all, String Function(Figure one) of) {
  final groups = <(String, List<Figure>)>[];
  for (final one in all) {
    final said = of(one);
    if (groups.lastOrNull?.$1 == said) {
      groups.last.$2.add(one);
    } else {
      groups.add((said, [one]));
    }
  }

  return groups;
}

/// A state as its sign and its word, over whoever stands so.
class StandsSo extends StatelessWidget {
  const StandsSo(this.sign, this.said, {super.key});
  final OfficeSign sign;
  final String said;

  @override
  Widget build(BuildContext context) => Row(
    spacing: Space.two,
    children: [
      SignMark(sign, size: 20),
      Expanded(child: ProseText(said, style: context.type.titleSmall)),
    ],
  );
}

/// The people of [all] under the word for how they stand, each group once; that all of them are employees, or colleagues,
/// is said once at the foot.
Widget _byState(List<Figure> all, OfficeSession session) {
  final states = <Object?, List<Figure>>{};
  for (final one in all) {
    (states[one['state']] ??= []).add(one);
  }
  final people = [for (final some in states.values) ...some];
  final kinds = {for (final one in people) one['being'] == 'ai'};
  final isKindSaid = people.length > 1 && kinds.length == 1;

  return FirstFew(
    count: people.length,
    most: 12,
    builder: (context, shown, more) {
      final strings = Strings.of(context);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final (said, some) in alike(
            people.take(shown),
            (one) => saidIn(strings, one['said']) ?? '',
          )) ...[
            StandsSo(signOf(some.first), said),
            for (final one in some)
              PersonTile(
                one,
                isStateSaid: true,
                isKindSaid: isKindSaid,
                onTap: () => session.choose('${one['id']}'),
              ),
          ],
          if (isKindSaid)
            QuietWords(officeSay(strings, kinds.single ? 'needs.allAi' : 'needs.allHuman')),
          ...more,
        ],
      );
    },
  );
}

class QuietWords extends StatelessWidget {
  const QuietWords(this.words, {super.key});
  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2));
}

/// Whatever was chosen in the picture, under its name, with the way to let go of it.
class ChosenCard extends StatelessWidget {
  const ChosenCard({
    super.key,
    required this.title,
    required this.children,
    this.count,
    this.onClose,
    this.rank = Rank.usual,
    this.grip,
    this.isInHead = false,
  });

  final String title;

  /// How many are in it.
  final int? count;
  final List<Widget> children;
  final VoidCallback? onClose;
  final Rank rank;
  final Cuts? grip;

  /// Whether the name stands in the head that grips into the picture. Beside a number, or where it is long, that head is
  /// too narrow for it, and it has the whole line under it.
  final bool isInHead;

  @override
  Widget build(BuildContext context) => Tile(
    rank: rank,
    grip: grip,
    child: Builder(
      builder: (context) {
        final isBeside = grip?.topStart == null || isInHead;
        final name = Semantics(
          header: true,
          child: ProseText(title, style: context.type.titleMedium),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  if (isBeside) Expanded(child: name),
                  if (count case final many?)
                    Text(countOf(context, many), style: FigureSize.high.style(context)),
                  if (!isBeside) const Spacer(),
                  if (onClose != null)
                    Transform.translate(
                      offset: Offset(
                        Directionality.of(context) == TextDirection.rtl ? -12 : 12,
                        -12,
                      ),
                      child: IconButton(
                        onPressed: onClose,
                        icon: const Icon(Signs.close, size: 20),
                        tooltip: officeSay(Strings.of(context), 'close'),
                      ),
                    ),
                ],
              ),
            ),
            if (!isBeside) name,
            ...children,
          ],
        );
      },
    ),
  );
}

/// Those of one state, once its line was pressed.
class PeopleCard extends StatelessWidget {
  const PeopleCard({
    super.key,
    required this.title,
    required this.people,
    required this.none,
    required this.session,
    this.onClose,
    this.grip,
  });

  final String title;
  final List<Figure> people;
  final String none;
  final OfficeSession session;
  final VoidCallback? onClose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => ChosenCard(
    title: title,
    count: people.isEmpty ? null : people.length,
    onClose: onClose,
    grip: grip,
    children: [if (people.isEmpty) QuietWords(none) else _byState(people, session)],
  );
}

/// The meetings that are held now, each with the way to its room.
class MeetingsNow extends StatelessWidget {
  const MeetingsNow(this.session, {super.key});
  final OfficeSession session;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final picture = session.picture!;
    if (picture.gatherings.isEmpty) return const SizedBox.shrink();

    return RowPanel(
      title: officeSay(strings, 'needs.meetings'),
      children: [
        for (final one in picture.gatherings)
          EntryRow(
            name: isolated(
              (one['subject'] as String?) ?? officeSay(strings, 'panel.meetingClosed'),
            ),
            about: together(strings, [
              if (picture.rooms[one['room']] case final room?) labelOf(strings, room),
              strings.plural(
                'workforce.office.needs.sit',
                listOf(one['figures']).length + othersOf(one),
                {'n': listOf(one['figures']).length + othersOf(one)},
              ),
            ]),
            goesOn: picture.rooms.containsKey(one['room']),
            onTap: picture.rooms.containsKey(one['room'])
                ? () => session.choose('${one['room']}')
                : null,
          ),
      ],
    );
  }
}

/// A chosen room: who has their desk there and who is in it now, and a meeting that is held in it.
class RoomCard extends StatelessWidget {
  const RoomCard(this.session, {super.key, required this.opens, this.grip});
  final OfficeSession session;
  final Opens opens;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final picture = session.picture!;
    final room = session.room!;
    final id = '${room['id']}';
    final people = inRoom(picture.figures, id);
    final floor = picture.floors.where((one) => one['id'] == room['floor']).firstOrNull;

    return ChosenCard(
      title: labelOf(strings, room),
      onClose: session.close,
      grip: grip,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            QuietWords(
              together(strings, [
                labelOf(strings, floor),
                ?manyOf(strings, picture.countOf('rooms', id), 'atWorkOf'),
              ]),
            ),
            for (final one in picture.gatherings.where((one) => one['room'] == id)) ...[
              Text(officeSay(strings, 'room.held'), style: Theme.of(context).textTheme.titleSmall),
              LinkText(
                isolated((one['subject'] as String?) ?? officeSay(strings, 'panel.meetingClosed')),
                onTap: opens(one['to'] as String?),
              ),
              if (othersOf(one) > 0) QuietWords(othersSaid(strings, one)),
              SinceWhen(since: one['since'], sinceThere: one['since_there']),
            ],
            if (people.isEmpty && !picture.gatherings.any((one) => one['room'] == id))
              QuietWords(
                officeSay(
                  strings,
                  const {'meeting', 'board'}.contains(room['kind'])
                      ? 'room.nobodyMeets'
                      : 'room.nobody',
                ),
              ),
          ],
        ),
        if (people.isNotEmpty) _byState(people, session),
      ],
    );
  }
}

/// The rooms of the floor in view by name, each with how many of its people work now: the same presses as in the
/// picture, in an order one can read.
class RoomsHere extends StatelessWidget {
  const RoomsHere(this.session, {super.key, this.ways = const []});
  final OfficeSession session;

  /// The ways on from here: to the rooms themselves, and to the meetings in them.
  final List<Widget> ways;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final picture = session.picture!;
    final at = session.floor;
    final rooms = [
      for (final floor in picture.floors)
        if (at == null || floor['id'] == at)
          for (final room in rowsOf(floor['rooms']))
            if (room['kind'] != 'corridor' || inRoom(picture.figures, '${room['id']}').isNotEmpty)
              room,
    ];

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Folded(
            title: strings('workforce.phone.office.inRooms'),
            bare: true,
            children: [
              for (final room in rooms)
                EntryRow(
                  name: isolated(labelOf(strings, room)),
                  about: together(strings, [
                    ?manyOf(strings, picture.countOf('rooms', '${room['id']}'), 'atWorkOf'),
                    ?othersIn(strings, picture.gatherings, '${room['id']}'),
                  ]),
                  onTap: () => session.choose('${room['id']}'),
                ),
            ],
          ),
          if (ways.isNotEmpty) Wrap(spacing: Space.four, children: ways),
        ],
      ),
    );
  }
}

/// The floors to choose from, the whole house before them, and the houses of other offices after them.
class FloorsRow extends StatelessWidget {
  const FloorsRow(this.session, {super.key, required this.hasHouses});
  final OfficeSession session;
  final bool hasHouses;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final picture = session.picture!;
    final floors = picture.floors;
    if (floors.length < 2 && !hasHouses) return const SizedBox.shrink();
    bool meets(Json floor) {
      final rooms = {for (final room in rowsOf(floor['rooms'])) room['id']};
      return picture.gatherings.any((one) => rooms.contains(one['room']));
    }

    Widget one(
      String words,
      bool isHere,
      VoidCallback onTap, {
      bool meets = false,
      String? heard,
    }) => InSight(
      isChosen: isHere,
      child: ChoiceChip(
        avatar: meets ? const Icon(Signs.talk, size: 18) : null,
        label: Text(words, semanticsLabel: heard),
        selected: isHere,
        showCheckmark: false,
        materialTapTargetSize: MaterialTapTargetSize.padded,
        onSelected: (_) => onTap(),
      ),
    );
    final isHere = !session.showsHouses;
    Widget chipOf(Json floor) {
      final count = manyOf(strings, picture.countOf('floors', '${floor['id']}'));
      String said({required bool isCounted}) => [
        labelOf(strings, floor),
        if (isCounted) ?count,
        if (meets(floor)) officeSay(strings, 'floors.meets'),
      ].join('  ');

      return one(
        // Over the whole house the count of a floor stands on its plate, and is heard with its name. Among the houses
        // there is no plate.
        said(isCounted: !isHere || session.floor != null),
        isHere && session.floor == floor['id'],
        () => session.go('${floor['id']}'),
        meets: meets(floor),
        heard: said(isCounted: true),
      );
    }

    return Semantics(
      container: true,
      label: officeSay(strings, 'floors.label'),
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: Space.three),
        child: Row(
          spacing: 8,
          children: [
            if (floors.length > 1)
              one(
                officeSay(strings, 'floors.house'),
                isHere && session.floor == null,
                () => session.go(null),
              ),
            for (final floor in floors) chipOf(floor),
            if (hasHouses)
              one(
                officeSay(strings, 'houses.title'),
                session.showsHouses,
                () => session.showsHouses = !session.showsHouses,
              ),
          ],
        ),
      ),
    );
  }
}

/// Every office the reader may open, as a house with as many windows lit as its people work.
class HousesCard extends StatelessWidget {
  const HousesCard({super.key, required this.load, required this.here, required this.onOpen});

  final Future<List<Json>> Function() load;
  final String here;
  final void Function(Json house) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<List<Json>>(
      called: officeSay(strings, 'houses.title'),
      rows: 4,
      load: load,
      builder: (context, houses) => RowPanel(
        children: [
          for (final house in houses)
            Semantics(
              selected: house['id'] == here,
              child: EntryRow(
                lead: SizedBox(
                  width: 60,
                  child: Center(
                    child: HouseMark([
                      for (final floor in rowsOf(house['on_floors']))
                        ((floor['of'] as num?) ?? 0) == 0
                            ? 0
                            : (floor['at_work'] as num) / (floor['of'] as num),
                    ]),
                  ),
                ),
                name: isolated(inLanguage(strings, house['name'], house['name_ar']) ?? ''),
                about: (house['of'] as num? ?? 0) == 0
                    ? officeSay(strings, 'houses.empty')
                    : manyOf(strings, house, 'atWorkOf'),
                figure: house['id'] == here ? const Icon(Signs.check, size: 20) : null,
                goesOn: house['id'] != here,
                onTap: () => onOpen(house),
              ),
            ),
        ],
      ),
    );
  }
}
