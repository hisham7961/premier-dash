import '../../core/api_client.dart';
import '../../models/json.dart';
import '../center_desk.dart';

/// Where a page of the connectivity center asks from: one company, several beside one another, or the
/// installation, with what the page is narrowed to.
///
/// What is seen, `views/…`, names its companies beside the question, one of them or several. Everything
/// else about one company has it in the address, and is asked of one company alone. Every repository of the
/// center is made of a desk and asks through it, so no request leaves without the view it belongs to.
class EnterpriseDesk extends CenterDesk {
  const EnterpriseDesk.ofCompanies(this.api, this.companies, {this.view = const {}});

  const EnterpriseDesk.ofTheCenter(this.api) : companies = const [], view = const {};

  @override
  final ApiClient api;

  /// By number. None at the desk of the installation.
  final List<int> companies;

  /// What the page is narrowed to, as its parameters.
  final Map<String, String> view;

  static bool _isSeen(String path) => path == 'views' || path.startsWith('views/');

  @override
  String at(String path) {
    if (_isSeen(path)) return '/enterprise/$path';
    if (companies.isEmpty) return '/enterprise/center/$path';
    if (companies.length > 1) {
      throw StateError('$path is asked of one company, and several are in view');
    }

    return '/enterprise/companies/${companies.single}/$path';
  }

  @override
  Map<String, dynamic> asking([Map<String, dynamic>? more]) => {...view, ...?more};

  @override
  Future<Map<String, dynamic>> read(String path, [Map<String, dynamic>? more]) => super.read(path, {
    if (_isSeen(path) && companies.isNotEmpty) 'companies': companies.join(','),
    ...?more,
  });

  /// The address of something done at this desk. The server reads which companies a view is seen for out of the
  /// address and never out of what is sent, of a file of it as of the view itself.
  @override
  String doing(String path) => _isSeen(path) && companies.isNotEmpty
      ? '${at(path)}?companies=${companies.join(',')}'
      : at(path);

  @override
  String toString() => '/enterprise/${companies.join(',')}?$view';
}

/// What belongs to the center itself: whether it is on, for whom, and its areas as this reader has them.
class EnterpriseCenterRepository {
  const EnterpriseCenterRepository(this._api);

  final ApiClient _api;

  EnterpriseDesk get _center => EnterpriseDesk.ofTheCenter(_api);

  /// `GET /enterprise/center`, with each company as every center has it: `is_on`, and in `closed` what keeps
  /// it from this reader apart from being off.
  Future<Map<String, dynamic>> center() async {
    final told = mapOf((await _api.get('/enterprise/center'))['data']);

    return {
      ...told,
      'is_on': told['on'] == true,
      'companies': [
        for (final row in listOf(told['companies']).map(mapOf))
          {
            ...row,
            'is_on': row['on'] == true,
            'is_paused': row['state'] == 'stopped',
            'closed': const {'part_of_the_books', 'not_permitted'}.contains(row['state'])
                ? row['state']
                : null,
          },
      ],
    };
  }

  Future<void> turnCenter({required bool on, String? reason}) =>
      _center.put('switch', {'on': on, 'reason': ?reason});

  Future<void> turnCompany(int id, {required bool on, String? reason}) =>
      EnterpriseDesk.ofCompanies(_api, [id]).put('switch', {'on': on, 'reason': ?reason});
}
