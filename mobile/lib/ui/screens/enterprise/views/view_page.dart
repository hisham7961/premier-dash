/// A page told by the server: how far its answer can be believed, and its parts in the order the server gives them.
///
/// Every state is told apart: being read, nothing there, nothing that fits what is chosen, never connected, partly
/// there, old, closed to this reader as a whole or in part, not there for them, off, failed, and out of reach with
/// what was told last. What there is to choose stays above every one of them. A figure that is missing is never a
/// nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/enterprise/views_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart' show Sides;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show ActBar;
import 'figures.dart';
import 'opening.dart';
import 'opening_of.dart';
import 'sources.dart';
import 'view_block.dart';
import 'view_file.dart';
import 'view_question.dart';
import 'view_scope.dart';

class ViewPage extends StatelessWidget {
  const ViewPage({
    super.key,
    required this.question,
    required this.views,
    required this.auth,
    required this.filters,
  });

  final ViewQuestion question;
  final ViewsRepository views;
  final AuthController auth;
  final FiltersController filters;

  Future<Reply> _ask() async {
    final asking = question.ask();
    try {
      final reply = await views.told(question.view!, question.asked);
      if (reply is Answered) question.learn(asking, reply.answer);
      // Where it is narrowed, it may be the record that is not there.
      if (reply is NotHere && !question.isNarrowed) question.forget(asking);

      return reply;
    } on ApiException catch (cause) {
      if (isClosing(cause)) question.forget(asking);
      rethrow;
    }
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Reply>(
    // Another question begins with nothing in sight. Other rows of the same one take the place of these.
    key: ValueKey(question.scope),
    beside: question.turn,
    load: _ask,
    rows: 6,
    panel: true,
    builder: (context, reply) => switch (reply) {
      Answered() => _told(context, reply),
      NotHere() => _notHere(context),
      AskedWrongly() => _state(
        LoadState.error,
        Strings.of(context),
        'refused',
        act: ('beginAgain', question.beginAgain),
      ),
    },
  );

  Widget _state(
    LoadState state,
    Strings strings,
    String key, {
    String? body,
    (String, VoidCallback)? act,
  }) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 12,
    children: [
      StateBlock(
        state: state,
        title: groundSay(strings, key),
        body: body ?? groundSay(strings, '${key}Body'),
      ),
      if (act case (final words, final press)?)
        Center(
          child: OutlinedButton(onPressed: press, child: Text(groundSay(strings, words))),
        ),
    ],
  );

  Widget _notHere(BuildContext context) => question.isNarrowed
      ? _state(LoadState.empty, Strings.of(context), 'choiceNotHere', act: _widen)
      : _state(
          LoadState.empty,
          Strings.of(context),
          'pageNotHere',
          act: ('toTheArea', question.leave),
        );

  (String, VoidCallback)? get _widen => question.isNarrowed ? ('widen', question.widen) : null;

  Widget _told(BuildContext context, Answered reply) {
    final strings = Strings.of(context);
    final told = reply.answer;
    final isOld = reply.heardAt != null;
    final says = _whole(strings, told);
    final hasNothing = const {'empty', 'unavailable'}.contains(told.state);
    final mayPlan = auth.user?.closedPart('reports', 'schedules') == null;
    // Where the page as a whole says that there is nothing, a part with nothing in it would say so again.
    final blocks = [
      for (final block in told.blocks)
        if (!hasNothing || !block.holdsNothing) block,
    ];

    // A page no source tells anything yet opens on what it would say and the step that brings it, as one does of which
    // only the figures are missing. With a choice made, or with no figures to name, the state itself says it.
    final isToBegin =
        told.state == 'unavailable' &&
        !question.isNarrowed &&
        told.blocks.whereType<FiguresBlock>().any((one) => !one.holdsNothing);
    // Closed to this reader as a whole, it says so before anything it does not know.
    final opening = told.state == 'withheld' || hasNothing && !isToBegin
        ? null
        : openingOf(
            told,
            mayOpen: (link) => opensAt(context, link, auth: auth, filters: filters) != null,
          );

    return ViewScope(
      auth: auth,
      filters: filters,
      companies: told.companies,
      sort: question.sort,
      askForRows: isOld ? null : question.askForRows,
      child: Sides.led([
        // What the page as a whole is, or what answers it with what waits; the rest beside it where there is room.
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (isOld) OldNote(reply.envelope),
            if (opening == null) ?says,
            if (opening != null) ViewOpening(opening),
            CoverageLine(told),
            if (opening != null && OtherFigures.isFor(opening)) OtherFigures(opening),
          ],
        ),
        for (final block
            in opening?.rest.where((one) => !hasNothing || !one.holdsNothing) ?? blocks)
          ViewBlockCard(
            block,
            key: ValueKey(block.key),
            isHeaded:
                opening?.by != null ||
                opening?.register?.key != block.key ||
                block != opening?.rest.first,
          ),
        if (told.withheld.isNotEmpty)
          ProseText(
            '${groundSay(strings, 'withheld')} ${[for (final one in told.withheld) one.of(strings)].join(groundSay(strings, 'apart'))}',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        if (told.view.isExported && !hasNothing && told.state != 'withheld' && !isOld)
          ActBar(
            firm: false,
            first: takeAFile(context, views, question, told, auth),
            others: [if (mayPlan) planAFile(context, question, told, auth, filters)],
          ),
      ]),
    );
  }

  /// What is said of the page as a whole, where its parts cannot.
  Widget? _whole(Strings strings, ViewAnswer told) {
    final missing = {
      for (final one in told.coverage)
        if (one.why?.of(strings) case final why? when why.isNotEmpty) why,
    }.join(' ');

    return switch (told.state) {
      'empty' => _state(
        LoadState.empty,
        strings,
        question.isNarrowed ? 'nothingFits' : 'nothingThere',
        act: _widen,
      ),
      'withheld' => _state(LoadState.forbidden, strings, 'allWithheld'),
      'unavailable' => _state(
        LoadState.unknown,
        strings,
        question.isNarrowed ? 'nothingCame' : 'notConnected',
        body: missing.isEmpty ? groundSay(strings, 'notConnectedBody') : missing,
        act: _widen,
      ),
      _ => null,
    };
  }
}
