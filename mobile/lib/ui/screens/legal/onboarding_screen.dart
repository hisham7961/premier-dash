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
import 'paper_pieces.dart';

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
        ProseText(
          strings('legal.onboarding.subtitle'),
          style: Theme.of(context).textTheme.bodyMedium,
        ),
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
                BegunCompanies(start, auth: widget.auth, filters: widget.filters),
              _how(context, start),
              if (_way(start) != _onOdoo || _claimed(start) != null) _who(context, start),
            ],
          ),
        ),
      ],
    );
  }

  /// Where the company stands today and, for one that runs on Odoo, which it is there.
  Widget _how(BuildContext context, Json start) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final companies = _companies(start);
    final way = _way(start);

    return RadioGroup<String>(
      groupValue: way,
      onChanged: (chosen) => _comeInBy(chosen!),
      child: Panel(
        title: strings('legal.onboarding.how'),
        rows: [
          for (final one in rowsOf(mapOf(start['meta'])['ways']))
            RadioListTile<String>(
              value: '${one['key']}',
              enabled: one['key'] != _onOdoo || companies.isNotEmpty,
              contentPadding: const EdgeInsetsDirectional.fromSTEB(6, 4, 16, 4),
              title: Text(nameOf(strings, one) ?? '', style: theme.textTheme.titleSmall),
              subtitle: ProseText(
                one['key'] == _onOdoo && companies.isEmpty
                    ? strings('legal.onboarding.noneLeft')
                    : textIn(strings, one),
                style: theme.textTheme.bodySmall,
              ),
            ),
        ],
        foot: way == _onOdoo
            ? Padding(
                padding: const EdgeInsets.only(top: 6),
                child: ChoiceField(
                  label: strings('legal.onboarding.which'),
                  value: _odoo,
                  choices: [
                    for (final company in companies)
                      ('${company['id']}', isolated('${company['name']}'), null),
                  ],
                  required: true,
                  onChanged: (id) => _claim(context, start, id),
                ),
              )
            : null,
      ),
    );
  }

  Widget _who(BuildContext context, Json start) {
    final strings = Strings.of(context);
    final needed = strings('legal.frame.needed');
    final country = Asking(context, widget.auth).country(
      'country',
      label: strings(
        _way(start) == 'planned' ? 'legal.onboarding.countryPlanned' : 'legal.onboarding.country',
      ),
      required: true,
    );
    ValueChanged<Object?> writes(String name) =>
        (words) => setState(() => _write({..._said, name: words}));

    return SectionCard(
      title: strings('legal.onboarding.who'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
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
          FilledButton(
            onPressed: busy ? null : () => _send(context, start),
            child: Text(
              strings(_alike.isEmpty ? 'legal.onboarding.begin' : 'legal.onboarding.alike.another'),
              textAlign: TextAlign.center,
            ),
          ),
        ],
      ),
    );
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

  @override
  Widget build(BuildContext context) => Tile(
    rank: rank,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.onboarding.unfinished'))),
            for (final one in _of(start))
              Semantics(
                onTapHint: strings('legal.onboarding.continue'),
                child: EntryRow(
                  name: isolated(legalEntityName(strings, mapOf(one['entity']))),
                  about: [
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
                  ].join('\n'),
                  beneath: AskedMarks([
                    for (var n = 0; n < countOf(one['parts']); n++)
                      n < countOf(one['gone_through']) ? Asked.held : Asked.missing,
                  ]),
                  goesOn: true,
                  onTap: () => openAndReturn(
                    context,
                    OnboardingStepsScreen.of(auth, filters, idOf(mapOf(one['entity'])['id'])),
                  ),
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
    final theme = Theme.of(context);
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
            for (final one in found) ...[
              const Divider(height: 20),
              Text(isolated(legalEntityName(strings, one)), style: theme.textTheme.titleSmall),
              const SizedBox(height: 2),
              ProseText(_why(strings, one), style: theme.textTheme.bodySmall),
              if (_act(context, one) case (final words, final whose, final press))
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: TextButton(
                    onPressed: press,
                    style: TextButton.styleFrom(
                      minimumSize: const Size(48, 44),
                      padding: const EdgeInsets.symmetric(vertical: 8),
                    ),
                    child: Text(
                      t(words),
                      semanticsLabel: t(whose, {'name': named(legalEntityName(strings, one))}),
                    ),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }
}
