import '../../core/api/api_client.dart';
import '../models/common.dart';
import '../models/product.dart';

class CatalogRepository {
  CatalogRepository(this._api);
  final ApiClient _api;

  Future<List<ProductCategory>> categories() async =>
      asMapList(asMap(await _api.get('product-categories', cache: true))['data']).map(ProductCategory.fromJson).toList();

  Future<Paginated<Product>> products({String search = '', int? categoryId, int page = 1}) async {
    final data = await _api.get('products',
        query: {'search': search, 'category_id': categoryId, 'page': page, 'per_page': 50}, cache: page == 1);
    return Paginated.fromJson(data, Product.fromJson);
  }

  Future<Product> product(int id) async => Product.fromJson(asMap(asMap(await _api.get('products/$id', cache: true))['data']));
}
