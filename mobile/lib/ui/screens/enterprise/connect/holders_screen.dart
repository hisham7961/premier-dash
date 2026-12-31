/// Who may do what in the center for this company, as each right would be asked of them now.
///
/// The people lead: each is a line of the rights there are, filled where the right is theirs, and opens on them by
/// name. In the list who holds a right is said once for nearly all of them, and a right that differs says by whom.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';

class HoldersScreen extends StatelessWidget {
  const HoldersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.holders',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        key: ValueKey('${subject.desk}'),
        rows: 10,
        panel: true,
        load: ConnectRepository(subject.desk).holders,
        builder: (context, now) => _Holders(
          now,
          company:
              inLanguage(
                Strings.of(context),
                subject.companies.single['name'],
                subject.companies.single['name_ar'],
              ) ??
              '',
        ),
      ),
    ],
  );
}

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    centerSay(Strings.of(context), 'holders.$key', args);

/// What may be seen and what may be done: a right is one or the other, and its key says which.
bool _isSeen(Json right) => '${right['key']}'.startsWith('enterprise.view');

bool _isSensitive(Json right) => right['is_sensitive'] == true;

class _Holders extends StatefulWidget {
  const _Holders(this.now, {required this.company});

  final Json now;
  final String company;

  @override
  State<_Holders> createState() => _HoldersState();
}

class _HoldersState extends State<_Holders> {
  bool _sensitiveAlone = false;

  late final _owners = rowsOf(widget.now['owners']);
  late final _rights = [
    for (final isSeen in const [true, false])
      ...rowsOf(widget.now['rights']).where((one) => _isSeen(one) == isSeen),
  ];

  /// Everybody who holds at least one right, each once with the keys of theirs, whoever holds most of them first.
  late final _everybody = () {
    final held = <Object?, (Json, Set<String>)>{};
    for (final right in _rights) {
      for (final one in rowsOf(right['people'])) {
        (held[one['id']] ??= (one, {})).$2.add('${right['key']}');
      }
    }
    return held.values.toList()..sort((one, other) => other.$2.length.compareTo(one.$2.length));
  }();

  static String _setOf(Json right) =>
      ([for (final one in rowsOf(right['people'])) '${one['id']}']..sort()).join(',');

  /// The people most rights agree on; null where no two rights do.
  late final _usual = () {
    final counts = <String, int>{};
    for (final right in _rights) {
      counts.update(_setOf(right), (count) => count + 1, ifAbsent: () => 1);
    }
    final most = counts.entries.fold<MapEntry<String, int>?>(
      null,
      (best, one) => best == null || one.value > best.value ? one : best,
    );
    if (most == null || most.value < 2) return null;

    return (
      of: rowsOf(_rights.firstWhere((one) => _setOf(one) == most.key)['people']),
      set: most.key,
      isAll: most.value == _rights.length,
    );
  }();

  String _named(Json one) => one['is_from_outside'] == true
      ? '${isolated('${one['name']}')} (${_t(context, 'outside')})'
      : isolated('${one['name']}');

  String _names(List<Json> people) => people.isEmpty
      ? _t(context, 'nobody')
      : formatsOf(context).list([for (final one in people) _named(one)]);

