/// Which alerts reach this person, and from what limit.
///
/// The rules are this person's own. The server lists only the alerts their role allows, and says of
/// each whether it can be switched off.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/sources.dart' show plainNumber;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/paper_pieces.dart';

class AlertRulesScreen extends StatelessWidget {
  const AlertRulesScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: Text(strings('notifications.rules'))),
      body: SectionedPage(
        child: AsyncSection<Json>(
          load: auth.notifications.rules,
          rows: 8,
          builder: (context, answer) => _Rules(answer, auth: auth),
        ),
      ),
    );
  }
}

class _Rules extends StatelessWidget {
  const _Rules(this.answer, {required this.auth});

  final Json answer;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final alerts = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final ways = rowsOf(meta['channels']);
    final quiet = mapOrNull(meta['default_quiet_hours']);
    final alwaysOn = [
      for (final one in alerts)
        if (one['configurable'] != true) one,
    ];

    List<Widget> about(Json one, String? words) => [
      Text(inLanguage(strings, one['name'], one['name_ar']) ?? '', style: text.titleSmall),
      if (words != null) ProseText(words, style: text.bodySmall),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(strings('notifications.rulesHint'), style: text.bodyMedium),
        Card(
          clipBehavior: Clip.antiAlias,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (at, one)
                  in alerts.where((one) => one['configurable'] == true).indexed) ...[
                if (at > 0) const SizedBox(height: Space.two),
                _Alert(one, ways: ways, auth: auth),
              ],
            ],
          ),
        ),
        if (alwaysOn.isNotEmpty)
          Panel(
            title: strings('notifications.alwaysOn'),
            note: strings('notifications.alwaysOnWhy'),
            rows: [
              for (final one in alwaysOn)
                PanelRow(
                  children: about(
                    one,
                    inLanguage(strings, one['description'], one['description_ar']),
                  ),
                ),
            ],
          ),
        Panel(
          title: strings('notifications.ways'),
          rows: [
            for (final way in ways)
              PanelRow(
                children: about(
                  way,
                  way['available'] == true
                      ? strings('notifications.reaches')
                      : inLanguage(strings, way['reason'], way['reason_ar']),
                ),
              ),
          ],
          foot: quiet == null
              ? null
              : ProseText(
                  strings('notifications.quiet', {
                    'from': isolated('${quiet['start']}'),
                    'to': isolated('${quiet['end']}'),
                  }),
                  style: text.bodySmall,
                ),
        ),
      ],
    );
  }
}

/// One kind of alert: whether it is on, and the limits it can be given.
class _Alert extends StatefulWidget {
  const _Alert(this.entry, {required this.ways, required this.auth});

  final Json entry;

  /// Every way an alert can arrive, connected or not.
  final List<Json> ways;
  final AuthController auth;

  @override
  State<_Alert> createState() => _AlertState();
}

class _AlertState extends State<_Alert> with Acts {
  Json get _rule => mapOf(widget.entry['rule']);
  bool get _on => widget.entry['enabled'] == true;

  /// The limits this alert can be given, each with what it is a number of.
  Map<String, String> _limits(Strings strings) => {
    for (final MapEntry(:key, value: label) in {
      'threshold_amount': strings('notifications.amount', {'currency': isolated(_currency)}),
      'threshold_qty': strings('notifications.quantity'),
      'threshold_days': strings('notifications.days'),
    }.entries)
      if (listOf(widget.entry['thresholds']).contains(key)) key: label,
  };

  String get _currency =>
      '${_rule['threshold_currency'] ?? widget.auth.user?.reportingCurrency ?? ''}';

  /// Everything about this alert as it is to be from now on, because the server keeps what it is
  /// sent.
  ///
  /// A way is named only where somebody chose one: an alert that names none follows what is
  /// connected, today and later. One that was chosen and is no longer there is left out, or the
  /// alert could not even be switched off.
  Json _asIsToBe({required bool enabled, required Json limits}) {
    final chosen = [
      if (_rule['channels_chosen'] == true)
        for (final key in listOf(_rule['channels']))
          if (widget.ways.any((way) => way['key'] == key && way['available'] == true)) key,
    ];
    final typed = {
      for (final name in listOf(widget.entry['thresholds'])) '$name': plainNumber(limits[name]),
    };

    return {
      'type': widget.entry['type'],
      'enabled': enabled,
      'max_per_day': ?_rule['max_per_day'],
      if (chosen.isNotEmpty) 'channels': chosen,
      for (final MapEntry(key: name, :value) in typed.entries) name: value.isEmpty ? null : value,
      // A currency says nothing without an amount beside it.
      if (typed['threshold_amount']?.isNotEmpty ?? false) 'threshold_currency': _currency,
    };
  }

  Future<void> _switched(bool on) async {
    final done = await act(
      () => widget.auth.notifications.saveRule(_asIsToBe(enabled: on, limits: _rule)),
    );
    if (done && mounted) await SectionedPage.refresh(context);
  }

  Widget _sheet() {
    final strings = Strings.of(context);
    final limits = _limits(strings);

    return FormSheet(
      title: inLanguage(strings, widget.entry['name'], widget.entry['name_ar']) ?? '',
      body: strings('notifications.limitHint'),
      action: strings('app.save'),
      held: {for (final name in limits.keys) name: _rule[name]},
      asks: (_) => [
        for (final MapEntry(key: name, value: label) in limits.entries)
          FormAsk.words(name, label, number: true),
      ],
      send: (answers) async {
        await widget.auth.notifications.saveRule(_asIsToBe(enabled: _on, limits: answers));

        return true;
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final limits = _limits(strings);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SwitchListTile(
          contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
          title: Text(
            inLanguage(strings, widget.entry['name'], widget.entry['name_ar']) ?? '',
            style: text.titleSmall,
          ),
          subtitle: ProseText(
            inLanguage(strings, widget.entry['description'], widget.entry['description_ar']) ?? '',
            style: text.bodySmall,
          ),
          value: _on,
          onChanged: busy ? null : _switched,
        ),
        if (refusals.isNotEmpty)
          Padding(padding: const EdgeInsets.fromLTRB(16, 0, 16, 12), child: RefusalNote(refusals)),
        if (limits.isNotEmpty && _on)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 6),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final MapEntry(key: name, value: label) in limits.entries)
                  Fact(label, switch (_rule[name]) {
                    null => strings('notifications.limitNone'),
                    final held => isolated('$held'),
                  }, quiet: _rule[name] == null),
                ActRow([
                  RecordAct.asking(strings('notifications.limitChange'), _sheet, quiet: true),
                ], done: (_) => SectionedPage.refresh(context)),
              ],
            ),
          ),
      ],
    );
  }
}
