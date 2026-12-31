/// What keeps messages from coming, or from being worked off: the first of it at length, the others in a line each.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import 'hub_parts.dart';

typedef _Matter = ({
  int? count,
  String says,
  String? note,
  HueStep Function(Spectrum hues)? hue,
  bool isAside,
});

/// On lime where this reader can have it worked off, in the hue of its matter where the step is taken at the provider, on
/// a wider screen or by somebody else. With nothing in the way it says when a message last came.
class NextAtDoors extends StatelessWidget {
  const NextAtDoors({
    super.key,
    required this.doors,
    required this.aside,
    required this.days,
    required this.onAside,
    this.grip,
  });

  final List<Json> doors;

  /// The messages that were set aside, of those that were read.
  final List<Json> aside;

  /// Over how many days what was turned away is counted.
  final int days;

  /// Keeps the list to what was set aside.
  final VoidCallback onAside;
  final Cuts? grip;

  static String _nameOf(Json door) => isolated('${mapOf(door['source'])['name'] ?? ''}');

  static Json? _last(List<Json> doors) =>
      ([
            for (final one in doors)
              if (mapOf(one['hook'])['last_at'] != null) one,
          ]..sort(
            (one, other) =>
                '${mapOf(other['hook'])['last_at']}'.compareTo('${mapOf(one['hook'])['last_at']}'),
          ))
          .firstOrNull;

  static List<_Matter> _matters(Strings strings, List<Json> doors, List<Json> aside, int days) {
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, 'messages.$key', args);
    String many(String key, int n) => strings.plural('enterprise.hub.messages.next.$key', n);
    Json hookOf(Json door) => mapOf(door['hook']);
    final waits = doors.where((one) => codeOf(hookOf(one)['state']) == 'waits').firstOrNull;
    final quiet = doors.where((one) => hookOf(one)['is_quiet'] == true).firstOrNull;
    final could = doors.where((one) => listOf(one['may']).contains('make')).firstOrNull;
    final away = [
      for (final door in doors)
        for (final one in rowsOf(hookOf(door)['refused'])) idOf(one['times']),
    ].fold(0, (sum, times) => sum + times);

    return [
      if (waits != null)
        (
          count: null,
          says: t('next.waits', {'source': _nameOf(waits)}),
          note:
              '${t('next.waitsNote')}${listOf(hookOf(waits)['may']).contains('secret') ? ' ${hubSay(strings, 'phone.make')}' : ''}',
          hue: (hues) => hues.amber,
          isAside: false,
        ),
      if (aside.isNotEmpty)
        (
          count: aside.length,
          says: many('aside', aside.length),
          note: null,
          hue: (hues) => hues.coral,
          isAside: true,
        ),
      if (away > 0)
        (
          count: away,
          says: many('away', away),
          note: t('next.awayNote', {'n': days}),
          hue: (hues) => hues.amber,
          isAside: false,
        ),
      if (quiet != null)
        (
          count: null,
          says: t('next.quiet', {'source': _nameOf(quiet)}),
          note: null,
          hue: (hues) => hues.amber,
          isAside: false,
        ),
      if (could != null)
        (
          count: null,
          says: t('next.could', {'source': _nameOf(could)}),
          note: '${t('next.couldNote')} ${hubSay(strings, 'phone.make')}',
          hue: null,
          isAside: false,
        ),
    ];
  }

  /// Whether there is anything to say: something is in the way, or a message came once.
  static bool isTold(List<Json> doors, List<Json> aside) =>
      aside.isNotEmpty ||
      doors.any((one) {
        final hook = mapOf(one['hook']);

        return codeOf(hook['state']) == 'waits' ||
            hook['is_quiet'] == true ||
            hook['last_at'] != null ||
            rowsOf(hook['refused']).isNotEmpty ||
            listOf(one['may']).contains('make');
      });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final matters = _matters(strings, doors, aside, days);
    final first = matters.firstOrNull;
    final isMine =
        (first?.isAside ?? false) && aside.any((one) => listOf(one['may']).contains('again'));

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: isMine ? null : (first == null ? (hues) => hues.teal : first.hue),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                hubSay(strings, first == null ? 'messages.last' : 'messages.next.title'),
              ),
            ),
            if (first == null)
              ..._lastCame(context)
            else ...[
              if (first.count case final count?)
                Row(
                  spacing: Space.two,
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    Digits(Decimal.tryParse(count), style: FigureSize.lead.style(context)),
                    Expanded(child: Text(first.says, style: context.type.titleMedium)),
                  ],
                )
              else
                Text(first.says, style: context.type.titleLarge),
              if (first.note case final note?) Text(note),
              for (final one in matters.skip(1))
                Text(
                  // One and two are in the Arabic word itself.
                  one.count == null || (strings.isArabic && one.count! < 3)
                      ? one.says
                      : '${one.count} ${one.says}',
                  style: context.type.titleSmall,
                ),
              if (aside.isNotEmpty)
                Act(
                  hubSay(strings, 'health.showAside'),
                  key: const ValueKey('messages.aside'),
                  kind: isMine ? ActKind.main : ActKind.usual,
                  isWide: true,
                  onPressed: onAside,
                ),
            ],
          ],
        ),
      ),
    );
  }

  List<Widget> _lastCame(BuildContext context) => switch (_last(doors)) {
    final door? => [
      Text(
        isolated(formatsOf(context).momentInList('${mapOf(door['hook'])['last_at']}')),
        style: context.type.titleLarge,
      ),
      Text(_nameOf(door)),
    ],
    null => const [],
  };
}
