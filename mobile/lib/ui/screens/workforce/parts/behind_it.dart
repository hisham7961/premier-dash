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
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart' show LinkLine, RowsCard;
import '../workforce_links.dart';
import 'asking.dart' show QuietLine;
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        widget.child,
        RowsCard(
          title: t(widget.tasks == null ? 'title' : 'inHand'),
          most: 5,
          rows: [for (final one in _found) _row(context, strings, one)],
        ),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json one) {
    final isTask = widget.tasks != null;
    final who = isTask ? mapOf(one['who']) : one;
    final office = isTask ? one['office_id'] : mapOf(one['office'])['id'];
    final work = mapOrNull(one['work']);
    VoidCallback? tap(Object? link) => link is! String
        ? null
        : workforceLink(
            context,
            '${link.split('?').first}?office=$office',
            auth: widget.auth,
            filters: widget.filters,
          );
    final task = (widget.tasks ?? const <Json>[])
        .where((of) => of['id'] == one['task'])
        .firstOrNull;
    final title =
        inLanguage(strings, work?['title'], work?['title_ar']) ??
        (task?['title'] is String ? task!['title'] as String : null);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          WhoLine(who, size: 32, onTap: tap(who['to'])),
          if (!isTask)
            QuietLine(
              isolated(
                inLanguage(
                      strings,
                      mapOf(one['office'])['name'],
                      mapOf(one['office'])['name_ar'],
                    ) ??
                    '',
              ),
            ),
          if (work != null) ...[
            if (title != null) ProseText(isolated(title)),
            StateMark(StateOf.order, work['stage']),
            if (tap(work['to']) case final open?)
              LinkLine(strings('workforce.parts.worksOn.openWork'), open),
            if (tap(work['result']) case final open?)
              LinkLine(strings('workforce.parts.worksOn.openResult'), open),
          ],
        ],
      ),
    );
  }
}
