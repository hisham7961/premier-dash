/// Getting to know the company: what the records say is confirmed, and what nobody has said yet is asked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import 'know_parts.dart';
import 'know_words.dart';
import 'profile_parts.dart' show papersFor;
import 'statement_form.dart';

/// A question by what it asks for: `identity.legal_name`, `brands`.
String _idOf(Json question) => question['key'] == null
    ? '${question['section']}'
    : '${question['section']}.${question['key']}';

bool _isOpen(Json question) => const ['to_confirm', 'to_answer'].contains(question['state']);

class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends State<OnboardingScreen> {
  late String? _purpose = widget.at['purpose'];

  /// The question somebody asked for. Without one it is the first that is open.
  late String? _wanted = widget.at['question'];

  final _now = GlobalKey();

  void _open(String? question) {
    setState(() => _wanted = question);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final at = _now.currentContext;
      if (at != null) Scrollable.ensureVisible(at);
    });
  }

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.onboarding',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) => [
      AsyncSection<Json>(
        key: ValueKey(_purpose),
        load: () => desk.repository.questions(purpose: _purpose),
        rows: 8,
        panel: true,
        builder: (context, answer) => _asked(context, desk, answer),
      ),
    ],
  );

  Widget _asked(BuildContext context, KnowDesk desk, Json answer) {
    final strings = desk.strings;
    final formats = Formats(strings.locale.languageCode);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.onboarding.$key', args);
    final asked = mapOf(answer['data']);
    final questions = rowsOf(asked['questions']);
    final (done, of) = (shareOf(asked['done']) ?? 0, shareOf(asked['of']) ?? 0);
    final now =
        questions.where((one) => _idOf(one) == _wanted).firstOrNull ??
        questions.where(_isOpen).firstOrNull;
    final at = now == null ? -1 : questions.indexOf(now);
    final following = [
      ...questions.skip(at + 1),
      ...questions.take(at < 0 ? 0 : at),
    ].where(_isOpen).firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              ProseText(t('subtitle'), style: Theme.of(context).textTheme.bodyMedium),
              ChoiceField(
                label: t('purpose'),
                hint: t('purposeHint'),
                value: '${mapOf(answer['meta'])['purpose']}',
                choices: desk.words.optionsOf('purposes'),
                required: true,
                onChanged: (chosen) => setState(() {
                  _purpose = chosen;
                  _wanted = null;
                }),
              ),
              ProseText(t('done', {'done': formats.count(done), 'of': formats.count(of)})),
              if (of > 0) ExcludeSemantics(child: ProgressBar(percent: done * 100 / of, height: 6)),
            ],
          ),
        ),
        KeyedSubtree(
          key: _now,
          child: now == null
              ? SectionCard(
                  title: t('finished'),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 8,
                    children: [
                      ProseText(t('finishedNote')),
                      if (desk.tap(context, '/strategy/knowledge?tab=version') case final open?)
                        LinkLine(t('toVersion'), open),
                    ],
                  ),
                )
              : _Question(
                  now,
                  key: ValueKey(_idOf(now)),
                  desk: desk,
                  onNext: following == null ? null : () => _open(_idOf(following)),
                ),
        ),
        if (desk.words.mayWrite) _AskTheBooks(desk),
        for (final group in const ['first', 'then', 'later', 'done'])
          if ([
                for (final one in questions)
                  if (group == 'done'
                      ? one['state'] == 'done'
                      : one['state'] != 'done' && one['needed'] == group)
                    one,
              ]
              case final rows when rows.isNotEmpty)
            RowsCard(
              title: t('groups.$group'),
              most: 8,
              rows: [
                for (final one in rows)
                  RowTile(
                    title: sentenceOf(strings, one['ask']) ?? '',
                    chips: [
                      StateChip(t('states.${one['state']}'), switch (one['state']) {
                        'to_confirm' => Signal.warning,
                        'done' => Signal.positive,
                        _ => Signal.none,
                      }),
                    ],
                    lines: [
                      if (one['waiting'] case final int waits when waits > 0)
                        strings.plural('strategy.know.onboarding.waits', waits),
                    ],
                    onTap: identical(one, now) ? null : () => _open(_idOf(one)),
                  ),
              ],
            ),
        if (desk.tap(context, '/strategy/knowledge') case final open?)
          LinkLine(t('toKnowledge'), open),
      ],
    );
  }
}

