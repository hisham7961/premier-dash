import '../../../../models/papers.dart' show Json;

/// The first page of a list with nothing narrowed, which what leads a page and the list under it both begin with:
/// whoever asks for it while it is on its way waits for the same answer. Afterwards it is asked for anew.
class FirstPage {
  (String, Future<Json>)? _coming;

  /// [whose] is the company the list is of: the answer of one is never given to another.
  Future<Json> of(
    String whose,
    Future<Json> Function(Map<String, String> filters, int page) ask,
    Map<String, String> filters,
    int page,
  ) {
    if (filters.isNotEmpty || page != 1) return ask(filters, page);
    if (_coming case (final of, final coming) when of == whose) return coming;

    late final (String, Future<Json>) mine;
    Future<Json> asked() async {
      try {
        return await ask(filters, page);
      } finally {
        if (identical(_coming, mine)) _coming = null;
      }
    }

    return (_coming = mine = (whose, asked())).$2;
  }
}
