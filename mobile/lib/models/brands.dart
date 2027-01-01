/// Product brands — العلامات التجارية.
///
/// A brand is Premier's own grouping, not Odoo's. Odoo has no brand field on a product, so
/// this is a layer the owner builds over the mirror: a name, a colour, and rules that claim
/// products by SKU prefix, category or an explicit list. Nothing here is ever written to
/// Odoo, and a brand carries no figure of its own — it is a dimension other metrics are cut
/// by, which is why changing one bumps the KPI cache version on the server.
///
/// A brand with products assigned cannot be deleted, only deactivated. Deleting it would
/// silently change every historical figure that was ever broken down by brand, and the
/// server refuses with `brand_in_use` rather than letting a report quietly restate itself.
library;

import 'json.dart';

/// A category a rule may name. Odoo's number for it is another category in the next account, so the two belong together.
class BrandCategory {
  const BrandCategory({
    required this.accountId,
    required this.account,
    required this.number,
    required this.name,
  });

  factory BrandCategory.from(Map<String, dynamic> json) => BrandCategory(
    accountId: (json['odoo_connection_id'] as num?)?.toInt() ?? 0,
    account: '${json['account'] ?? ''}',
    number: '${json['number'] ?? ''}',
    name: '${json['name'] ?? ''}',
  );

  final int accountId;
  final String account;
  final String number;
  final String name;
}

/// One rule that claims products for a brand.
class BrandRule {
  const BrandRule({
    required this.id,
    required this.matchType,
    required this.matchField,
    required this.matchValue,
    required this.priority,
    required this.isActive,
    this.category,
    this.needsAccount = false,
  });

  factory BrandRule.from(Map<String, dynamic> json) => BrandRule(
    id: (json['id'] as num?)?.toInt() ?? 0,
    matchType: '${json['match_type'] ?? ''}',
    matchField: json['match_field'] == null ? null : '${json['match_field']}',
    matchValue: '${json['match_value'] ?? ''}',
    priority: (json['priority'] as num?)?.toInt() ?? 0,
    isActive: json['is_active'] != false,
    category: json['category'] == null ? null : BrandCategory.from(mapOf(json['category'])),
    needsAccount: json['needs_account'] == true,
  );

  final int id;

  /// One of `sku_prefix`, `category`, `name_contains`, `explicit`.
  final String matchType;
  final String? matchField;
  final String matchValue;
  final int priority;
  final bool isActive;

  /// The category a rule by category names. Null where the server cannot say which it is: [matchValue] is its number then.
  final BrandCategory? category;

  /// A rule by category that names no account, while several have a category of its number.
  final bool needsAccount;
}

/// One brand.
class Brand {
  const Brand({
    required this.id,
    required this.name,
    required this.nameAr,
    required this.slug,
    required this.colour,
    required this.isActive,
    required this.sortOrder,
    required this.productCount,
    required this.rules,
  });

  factory Brand.from(Map<String, dynamic> json) => Brand(
    id: (json['id'] as num?)?.toInt() ?? 0,
    name: '${json['name'] ?? ''}',
    nameAr: json['name_ar'] == null ? null : '${json['name_ar']}',
    slug: '${json['slug'] ?? ''}',
    colour: json['color'] == null ? null : '${json['color']}',
    isActive: json['is_active'] != false,
    sortOrder: (json['sort_order'] as num?)?.toInt() ?? 0,
    productCount: (json['product_count'] as num?)?.toInt() ?? 0,
    rules: [for (final rule in listOf(json['mappings'])) BrandRule.from(mapOf(rule))],
  );

  final int id;
  final String name;
  final String? nameAr;
  final String slug;

  /// `#rrggbb` as the owner chose it, or null. Stored data, not a theme colour: it is the
  /// brand's own, and it does not change when the reader switches to the dark theme.
  final String? colour;
  final bool isActive;
  final int sortOrder;

  /// How many products carry this brand. Also what stops it being deleted.
  final int productCount;
  final List<BrandRule> rules;

  /// The name in the reader's language, falling back to the one that exists.
  String label(String language) {
    final arabic = nameAr?.trim() ?? '';

    return language == 'ar' && arabic.isNotEmpty ? arabic : name;
  }
}

/// Every brand, and what the server says about the ones nothing claims.
class BrandBook {
  const BrandBook({
    required this.brands,
    required this.unassignedProducts,
    required this.matchTypes,
    this.categories = const [],
  });

  factory BrandBook.from(Map<String, dynamic> json) {
    final meta = mapOf(json['meta']);

    return BrandBook(
      brands: [for (final brand in listOf(json['data'])) Brand.from(mapOf(brand))],
      unassignedProducts: (meta['unassigned_products'] as num?)?.toInt() ?? 0,
      matchTypes: [for (final type in listOf(meta['match_types'])) '$type'],
      categories: [
        for (final category in listOf(meta['categories'])) BrandCategory.from(mapOf(category)),
      ],
    );
  }

  final List<Brand> brands;

  /// Products no brand claims. Shown rather than hidden: an owner who has just written a rule
  /// wants to know whether it caught anything, and a count of nought is an answer.
  final int unassignedProducts;
  final List<String> matchTypes;

  /// The categories a rule may name, of the accounts this person looks after.
  final List<BrandCategory> categories;
}
