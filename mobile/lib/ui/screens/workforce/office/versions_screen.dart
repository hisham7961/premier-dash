/// Every arrangement of an office that ever held, and what lies between two of them. Going back to one is an act of
/// arranging and stays with it on the web.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/office_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, rowsOf, together;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../legal/searched_list.dart' show PagedRows;
import '../../strategy/parts/words.dart' show countOf;
import '../workforce_page.dart';
import 'house_parts.dart';
import 'office_pieces.dart' show QuietWords;

class VersionsScreen extends StatelessWidget {
  const VersionsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.rooms.versions',
    auth: auth,
    filters: filters,
    regions: (context, office) => [_Versions(OfficeRepository(office.desk))],
  );
}

class _Versions extends StatefulWidget {
  const _Versions(this.office);
  final OfficeRepository office;

  @override
  State<_Versions> createState() => _VersionsState();
}

class _VersionsState extends State<_Versions> {
  int? _from;
  int? _to;

  String _t(String key, [Map<String, Object?>? args]) =>
      arrangeSay(Strings.of(context), 'versions.$key', args);

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 6,
    panel: true,
    load: () => widget.office.versions(1),
    builder: (context, first) {
      final newest = (rowsOf(first['data']).firstOrNull?['number'] as num?)?.toInt();
      if (newest == null) return SectionCard(title: _t('all'), child: ProseText(_t('none')));
      // Every version has the next number, so the newest says which there are.
      final numbers = [
        for (var n = newest; n > 0; n--)
          ('$n', _t('one', {'n': countOf(context, n)}), null as String?),
      ];

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (newest > 1)
            SectionCard(
              title: _t('compare'),
              subtitle: _t('compareHow'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  ChoiceField(
                    label: _t('from'),
                    value: _from?.toString(),
                    choices: numbers,
                    onChanged: (n) => setState(() => _from = int.tryParse(n ?? '')),
                  ),
                  ChoiceField(
                    label: _t('to'),
                    value: _to?.toString(),
                    choices: numbers,
                    onChanged: (n) => setState(() => _to = int.tryParse(n ?? '')),
                  ),
                ],
              ),
            ),
          if ((_from, _to) case (final from?, final to?) when from != to)
            AsyncSection<Json>(
              key: ValueKey((from, to)),
              title: _t('between'),
              load: () => widget.office.compared(from, to),
              builder: _between,
            ),
          SectionCard(
            padding: EdgeInsets.zero,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 4),
                  child: Semantics(
                    header: true,
                    child: Text(_t('all'), style: Theme.of(context).textTheme.titleMedium),
                  ),
                ),
                PagedRows(
                  first: first,
                  page: widget.office.versions,
                  row: (one) => _row(context, one, newest),
                ),
              ],
            ),
          ),
        ],
      );
    },
  );

  Widget _row(BuildContext context, Json one, int newest) {
    final number = (one['number'] as num).toInt();

    return RowTile(
      title: versionSays(context, one),
      lines: [
        if (one['holds'] == true) _t('holds'),
        if (one['note'] case final String note) isolated(note),
        sizeOfVersion(context, one),
      ],
      children: [
        if (one['holds'] != true)
          LinkText(
            _t('beside'),
            onTap: () {
              setState(() {
                _from = number;
                _to = newest;
              });
              Scrollable.ensureVisible(context, duration: const Duration(milliseconds: 260));
            },
          ),
      ],
    );
  }

  Widget _between(BuildContext context, Json told) {
    final strings = Strings.of(context);
    final (from, to) = (mapOf(told['from']), mapOf(told['to']));
    final (before, after) = (
      namesOf(context, mapOf(from['layout'])),
      namesOf(context, mapOf(to['layout'])),
    );
    String name(Object? id) => isolated(after[id] ?? before[id] ?? '');
    final floors = mapOf(told['floors']);
    final lines = [
      for (final id in listOf(floors['added'])) _t('floorAdded', {'name': name(id)}),
      for (final id in listOf(floors['removed'])) _t('floorRemoved', {'name': name(id)}),
      for (final what in listOf(told['building']))
        strings.or('workforce.arrange.versions.building.$what', ''),
      for (final room in rowsOf(told['rooms']))
        '${name(room['room'])}: ${together(strings, [
          for (final change in listOf(room['changes'])) _t('change.$change'),
          if (mapOf(room['desks']) case final desks when desks['from'] != desks['to']) _t('desks', {'from': countOf(context, desks['from'] ?? 0), 'to': countOf(context, desks['to'] ?? 0)}),
        ])}',
    ].where((line) => line.isNotEmpty).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        if (lines.isEmpty) ProseText(_t('same')),
        for (final line in lines) ProseText(line),
        for (final side in [from, to])
          if (_t('one', {'n': countOf(context, mapOf(side['version'])['number'])})
              case final called) ...[
            QuietWords(called),
            HouseSheets(mapOf(side['layout']), label: called),
          ],
      ],
    );
  }
}
