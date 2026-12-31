/// Adding a company: those somebody began and did not finish, how another one comes in, and just
/// enough to call it by. Everything else is filled in part by part on the page that follows, by
/// whoever has the papers.
///
/// A company that is not on Odoo gets no Odoo company, here or later.
library;

import 'dart:convert' show jsonEncode;

import 'package:material_ui/material_ui.dart';

import '../../../data/entering_repository.dart';
import '../../../l10n/countries.dart' show countriesOf;
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart' show Choice;
import 'common_asks.dart';
import 'company_words.dart' show textIn;
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show openAndReturn;
import 'onboarding_steps_screen.dart';

const _onOdoo = 'in_odoo';

class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

/// What is written stands here and not in the page's own region: a company opened from this page can
/// bring other companies into view, and the region is then built anew.
class _OnboardingScreenState extends State<OnboardingScreen> with Acts {
  late final _entering = EnteringRepository(widget.auth.api);
  final _start = GlobalKey<AsyncSectionState<Json>>();

  /// How it comes in, once somebody has said so.
  String? _chosen;

  /// The Odoo company it is, by number.
  String? _odoo;
  Json _said = const {};
  bool _tried = false;

  /// Whom it might already be, and the name and country that was asked for.
  List<Json> _alike = const [];
  String? _asked;

  List<Json> _companies(Json start) => rowsOf(mapOf(start['data'])['companies']);

  /// On Odoo first, where there is a company there that nobody has made a record of.
  String _way(Json start) => _chosen ?? (_companies(start).isNotEmpty ? _onOdoo : 'without_odoo');

  Json? _claimed(Json start) =>
      _companies(start).where((company) => '${company['id']}' == _odoo).firstOrNull;

  void _write(Json said) {
    _said = said;
    _alike = const [];
    _asked = null;
    refusals = const [];
  }

  void _comeInBy(String way) => setState(() {
    // What Odoo says of one company is not carried over to another.
    _write(_odoo == null ? _said : const {});
    _chosen = way;
    _odoo = null;
  });

  /// What Odoo says of the company is offered, and whoever enters it can write something else.
  void _claim(BuildContext context, Json start, String? id) => setState(() {
    _chosen = _onOdoo;
    _odoo = id;
    final claimed = _claimed(start);
    final country = claimed?['country_code'];
    _write({
      'name': ?(claimed?['legal_name'] ?? claimed?['name']),
      if (countriesOf(Strings.of(context)).containsKey(country))
        'country': Asking(context, widget.auth).countryHeld(country),
    });
  });

  String _words(String name) => '${_said[name] ?? ''}'.trim();

  Future<void> _send(BuildContext context, Json start) async {
    setState(() => _tried = true);
    final (name, arabic, country) = (_words('name'), _words('name_ar'), _said['country']);
    if (name.isEmpty || country is! Choice) return;

    final called = {
      'name': name,
      if (arabic.isNotEmpty) 'name_ar': arabic,
      'country_code': country.$1,
    };
    final way = _way(start);
    final company = way == _onOdoo ? _claimed(start)!['id'] : null;

    Json? begun;
    await act(() async {
      // Before a company gets a record, whoever it might already be is shown once.
      final about = jsonEncode(called);
      if (_asked != about) {
        final found = [
          for (final one in await _entering.alike(called))
            if (one['kind'] != 'company' || one['id'] != company) one,
        ];
        if (!mounted) return;
        setState(() {
          _asked = about;
          _alike = found;
        });
        if (found.isNotEmpty) return;
      }

      begun = await _entering.begin({...called, 'way_in': way, 'company_id': ?company});
    });

    if (begun case final begun? when context.mounted) {
      setState(() {
        _write(const {});
        _chosen = _odoo = null;
        _tried = false;
      });
      await openAndReturn(context, _stepsOf(idOf(mapOf(begun['entity'])['id'])));
    }
  }

