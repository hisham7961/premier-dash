/// What stands on every page about several companies: its sister pages, which companies the answer holds,
/// who of those asked for is not in it and why, and that nothing on it is added up.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/strategy/group_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart' show Blank, Caution, News, Room, Segments, StateLine;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show refusalsOf;
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'group_words.dart';

/// Whose page it is, what it asks from, and what its reader may do there.
class GroupDesk {
  GroupDesk(this.auth, this.filters, StrategySubject subject, this._scope)
    : repository = GroupRepository(subject.desk),
      companies = subject.companies;

  final AuthController auth;
  final FiltersController filters;
  final GroupRepository repository;

  /// The companies in view, as the page was opened on them.
  final List<Json> companies;
  final ValueNotifier<Json?> _scope;

  bool can(String permission) => auth.user?.can(permission) ?? false;

  bool get writes => can('strategy.prepare');

  /// A choice of companies is one of two or more, out of those in view.
  bool get mayKeepChoice => writes && companies.length > 1;

  /// What holds figures of several companies takes the right to them as well.
  bool get writesFigures => writes && can('strategy.view_finance');

  /// Asks one part of the page. Whom the answer names stands over the whole of it.
  Future<Json> Function() heard(Future<Json> Function() ask) => () async {
    final answer = await ask();
    // A refusal names nobody, and those who were named before still stand.
    if (answer['scope'] != null) _scope.value = answer.scope;

    return answer;
  };

  VoidCallback? tap(BuildContext context, String? link) =>
      centerTap(context, link, auth: auth, filters: filters);

  /// Into a page of one of them.
  VoidCallback? into(BuildContext context, Object? link, Object? company) =>
      tap(context, linkOf(link, company));
}

/// An answer, or the server's reason under `refused` where it cannot be worked out as it was asked:
/// days that are not over, or a currency that is not in use. That is no failure of the page, and
/// asking the same again would not help.
Future<Json> Function() orRefused(Future<Json> Function() ask) => () async {
  try {
    return await ask();
  } catch (thrown) {
    final cause = refusalIn(thrown);
    if (cause != null && cause.isValidation) return {'refused': cause};
    rethrow;
  }
};

/// The part of a page that says why it was not worked out as it was asked.
class NotWorkedOut extends StatelessWidget {
  const NotWorkedOut(this.title, this.cause, {super.key, this.act});

  final String title;
  final ApiException cause;
  final Widget? act;

  @override
  Widget build(BuildContext context) => SectionCard(
    title: title,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 8,
      children: [SaidLines(refusalsOf(Strings.of(context), cause)), ?act],
    ),
  );
}

/// The parts of a page about several companies, under the head they have in common.
class GroupBody extends StatefulWidget {
  const GroupBody({
    super.key,
    required this.auth,
    required this.filters,
    required this.subject,
    required this.parts,
    this.current,
    this.saysWho = true,
  });

  /// Whether the companies in view and those left out stand over the page. A page whose first piece names them
  /// sets [InViewLine] under it instead.
  final bool saysWho;
  final AuthController auth;
  final FiltersController filters;
  final StrategySubject subject;

  /// Which of the sister pages it is. A record is none of them.
  final String? current;
  final List<Widget> Function(BuildContext context, GroupDesk desk) parts;

  @override
  State<GroupBody> createState() => _GroupBodyState();
}

class _GroupBodyState extends State<GroupBody> {
  final _scope = _Heard();

  @override
  void dispose() {
    _scope.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final desk = GroupDesk(widget.auth, widget.filters, widget.subject, _scope);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (widget.current case final current?) _Sisters(desk, current: current),
        if (widget.saysWho)
          ValueListenableBuilder<Json?>(
            valueListenable: _scope,
            builder: (context, scope, _) =>
                scope == null ? const SizedBox.shrink() : _InView(desk, scope),
          ),
        ...widget.parts(context, desk),
      ],
    );
  }
}

