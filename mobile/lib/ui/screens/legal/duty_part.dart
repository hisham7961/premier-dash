/// What every part of a duty's page has at hand: the duty, its words and the way to act on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';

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

  bool get mayApprove => desk.auth.user?.can('legal.approve_actions') ?? false;

  TextTheme get textTheme => Theme.of(context).textTheme;

  PremierColors get colors => PremierColors.of(context);

  String w(String key, [Map<String, Object?>? args]) => strings('legal.duty.$key', args);

  String dayOf(Object? value) => isolated(formatsOf(context).date(value as String?));

  Widget quiet(String words) => ProseText(words, style: textTheme.bodySmall);

  Future<bool> onDuty(String act, [Json body = const {}]) =>
      DutiesRepository(desk.auth.api).act(id, act, body);

  FormSheet askWhy({
    required String title,
    required Future<Object?> Function(Json body) send,
    String? body,
    String? action,
    bool needed = true,
    bool danger = false,
    List<FormAsk> before = const [],
  }) => FormSheet(
    title: title,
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
