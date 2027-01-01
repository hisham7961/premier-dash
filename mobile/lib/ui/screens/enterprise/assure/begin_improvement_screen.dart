/// What could be better, said by a person. It comes filled in where the center saw it, and nothing begins until it is
/// sent.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/improvements_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../state/app_state.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show listed;
import 'assure_parts.dart';
import 'improvement_screen.dart';

class BeginImprovementScreen extends StatelessWidget {
  const BeginImprovementScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.seen = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// What the center saw, out of the address: `title`, `about`, `cause` and `area`.
  final Map<String, String> seen;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.improvement.new',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      _Begin(
        ImprovementsRepository(subject.desk),
        seen: seen,
        then: (id) => Navigator.of(context).pushReplacement(
          MaterialPageRoute<void>(
            builder: (_) => ImprovementScreen(id, auth: auth, filters: filters),
          ),
        ),
      ),
    ],
  );
}

/// What it will be called and read as in the ledger, over the part that is asked for next. The three parts are written in
/// any order, and changed until it is begun.
class _Begin extends StatefulWidget {
  const _Begin(this.repository, {required this.seen, required this.then});

  final ImprovementsRepository repository;
  final Map<String, String> seen;
  final void Function(int id) then;

  @override
  State<_Begin> createState() => _BeginState();
}

enum _Part {
  sawIt(['title', 'about']),
  behindIt(['cause', 'area']),
  mayBeWorth(['kind', 'from_day', 'until_day']);

  const _Part(this.needs);

  final List<String> needs;
}

class _BeginState extends State<_Begin> {
  late Json _said = {
    'kind': 'saving',
    for (final name in const ['title', 'about', 'cause', 'area']) name: ?widget.seen[name],
  };

  String _t(String key, [Map<String, Object?>? args]) => assureSay(Strings.of(context), key, args);

  bool _has(String name) => '${_said[name] ?? ''}'.trim().isNotEmpty;

  bool get _isWorthSaid => _said['has_estimate'] == true;

  _Part? get _open => _Part.values.where((part) => !part.needs.every(_has)).firstOrNull;

  @override
  Widget build(BuildContext context) => Sides.led([
    Gripping.isFor(context)
        ? Gripping(above: _lead, below: _next)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_lead(null), _next(null)],
          ),
    RowPanel(
      children: [
        for (final part in _Part.values)
          EntryRow(
            name: _t(part.name),
            about: _saidOf(part),
            goesOn: true,
            onTap: () => _write(context, part),
          ),
      ],
    ),
  ]);

  Widget _lead(Cuts? grip) => Tile(
    title: _t('willStand'),
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(
            _has('title') ? isolated('${_said['title']}') : _t('noName'),
            style: FigureSize.high
                .words(context)
                .copyWith(color: _has('title') ? null : context.shades.text3),
          ),
          Pairs([
            (_t('kind'), _t('kinds.${_said['kind']}')),
            (_t('cause'), _has('cause') ? _t('causes.${_said['cause']}') : _t('notYet')),
          ]),
          AboveGrip(
            grip,
            child: Text(_isWorthSaid ? _worth : _t('worthNobody'), style: context.type.bodyMedium),
          ),
        ],
      ),
    ),
  );

  /// The part that is asked for next, and once nothing is missing, what begins it.
  Widget _next(Cuts? grip) {
    final open = _open;

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_t('now'))),
            if (open != null) ProseText(_t(open.name), style: FigureSize.head.words(context)),
            ProseText(_t('beginSays')),
            ActBar(
              first: open == null
                  ? PageAct.taking(_t('beginDo'), (_) => _begin())
                  : PageAct.asking(_t('write'), (page) => _write(page, open)),
            ),
          ],
        ),
      ),
    );
  }

  String get _worth => Strings.of(context)('metric.rangeSpan', {
    'low': '${_said['worth.from']} ${_said['worth.currency']}',
    'high': '${_said['worth.to']} ${_said['worth.currency']}',
  });

  /// What was said in a part, or what it will ask.
  String _saidOf(_Part part) {
    final strings = Strings.of(context);
    final days = (dayIn(strings, _said['from_day']), dayIn(strings, _said['until_day']));

    return listed(strings, switch (part) {
      _Part.sawIt => [
        _has('title') ? isolated('${_said['title']}') : _t('title'),
        _has('about') ? isolated('${_said['about']}') : amidLine(_t('about')),
      ],
      _Part.behindIt => [
        _has('cause') ? _t('causes.${_said['cause']}') : _t('cause'),
        _has('area') ? _t('areas.${_said['area']}') : amidLine(_t('area')),
      ],
      _Part.mayBeWorth => [
        _t('kinds.${_said['kind']}'),
        if (days case (final from?, final to?))
          _t('span', {'from': from, 'to': to})
        else
          amidLine(_t('days')),
        if (_isWorthSaid) _worth,
      ],
    });
  }

  Future<void> _write(BuildContext page, _Part part) async {
    final strings = Strings.of(page);
    final offered = part == _Part.sawIt
        ? const <String, dynamic>{}
        : await widget.repository.choices();
    if (!page.mounted) return;
    FormAsk choice(String name, String group) => FormAsk.choice(
      name,
      _t(name),
      choicesOf(strings, group, listOf(offered[group])),
      required: true,
    );
    final said = await askedIn<Json>(
      page,
      'begin ${part.name}',
      title: _t(part.name),
      record: _has('title') ? '${_said['title']}' : null,
      action: _t('write'),
      held: _said,
      asks: (answers) => switch (part) {
        _Part.sawIt => [
          FormAsk.words('title', _t('title'), required: true),
          FormAsk.words('about', _t('about'), hint: _t('aboutHint'), required: true),
        ],
        _Part.behindIt => [choice('cause', 'causes'), choice('area', 'areas')],
        _Part.mayBeWorth => [
          choice('kind', 'kinds'),
          FormAsk.day('from_day', _t('fromDay'), required: true),
          FormAsk.day('until_day', _t('untilDay'), required: true),
          FormAsk.yes('has_estimate', _t('hasEstimate')),
          if (answers['has_estimate'] == true) ...worthAsks(strings),
        ],
      },
      send: (answers) async => {...answers},
    );
    if (said != null && mounted) setState(() => _said = {..._said, ...said});
  }

  Future<Object?> _begin() async {
    final said = {
      for (final MapEntry(:key, :value) in _said.entries)
        if (key != 'has_estimate' && (_isWorthSaid || !key.startsWith('worth.'))) key: value,
    };
    final made = await widget.repository.begin(worthSent(said));
    if (mounted) {
      toast(context, _t('begun'));
      widget.then(idOf(made['id']));
    }

    return null;
  }
}
