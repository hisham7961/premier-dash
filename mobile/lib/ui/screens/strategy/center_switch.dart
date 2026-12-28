/// The switch of a center: for all of it, and for each company by itself, with who turned it, when and why.
/// The strategic center and the connectivity center have the same one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart';

class CenterSwitch extends StatelessWidget {
  const CenterSwitch({
    super.key,
    required this.now,
    required this.turn,
    required this.done,
    this.own = const {},
  });

  /// `{is_on, since, by, reason, may, companies: [{id, name, name_ar, is_on, is_paused, since, by, reason, may}]}`.
  /// Without a `may` whoever reads it may turn it.
  final Map<String, dynamic> now;

  /// Of one company by its number, or of the whole center with null.
  final Future<void> Function(int? company, {required bool on, String? reason}) turn;

  /// Asks again for what follows from it.
  final Future<void> Function() done;

  /// Keys of a center for what it says otherwise than the strategic one, by the key that is replaced.
  final Map<String, String> own;

  String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
      strings(own[key] ?? 'strategy.web.settings.$key', args);

  static bool _mayTurn(Map<String, dynamic> row) =>
      row['may'] is! List || (row['may'] as List).contains('turn');

  /// Turns the center, or one company of it, with a reason that is kept.
  Future<void> _turn(
    BuildContext context,
    Map<String, dynamic>? company, {
    required bool on,
  }) async {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    final of = company == null ? '' : 'For';
    final turn = on ? 'turnOn' : 'turnOff';

    final isDone = await showSheet<Object>(
      context,
      FormSheet(
        title: company == null
            ? t('${turn}Title')
            : t(turn + of, {'company': isolated(legalEntityName(strings, company))}),
        body: t('$turn${of}Body'),
        action: t(turn),
        danger: !on,
        asks: (_) => [FormAsk.words('reason', t('reason'), hint: t('reasonHint'), lines: 2)],
        send: (answers) async {
          final reason = '${answers['reason'] ?? ''}'.trim();
          await this.turn(
            company == null ? null : idOf(company['id']),
            on: on,
            reason: reason.isEmpty ? null : reason,
          );

          return true;
        },
      ),
    );
    if (isDone == null || !context.mounted) return;

    sayDone(context, t(on ? 'turnedOn' : 'turnedOff'));
    await done();
  }

  @override
  Widget build(BuildContext context) {
    final center = now;
    final strings = Strings.of(context);
    String t(String key) => _say(strings, key);
    final isOn = center['is_on'] == true;
    final rows = [for (final row in listOf(center['companies'])) mapOf(row)];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          title: t('center'),
          trailing: _chip(strings, isOn),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Text(_since(strings, center)),
              if (center['reason'] case final String why) ProseText(isolated(why)),
              ProseText(t('centerNote'), style: Theme.of(context).textTheme.bodySmall),
              if (_mayTurn(center))
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: OutlinedButton(
                    onPressed: () => _turn(context, null, on: !isOn),
                    child: Text(t(isOn ? 'turnOff' : 'turnOn')),
                  ),
                ),
            ],
          ),
        ),
        RowsCard(
          title: t('companies'),
          note: t(isOn ? 'companiesNote' : 'waitsForCenter'),
          empty: t('noCompany'),
          rows: [for (final row in rows) _company(context, strings, row, centerIsOn: isOn)],
        ),
      ],
    );
  }

  Widget _company(
    BuildContext context,
    Strings strings,
    Map<String, dynamic> row, {
    required bool centerIsOn,
  }) {
    String t(String key) => _say(strings, key);
    final isOn = row['is_on'] == true;

    return RowTile(
      title: isolated(legalEntityName(strings, row)),
      chips: [_chip(strings, isOn, isPaused: row['is_paused'] == true)],
      lines: [
        if (row['since'] != null) _since(strings, row),
        if (row['reason'] case final String why) isolated(why),
        if (row['is_paused'] == true)
          if (row['pause_reason'] case final String why) isolated(why),
      ],
      // It can always be turned off. Turned on it can be once the center is.
      action: _mayTurn(row) && (isOn || centerIsOn)
          ? (t(isOn ? 'turnOff' : 'turnOn'), () => _turn(context, row, on: !isOn))
          : null,
    );
  }

  Widget _chip(Strings strings, bool isOn, {bool isPaused = false}) => StateChip(
    _say(strings, !isOn ? 'off' : (isPaused ? 'paused' : 'on')),
    !isOn ? Signal.none : (isPaused ? Signal.warning : Signal.positive),
  );

  String _since(Strings strings, Map<String, dynamic> row) {
    final isOn = row['is_on'] == true;
    final day = row['since'] as String?;
    final by = switch (row['by']) {
      final Map<dynamic, dynamic> person => '${person['name'] ?? ''}',
      final Object name => '$name',
      null => '',
    };
    if (day == null) return _say(strings, isOn ? 'on' : 'off');

    return _say(
      strings,
      'center${isOn ? 'On' : 'Off'}${by.isEmpty ? (isOn ? '' : 'Since') : 'By'}',
      {'date': Formats(strings.locale.languageCode).date(day), 'name': isolated(by)},
    );
  }
}
