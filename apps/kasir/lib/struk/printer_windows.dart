import 'dart:ffi';
import 'dart:io';
import 'dart:typed_data';

import 'package:ffi/ffi.dart';

/// Kirim byte mentah (ESC/POS) ke printer yang terpasang di Windows lewat spooler (datatype RAW).
/// Hanya bisa dijalankan di Windows; di platform lain melempar [UnsupportedError].
/// Belum bisa diuji otomatis: diuji dengan printer sungguhan di langkah 15 (lihat docs).
class PrinterWindows {
  const PrinterWindows();

  static final DynamicLibrary _lib = DynamicLibrary.open('winspool.drv');

  static final _openPrinter = _lib.lookupFunction<Int32 Function(Pointer<Utf16>, Pointer<IntPtr>, Pointer<Void>), int Function(Pointer<Utf16>, Pointer<IntPtr>, Pointer<Void>)>('OpenPrinterW');
  static final _closePrinter = _lib.lookupFunction<Int32 Function(IntPtr), int Function(int)>('ClosePrinter');
  static final _startDoc = _lib.lookupFunction<Uint32 Function(IntPtr, Uint32, Pointer<Void>), int Function(int, int, Pointer<Void>)>('StartDocPrinterW');
  static final _endDoc = _lib.lookupFunction<Int32 Function(IntPtr), int Function(int)>('EndDocPrinter');
  static final _startPage = _lib.lookupFunction<Int32 Function(IntPtr), int Function(int)>('StartPagePrinter');
  static final _endPage = _lib.lookupFunction<Int32 Function(IntPtr), int Function(int)>('EndPagePrinter');
  static final _write = _lib.lookupFunction<Int32 Function(IntPtr, Pointer<Uint8>, Uint32, Pointer<Uint32>), int Function(int, Pointer<Uint8>, int, Pointer<Uint32>)>('WritePrinter');
  static final _enum = _lib.lookupFunction<Int32 Function(Uint32, Pointer<Utf16>, Uint32, Pointer<Uint8>, Uint32, Pointer<Uint32>, Pointer<Uint32>), int Function(int, Pointer<Utf16>, int, Pointer<Uint8>, int, Pointer<Uint32>, Pointer<Uint32>)>('EnumPrintersW');
  static final _getDefault = DynamicLibrary.open('winspool.drv').lookupFunction<Int32 Function(Pointer<Utf16>, Pointer<Uint32>), int Function(Pointer<Utf16>, Pointer<Uint32>)>('GetDefaultPrinterW');

  static void _pastikanWindows() {
    if (!Platform.isWindows) throw UnsupportedError('Mencetak ke printer hanya tersedia di Windows.');
  }

  /// Nama printer yang terpasang (PRINTER_ENUM_LOCAL | CONNECTIONS, level 4).
  List<String> daftar() {
    _pastikanWindows();
    return using((a) {
      final butuh = a<Uint32>();
      final jumlah = a<Uint32>();
      const flag = 0x2 | 0x4; // PRINTER_ENUM_LOCAL | PRINTER_ENUM_CONNECTIONS
      _enum(flag, nullptr, 4, nullptr, 0, butuh, jumlah);
      if (butuh.value == 0) return <String>[];
      final buf = a<Uint8>(butuh.value);
      if (_enum(flag, nullptr, 4, buf, butuh.value, butuh, jumlah) == 0) return <String>[];
      // PRINTER_INFO_4W: LPWSTR pPrinterName, LPWSTR pServerName, DWORD Attributes (+padding) = 24 byte di x64
      const ukuran = 24;
      return [
        for (var i = 0; i < jumlah.value; i++) Pointer<Pointer<Utf16>>.fromAddress(buf.address + i * ukuran).value.toDartString(),
      ];
    });
  }

  String? bawaan() {
    _pastikanWindows();
    return using((a) {
      final n = a<Uint32>()..value = 0;
      _getDefault(nullptr, n);
      if (n.value == 0) return null;
      final buf = a<Uint16>(n.value).cast<Utf16>();
      return _getDefault(buf, n) == 0 ? null : buf.toDartString();
    });
  }

  /// Kirim [data] sebagai satu dokumen RAW. Melempar [Exception] dengan pesan Indonesia bila gagal.
  void kirim(String printer, List<int> data) {
    _pastikanWindows();
    using((a) {
      final h = a<IntPtr>();
      if (_openPrinter(printer.toNativeUtf16(allocator: a), h, nullptr) == 0) throw Exception('Printer "$printer" tidak ditemukan atau tidak bisa dibuka.');
      final handle = h.value;
      try {
        // DOC_INFO_1W: pDocName, pOutputFile, pDatatype (3 pointer)
        final info = a<IntPtr>(3);
        info[0] = 'Struk Tani 99'.toNativeUtf16(allocator: a).address;
        info[1] = 0;
        info[2] = 'RAW'.toNativeUtf16(allocator: a).address;
        if (_startDoc(handle, 1, info.cast()) == 0) throw Exception('Printer menolak dokumen. Periksa apakah printer menyala dan tidak offline.');
        try {
          _startPage(handle);
          final buf = a<Uint8>(data.length)..asTypedList(data.length).setAll(0, Uint8List.fromList(data));
          final tertulis = a<Uint32>();
          if (_write(handle, buf, data.length, tertulis) == 0 || tertulis.value != data.length) {
            throw Exception('Data tidak terkirim penuh ke printer.');
          }
          _endPage(handle);
        } finally {
          _endDoc(handle);
        }
      } finally {
        _closePrinter(handle);
      }
    });
  }
}
