/// The switch of a center: for all of it, and for each company by itself, with who turned it, when and why.
/// The strategic center and the connectivity center have the same one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show Json, rowsOf;
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import 'office/brief_points.dart' show PointLight;

/// The two parts of it, for a page that puts something of its own between them.
enum SwitchPart { center, companies }

class CenterSwitch extends StatelessWidget {
  const CenterSwitch({
    super.key,
    required this.now,
    required this.turn,
    required this.done,
    this.own = const {},
    this.only,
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

  /// The one part that is drawn here. Without it both are, beside each other where there is room.
  final SwitchPart? only;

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
    final rows = rowsOf(now['companies']);
    Widget lead([Cuts? grip]) => _whole(context, rows, grip);
    Widget among([Cuts? grip]) => _among(context, rows, grip);

    if (only == SwitchPart.companies) return _each(context, rows);

    // On a tablet every company stands beside the switch of all of them, where half the window was empty.
    return Sides([
      if (rows.isEmpty)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: among, share: 0.57)
      else ...[
        lead(),
        among(),
      ],
      if (only == null) Aside(_each(context, rows)),
    ]);
  }

  /// The word that says whether it is on, since when and by whom, and what being off means.
  Widget _whole(BuildContext context, List<Json> rows, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => _say(strings, key);
    final isOn = now['is_on'] == true;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: t('center'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: Text(t(isOn ? 'on' : 'off'), style: FigureSize.hero.style(context)),
            ),
            if (now['since'] != null) ProseText(_since(strings, now)),
            if (now['reason'] case final String why) ProseText(isolated(why)),
            ProseText(
              t('centerNote'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            // It stands in the foot, beside what grips into it.
            if (_mayTurn(now))
              Padding(
                padding: EdgeInsetsDirectional.only(end: grip?.bottomEnd?.width ?? 0),
                child: Act(
                  t(isOn ? 'turnOff' : 'turnOn'),
                  kind: isOn ? ActKind.usual : ActKind.main,
                  onPressed: () => _turn(context, null, on: !isOn),
                ),
              )
            else if (grip != null)
              const SizedBox(height: 62),
          ],
        ),
      ),
    );
  }

  /// For how many of the companies it works, a mark for each: whole where it does, open where it does not.
  Widget _among(BuildContext context, List<Json> rows, Cuts? grip) {
    final strings = Strings.of(context);
    final (on, all) = (rows.where((one) => one['is_on'] == true).length, rows.length);
    final formats = Formats(strings.locale.languageCode);
    final said = strings('strategy.phone.settings.of', {
      'on': formats.count(on),
      'all': formats.count(all),
    });

    return Tile(
      block: (hues) => on == 0 ? hues.mute : hues.teal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(_say(strings, 'companies'), style: context.type.titleMedium),
            ),
            Text(said, style: FigureSize.high.words(context)),
            ExcludeSemantics(
              child: Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  for (final one in rows)
                    PointLight(one['is_on'] == true ? InHue.of(context) : null, size: Space.six),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _each(BuildContext context, List<Json> rows) {
    final strings = Strings.of(context);
    String t(String key) => _say(strings, key);
    final centerIsOn = now['is_on'] == true;

    return RowPanel(
      about: t(centerIsOn ? 'companiesNote' : 'waitsForCenter'),
      foot: rows.isEmpty ? ProseText(t('noCompany')) : null,
      children: [for (final row in rows) _company(context, row, centerIsOn: centerIsOn)],
    );
  }

  /// A company with its switch. The switch asks first, and stands where it stood until the answer is there.
  Widget _company(BuildContext context, Json row, {required bool centerIsOn}) {
    final strings = Strings.of(context);
    final isOn = row['is_on'] == true;
    final isPaused = isOn && row['is_paused'] == true;
    // It can always be turned off. Turned on it can be once the center is.
    final turn = _mayTurn(row) && (isOn || centerIsOn)
        ? () => _turn(context, row, on: !isOn)
        : null;

    return MergeSemantics(
      child: EntryRow(
        name: isolated(legalEntityName(strings, row)),
        state: isPaused ? NewsMark(_say(strings, 'paused'), news: News.watch) : null,
        about: beneathOf([
          if (row['since'] != null) _since(strings, row),
          if (row['reason'] case final String why) isolated(why),
          if (isPaused)
            if (row['pause_reason'] case final String why) isolated(why),
        ]),
        figure: Switch.adaptive(value: isOn, onChanged: turn == null ? null : (_) => turn()),
        onTap: turn,
      ),
    );
  }

  static String? beneathOf(List<String> lines) => lines.isEmpty ? null : lines.join('\n');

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
