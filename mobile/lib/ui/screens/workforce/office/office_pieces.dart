/// The parts beside the picture of an office: whoever is in it as rows, its rooms, its floors, its houses, and how
/// everybody stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/papers.dart' show Json, inLanguage, rowsOf, together;
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../office/office_session.dart';
import '../../../office/plan_drawing.dart';
import '../../../office/sign_mark.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/moments.dart';
import '../parts/who.dart';
import 'office_words.dart';

/// Where a link leads for this reader, or null.
typedef Opens = VoidCallback? Function(String? link);

/// Somebody of the picture as a row that chooses them: face, name, what they are, their state and what they are at.
class PersonTile extends StatelessWidget {
  const PersonTile(
    this.figure, {
    super.key,
    required this.onTap,
    this.place,
    this.isChosen = false,
    this.isFull = false,
  });

  final Figure figure;
  final VoidCallback onTap;

  /// Where they sit, said in the management view.
  final String? place;
  final bool isChosen;

  /// With everything the list of the management view says.
  final bool isFull;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final who = Somebody.from(figure);
    if (who == null) return const SizedBox.shrink();
    final doing = mapOrNull(figure['doing']);
    final why = saidIn(strings, figure['why']);
    final said = together(strings, [
      saidIn(strings, figure['said']) ?? '',
      ?saidIn(strings, doing?['steps_said']),
    ]);

    return Semantics(
      button: true,
      selected: isChosen,
      child: InkWell(
        onTap: onTap,
        child: Container(
          constraints: const BoxConstraints(minHeight: 56),
          color: isChosen ? colors.brand.withValues(alpha: 0.08) : null,
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 12,
            children: [
              WhoFace(who, size: 40),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 3,
                  children: [
                    ProseText(
                      who.told(strings),
                      style: theme.titleMedium?.copyWith(fontSize: TypeStep.two),
                    ),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 6,
                      children: [
                        Padding(
                          padding: const EdgeInsets.only(top: 2),
                          child: SignMark(signOf(figure), size: 16),
                        ),
                        Expanded(child: ProseText(said, style: theme.bodyMedium)),
                      ],
                    ),
                    if (isFull) ...[
                      if (why != null) QuietWords(why),
                      if (doingOf(strings, figure) case final words?)
                        ProseText(isolated(words), style: theme.bodyMedium),
                      QuietWords(place ?? officeSay(strings, 'list.noPlace')),
                      if (figure['since'] != null)
                        SinceWhen(since: figure['since'], sinceThere: figure['since_there']),
                    ] else if (doing?['title'] ?? why case final String words)
                      QuietWords(isolated(words)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class QuietWords extends StatelessWidget {
  const QuietWords(this.words, {super.key});
  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: Theme.of(context).textTheme.bodySmall);
}

/// A card with a name that can be closed, for whatever was chosen.
class ChosenCard extends StatelessWidget {
  const ChosenCard({
    super.key,
    required this.title,
    required this.children,
    this.onClose,
    this.isFlush = false,
  });

  final String title;
  final List<Widget> children;
  final VoidCallback? onClose;

  /// Its children are rows that run to its edges.
  final bool isFlush;

  @override
  Widget build(BuildContext context) => SectionCard(
    padding: EdgeInsets.zero,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(16, 6, 4, 0),
          child: Row(
            children: [
              Expanded(
                child: Semantics(
                  header: true,
                  child: ProseText(title, style: Theme.of(context).textTheme.titleMedium),
                ),
              ),
              if (onClose != null)
                IconButton(
                  onPressed: onClose,
                  icon: const Icon(Signs.close, size: 20),
                  tooltip: officeSay(Strings.of(context), 'close'),
                )
              else
                const SizedBox(height: 48),
            ],
          ),
        ),
        Padding(
          padding: isFlush
              ? const EdgeInsets.only(bottom: 6)
              : const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: isFlush ? 0 : 12,
            children: children,
          ),
        ),
      ],
    ),
  );
}

/// Some of the people in the picture: those of a count that was opened, or whoever waits for somebody.
class PeopleCard extends StatelessWidget {
  const PeopleCard({
    super.key,
    required this.title,
    required this.people,
    required this.none,
    required this.session,
    this.onClose,
    this.most = 30,
    this.children = const [],
  });

