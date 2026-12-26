/// Statements and tables that people bring by hand, of one company.
library;

import '../../models/json.dart';
import '../file_source.dart';
import 'enterprise_desk.dart';

class FilesRepository {
  const FilesRepository(this.desk);

  final EnterpriseDesk desk;

  Future<Map<String, dynamic>> _of(Future<Map<String, dynamic>> answer) async =>
      mapOf((await answer)['data']);

  /// The files, what they are about, and what can be brought. [before] asks for those older than that one.
  Future<Map<String, dynamic>> list({int? before}) => _of(desk.read('files', {'before': ?before}));

  Future<Map<String, dynamic>> file(int id) => _of(desk.read('files/$id'));

  Future<Map<String, dynamic>> open(Map<String, dynamic> source) =>
      _of(desk.post('files/sources', source));

  Future<Map<String, dynamic>> bring(
    ChosenFile file, {
    required String source,
    String? kind,
    String? letters,
  }) => _of(
    desk.api.upload(
      desk.doing('files'),
      field: 'file',
      filePath: file.path,
      filename: file.name,
      fields: {'source': source, 'kind': ?kind, 'letters': ?letters},
    ),
  );

  /// Another account, or what the table does not say itself.
  Future<Map<String, dynamic>> lookAgain(int id, Map<String, dynamic> told) =>
      _of(desk.put('files/$id', told));

  Future<Map<String, dynamic>> take(
    int id, {
    required String digest,
    required List<String> acknowledged,
    String? because,
  }) => _of(
    desk.post('files/$id/take', {
      'digest': digest,
      'acknowledged': acknowledged,
      'because': ?because,
    }),
  );

  Future<Map<String, dynamic>> undo(int id, String because) =>
      _of(desk.post('files/$id/undo', {'because': because}));

  Future<Map<String, dynamic>> letGo(int id) => _of(desk.delete('files/$id'));
}
