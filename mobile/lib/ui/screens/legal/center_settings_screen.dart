/// How this business runs the center: which decisions take two people, how often each subject is
/// looked at, whether a look may cost money, which parts are on, and what is needed from outside. The
/// way to what each account of the books is for stands beneath, as this client has no other.
///
/// Turning a part on or off is saved by itself. Of the rest nothing is saved until somebody says so,
/// and then all of it at once: one recent sign-in covers it, and the trail has one line for what was
/// decided together. The rules are the web's (`SettingsPage.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/settings_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/center_settings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'account_roles_screen.dart';
import 'act_sheet.dart';
import 'center_parts.dart';
import 'compliance_pieces.dart' show FirstFew, RowTile, RowsCard;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart' show LinkText, ReachBar;

class CenterSettingsScreen extends StatefulWidget {
  const CenterSettingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<CenterSettingsScreen> createState() => _CenterSettingsScreenState();
}

class _CenterSettingsScreenState extends State<CenterSettingsScreen> with Acts {
  /// What is in force, as it was last read or saved.
  Json _now = const {};
  CenterWishes _wishes = const CenterWishes();

  CenterSettingsRepository get _settings => CenterSettingsRepository(widget.auth.api);

  Future<Json> _ask() async {
    final now = mapOf((await _settings.settings())['data']);
    if (mounted) setState(() => _now = now);

    return now;
  }

  void _wish(CenterWishes wishes) => setState(() => _wishes = wishes);

  void _leaveIt() => setState(() {
    _wishes = const CenterWishes();
    refusals = const [];
  });

