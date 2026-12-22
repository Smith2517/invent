import 'dart:convert';

/// Generador de QR (ISO/IEC 18004): traducción fiel de `app/Services/QrEncoder.php` (la web no se modifica).
///
/// Mismo alcance que la web: modo byte (UTF-8), nivel de corrección M, versiones 1 a 6 (hasta 106 bytes), versión
/// mínima y máscara de menor penalización. Al ser el mismo algoritmo, la matriz es idéntica a la de la etiqueta web
/// (lo comprueba test/printing_test.dart contra matrices generadas por el PHP).
abstract final class QrEncoder {
  /// Versión → [tamaño, ECC por bloque, bloques, centros de alineación]. Nivel M.
  static const Map<int, (int, int, int, List<int>)> _versions = {
    1: (21, 10, 1, []),
    2: (25, 16, 1, [6, 18]),
    3: (29, 26, 1, [6, 22]),
    4: (33, 18, 2, [6, 26]),
    5: (37, 24, 2, [6, 30]),
    6: (41, 16, 4, [6, 34]),
  };
  static const Map<int, int> _total = {1: 26, 2: 44, 3: 70, 4: 100, 5: 134, 6: 172};

  /// Zona de silencio de la norma (módulos por lado).
  static const int quietZone = 4;

  /// Matriz de módulos (true = oscuro) del texto. Lanza [ArgumentError] si excede la versión 6.
  static List<List<bool>> matrix(String text) => _Builder().encode(text);
}

class _Builder {
  int _size = 0;
  late List<List<bool>> _modules;
  late List<List<bool>> _isFunction;

  List<List<bool>> encode(String text) {
    final bytes = utf8.encode(text);
    final len = bytes.length;
    int? version;
    for (final MapEntry(key: v, value: (_, ecc, blocks, _)) in QrEncoder._versions.entries) {
      final dataCw = QrEncoder._total[v]! - ecc * blocks;
      if (4 + 8 + 8 * len <= dataCw * 8) {
        version = v;
        break;
      }
    }
    if (version == null) {
      throw ArgumentError('Texto demasiado largo para el QR (máximo 106 bytes).');
    }
    final (size, ecc, blocks, align) = QrEncoder._versions[version]!;
    final dataCw = QrEncoder._total[version]! - ecc * blocks;

    // Flujo de bits: modo byte (0100), longitud (8 bits en v1-9), datos, terminador, relleno
    final bits = <int>[];
    void put(int val, int n) {
      for (var i = n - 1; i >= 0; i--) {
        bits.add((val >> i) & 1);
      }
    }

    put(4, 4);
    put(len, 8);
    for (final b in bytes) {
      put(b, 8);
    }
    final cap = dataCw * 8;
    final term = cap - bits.length < 4 ? cap - bits.length : 4;
    put(0, term);
    while (bits.length % 8 != 0) {
      bits.add(0);
    }
    for (var pad = 0xEC; bits.length < cap; pad ^= 0xEC ^ 0x11) {
      put(pad, 8);
    }
    final data = <int>[];
    for (var i = 0; i < bits.length; i += 8) {
      var v = 0;
      for (var k = 0; k < 8; k++) {
        v = (v << 1) | bits[i + k];
      }
      data.add(v);
    }

    // Bloques con ECC Reed-Solomon e intercalado
    final per = dataCw ~/ blocks;
    final divisor = _rsDivisor(ecc);
    final dataBlocks = <List<int>>[];
    final eccBlocks = <List<int>>[];
    for (var b = 0; b < blocks; b++) {
      final chunk = data.sublist(b * per, b * per + per);
      dataBlocks.add(chunk);
      eccBlocks.add(_rsRemainder(chunk, divisor));
    }
    final finalCw = <int>[];
    for (var i = 0; i < per; i++) {
      for (final blk in dataBlocks) {
        finalCw.add(blk[i]);
      }
    }
    for (var i = 0; i < ecc; i++) {
      for (final blk in eccBlocks) {
        finalCw.add(blk[i]);
      }
    }

    // Patrones de función
    _size = size;
    _modules = List.generate(size, (_) => List.filled(size, false));
    _isFunction = List.generate(size, (_) => List.filled(size, false));
    for (var i = 0; i < size; i++) {
      _setFunction(6, i, i % 2 == 0);
      _setFunction(i, 6, i % 2 == 0);
    }
    _finder(3, 3);
    _finder(size - 4, 3);
    _finder(3, size - 4);
    final last = align.length - 1;
    for (var i = 0; i < align.length; i++) {
      for (var j = 0; j < align.length; j++) {
        if ((i == 0 && j == 0) || (i == 0 && j == last) || (i == last && j == 0)) {
          continue;
        }
        _alignment(align[i], align[j]);
      }
    }
    _formatBits(0);

    // Ubicación de los datos en zigzag
    var idx = 0;
    final total = finalCw.length * 8;
    for (var right = size - 1; right >= 1; right -= 2) {
      if (right == 6) {
        right = 5;
      }
      for (var vert = 0; vert < size; vert++) {
        for (var j = 0; j < 2; j++) {
          final x = right - j;
          final upward = ((right + 1) & 2) == 0;
          final y = upward ? size - 1 - vert : vert;
          if (!_isFunction[y][x] && idx < total) {
            _modules[y][x] = ((finalCw[idx >> 3] >> (7 - (idx & 7))) & 1) == 1;
            idx++;
          }
        }
      }
    }

    // Máscara con menor penalización
    var best = 0;
    var bestPenalty = 1 << 62;
    for (var mask = 0; mask < 8; mask++) {
      _applyMask(mask);
      _formatBits(mask);
      final p = _penalty();
      if (p < bestPenalty) {
        best = mask;
        bestPenalty = p;
      }
      _applyMask(mask);
    }
    _applyMask(best);
    _formatBits(best);
    return _modules;
  }