  final String title;
  final List<Figure> people;
  final String none;
  final OfficeSession session;
  final VoidCallback? onClose;
  final int most;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => ChosenCard(
    title: people.isEmpty ? title : '$title ${countOf(context, people.length)}',
    onClose: onClose,
    isFlush: true,
    children: [
      if (people.isEmpty)
        Padding(padding: const EdgeInsets.fromLTRB(16, 0, 16, 10), child: QuietWords(none))
      else
        FewRows([
          for (final one in people) PersonTile(one, onTap: () => session.choose('${one['id']}')),
        ], most: most),
      ...children,
    ],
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Divider(),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          child: Semantics(
            header: true,
            child: Text(
              officeSay(strings, 'needs.meetings'),
              style: Theme.of(context).textTheme.titleSmall,
            ),
          ),
        ),
        for (final one in picture.gatherings)
          RowTile(
            title: isolated(
              (one['subject'] as String?) ?? officeSay(strings, 'panel.meetingClosed'),
            ),
            lines: [
              together(strings, [
                if (picture.rooms[one['room']] case final room?) labelOf(strings, room),
                strings.plural(
                  'workforce.office.needs.sit',
                  listOf(one['figures']).length + othersOf(one),
                  {'n': listOf(one['figures']).length + othersOf(one)},
                ),
              ]),
            ],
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
  const RoomCard(this.session, {super.key, required this.opens});
  final OfficeSession session;
  final Opens opens;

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
      isFlush: true,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
          child: Column(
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
                Text(
                  officeSay(strings, 'room.held'),
                  style: Theme.of(context).textTheme.titleSmall,
                ),
                LinkText(
                  isolated(
                    (one['subject'] as String?) ?? officeSay(strings, 'panel.meetingClosed'),
                  ),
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
        ),
        if (people.isNotEmpty)
          FewRows([
            for (final one in people) PersonTile(one, onTap: () => session.choose('${one['id']}')),
          ], most: 12),
      ],
    );
  }
}

/// The rooms of the floor in view by name, each with how many of its people work now: the same presses as in the
/// picture, in an order one can read.
class RoomsHere extends StatelessWidget {
  const RoomsHere(this.session, {super.key});
  final OfficeSession session;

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