/// Reads what the records of the company say, and tells what was found.
class _AskTheBooks extends StatefulWidget {
  const _AskTheBooks(this.desk);

  final KnowDesk desk;

  @override
  State<_AskTheBooks> createState() => _AskTheBooksState();
}

class _AskTheBooksState extends State<_AskTheBooks> with Acts {
  Json? _found;

  Future<void> _look() => act(() async {
    final found = await widget.desk.repository.look();
    if (!mounted) return;
    setState(() => _found = found);
    await SectionedPage.refresh(context);
  });

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) =>
        Strings.of(context)('strategy.know.look.$key', args);
    final found = _found;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          ProseText(t('note'), style: Theme.of(context).textTheme.bodyMedium),
          OutlinedButton(onPressed: busy ? null : _look, child: Text(t('act'))),
          if (busy) Semantics(liveRegion: true, child: ProseText(t('waits'))),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          if (found != null && !busy) ...[
            Semantics(
              liveRegion: true,
              child: ProseText(
                t((shareOf(found['new']) ?? 0) > 0 ? 'found' : 'nothingNew', {
                  'new': formats.count(shareOf(found['new'])),
                  'known': formats.count(shareOf(found['known'])),
                }),
              ),
            ),
            SaidLines(found['could_not'], title: t('couldNot')),
          ],
        ],
      ),
    );
  }
}

/// The question that is open now: what was found for it, what is confirmed already, and an answer.
class _Question extends StatelessWidget {
  const _Question(this.question, {super.key, required this.desk, required this.onNext});

  final Json question;
  final KnowDesk desk;

  /// Null where no other is open.
  final VoidCallback? onNext;

  String get _section => '${question['section']}';

  ({String path, String page})? get _register => registersOf[_section];

  /// Addresses and words are in one register and are two questions.
  bool _isMine(Json row) {
    if (_section == 'assets' || _section == 'aliases') {
      return isAWord(row['kind']) == (_section == 'aliases');
    }
    final key = question['key'];

    return _register != null ||
        key == null ||
        row['key'] == key ||
        '${row['key']}'.startsWith('$key-');
  }

  Future<({List<Json> confirmed, List<Json> proposed})> _said() async {
    final of = {if (_register == null) 'section': _section};
    final [proposed, confirmed] = await Future.wait([
      for (final state in const ['proposed', 'confirmed'])
        desk.repository.list(_register?.path ?? 'facts', {'state': state, ...of}, 1),
    ]);

    return (
      confirmed: rowsOf(confirmed['data']).where(_isMine).toList(),
      proposed: rowsOf(proposed['data']).where(_isMine).toList(),
    );
  }

  String get _opens => switch (_register?.path) {
    'brands' => '/strategy/brands/',
    'offers' => '/strategy/brands?tab=offers&offer=',
    'assets' => '/strategy/assets?asset=',
    _ => '/strategy/knowledge?fact=',
  };

  Future<void> _answer(BuildContext context) async {
    final papers = await papersFor(desk);
    if (!context.mounted) return;
    final said = await askStatement(
      context,
      StatementForm(desk.words, section: _section, key: question['key'] as String?, papers: papers),
      send: desk.repository.say,
    );
    if (said == null || !context.mounted) return;
    await settledOn(context, desk.strings('strategy.know.form.added'));
    // A question that takes one answer is settled by it.
    if (question['key'] != null) onNext?.call();
  }

  String _nameOf(Json row) => _register == null
      ? desk.words.of(row).text ?? desk.strings('strategy.parts.notKnown')
      : isolated(row['address'] == null ? desk.words.named(row) ?? '' : '${row['address']}');