  Widget _stepsOf(int entity) => OnboardingStepsScreen.of(widget.auth, widget.filters, entity);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.onboarding,
      title: strings('legal.onboarding.title'),
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, _) => [
        AsyncSection<Json>(
          key: _start,
          rows: 5,
          panel: true,
          load: _entering.begun,
          builder: (context, start) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (BegunCompanies.areIn(start))
                BegunCompanies(
                  start,
                  auth: widget.auth,
                  filters: widget.filters,
                  rank: Rank.signal,
                ),
              if (Gripping.isFor(context))
                Gripping(
                  above: (grip) => _how(context, start, grip),
                  below: (grip) => _who(context, start, grip),
                )
              else ...[
                _how(context, start),
                _who(context, start),
              ],
            ],
          ),
        ),
      ],
    );
  }

  /// Where the company stands today, one of three.
  Widget _how(BuildContext context, Json start, [Cuts? grip]) {
    final strings = Strings.of(context);
    final companies = _companies(start);
    final way = _way(start);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Headline(strings('legal.onboarding.how')),
            for (final one in rowsOf(mapOf(start['meta'])['ways']))
              ChoiceRow(
                nameOf(strings, one) ?? '',
                about: one['key'] == _onOdoo && companies.isEmpty
                    ? strings('legal.onboarding.noneLeft')
                    : textIn(strings, one),
                isChosen: one['key'] == way,
                onTap: one['key'] == _onOdoo && companies.isEmpty
                    ? null
                    : () => _comeInBy('${one['key']}'),
              ),
            // The head of the next piece goes on beside this foot.
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// Which company it is on Odoo, where it runs there, and what it is called.
  Widget _who(BuildContext context, Json start, [Cuts? grip]) {
    final strings = Strings.of(context);
    final needed = strings('legal.frame.needed');
    final isOnOdoo = _way(start) == _onOdoo;
    final isKnown = !isOnOdoo || _claimed(start) != null;
    final country = Asking(context, widget.auth).country(
      'country',
      label: strings(
        _way(start) == 'planned' ? 'legal.onboarding.countryPlanned' : 'legal.onboarding.country',
      ),
      required: true,
    );
    ValueChanged<Object?> writes(String name) =>
        (words) => setState(() => _write({..._said, name: words}));

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Headline(
              strings(isKnown ? 'legal.onboarding.who' : 'legal.onboarding.whichOne'),
            ),
          ),
          if (isOnOdoo)
            ChoiceField(
              label: strings('legal.onboarding.which'),
              value: _odoo,
              choices: [
                for (final company in _companies(start))
                  ('${company['id']}', isolated('${company['name']}'), null),
              ],
              required: true,
              onChanged: (id) => _claim(context, start, id),
            ),
          if (isKnown) ..._names(context, start, needed, country, writes),
        ],
      ),
    );
  }

  List<Widget> _names(
    BuildContext context,
    Json start,
    String needed,
    FormAsk country,
    ValueChanged<Object?> Function(String name) writes,
  ) {
    final strings = Strings.of(context);
    final names = [
      WordsField(
        label: strings('legal.onboarding.nameEn'),
        hint: strings('legal.onboarding.nameHint'),
        value: '${_said['name'] ?? ''}',
        error: _tried && _words('name').isEmpty ? needed : null,
        onChanged: writes('name'),
      ),
      WordsField(
        label: strings('legal.onboarding.nameAr'),
        value: '${_said['name_ar'] ?? ''}',
        onChanged: writes('name_ar'),
      ),
    ];

    return [
      ...names,
      country.field(
        _said['country'],
        writes('country'),
        error: _tried && _said['country'] == null ? needed : null,
      ),
      if (_alike.isNotEmpty)
        _Alike(
          _alike,
          auth: widget.auth,
          filters: widget.filters,
          onUse: (id) => _claim(context, start, '$id'),
        ),
      if (refusals.isNotEmpty) RefusalNote(refusals),
      Act(
        strings(_alike.isEmpty ? 'legal.onboarding.begin' : 'legal.onboarding.alike.another'),
        // The signal is with the company somebody left half entered, as long as there is one.
        kind: BegunCompanies.areIn(start) ? ActKind.bone : ActKind.main,
        isWide: true,
        onPressed: busy ? null : () => _send(context, start),
      ),
    ];
  }
}

/// The companies somebody began to enter and did not finish, each going on where it was left.
class BegunCompanies extends StatelessWidget {
  const BegunCompanies(
    this.start, {
    super.key,
    required this.auth,
    required this.filters,
    this.rank = Rank.usual,
    this.grip,
  });

  /// The answer of `GET /legal/onboarding`.
  final Json start;
  final AuthController auth;
  final FiltersController filters;
  final Rank rank;
  final Cuts? grip;

