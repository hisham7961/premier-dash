/// What every part of a duty's page has at hand: the duty, its words and the way to act on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';

/// The same duty in the ink of the piece it is told on.
class DutyOn extends DutyPart {
  DutyOn(BuildContext context, DutyPart page) : super(context, page.desk, page.answer);
}

abstract class DutyPart {
  DutyPart(this.context, this.desk, this.answer)
    : strings = Strings.of(context),
      duty = mapOf(answer['data']),
      meta = mapOf(answer['meta']);

  /// Another part of a page that is open.
  DutyPart.of(DutyPart page) : this(page.context, page.desk, page.answer);

  final BuildContext context;
  final Desk desk;

  /// The whole answer: a new one after every act.
  final Json answer;
  final Json duty;
  final Json meta;
  final Strings strings;

  int get id => idOf(duty['id']);

  Json get status => mapOf(duty['status']);

  bool get closed => duty['lifecycle_state'] == 'closed';

  bool get settled => const {'compliant', 'not_applicable'}.contains(status['status']);

  /// Said of the reader and of the duty: nothing more is recorded on one that was closed.
  bool get mayWork => desk.mayOblige && !closed;

  /// Which duty a sheet is about, said under its title: the page lies under it.
  String get itself => together(strings, [
    named(saidOf(strings, duty['title'])),
    placeAndPeriod(
      strings,
      inLanguage(strings, duty['jurisdiction_name'], duty['jurisdiction_name_ar']),
      duty['period_key'],
    ),
  ]);

  bool get mayApprove => desk.auth.user?.can('legal.approve_actions') ?? false;

  TextTheme get textTheme => Theme.of(context).textTheme;

  PremierColors get colors => PremierColors.of(context);

  String w(String key, [Map<String, Object?>? args]) => strings('legal.duty.$key', args);

  String dayOf(Object? value) => isolated(formatsOf(context).date(value as String?));

  Widget quiet(String words) => ProseText(words, style: textTheme.bodySmall);

  /// Lines that belong together, inside a piece that keeps them clear of its edges.
  Widget lines(List<Widget> children) => Padding(
    padding: const EdgeInsets.symmetric(vertical: Space.two),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: children,
    ),
  );

  Future<bool> onDuty(String act, [Json body = const {}]) =>
      DutiesRepository(desk.auth.api).act(id, act, body);

  FormSheet askWhy({
    required String title,
    required Future<Object?> Function(Json body) send,
    String? about,
    String? body,
    String? action,
    bool needed = true,
    bool danger = false,
    List<FormAsk> before = const [],
  }) => FormSheet(
    title: title,
    about: about ?? itself,
    body: body,
    action: action ?? title,
    danger: danger,
    asks: (_) => [
      ...before,
      FormAsk.words(
        needed ? 'reason' : 'note',
        w(needed ? 'evidence.reason' : 'evidence.note'),
        required: needed,
        lines: 3,
      ),
    ],
    send: (answers) => send({
      for (final MapEntry(:key, :value) in answers.entries)
        if ('${value ?? ''}'.trim().isNotEmpty) key: value,
    }),
  );
}
