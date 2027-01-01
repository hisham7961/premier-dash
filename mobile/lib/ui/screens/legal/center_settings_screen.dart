/// How this business runs the center: which decisions take two people, how often each subject is
/// looked at, whether a look may cost money, which parts are on, and what is needed from outside. The
/// way to what each account of the books is for stands beneath, as this client has no other.
///
/// How much of it is guarded and how often it looks is drawn over the choices, which lie folded under it by their names.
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
import '../../kit/kit.dart' hide Choice, Figure;
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'account_roles_screen.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadCount, SmallWords, gripped;
import 'center_parts.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart' show ReachBar;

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
    hasSides: true,
    regions: (context, _) => [
      Sides([
        AsyncSection<Json>(
          called: Strings.of(context)('legal.centre.twoPeople'),
          load: _ask,
          rows: 8,
          panel: true,
          builder: (context, _) => _choices(context),
        ),
        Aside(CenterParts(auth: widget.auth, filters: widget.filters)),
        if (widget.auth.opensPage('admin.accounts'))
          Aside(
            RowPanel(
              children: [
                EntryRow(
                  name: Strings.of(context)('legal.audit.classify'),
                  goesOn: true,
                  onTap: () => nameAccounts(context, widget.auth, widget.filters),
                ),
              ],
            ),
          ),
      ]),
    ],
  );

  Widget? _unsaved(BuildContext context) {
    final strings = Strings.of(context);
    final (:count, :body) = _wishes.against(_now);
    if (count == 0) return null;

    return ReachBar(
      hasSides: true,
      child: Semantics(
        container: true,
        label: strings('legal.centre.saving'),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            if (refusals.isNotEmpty) RefusalNote(refusals),
            Text(strings.plural('legal.centre.unsaved', count), style: context.type.titleSmall),
            Row(
              spacing: Space.two,
              children: [
                Expanded(
                  child: Act(
                    strings('app.save'),
                    kind: ActKind.main,
                    onPressed: busy ? null : () => _save(body),
                  ),
                ),
                WordLink(strings('legal.centre.forget'), onPressed: busy ? null : _leaveIt),
              ],
            ),
          ],
        ),
      ),
    );
  }

  List<Json> get _decisions => rowsOf(_now['decisions']);
  static bool _isFixed(Json decision) => decision['always_needs_two'] == true;

  /// What it comes to is drawn, what can be chosen lies folded under it, and what costs money stands open.
  Widget _choices(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      ...gripped(
        context,
        above: (grip) => _guarded(context, grip),
        below: (grip) => _looks(context, grip),
      ),
      RowPanel(
        children: [
          _twoPeople(context),
          if (_decisions.any(_isFixed)) _always(context),
          _howOften(context),
        ],
      ),
      _research(context),
    ],
  );

  /// How many kinds of decision nobody takes alone: a dot for each, those that always take two before those that were
  /// chosen to. It follows the switches as they are moved.
  Widget _guarded(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final always = _decisions.where(_isFixed).length;
    final chosen = _decisions.where((one) => !_isFixed(one) && _wishes.takesTwo(one)).length;
    final alone = _decisions.length - always - chosen;

    Widget said(
      BuildContext context,
      String words,
      int count,
      HueStep Function(Spectrum hues) hue,
    ) => Row(
      spacing: Space.two,
      children: [
        HueMark(hue),
        Expanded(child: Text(words, style: context.type.bodySmall)),
        Text(formatsOf(context).count(count), style: context.type.titleSmall),
      ],
    );

    return Tile(
      title: strings('legal.centre.twoPeople'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            LeadCount(always + chosen, of: strings('legal.centre.ofAll', {'n': _decisions.length})),
            CountDots([
              (strings('legal.centre.alwaysTwo'), always, (hues) => hues.teal),
              (strings('legal.centre.chosenTwo'), chosen, (hues) => hues.violet),
              (strings('legal.centre.alone'), alone, (hues) => hues.mute),
            ], says: strings('legal.centre.twoPeople')),
            AboveGrip(
              grip,
              child: Column(
                spacing: Space.one,
                children: [
                  said(context, strings('legal.centre.alwaysTwo'), always, (hues) => hues.teal),
                  said(context, strings('legal.centre.chosenTwo'), chosen, (hues) => hues.violet),
                  said(context, strings('legal.centre.alone'), alone, (hues) => hues.mute),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  String _cadence(Object? code) =>
      saidOf(
        Strings.of(context),
        rowsOf(_now['cadences']).where((one) => one['code'] == code).firstOrNull,
      ) ??
      '$code';

  /// How many subjects are looked at every day, every week and so on.
  Widget _looks(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final subjects = rowsOf(_now['subjects']);

    return Tile(
      block: (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Semantics(header: true, child: Headline(strings('legal.centre.often'))),
            ),
            for (final one in rowsOf(_now['cadences']))
              if (subjects.where((row) => _wishes.cadenceOf(row) == one['code']).length
                  case final count when count > 0)
                Row(
                  spacing: Space.three,
                  children: [
                    Expanded(child: Text(_cadence(one['code']), style: context.type.bodyMedium)),
                    Expanded(
                      flex: 2,
                      child: Bullet(value: count.toDouble(), of: subjects.length.toDouble()),
                    ),
                    Text(formatsOf(context).count(count), style: context.type.titleSmall),
                  ],
                ),
          ],
        ),
      ),
    );
  }

  /// Those that can be chosen, each with how many people may take it.
  Widget _twoPeople(BuildContext context) {
    final strings = Strings.of(context);
    final free = [
      for (final one in _decisions)
        if (!_isFixed(one)) one,
    ];

    return FoldRow(
      name: strings('legal.centre.chooseTwo'),
      figureText: formatsOf(context).count(free.length),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SmallWords([strings('legal.centre.twoPeopleIntro')]),
          for (final one in free)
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
      ),
    );
  }

  /// Some take two people by what they are: those are named and not offered.
  Widget _always(BuildContext context) {
    final strings = Strings.of(context);
    final fixed = _decisions.where(_isFixed).toList();

    return FoldRow(
      name: strings('legal.centre.always'),
      figureText: formatsOf(context).count(fixed.length),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.only(bottom: Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (final one in fixed)
                  if (saidOf(strings, one) case final name?)
                    ProseText(name, style: context.type.bodyMedium),
              ],
            ),
          ),
        ],
      ),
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
    final subjects = _unusualFirst(rowsOf(_now['subjects']));

    return FoldRow(
      name: strings('legal.centre.often'),
      figureText: formatsOf(context).count(subjects.length),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SmallWords([strings('legal.centre.oftenIntro')]),
          for (final row in subjects)
            EntryRow(
              name: saidOf(strings, row['subject']) ?? '',
              about: mapOf(row['default'])['code'] == _wishes.cadenceOf(row)
                  ? null
                  : strings('legal.centre.usually', {
                      'cadence': amidLine(saidOf(strings, row['default'])),
                    }),
              figureText: _cadence(_wishes.cadenceOf(row)),
              onTap: () => _choose(row),
            ),
        ],
      ),
    );
  }

  Future<void> _choose(Json row) async {
    final cadence = await showChoiceSheet<String>(
      context,
      title: saidOf(Strings.of(context), row['subject']) ?? '',
      value: _wishes.cadenceOf(row),
      choices: [
        for (final one in rowsOf(_now['cadences'])) ('${one['code']}', _cadence(one['code']), null),
      ],
    );
    if (cadence != null && mounted) _wish(_wishes.lookAt(mapOf(row['subject'])['code'], cadence));
  }

  Widget _research(BuildContext context) {
    final strings = Strings.of(context);
    final paid = mapOf(_now['paid_research']);
    final payer = mapOrNull(paid['answered_for_by']);
    final couldBeOn = paid['could_be_turned_on'] == true;

    return RowPanel(
      title: strings('legal.centre.research'),
      about: strings('legal.centre.researchIntro'),
      children: [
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
    contentPadding: EdgeInsets.zero,
    title: ProseText(label, style: Theme.of(context).textTheme.bodyLarge),
    subtitle: below == null
        ? null
        : ProseText(below!, style: Theme.of(context).textTheme.bodySmall),
    value: on,
    onChanged: onChanged,
  );
}