  @override
  Widget build(BuildContext context) {
    // Where nobody else holds a right, the owners are the whole answer.
    if (_everybody.isEmpty) return Sides.led([_alone(context), _list(context)]);

    return Sides.led([
      if (Gripping.isFor(context))
        Gripping(above: (grip) => _people(context, grip), below: (grip) => _owning(context, grip))
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [_people(context, null), _owning(context, null)],
        ),
      _list(context),
    ]);
  }

  Widget _alone(BuildContext context) => Tile(
    rank: Rank.lead,
    title: _t(context, 'owners'),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Text(_names(_owners), style: FigureSize.head.words(context)),
          if (_owners.isNotEmpty) Text(_t(context, 'ownersSay')),
          Text(_t(context, 'nobody'), style: context.type.bodySmall),
        ],
      ),
    ),
  );

  Widget _people(BuildContext context, Cuts? grip) => Tile(
    rank: Rank.lead,
    title: _t(context, 'peopleFact'),
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Wrap(
            spacing: Space.two,
            crossAxisAlignment: WrapCrossAlignment.end,
            children: [
              Digits(Decimal.tryParse(_everybody.length), style: FigureSize.lead.style(context)),
              Padding(
                padding: const EdgeInsets.only(bottom: Space.two),
                child: Text(
                  Strings.of(context)
                      .plural('enterprise.center.holders.besideOwners', _everybody.length),
                ),
              ),
            ],
          ),
          for (final (one, held) in _everybody)
            _PersonRow(
              key: ValueKey('holder.${one['id']}'),
              name: _named(one),
              says: _t(context, 'ofRights', {'n': isolated('${_rights.length}')}),
              rights: _rights,
              held: held,
              onTap: () => _open(one, held),
            ),
          AboveGrip(
            grip,
            child: Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                for (final (isHeld, isSensitive, key) in const [
                  (true, false, 'held'),
                  (true, true, 'heldSensitive'),
                  (false, false, 'notHeld'),
                ])
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.one,
                    children: [
                      RightMark(isHeld: isHeld, isSensitive: isSensitive),
                      Flexible(child: Text(_t(context, key), style: context.type.bodySmall)),
                    ],
                  ),
              ],
            ),
          ),
        ],
      ),
    ),
  );

  Widget _owning(BuildContext context, Cuts? grip) => Tile(
    block: (hues) => hues.orchid,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(_t(context, 'owners'))),
          Text(_names(_owners), style: FigureSize.high.words(context)),
          if (_owners.isNotEmpty) Text(_t(context, 'ownersSay')),
        ],
      ),
    ),
  );

  /// The rights of one person by name, and those that are not theirs after them.
  void _open(Json one, Set<String> held) => openSheet<void>(
    context,
    title: _t(context, 'rightsOf', {'name': _named(one)}),
    about: Strings.of(context).plural('enterprise.center.holders.shownN', held.length, {
      'all': isolated('${_rights.length}'),
    }),
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (title, rights) in [
          for (final isSeen in const [true, false])
            (
              _t(context, isSeen ? 'groups.see' : 'groups.act'),
              [
                for (final right in _rights)
                  if (_isSeen(right) == isSeen && held.contains('${right['key']}')) right,
              ],
            ),
          (
            _t(context, 'notHeld'),
            [
              for (final right in _rights)
                if (!held.contains('${right['key']}')) right,
            ],
          ),
        ])
          if (rights.isNotEmpty)
            RowPanel(
              title: title,
              children: [
                for (final right in rights)
                  EntryRow(
                    name: namedOf(Strings.of(context), right),
                    lead: RightMark(
                      isHeld: held.contains('${right['key']}'),
                      isSensitive: _isSensitive(right),
                    ),
                    about: _isSensitive(right) ? _t(context, 'sensitive') : null,
                  ),
              ],
            ),
      ],
    ),
  );

  Widget _list(BuildContext context) {
    final strings = Strings.of(context);
    final usual = _usual;
    final sensitive = _rights.where(_isSensitive).length;
    final shown = [
      for (final right in _rights)
        if (!_sensitiveAlone || _isSensitive(right)) right,
    ];

    return Tile(
      title: _t(context, 'rights'),
      about: usual == null
          ? null
          : strings(usual.isAll ? 'enterprise.ground.everyRow' : 'enterprise.ground.usualRow', {
              'label': _t(context, 'people'),
              'value': _names(usual.of),
            }),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (sensitive > 0)
            Segments<bool>(
              isWide: true,
              choices: [
                (
                  false,
                  centerSay(strings, 'phone.everyRight', {'n': isolated('${_rights.length}')}),
                ),
                (true, centerSay(strings, 'phone.sensitiveOnes', {'n': isolated('$sensitive')})),
              ],
              chosen: _sensitiveAlone,
              onChoose: (alone) => setState(() => _sensitiveAlone = alone),
            ),
          for (final isSeen in const [true, false])
            if (shown.where((one) => _isSeen(one) == isSeen).toList() case final rights
                when rights.isNotEmpty) ...[
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Semantics(
                  header: true,
                  child: Text(
                    _t(context, isSeen ? 'groups.see' : 'groups.act'),
                    style: context.type.bodySmall,
                  ),
                ),
              ),
              for (final right in rights)
                FoldRow(
                  key: ValueKey(right['key']),
                  name: namedOf(strings, right),
                  state: _isSensitive(right) && !_sensitiveAlone
                      ? NewsMark(_t(context, 'sensitive'), news: News.watch)
                      : null,
                  about: usual?.set == _setOf(right) ? null : _differs(right),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      if (wordOf(strings, right, 'says') case final says?) Text(says),
                      Text(
                        '${_t(context, 'people')}: ${_names(rowsOf(right['people']))}',
                        style: context.type.bodySmall,
                      ),
                    ],
                  ),
                ),
            ],
          Text(
            _t(context, 'subtitle', {'company': isolated(widget.company)}),
            style: context.type.bodySmall,
          ),
        ],
      ),
    );
  }

  /// By whom a right differs from what most agree on.
  String _differs(Json right) {
    final people = rowsOf(right['people']);
    final usual = _usual?.of ?? const <Json>[];
    if (people.isEmpty || usual.isEmpty) return _names(people);
    List<Json> without(List<Json> all, List<Json> others) => [
      for (final one in all)
        if (!others.any((other) => other['id'] == one['id'])) one,
    ];
    final more = without(people, usual);
    final fewer = without(usual, people);

    return [
      if (more.isNotEmpty) _t(context, 'and', {'names': _names(more)}),
      if (fewer.isNotEmpty) _t(context, 'without', {'names': _names(fewer)}),
    ].join('\n');
  }
}