  Future<void> _save(Json changes) async {
    Json answer = const {};
    if (!await act(() async => answer = await _settings.change(changes)) || !mounted) return;

    setState(() {
      _now = mapOf(answer['data']);
      _wishes = const CenterWishes();
    });
    sayDone(context, Strings.of(context)('app.saved'));
  }

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.settings,
    title: Strings.of(context)('legal.centre.title'),
    auth: widget.auth,
    filters: widget.filters,
    foot: _unsaved(context),
    regions: (context, _) => [
      AsyncSection<Json>(load: _ask, rows: 8, builder: (context, _) => _choices(context)),
      CenterParts(auth: widget.auth, filters: widget.filters),
      if (widget.auth.may('admin.view') && widget.auth.may('admin.manage_settings'))
        LinkText(
          Strings.of(context)('legal.audit.classify'),
          onTap: () => nameAccounts(context, widget.auth, widget.filters),
        ),
    ],
  );

  Widget? _unsaved(BuildContext context) {
    final strings = Strings.of(context);
    final (:count, :body) = _wishes.against(_now);
    if (count == 0) return null;

    return ReachBar(
      child: Semantics(
        container: true,
        label: strings('legal.centre.saving'),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            if (refusals.isNotEmpty) RefusalNote(refusals),
            Text(
              strings.plural('legal.centre.unsaved', count),
              style: Theme.of(context).textTheme.titleSmall,
            ),
            Row(
              spacing: 10,
              children: [
                Expanded(
                  child: OutlinedButton(
                    style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48)),
                    onPressed: busy ? null : _leaveIt,
                    child: Text(strings('legal.centre.forget')),
                  ),
                ),
                Expanded(
                  child: FilledButton(
                    style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                    onPressed: busy ? null : () => _save(body),
                    child: Text(strings('app.save')),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _choices(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 14,
    children: [_twoPeople(context), _howOften(context), _research(context)],
  );

  /// Some decisions always take two people, by what they are: those are named and not offered.
  Widget _twoPeople(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final decisions = rowsOf(_now['decisions']);
    final fixed = [
      for (final one in decisions)
        if (one['always_needs_two'] == true) ?saidOf(strings, one),
    ];

    return RowsCard(
      title: strings('legal.centre.twoPeople'),
      most: 8,
      note: strings('legal.centre.twoPeopleIntro'),
      rows: [
        for (final one in decisions)
          if (one['always_needs_two'] != true)
            _Switch(
              saidOf(strings, one) ?? '${one['code']}',
              below: switch (one['who_may_decide']) {
                0 => strings('legal.centre.nobody'),
                1 => strings('legal.centre.onlyOne'),
                final many => strings.plural('legal.centre.people', (many as num?)?.toInt() ?? 0),
              },
              on: _wishes.takesTwo(one),
              onChanged: cannotAskTwo(one, on: _wishes.takesTwo(one))
                  ? null
                  : (on) => _wish(_wishes.askTwoFor(one['code'], on)),
            ),
      ],
      foot: [
        if (fixed.isNotEmpty)
          FirstFew(
            count: fixed.length,
            most: 4,
            builder: (context, shown, more) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                Text(strings('legal.centre.always'), style: theme.textTheme.titleSmall),
                for (final name in fixed.take(shown))
                  ProseText(name, style: theme.textTheme.bodyMedium),
                ...more,
              ],
            ),
          ),
      ],
    );
  }

  /// Those somebody changed are what a reader comes back for. What is chosen here and not saved yet
  /// moves no row under the finger.
  List<Json> _unusualFirst(List<Json> subjects) {
    bool isUsual(Json row) => const CenterWishes().cadenceOf(row) == mapOf(row['default'])['code'];

    return [
      for (final usual in const [false, true])
        for (final row in subjects)
          if (isUsual(row) == usual) row,
    ];
  }

  Widget _howOften(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final cadences = rowsOf(_now['cadences']);
    String named(Object? code) =>
        saidOf(strings, cadences.where((one) => one['code'] == code).firstOrNull) ?? '$code';

    return RowsCard(
      title: strings('legal.centre.often'),
      most: 8,
      note: strings('legal.centre.oftenIntro'),
      rows: [
        for (final row in _unusualFirst(rowsOf(_now['subjects'])))
          () {
            final subject = saidOf(strings, row['subject']) ?? '';
            final chosen = _wishes.cadenceOf(row);
            final usual = mapOf(row['default']);

            return RowTile(
              title: subject,
              figure: Text(named(chosen), style: theme.textTheme.bodyMedium),
              lines: [
                if (usual['code'] != chosen)
                  strings('legal.centre.usually', {'cadence': saidOf(strings, usual) ?? ''}),
              ],
              onTap: () async {
                final cadence = await showChoiceSheet<String>(
                  context,
                  title: subject,
                  value: chosen,
                  choices: [
                    for (final one in cadences) ('${one['code']}', named(one['code']), null),
                  ],
                );
                if (cadence != null && mounted) {
                  _wish(_wishes.lookAt(mapOf(row['subject'])['code'], cadence));
                }
              },
            );
          }(),
      ],
    );
  }

  Widget _research(BuildContext context) {
    final strings = Strings.of(context);
    final paid = mapOf(_now['paid_research']);
    final payer = mapOrNull(paid['answered_for_by']);
    final couldBeOn = paid['could_be_turned_on'] == true;

    return RowsCard(
      title: strings('legal.centre.research'),
      note: strings('legal.centre.researchIntro'),
      rows: [
        _Switch(
          strings('legal.centre.researchOn'),
          below: payer != null
              ? strings('legal.centre.answersFor', {'name': named(payer['name'])})
              : couldBeOn
              ? null
              : strings('legal.centre.needs'),
          on: _wishes.paysForResearch(_now),
          onChanged: paid['on'] != true && !couldBeOn
              ? null
              : (on) => _wish(_wishes.payForResearch(on)),
        ),
      ],
    );
  }
}

/// One thing that is on or off, and what decides whether it can be turned.
class _Switch extends StatelessWidget {
  const _Switch(this.label, {required this.on, required this.onChanged, this.below});

  final String label;
  final String? below;
  final bool on;

  /// Null where it cannot be turned, which [below] explains.
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) => SwitchListTile(
    contentPadding: const EdgeInsetsDirectional.fromSTEB(16, 2, 10, 2),
    title: ProseText(label, style: Theme.of(context).textTheme.bodyLarge),
    subtitle: below == null
        ? null
        : ProseText(below!, style: Theme.of(context).textTheme.bodySmall),
    value: on,
    onChanged: onChanged,
  );
}
