/// Every arrangement of an office that ever held, and what lies between two of them. Going back to one is an act of
/// arranging and stays with it on the web.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/office_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, rowsOf, together;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, FormStep, openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/searched_list.dart' show PagedRows;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../parts/moments.dart' show momentOf;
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
      final held = rowsOf(first['data']).where((one) => one['holds'] == true).firstOrNull;
      final isOnly = newest == 1;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (held != null && !isOnly)
            LedPair(
              above: (grip) => _inForce(context, held, grip),
              below: (grip) => _earlier(context, first, newest, grip),
            )
          else if (held != null)
            _inForce(context, held, null)
          else
            _earlier(context, first, newest, null),
          if (newest > 2) RowPanel(children: [_two(context, newest)]),
        ],
      );
    },
  );

  /// The one everybody sees now: its number, what made it so, and how large the house is in it.
  Widget _inForce(BuildContext context, Json held, Cuts? grip) => Tile(
    title: _t('holds'),
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Row(
            spacing: Space.four,
            children: [
              Semantics(
                label: _t('one', {'n': countOf(context, held['number'])}),
                excludeSemantics: true,
                child: Text(
                  countOf(context, held['number']),
                  style: FigureSize.hero.style(context),
                ),
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(reasonOf(context, held), style: context.type.titleMedium),
                    Text(
                      together(Strings.of(context), [
                        makerOf(context, held) ??
                            Strings.of(context)('workforce.phone.office.byItself'),
                        momentOf(context, held['at']),
                      ]),
                      style: context.type.bodySmall,
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (held['note'] case final String note) Text(isolated(note)),
          InFoot(grip, child: Text(sizeOfVersion(context, held), style: context.type.bodySmall)),
        ],
      ),
    ),
  );

  Widget _earlier(BuildContext context, Json first, int newest, Cuts? grip) => Tile(
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        BesideGrip(grip, child: Headline(Strings.of(context)('workforce.phone.office.earlier'))),
        QuietWords(Strings.of(context)('workforce.phone.office.pressForChanges')),
        PagedRows(
          first: first,
          page: widget.office.versions,
          line: (_) => const SizedBox.shrink(),
          together: (rows) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final one in rows)
                if (one['holds'] != true) _row(context, one, newest),
            ],
          ),
          row: (one) => _row(context, one, newest),
        ),
      ],
    ),
  );

  /// Its number, what made it and when; who, where it was a person. It opens on what changed from it to now.
  Widget _row(BuildContext context, Json one, int newest) {
    final number = (one['number'] as num).toInt();

    return FoldRow(
      key: ValueKey(number),
      name: reasonOf(context, one),
      lead: _Number(number),
      about: together(Strings.of(context), [momentOf(context, one['at']), ?makerOf(context, one)]),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (one['note'] case final String note) ProseText(isolated(note)),
          QuietWords(sizeOfVersion(context, one)),
          Text(_t('beside'), style: context.type.titleSmall),
          _what(number, newest),
        ],
      ),
    );
  }

  Widget _what(int from, int to) => AsyncSection<Json>(
    key: ValueKey((from, to)),
    load: () => widget.office.compared(from, to),
    builder: _between,
  );

  /// Any two of them, for whoever does not ask about now. Every version has the next number, so the newest says
  /// which there are.
  Widget _two(BuildContext context, int newest) => FoldRow(
    name: _t('compare'),
    about: _t('compareHow'),
    within: (context) => StatefulBuilder(
      builder: (context, redraw) {
        final numbers = [
          for (var n = newest; n > 0; n--)
            ('$n', _t('one', {'n': countOf(context, n)}), null as String?),
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            for (final (key, value, take) in [
              ('from', _from, (int? n) => _from = n),
              ('to', _to, (int? n) => _to = n),
            ])
              ChoiceField(
                label: _t(key),
                value: value?.toString(),
                choices: numbers,
                onChanged: (n) => redraw(() => take(int.tryParse(n ?? ''))),
              ),
            if ((_from, _to) case (final from?, final to?) when from != to) ...[
              Text(_t('between'), style: context.type.titleSmall),
              _what(from, to),
            ],
          ],
        );
      },
    ),
  );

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
        // Floor beside floor, so that the eye finds the difference the words name.
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            for (final side in [from, to])
              if (_t('one', {'n': countOf(context, mapOf(side['version'])['number'])})
                  case final called)
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Text(called, style: context.type.titleSmall),
                      HouseSheets(mapOf(side['layout']), label: called),
                    ],
                  ),
                ),
          ],
        ),
      ],
    );
  }
}

/// The number of a version, as wide as the face that stands before a name elsewhere.
class _Number extends StatelessWidget {
  const _Number(this.number);
  final int number;

  @override
  Widget build(BuildContext context) => Semantics(
    label: arrangeSay(Strings.of(context), 'versions.one', {'n': countOf(context, number)}),
    excludeSemantics: true,
    child: ConstrainedBox(
      constraints: const BoxConstraints(minWidth: 40),
      child: Text(countOf(context, number), style: FigureSize.head.style(context)),
    ),
  );
}
