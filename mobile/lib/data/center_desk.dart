import '../core/api_client.dart';

/// Where the pages of a center ask from: whose records are meant, and what the page is narrowed to.
///
/// Every repository of a center is made of one and asks through it, so no request leaves without the view
/// it belongs to. Another view makes another desk, and what a desk is called names the view: an answer to
/// one is never drawn under another.
abstract class CenterDesk {
  const CenterDesk();

  ApiClient get api;

  /// The address of [path] at this desk.
  String at(String path);

  /// What a request that reads says beside its address.
  Map<String, dynamic> asking([Map<String, dynamic>? more]);

  /// The address of something done at this desk. What the page is narrowed to does not go with it: an act
  /// is about a record and no list.
  String doing(String path) => at(path);

  Future<Map<String, dynamic>> read(String path, [Map<String, dynamic>? more]) =>
      api.get(at(path), query: asking(more));

  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) =>
      api.post(doing(path), body: body ?? const {});

  Future<Map<String, dynamic>> put(String path, [Map<String, dynamic>? body]) =>
      api.put(doing(path), body: body ?? const {});

  Future<Map<String, dynamic>> patch(String path, [Map<String, dynamic>? body]) =>
      api.patch(doing(path), body: body ?? const {});

  Future<Map<String, dynamic>> delete(String path, [Map<String, dynamic>? body]) =>
      api.delete(doing(path), body: body);

  @override
  String toString() => '${at('')}?${asking()}';
}