  static List<Json> _of(Json start) => rowsOf(mapOf(start['data'])['unfinished']);

  static bool areIn(Json start) => _of(start).isNotEmpty;

  Widget _steps(Json one) =>
      OnboardingStepsScreen.of(auth, filters, idOf(mapOf(one['entity'])['id']));

  /// How far it came and which part is next, and on a line of its own who began it.
  static String _far(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return [
      [
        strings('legal.onboarding.gone', {
          'n': formats.count(countOf(one['gone_through'])),
          'all': formats.count(countOf(one['parts'])),
        }),
        switch (mapOrNull(one['next'])) {
          final next? => strings('legal.onboarding.next', {
            'part': named(nameOf(strings, next) ?? ''),
          }),
          null => strings('legal.onboarding.onlyFinish'),
        },
      ].join(' '),
      if (one['started_by'] case final String who)
        strings('legal.onboarding.last', {
          'who': named(who),
          'on': formats.date('${one['last_at']}'),
        }),
    ].join('\n');
  }

  static List<Asked> _marks(Json one) => [
    for (var n = 0; n < countOf(one['parts']); n++)
      n < countOf(one['gone_through']) ? Asked.held : Asked.missing,
  ];

  /// The one left last, large and with the press that goes on, where the page is about nothing else.
  Widget _first(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final name = legalEntityName(strings, mapOf(one['entity']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        NameText(
          isolated(name),
          style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four),
        ),
        AskedMarks(_marks(one), isLead: true),
        ProseText(_far(context, one), style: context.type.bodySmall),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Act(
            strings('legal.onboarding.continue'),
            kind: ActKind.main,
            onPressed: () => openAndReturn(context, _steps(one)),
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) => Tile(
    rank: rank,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final leads = rank == Rank.signal;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: leads ? Space.two : 0,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.onboarding.unfinished'))),
            for (final (index, one) in _of(start).indexed)
              if (leads && index == 0)
                _first(context, one)
              else
                Semantics(
                  onTapHint: strings('legal.onboarding.continue'),
                  child: EntryRow(
                    name: isolated(legalEntityName(strings, mapOf(one['entity']))),
                    about: _far(context, one),
                    beneath: AskedMarks(_marks(one)),
                    goesOn: true,
                    onTap: () => openAndReturn(context, _steps(one)),
                  ),
                ),
          ],
        );
      },
    ),
  );
}

/// Who the company might already be. A question, and whoever enters it may go on.
class _Alike extends StatelessWidget {
  const _Alike(this.found, {required this.auth, required this.filters, required this.onUse});

  /// Records here, and companies in Odoo that have none.
  final List<Json> found;
  final AuthController auth;
  final FiltersController filters;

  /// Makes the Odoo company of this number the one that is entered.
  final ValueChanged<int> onUse;

  String _why(Strings strings, Json one) => [
    for (final key in listOf(one['because'])) strings.or('legal.onboarding.alike.because.$key', ''),
    if (one['kind'] == 'company') strings('legal.onboarding.alike.inOdoo'),
  ].join(' ');

  (String, String, VoidCallback)? _act(BuildContext context, Json one) {
    final id = idOf(one['id']);
    if (one['kind'] == 'company') return ('use', 'useOf', () => onUse(id));

    final open = legalLink(context, '/legal/entities/$id', auth: auth, filters: filters);

    return open == null ? null : ('open', 'openOf', open);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, String> put = const {}]) =>
        strings('legal.onboarding.alike.$key', put);

    return Semantics(
      liveRegion: true,
      child: NoteBox(
        tone: Urgency.warning,
        title: t('title'),
        lines: [t('body')],
        action: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in found)
              EntryRow(
                name: isolated(legalEntityName(strings, one)),
                about: _why(strings, one),
                beneath: switch (_act(context, one)) {
                  null => null,
                  (final words, final whose, final press) => Align(
                    alignment: AlignmentDirectional.centerStart,
                    // Which company it is about is heard with the press, where several stand under each other.
                    child: Semantics(
                      button: true,
                      label: t(whose, {'name': named(legalEntityName(strings, one))}),
                      onTap: press,
                      excludeSemantics: true,
                      child: Act(t(words), kind: ActKind.bone, onPressed: press),
                    ),
                  ),
                },
              ),
          ],
        ),
      ),
    );
  }
}