    return SectionCard(
      padding: EdgeInsets.zero,
      child: Folded(
        title: strings('workforce.phone.office.inRooms'),
        flush: true,
        children: [
          for (final room in rooms)
            RowTile(
              title: isolated(labelOf(strings, room)),
              lines: [
                manyOf(strings, picture.countOf('rooms', '${room['id']}'), 'atWorkOf'),
                othersIn(strings, picture.gatherings, '${room['id']}'),
              ],
              onTap: () => session.choose('${room['id']}'),
            ),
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

    Widget one(String words, bool isHere, VoidCallback onTap, {bool meets = false}) => ChoiceChip(
      avatar: meets ? const Icon(Signs.talk, size: 18) : null,
      label: Text(words),
      selected: isHere,
      showCheckmark: false,
      materialTapTargetSize: MaterialTapTargetSize.padded,
      onSelected: (_) => onTap(),
    );
    final isHere = !session.showsHouses;

    return Semantics(
      container: true,
      label: officeSay(strings, 'floors.label'),
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(
          spacing: 8,
          children: [
            if (floors.length > 1)
              one(
                officeSay(strings, 'floors.house'),
                isHere && session.floor == null,
                () => session.go(null),
              ),
            for (final floor in floors)
              one(
                [
                  labelOf(strings, floor),
                  ?manyOf(strings, picture.countOf('floors', '${floor['id']}')),
                  if (meets(floor)) officeSay(strings, 'floors.meets'),
                ].join('  '),
                isHere && session.floor == floor['id'],
                () => session.go('${floor['id']}'),
                meets: meets(floor),
              ),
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
      title: officeSay(strings, 'houses.title'),
      rows: 4,
      load: load,
      builder: (context, houses) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final house in houses)
            Semantics(
              button: true,
              selected: house['id'] == here,
              child: InkWell(
                onTap: () => onOpen(house),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 10),
                  child: Row(
                    spacing: Space.two,
                    children: [
                      SizedBox(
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
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: 3,
                          children: [
                            ProseText(
                              isolated(inLanguage(strings, house['name'], house['name_ar']) ?? ''),
                              style: Theme.of(context).textTheme.titleMedium
                                  ?.copyWith(fontSize: TypeStep.two),
                            ),
                            QuietWords(
                              (house['of'] as num? ?? 0) == 0
                                  ? officeSay(strings, 'houses.empty')
                                  : manyOf(strings, house, 'atWorkOf')!,
                            ),
                          ],
                        ),
                      ),
                      if (house['id'] == here)
                        Icon(Signs.check, size: 20, color: PremierColors.of(context).brand),
                    ],
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// How everybody in view stands, by the signs of the picture: each count opens the list of who it is.
class CountsCard extends StatelessWidget {
  const CountsCard(this.session, {super.key});
  final OfficeSession session;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context).textTheme;

    return SectionCard(
      title: officeSay(strings, 'counts.label'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final (one, count) in standingsOf(session.figures))
                Semantics(
                  button: true,
                  selected: session.counted == one,
                  child: InkWell(
                    borderRadius: BorderRadius.circular(Corner.inner),
                    onTap: count == 0 ? null : () => session.open(one),
                    child: Container(
                      constraints: const BoxConstraints(minHeight: 44),
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                      decoration: BoxDecoration(
                        color: session.counted == one ? colors.brand.withValues(alpha: 0.1) : null,
                        borderRadius: BorderRadius.circular(Corner.inner),
                        border: Border.all(
                          color: session.counted == one
                              ? colors.brand
                              : Theme.of(context).dividerColor,
                        ),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: 8,
                        children: [
                          SignMark(one.sign, size: 20),
                          Flexible(
                            child: Text(
                              officeSay(strings, 'standings.${one.name}'),
                              style: theme.bodyMedium?.copyWith(
                                color: count == 0 ? colors.muted : null,
                              ),
                            ),
                          ),
                          Text(
                            countOf(context, count),
                            style: theme.titleMedium?.copyWith(fontSize: TypeStep.two),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
            ],
          ),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton(
              onPressed: () => showSheet<void>(context, _Legend(isPicture: !session.isPlan)),
              child: Text(officeSay(strings, 'legend.open')),
            ),
          ),
        ],
      ),
    );
  }
}

class _Legend extends StatelessWidget {
  const _Legend({required this.isPicture});
  final bool isPicture;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.85),
      child: ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 28),
        children: [
          Text(officeSay(strings, 'legend.title'), style: theme.titleLarge),
          const SizedBox(height: 8),
          for (final one in OfficeStanding.values)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 7),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 12,
                children: [
                  SignMark(one.sign, size: 22),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(officeSay(strings, 'standings.${one.name}'), style: theme.titleSmall),
                        QuietWords(officeSay(strings, 'legend.${one.name}')),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          const SizedBox(height: 14),
          Text(officeSay(strings, 'legend.more'), style: theme.titleMedium),
          for (final one in [
            'lamp',
            if (isPicture) ...['folders', 'cards', 'carries'],
            'lantern',
          ])
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: ProseText(officeSay(strings, 'legend.seen.$one'), style: theme.bodyMedium),
            ),
        ],
      ),
    );
  }
}
