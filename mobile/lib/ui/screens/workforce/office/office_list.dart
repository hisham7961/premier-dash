/// The management view: whoever is in the picture as a list that can be searched, sorted by what presses most,
/// and read without the picture. It holds the same people, sentences and counts, and opens the same card.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/papers.dart' show inLanguage, together;
import '../../../kit/kit.dart' hide Figure, SignMark;
import '../../../office/office_session.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show SearchField;
import '../parts/faced_row.dart';
import '../parts/who.dart' show Somebody;
import 'office_people.dart' show StandsSo, alike;
import 'office_pieces.dart';
import 'office_words.dart';

class OfficeList extends StatefulWidget {
  const OfficeList(this.session, {super.key});
  final OfficeSession session;

  @override
  State<OfficeList> createState() => _OfficeListState();
}

class _OfficeListState extends State<OfficeList> {
  String _term = '';

  String? _placeOf(Strings strings, Figure one) {
    final picture = widget.session.picture!;
    final room = picture.rooms[roomOf(one)];
    if (room == null) return null;

    return together(strings, [
      isolated(labelOf(strings, room)),
      isolated(
        labelOf(strings, picture.floors.where((one) => one['id'] == room['floor']).firstOrNull),
      ),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final session = widget.session;
    final counted = session.counted;
    final term = plainWords(_term);
    final rows = [
      for (final one in session.figures)
        if (counted == null || counted.holds(one))
          if (plainWords(
            [
              one['name'], one['name_ar'], one['title'], one['title_ar'], //
              mapOrNull(one['department'])?['name'], mapOrNull(one['department'])?['name_ar'],
              mapOrNull(one['doing'])?['title'], _placeOf(strings, one),
            ].nonNulls.join(' '),
          ).contains(term))
            one,
    ];
    // Those who stand alike are together, and among them the names decide, so that the list does not jump while it is read.
    rows.sort((a, b) {
      final by = urgencyOf(a) - urgencyOf(b);
      String name(Figure one) => inLanguage(strings, one['name'], one['name_ar']) ?? '';

      final said = '${a['state']}'.compareTo('${b['state']}');

      return by != 0
          ? by
          : said != 0
          ? said
          : name(a).compareTo(name(b));
    });

    final since = usualOf([for (final one in rows) one['since']]);
    final kind = usualOf([for (final one in rows) one['being']]);

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          SearchField(
            label: strings('workforce.phone.office.find'),
            hint: officeSay(strings, 'list.search'),
            value: _term,
            onChanged: (term) => setState(() => _term = term),
          ),
          if (rows.isEmpty)
            QuietWords(officeSay(strings, _term.isEmpty ? 'list.nobody' : 'list.notFound'))
          else ...[
            FirstFew(
              count: rows.length,
              most: 15,
              builder: (context, shown, more) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  for (final (said, some) in alike(
                    rows.take(shown),
                    (one) => saidIn(strings, one['said']) ?? '',
                  ))
                    ..._group(strings, said, some, kind: kind, since: since),
                  ...more,
                ],
              ),
            ),
            UsualLine([
              if (rows.where((one) => one['being'] == kind).firstOrNull case final one?)
                Somebody.from(one)?.being(strings),
              if (since != null) sinceInList(context, since),
            ]),
          ],
        ],
      ),
    );
  }

  /// Those who stand alike, under the word for it and, where it is the same for all of them, why.
  List<Widget> _group(
    Strings strings,
    String said,
    List<Figure> some, {
    required Object? kind,
    required Object? since,
  }) {
    final whys = {for (final one in some) saidIn(strings, one['why'])};
    final why = some.length > 1 && whys.length == 1 ? whys.single : null;

    return [
      Padding(
        padding: const EdgeInsets.only(top: Space.three),
        child: StandsSo(signOf(some.first), said),
      ),
      if (why != null) QuietWords(why),
      for (final one in some)
        PersonTile(
          one,
          isFull: true,
          isStateSaid: true,
          isKindSaid: one['being'] == kind,
          isWhySaid: why != null,
          place: _placeOf(strings, one),
          usualSince: since,
          isChosen: widget.session.picked == one['id'],
          onTap: () => widget.session.choose('${one['id']}'),
        ),
    ];
  }
}
