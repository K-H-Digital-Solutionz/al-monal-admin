import 'dart:convert';

import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';

/// Local cache so rider app UI is instant; sync from API on each load/action.
class LocalDb {
  LocalDb._(this._riderId);

  static final _caches = <int, LocalDb>{};

  static LocalDb forRider(int riderId) =>
      _caches.putIfAbsent(riderId, () => LocalDb._(riderId));

  final int _riderId;

  Database? _db;

  Future<Database> get database async {
    if (_db != null) return _db!;
    final dir = await getDatabasesPath();
    final path = p.join(dir, 'al_monal_rider_$_riderId.db');
    _db = await openDatabase(
      path,
      version: 1,
      onCreate: (db, version) async {
        await db.execute('''
          CREATE TABLE cache_kv (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL,
            updated_at INTEGER NOT NULL
          )
        ''');
        await db.execute('''
          CREATE TABLE orders_cache (
            id INTEGER PRIMARY KEY,
            bucket TEXT NOT NULL,
            json TEXT NOT NULL,
            updated_at INTEGER NOT NULL
          )
        ''');
        await db.execute(
            'CREATE INDEX idx_orders_bucket ON orders_cache(bucket)');
      },
    );
    return _db!;
  }

  Future<void> putJson(String key, Object data) async {
    final db = await database;
    await db.insert(
      'cache_kv',
      {
        'key': key,
        'value': jsonEncode(data),
        'updated_at': DateTime.now().millisecondsSinceEpoch,
      },
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }

  Future<dynamic> getJson(String key) async {
    final db = await database;
    final rows = await db.query(
      'cache_kv',
      where: 'key = ?',
      whereArgs: [key],
      limit: 1,
    );
    if (rows.isEmpty) return null;
    try {
      return jsonDecode(rows.first['value'] as String);
    } catch (_) {
      return null;
    }
  }

  Future<void> saveOrders(
      String bucket, List<Map<String, dynamic>> orders) async {
    final db = await database;
    final now = DateTime.now().millisecondsSinceEpoch;
    await db.transaction((txn) async {
      final batch = txn.batch();
      batch.delete('orders_cache', where: 'bucket = ?', whereArgs: [bucket]);
      for (final (position, o) in orders.indexed) {
        final id = o['id'];
        if (id == null) continue;
        batch.insert(
          'orders_cache',
          {
            'id': id is int ? id : int.tryParse('$id') ?? 0,
            'bucket': bucket,
            'json': jsonEncode({...o, '_cache_position': position}),
            'updated_at': now,
          },
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }
      await batch.commit(noResult: true);
    });
  }

  Future<List<Map<String, dynamic>>> loadOrders(String bucket) async {
    final db = await database;
    final rows = await db.query(
      'orders_cache',
      where: 'bucket = ?',
      whereArgs: [bucket],
      orderBy: 'id DESC',
    );
    final list = <Map<String, dynamic>>[];
    for (final r in rows) {
      try {
        final m = jsonDecode(r['json'] as String);
        if (m is Map<String, dynamic>) list.add(m);
      } catch (_) {}
    }
    list.sort((left, right) {
      final a = left['_cache_position'] as int? ?? (1 << 30);
      final b = right['_cache_position'] as int? ?? (1 << 30);
      return a != b ? a.compareTo(b) : int.parse('${right['id']}').compareTo(int.parse('${left['id']}'));
    });
    return list;
  }

}
