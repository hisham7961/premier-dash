/// The management view: whoever is in the picture as a list that can be searched, sorted by what presses most,
/// and read without the picture. It holds the same people, sentences and counts, and opens the same card.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/papers.dart' show inLanguage, together;
import '../../../office/office_session.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show SearchField;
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
    // Of those who press equally the names decide, so that the list does not jump while it is read.
    rows.sort((a, b) {
      final by = urgencyOf(a) - urgencyOf(b);
      String name(Figure one) => inLanguage(strings, one['name'], one['name_ar']) ?? '';

      return by != 0 ? by : name(a).compareTo(name(b));
    });

    return SectionCard(
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 14, 14, 10),
            child: SearchField(
              label: strings('workforce.phone.office.find'),
              hint: officeSay(strings, 'list.search'),
              value: _term,
              onChanged: (term) => setState(() => _term = term),
            ),
          ),
          if (rows.isEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
              child: QuietWords(
                officeSay(strings, _term.isEmpty ? 'list.nobody' : 'list.notFound'),
              ),
            )
          else
            FewRows([
              for (final one in rows)
                PersonTile(
                  one,
                  isFull: true,
                  place: _placeOf(strings, one),
                  isChosen: session.picked == one['id'],
                  onTap: () => session.choose('${one['id']}'),
                ),
            ], most: 15),
        ],
      ),
    );
  }
}