  void _setFunction(int x, int y, bool dark) {
    _modules[y][x] = dark;
    _isFunction[y][x] = true;
  }

  void _finder(int cx, int cy) {
    for (var dy = -4; dy <= 4; dy++) {
      for (var dx = -4; dx <= 4; dx++) {
        final x = cx + dx;
        final y = cy + dy;
        if (x >= 0 && x < _size && y >= 0 && y < _size) {
          final dist = dx.abs() > dy.abs() ? dx.abs() : dy.abs();
          _setFunction(x, y, dist != 2 && dist != 4);
        }
      }
    }
  }

  void _alignment(int cx, int cy) {
    for (var dy = -2; dy <= 2; dy++) {
      for (var dx = -2; dx <= 2; dx++) {
        final dist = dx.abs() > dy.abs() ? dx.abs() : dy.abs();
        _setFunction(cx + dx, cy + dy, dist != 1);
      }
    }
  }

  /// Bits de formato: nivel M (00) + máscara, BCH(15,5) y máscara 0x5412.
  void _formatBits(int mask) {
    final data = mask;
    var rem = data;
    for (var i = 0; i < 10; i++) {
      rem = (rem << 1) ^ ((rem >> 9) * 0x537);
    }
    final bits = ((data << 10) | rem) ^ 0x5412;
    bool bit(int i) => ((bits >> i) & 1) == 1;
    for (var i = 0; i <= 5; i++) {
      _setFunction(8, i, bit(i));
    }
    _setFunction(8, 7, bit(6));
    _setFunction(8, 8, bit(7));
    _setFunction(7, 8, bit(8));
    for (var i = 9; i < 15; i++) {
      _setFunction(14 - i, 8, bit(i));
    }
    for (var i = 0; i < 8; i++) {
      _setFunction(_size - 1 - i, 8, bit(i));
    }
    for (var i = 8; i < 15; i++) {
      _setFunction(8, _size - 15 + i, bit(i));
    }
    _setFunction(8, _size - 8, true);
  }

  void _applyMask(int mask) {
    for (var y = 0; y < _size; y++) {
      for (var x = 0; x < _size; x++) {
        if (_isFunction[y][x]) {
          continue;
        }
        final invert = switch (mask) {
          0 => (x + y) % 2 == 0,
          1 => y % 2 == 0,
          2 => x % 3 == 0,
          3 => (x + y) % 3 == 0,
          4 => (x ~/ 3 + y ~/ 2) % 2 == 0,
          5 => (x * y) % 2 + (x * y) % 3 == 0,
          6 => ((x * y) % 2 + (x * y) % 3) % 2 == 0,
          _ => (((x + y) % 2) + (x * y) % 3) % 2 == 0,
        };
        if (invert) {
          _modules[y][x] = !_modules[y][x];
        }
      }
    }
  }

  int _penalty() {
    final n = _size;
    final m = _modules;
    var p = 0;
    final lines = <List<bool>>[];
    for (var i = 0; i < n; i++) {
      lines.add(m[i]);
      lines.add([for (var y = 0; y < n; y++) m[y][i]]);
    }
    for (final line in lines) {
      var run = 1;
      for (var k = 1; k <= n; k++) {
        if (k < n && line[k] == line[k - 1]) {
          run++;
        } else {
          if (run >= 5) {
            p += 3 + (run - 5);
          }
          run = 1;
        }
      }
      final s = '0000${line.map((v) => v ? '1' : '0').join()}0000';
      p += 40 * (_count(s, '10111010000') + _count(s, '00001011101'));
    }
    for (var y = 0; y < n - 1; y++) {
      for (var x = 0; x < n - 1; x++) {
        final c = m[y][x];
        if (c == m[y][x + 1] && c == m[y + 1][x] && c == m[y + 1][x + 1]) {
          p += 3;
        }
      }
    }
    var dark = 0;
    for (final row in m) {
      dark += row.where((v) => v).length;
    }
    p += 10 * ((dark * 20 - n * n * 10).abs() ~/ (n * n));
    return p;
  }

  /// Ocurrencias sin solapamiento, como `substr_count` de PHP.
  static int _count(String s, String needle) {
    var count = 0;
    var from = 0;
    while (true) {
      final i = s.indexOf(needle, from);
      if (i < 0) {
        return count;
      }
      count++;
      from = i + needle.length;
    }
  }

  static List<int> _rsDivisor(int degree) {
    final result = List.filled(degree, 0);
    result[degree - 1] = 1;
    var root = 1;
    for (var i = 0; i < degree; i++) {
      for (var j = 0; j < degree; j++) {
        result[j] = _gfMul(result[j], root);
        if (j + 1 < degree) {
          result[j] ^= result[j + 1];
        }
      }
      root = _gfMul(root, 0x02);
    }
    return result;
  }

  static List<int> _rsRemainder(List<int> data, List<int> divisor) {
    final result = List.filled(divisor.length, 0, growable: true);
    for (final b in data) {
      final factor = b ^ result.removeAt(0);
      result.add(0);
      for (var i = 0; i < divisor.length; i++) {
        result[i] ^= _gfMul(divisor[i], factor);
      }
    }
    return result;
  }

  static int _gfMul(int x, int y) {
    var z = 0;
    for (var i = 7; i >= 0; i--) {
      z = (z << 1) ^ ((z >> 7) * 0x11D);
      z ^= ((y >> i) & 1) * x;
    }
    return z & 0xFF;
  }
}
