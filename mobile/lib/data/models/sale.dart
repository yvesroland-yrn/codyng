import 'common.dart';

class Customer {
  const Customer({required this.id, required this.name, this.phone, this.city, this.salesCount, this.totalSpent, this.firstPurchaseAt});

  final int id;
  final String name;
  final String? phone;
  final String? city;
  final int? salesCount;
  final double? totalSpent;
  final DateTime? firstPurchaseAt;

  factory Customer.fromJson(Map<String, dynamic> j) => Customer(
        id: asInt(j['id'])!,
        name: asString(j['name']) ?? '',
        phone: asString(j['phone']),
        city: asString(j['city']),
        salesCount: asInt(j['sales_count']),
        totalSpent: asDouble(j['total_spent']),
        firstPurchaseAt: parseDate(j['first_purchase_at']),
      );
}

class SaleItem {
  const SaleItem({required this.productId, this.productName, required this.quantity, required this.unitPrice, required this.lineTotal});

  final int productId;
  final String? productName;
  final int quantity;
  final double unitPrice;
  final double lineTotal;

  factory SaleItem.fromJson(Map<String, dynamic> j) => SaleItem(
        productId: asInt(j['product_id']) ?? 0,
        productName: asString(j['product_name']),
        quantity: asInt(j['quantity']) ?? 0,
        unitPrice: asDouble(j['unit_price']) ?? 0,
        lineTotal: asDouble(j['line_total']) ?? 0,
      );
}

class Sale {
  const Sale({
    required this.id,
    this.customerName,
    this.soldAt,
    required this.total,
    this.currency = 'XOF',
    this.status,
    this.notes,
    this.items = const [],
  });

  final int id;
  final String? customerName;
  final DateTime? soldAt;
  final double total;
  final String currency;
  final String? status;
  final String? notes;
  final List<SaleItem> items;

  bool get isCancelled => status == 'cancelled';

  factory Sale.fromJson(Map<String, dynamic> j) => Sale(
        id: asInt(j['id'])!,
        customerName: asString(asMap(j['customer'])['name']),
        soldAt: parseDate(j['sold_at']),
        total: asDouble(j['total_amount']) ?? 0,
        currency: asString(j['currency']) ?? 'XOF',
        status: asString(j['status']),
        notes: asString(j['notes']),
        items: asMapList(j['items']).map(SaleItem.fromJson).toList(),
      );
}