/// One right of one person: filled where it is theirs, amber where it is sensitive, a ring where it is not theirs.
class RightMark extends StatelessWidget {
  const RightMark({super.key, required this.isHeld, required this.isSensitive, this.size = 10});

  final bool isHeld;
  final bool isSensitive;
  final double size;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: size,
    child: DecoratedBox(
      decoration: bead(
        context,
        !isHeld
            ? null
            : isSensitive
            ? context.hues.amber.hue
            : context.hues.orchid.hue,
      ),
    ),
  );
}

/// A person: the name, how many rights are theirs, and every right there is as a mark in one line.
class _PersonRow extends StatelessWidget {
  const _PersonRow({
    super.key,
    required this.name,
    required this.says,
    required this.rights,
    required this.held,
    required this.onTap,
  });

  final String name;
  final String says;
  final List<Json> rights;
  final Set<String> held;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: '$name: ${held.length} $says',
    excludeSemantics: true,
    onTap: onTap,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.small),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            Row(
              spacing: Space.two,
              children: [
                Expanded(child: NameText(name, style: context.type.bodyMedium)),
                Text('${held.length}', style: context.type.titleSmall),
              ],
            ),
            LayoutBuilder(
              builder: (context, room) {
                final size = (room.maxWidth / rights.length - 2).clamp(5.0, 12.0);

                return Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    for (final (at, right) in rights.indexed) ...[
                      if (at > 0 && _isSeen(rights[at - 1]) != _isSeen(right))
                        const SizedBox(width: Space.one),
                      RightMark(
                        isHeld: held.contains('${right['key']}'),
                        isSensitive: _isSensitive(right),
                        size: size,
                      ),
                    ],
                  ],
                );
              },
            ),
          ],
        ),
      ),
    ),
  );
}
