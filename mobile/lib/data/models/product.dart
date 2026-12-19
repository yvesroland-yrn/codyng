import 'common.dart';

class ProductCategory {
  const ProductCategory({required this.id, required this.name, this.productsCount});

  final int id;
  final String name;
  final int? productsCount;

  factory ProductCategory.fromJson(Map<String, dynamic> j) => ProductCategory(
        id: asInt(j['id'])!,
        name: asString(j['name']) ?? '',
        productsCount: asInt(j['products_count']),
      );
}

/// Fiche produit : uniquement les informations officielles saisies au catalogue.
class Product {
  const Product({
    required this.id,
    required this.name,
    this.reference,
    this.categoryName,
    this.categoryId,
    this.imageUrl,
    this.description,
    this.composition,
    this.format,
    this.price,
    this.currency = 'XOF',
    this.isAvailable = true,
    this.sellingPoints = const [],
    this.usageInstructions,
    this.officialSourceUrl,
  });

  final int id;
  final String name;
  final String? reference;
  final String? categoryName;
  final int? categoryId;
  final String? imageUrl;
  final String? description;
  final String? composition;
  final String? format;
  final double? price;
  final String currency;
  final bool isAvailable;
  final List<String> sellingPoints;
  final String? usageInstructions;
  final String? officialSourceUrl;

  factory Product.fromJson(Map<String, dynamic> j) {
    final cat = asMap(j['category']);
    return Product(
      id: asInt(j['id'])!,
      name: asString(j['name']) ?? '',
      reference: asString(j['reference']),
      categoryName: asString(cat['name']),
      categoryId: asInt(cat['id']),
      imageUrl: asString(j['image_url']),
      description: asString(j['description']),
      composition: asString(j['composition']),
      format: asString(j['format']),
      price: asDouble(j['price']),
      currency: asString(j['currency']) ?? 'XOF',
      isAvailable: j['is_available'] != false,
      sellingPoints: asStringList(j['selling_points']),
      usageInstructions: asString(j['usage_instructions']),
      officialSourceUrl: asString(j['official_source_url']),
    );
  }
}