  List<String?> _aboutOf(Json row) {
    final words = desk.words;
    if (_register == null) {
      final said = words.of(row);

      return [
        words.together([said.title, ...said.notes]),
      ];
    }

    return [
      words.together([
        words.nameOf(_section == 'offers' ? 'offer_kinds' : 'asset_kinds', row['kind']),
        if (row['address'] != null) words.named(row),
        if (row['sku'] != null) isolated('${row['sku']}'),
      ]),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final words = desk.words;
    final theme = Theme.of(context);
    final state = question['state'];
    String t(String key) => strings('strategy.know.onboarding.$key');
    final takesOne = question['key'] != null;
    final asks =
        words.mayWrite &&
        _register == null &&
        !(takesOne && (state == 'done' || state == 'to_confirm'));
    final may = _register == null ? words.mayWrite : words.mayDecide(_register!.path);
    final nobody = words.mayWrite && question['unknown_key'] != null && _isOpen(question);

    return SectionCard(
      title: sentenceOf(strings, question['ask']),
      subtitle: words.nameOf('sections', _section),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (sentenceOf(strings, question['why']) case final why?)
            ProseText(why, style: theme.textTheme.bodyMedium),
          AsyncSection<({List<Json> confirmed, List<Json> proposed})>(
            load: _said,
            builder: (context, said) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (said.confirmed.isNotEmpty)
                  _Findings(
                    title: t('saidAlready'),
                    rows: [
                      for (final one in said.confirmed.take(5))
                        RowTile(
                          title: _nameOf(one),
                          lines: _aboutOf(one),
                          onTap: desk.tap(context, '$_opens${one['id']}'),
                        ),
                    ],
                    foot: said.confirmed.length > 5
                        ? (t('seeAll'), desk.tap(context, _register?.page ?? '/strategy/knowledge'))
                        : null,
                  ),
                if (said.proposed.isNotEmpty)
                  _Findings(
                    title: t('isItSo'),
                    rows: [
                      for (final one in said.proposed)
                        RowTile(
                          title: _nameOf(one),
                          lines: [
                            ..._aboutOf(one),
                            ...sentencesOf(strings, [
                              ?one['found_as'],
                              ...listOf(one['why']),
                              ...listOf(one['supported_by']),
                            ]),
                            if (one['last_found_on'] case final String day)
                              strings('strategy.know.says.foundOn', {
                                'day': formatsOf(context).date(day),
                              }),
                          ],
                          children: [
                            if (desk.tap(context, '$_opens${one['id']}') case final open?)
                              LinkLine(strings('strategy.know.fact.open'), open),
                            if (may)
                              IsItSo(
                                desk: desk,
                                register: _register?.path ?? 'facts',
                                id: idOf(one['id']),
                              ),
                          ],
                        ),
                    ],
                  ),
                if (state == 'not_known') ProseText(t('notKnown')),
                if (asks)
                  ActBar(
                    first: PageAct.asking(
                      t(takesOne || said.confirmed.isEmpty ? 'answer' : 'another'),
                      _answer,
                    ),
                  ),
                if (_register case final register?)
                  if (desk.tap(context, register.page) case final open?)
                    LinkLine(t('toRegister'), open),
                if (_register != null && may) const EnteredOnTheWeb(),
                if (!may) ProseText(t('mayNot')),
              ],
            ),
          ),
          if (nobody)
            ActBar(
              firm: false,
              others: [
                PageAct(t('nobody'), (_) async {
                  await desk.repository.nobodyKnows(_section, question['unknown_key']);
                  onNext?.call();

                  return strings('strategy.know.form.added');
                }),
              ],
            ),
          if (onNext != null)
            OutlinedButton(onPressed: onNext, child: Text(t(state == 'done' ? 'next' : 'later'))),
        ],
      ),
    );
  }
}

/// Rows under a small heading, within the question they answer.
class _Findings extends StatelessWidget {
  const _Findings({required this.title, required this.rows, this.foot});

  final String title;
  final List<Widget> rows;
  final (String, VoidCallback?)? foot;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Semantics(
        header: true,
        child: ProseText(title, style: Theme.of(context).textTheme.titleMedium),
      ),
      FewRows(rows, most: 6),
      if (foot case (final words, final VoidCallback open)) LinkLine(words, open),
    ],
  );
}