/// An answer can come after its page was closed.
class _Heard extends ValueNotifier<Json?> {
  _Heard() : super(null);

  bool _isClosed = false;

  @override
  set value(Json? now) {
    if (!_isClosed) super.value = now;
  }

  @override
  void dispose() {
    _isClosed = true;
    super.dispose();
  }
}

class _Sisters extends StatelessWidget {
  const _Sisters(this.desk, {required this.current});

  final GroupDesk desk;
  final String current;

  static const _pages = {
    'portfolio': '/strategy/portfolio',
    'portfolioCompare': '/strategy/portfolio/compare',
    'portfolioCapital': '/strategy/portfolio/capital',
    'portfolioRecords': '/strategy/portfolio/records',
  };

  @override
  Widget build(BuildContext context) {
    final open = {
      for (final MapEntry(key: name, value: link) in _pages.entries)
        name: name == current ? null : desk.tap(context, link),
    };

    return Semantics(
      container: true,
      label: told(context, 'tabs.label'),
      child: Segments<String>(
        choices: [
          for (final MapEntry(key: name, value: tap) in open.entries)
            // One that is not theirs is not offered.
            if (name == current || tap != null) (name, told(context, 'tabs.$name')),
        ],
        chosen: current,
        onChoose: (name) => open[name]?.call(),
      ),
    );
  }
}

/// Who was asked for and is not in it, and what holds for all its figures, in one line that opens: under the piece
/// that names those who are in it.
class InViewLine extends StatelessWidget {
  const InViewLine(this.desk, {super.key, this.also = const []});

  final GroupDesk desk;

  /// What else is to be known of how they are set beside each other.
  final List<String> also;

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<Json?>(
    valueListenable: desk._scope,
    builder: (context, scope, _) {
      final strings = Strings.of(context);
      final out = [for (final one in rowsOf(scope?['left_out'])) ?sentenceOf(strings, one['said'])];
      final how = [...also, for (final one in rowsOf(scope?['said'])) ?sentenceOf(strings, one)];

      return StateLine([
        if (out.isNotEmpty)
          Caution(
            title: strings.plural('strategy.phone.group.leftOut', out.length),
            points: out,
            news: News.calm,
          ),
        if (how.isNotEmpty)
          Caution(title: told(context, 'phone.method'), points: how, news: News.calm),
        // Where one alone is left of those that were chosen, why stands there at once.
      ], inFull: desk.companies.length < 2);
    },
  );
}

class _InView extends StatelessWidget {
  const _InView(this.desk, this.scope);

  final GroupDesk desk;
  final Json scope;

  @override
  Widget build(BuildContext context) {
    final called = calledIn(context, scope['companies']);

    return SectionCard(
      title: told(context, 'scope.inView'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          ProseText(
            namesOf(context, rowsOf(scope['companies']).map((one) => one['id']), called),
            style: Theme.of(context).textTheme.bodyLarge,
          ),
          SaidLines([for (final one in rowsOf(scope['left_out'])) one['said']]),
          SaidLines(scope['said'], isQuiet: true),
        ],
      ),
    );
  }
}

/// A part of the page with a heading of its own over several things.
class GroupPart extends StatelessWidget {
  const GroupPart({super.key, required this.title, this.note, this.acts, required this.children});

  final String title;
  final String? note;
  final Widget? acts;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 10,
    children: [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          Semantics(
            header: true,
            child: Text(title, style: Theme.of(context).textTheme.titleLarge),
          ),
          if (note case final words?)
            ProseText(words, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
      ?acts,
      ...children,
    ],
  );
}

/// How a record or a use of capital stands.
class StandsChip extends StatelessWidget {
  const StandsChip(this.words, this.state, {super.key});

  final String words;
  final Object? state;

  @override
  Widget build(BuildContext context) => StateChip(words, signalOf(state));
}

/// Words where there is nothing to draw, in one line.
class NothingYet extends StatelessWidget {
  const NothingYet(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => Blank(title: words, room: Room.row);
}
