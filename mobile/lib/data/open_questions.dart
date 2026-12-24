/// Questions somebody left before the answer came.
///
/// The first answer is what brings the number of a conversation. Whoever leaves the screen before it
/// has none to go on with, and would begin a second one. So the question is kept here, by what it is
/// about and for which companies, until its answer has been seen: coming back shows it where it was
/// left. It lives as long as the session. After that the server puts what is asked next into the
/// conversation that still waits for its first answer.
library;

import 'dart:convert';

import '../core/api_client.dart';
import '../models/assistant.dart';

typedef Answered = ({
  Conversation conversation,
  ChatMessage question,
  ChatMessage message,
  bool joined,
});

class OpenQuestion {
  OpenQuestion({
    required this.said,
    required this.typed,
    required this.conversation,
    required this.answer,
  });

  /// What stands on the screen meanwhile.
  final String said;

  /// Whether the reader wrote it, and gets it back where it could not be asked.
  final bool typed;

  /// The conversation it was put into, or null where it begins one.
  final int? conversation;
  final Future<Answered> answer;

  /// The conversation its answer arrived in, once it has.
  int? arrivedIn;

  ChatMessage get pending => ChatMessage(
    id: -1,
    role: 'user',
    state: 'pending',
    content: said,
    blocks: const [],
    sources: const [],
    pending: true,
  );
}

class OpenQuestions {
  /// The server waits for the question before this one for a while, and then says so without having
  /// asked it.
  static const _mostTries = 6;

  /// As long as the server takes a further question into a conversation that waits for its first answer.
  static const _waits = Duration(minutes: 10);

  final _left = <String, OpenQuestion>{};
  final _apart = <String>{};

  /// The conversation a question was told to wait for, by the place it was asked from.
  final _waitsFor = <String, ({int? of, int id, DateTime until})>{};

  /// Where a question is asked from: the record and the days of [context], or null in the assistant
  /// itself, and the companies chosen.
  static String placeOf(Map<String, dynamic>? context, Iterable<int> companies) => jsonEncode([
    context?['kind'],
    context?['id']?.toString(),
    context?['range'],
    companies.toList()..sort(),
  ]);

  /// Asks, and keeps the question until it was [seen]. [send] is told whether the reader wants a
  /// conversation of its own for it, and which conversation it was told to wait for: without that a
  /// try after the answer came would begin another.
  OpenQuestion put(
    String place, {
    required String said,
    required bool typed,
    required int? conversation,
    required Future<Answered> Function(bool apart, int? waitsFor) send,
  }) {
    final isAnother = conversation == null && _apart.contains(place);
    final held = isAnother ? null : _waitsFor[place];
    final waits = held != null && held.of == conversation && DateTime.now().isBefore(held.until)
        ? held.id
        : null;
    final one = OpenQuestion(
      said: said,
      typed: typed,
      conversation: conversation,
      answer: _inTurn(
        (waitsFor) => send(isAnother, waitsFor),
        waits,
        (id) => _waitsFor[place] = (of: conversation, id: id, until: DateTime.now().add(_waits)),
      ),
    );
    _left[place] = one;
    one.answer
        .then(
          (answer) {
            one.arrivedIn = answer.conversation.id;
            if (isAnother) _apart.remove(place);
            _waitsFor.remove(place);
          },
          onError: (Object error) {
            if (error is ApiException && error.status == 404) _waitsFor.remove(place);
          },
        )
        .ignore();

    return one;
  }

  Future<Answered> _inTurn(
    Future<Answered> Function(int? waitsFor) send,
    int? waitsFor,
    void Function(int id) toldToWait,
  ) async {
    var waits = waitsFor;
    for (var tries = 1; ; tries += 1) {
      try {
        return await send(waits);
      } on ApiException catch (refusal) {
        if (!refusal.problems.contains('still_answering')) rethrow;
        if (refusal.payload['conversation_id'] case final int id) {
          waits = id;
          toldToWait(id);
        }
        if (tries >= _mostTries) rethrow;
      }
    }
  }

  /// The question whose answer nobody saw, put into this conversation or, with null, into none yet.
  /// One that began the conversation somebody opens by its number is that conversation's as well.
  OpenQuestion? leftAt(String place, int? conversation) {
    final one = _left[place];
    if (one == null) return null;

    return one.conversation == conversation ||
            (conversation != null && one.arrivedIn == conversation)
        ? one
        : null;
  }

  /// Its answer stands on the screen, or somebody was told why there is none.
  void seen(String place, OpenQuestion one) {
    if (identical(_left[place], one)) _left.remove(place);
  }

  /// Somebody began another on purpose while the first was being answered.
  void begunAnother(String place) {
    noLongerWaits(place);
    final one = _left.remove(place);
    if (one != null && one.conversation == null) _apart.add(place);
  }

  /// Somebody begins another on purpose where a question had been told to wait.
  void noLongerWaits(String place) {
    final waits = _waitsFor.remove(place);
    if (waits != null && waits.of == null) _apart.add(place);
  }

  void clear() {
    _left.clear();
    _apart.clear();
    _waitsFor.clear();
  }
}
