/// On a page of the law, the strategy or the assistant: which AI employee stands behind what is read there, and
/// beneath a list of tasks which of them the workforce has in hand. Each with the ways to the employee, to the
/// work and to its result, in its own office. Where nobody of the workforce does, or it is closed to the reader,
/// the page is as it was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/behind.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart' show RowPanel;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart' show FirstFew, LinkLine;
import '../workforce_links.dart';
import 'asking.dart' show QuietLine;
import 'faced_row.dart';
import 'states.dart';
import 'who.dart';

class BehindIt extends StatefulWidget {
  /// [kind] is `specialist`, `officer`, `decision`, `plan`, `opportunity` or `study`, and [which] the one that is read.
  const BehindIt.of(
    String this.kind,
    Object this.which, {
    super.key,
    this.company,
    required this.auth,
    required this.filters,
    required this.child,
  }) : tasks = null;

  /// For a list of tasks, each at least `{id, title}`.
  const BehindIt.tasks(
    List<Json> this.tasks, {
    super.key,
    required this.auth,
    required this.filters,
    required this.child,
  }) : kind = null,
       which = null,
       company = null;

  final String? kind;
  final Object? which;
  final int? company;
  final List<Json>? tasks;
  final AuthController auth;
  final FiltersController filters;

  /// What it stands beneath.
  final Widget child;

  @override
  State<BehindIt> createState() => _BehindItState();
}

class _BehindItState extends State<BehindIt> {
  List<Json> _found = const [];
  String? _asked;

  List<int> get _ids => [for (final one in widget.tasks ?? const <Json>[]) idOf(one['id'])];
  String get _question => '${widget.kind}:${widget.which}:${widget.company}:${_ids.join(',')}';

  @override
  void initState() {
    super.initState();
    _ask();
  }

  @override
  void didUpdateWidget(BehindIt before) {
    super.didUpdateWidget(before);
    if (_asked != _question) _ask();
  }

  Future<void> _ask() async {
    final question = _asked = _question;
    if (!widget.auth.opensPage('workforce.employee') || (widget.tasks != null && _ids.isEmpty)) {
      return;
    }
    try {
      final found = widget.tasks == null
          ? await whoWorksOn(widget.auth.api, widget.kind!, widget.which!, company: widget.company)
          : await workBehind(widget.auth.api, _ids);
      if (mounted && question == _asked) setState(() => _found = found);
    } on ApiException {
      // It stands beside the page and never takes its place.
      if (mounted && question == _asked) setState(() => _found = const []);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_found.isEmpty) return widget.child;
    final strings = Strings.of(context);
    String t(String key) => strings('workforce.parts.worksOn.$key');

    final rows = widget.tasks == null
        ? [for (final alike in _alike()) _somebody(context, strings, alike)]
        : [for (final one in _found) _task(context, strings, one)];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        widget.child,
        FirstFew(
          count: rows.length,
          most: 5,
          builder: (context, shown, more) => RowPanel(
            title: t(widget.tasks == null ? 'title' : 'inHand'),
            children: [...rows.take(shown), ...more],
          ),
        ),
      ],
    );
  }

  /// The same employee by name and title in several offices, as an officer of the product is, is one row that names the
  /// offices. Whoever has work of their own here stands alone.
  Iterable<List<Json>> _alike() {
    final rows = <Object, List<Json>>{};
    for (final (at, one) in _found.indexed) {
      final key = one['work'] == null ? (one['name'], one['title']) : at;
      (rows[key] ??= []).add(one);
    }

    return rows.values;
  }

  VoidCallback? _tap(Object? link, Object? office) => link is! String
      ? null
      : workforceLink(
          context,
          '${link.split('?').first}?office=$office',
          auth: widget.auth,
          filters: widget.filters,
        );

  /// Who it is, in which office, and what they did about it. That they are AI employees is said by the head of the
  /// panel, and by the face for whoever hears it.
  Widget _somebody(BuildContext context, Strings strings, List<Json> alike) {
    final one = alike.first;
    final who = Somebody.from(one);
    String? office(Json one) =>
        inLanguage(strings, mapOf(one['office'])['name'], mapOf(one['office'])['name_ar']);
    VoidCallback? opens(Json one) => _tap(one['to'], mapOf(one['office'])['id']);
    final work = mapOrNull(one['work']);
    final title = inLanguage(strings, work?['title'], work?['title_ar']);

    return FacedRow(
      name: isolated(who?.name(strings) ?? strings('workforce.parts.nobody')),
      who: who,
      goesOn: alike.length == 1 && opens(one) != null,
      onTap: alike.length == 1 ? opens(one) : null,
      lines: [
        if (who?.title(strings) case final title?) isolated(title),
        if (alike.length == 1)
          if (office(one) case final name?) isolated(name),
      ],
      children: [
        if (alike.length > 1)
          for (final each in alike)
            if ((office(each) ?? _officeElsewhere(strings, each), opens(each)) case (
              final name,
              final open,
            ))
              open == null ? QuietLine(isolated(name)) : LinkLine(isolated(name), open),
        if (work != null) ...[
          const SizedBox(height: Space.one),
          if (title != null) ProseText(isolated(title), style: context.type.labelLarge),
          StateMark(StateOf.order, work['stage']),
          _ways(strings, work, mapOf(one['office'])['id']),
        ],
      ],
    );
  }

  /// An office of a company the page does not look at comes without its name: the offices this reader may open know it,
  /// and where they were not asked for yet the way there stands all the same.
  String _officeElsewhere(Strings strings, Json one) {
    final id = mapOf(one['office'])['id'];
    final known = widget.filters.workforce.offices
        .where((its) => '${its['id']}' == '$id')
        .firstOrNull;

    return inLanguage(strings, known?['name'], known?['name_ar']) ??
        strings('workforce.quality.advice.anOffice');
  }

  /// A task is known by its title, the one it has in the list above; whoever has it follows.
  Widget _task(BuildContext context, Strings strings, Json one) {
    final who = Somebody.from(one['who']);
    final (office, work) = (one['office_id'], mapOf(one['work']));
    final task = (widget.tasks ?? const <Json>[])
        .where((of) => of['id'] == one['task'])
        .firstOrNull;
    final title =
        inLanguage(strings, work['title'], work['title_ar']) ??
        (task?['title'] is String ? task!['title'] as String : null);
    final named = together(strings, [
      if (who != null) isolated(who.name(strings)) else strings('workforce.parts.nobody'),
      if (who?.title(strings) case final title?) isolated(title),
    ]);
    final opens = _tap(who?.to, office);

    return FacedRow(
      name: title == null ? named : isolated(title),
      who: who,
      // A task without a title of its own is called by whoever has it, and the row leads to them.
      goesOn: title == null && opens != null,
      onTap: title == null ? opens : null,
      states: [if (work['stage'] != null) StateMark(StateOf.order, work['stage'])],
      lines: [if (title != null && opens == null) named],
      children: [
        if (title != null && opens != null) LinkLine(named, opens),
        _ways(strings, work, office),
      ],
    );
  }

  Widget _ways(Strings strings, Json work, Object? office) => Wrap(
    spacing: Space.four,
    children: [
      for (final (word, link) in [('openWork', work['to']), ('openResult', work['result'])])
        if (_tap(link, office) case final open?)
          IntrinsicWidth(child: LinkLine(strings('workforce.parts.worksOn.$word'), open)),
    ],
  );
}
