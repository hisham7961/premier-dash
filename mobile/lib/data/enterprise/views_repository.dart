/// The pages of the center that the server tells: which there are for this reader, one of them, and a file of it.
library;

import '../../core/api_client.dart';
import '../../models/enterprise_view.dart';
import '../../models/json.dart';
import '../../models/papers.dart' show Json;
import '../workforce/last_answers.dart';
import 'enterprise_desk.dart';

/// What came of asking for a page.
sealed class Reply {
  const Reply();
}

/// An answer, and since when it is the last one this phone had and not what is so now.
class Answered extends Reply {
  Answered(this.answer, this.envelope);

  final ViewAnswer answer;
  final Json envelope;

  DateTime? get heardAt => LastAnswers.heardAt(envelope);
}

/// It asks for something the page does not have.
class AskedWrongly extends Reply {
  const AskedWrongly();
}

/// The page, or a record it was narrowed to, is not there for this reader. A record of others and one that is no
/// more are told alike.
class NotHere extends Reply {
  const NotHere();
}

/// The server says that what was asked for is not this reader's, or is no more.
bool isClosing(ApiException cause) =>
    cause.isForbidden || const {401, 404, 410}.contains(cause.status);

class ViewsRepository {
  const ViewsRepository(this._desk, this._last);

  final EnterpriseDesk _desk;
  final LastAnswers _last;

  String _of(String view) => '${_desk.companies.join(',')} $view';

  /// Takes away the kept answers of the pages [isGone] names. A right is the reader's and not a company's: what is
  /// closed for some companies is not kept for any other choice of them either.
  void _drop(bool Function(String page) isGone, [bool Function(Json kept)? where]) => _last.drop(
    (key, kept) => isGone(key.substring(key.indexOf(' ') + 1)) && (where == null || where(kept)),
  );

  /// What an area has to read, for these companies, or the whole center where none is named.
  Future<List<ViewHead>> offered(String? area) async {
    final Json answer;
    try {
      answer = await _last.ask('${_of('area $area')} ', () => _desk.read('views', {'area': ?area}));
    } on ApiException catch (cause) {
      if (isClosing(cause)) {
        _drop((page) => area == null || page == 'area $area ' || page.startsWith('$area.'));
      }
      rethrow;
    }

    final views = [for (final one in listOf(mapOf(answer['data'])['views'])) ViewHead(mapOf(one))];
    if (area != null && LastAnswers.heardAt(answer) == null) {
      final open = {for (final one in views) '${one.key}?'};
      _drop((page) => page.startsWith('$area.') && !open.any(page.startsWith));
    }

    return views;
  }

  /// One page, asked as [question] says. Where the phone is out of reach this is what it was told last for the same
  /// question; what somebody may no longer see is not kept for any.
  Future<Reply> told(String view, Map<String, String> question) async {
    try {
      final envelope = await _last.ask(
        '${_of(view)}?${{..._desk.view, ...question}}',
        () => _desk.read('views/$view', question),
      );
      final answer = ViewAnswer(mapOf(envelope['data']));
      final closed = {for (final one in listOf(answer.raw['withheld'])) mapOf(one)['block']}
          .nonNulls
          .toSet();
      if (closed.isNotEmpty) {
        _drop(
          (page) => page.startsWith('$view?'),
          (kept) =>
              listOf(mapOf(kept['data'])['blocks'])
                  .any((one) => closed.contains(mapOf(one)['key'])),
        );
      }

      return Answered(answer, envelope);
    } on ApiException catch (cause) {
      if (cause.status == 422) return const AskedWrongly();
      if (isClosing(cause)) {
        // Only one that is narrowed to nothing says of the page itself that it is gone.
        if (cause.status != 404 || !question.keys.any(narrowing.contains)) {
          _drop((page) => page.startsWith('$view?'));
        }
        if (cause.status == 404) return const NotHere();
      }
      rethrow;
    }
  }

  /// A file of the answer to the same question: `{status, format, download_url, …}`.
  Future<Json> file(String view, Json question) async => mapOf(
    (await _desk.post('views/$view/file', {
      ..._desk.view,
      ...question,
      'companies': _desk.companies.join(','),
    }))['data'],
  );
}

/// What a page can be narrowed by, one word for one thing on every page, in the order it is offered in: the web's
/// `FILTERS` (`lib/enterprise/filters.js`).
const narrowing = [
  'search',
  'source',
  'provider',
  'brand',
  'project',
  'channel',
  'country',
  'product',
  'campaign',
  'carrier',
  'place',
  'supplier',
  'process',
  'customer',
  'order',
  'payment',
  'state',
];
