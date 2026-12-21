/**
 * Klasifikasi error pelacakan pendaftaran.
 *
 * Popup "pendaftaran tidak ditemukan" hanya boleh muncul saat server benar
 * benar menjawab 404 untuk kode yang dicek, bukan untuk gangguan jaringan
 * atau error server biasa.
 */
export function isNotFoundError(error) {
  return Boolean(error) && error.name === 'ApiError' && error.status === 404;
}
