/** Jendela bayar bawaan: 60 menit sejak pendaftaran (sama dengan backend). */
export const PAYMENT_WINDOW_MINUTES = 60;

/** Ambang "segera berakhir": 5 menit terakhir sebelum tenggat. */
export const URGENT_THRESHOLD_MS = 5 * 60 * 1000;

/**
 * Parse datetime dari API menjadi timestamp (ms).
 *
 * Laravel mengirim "Y-m-d H:i:s" dalam UTC tanpa penanda zona. `new Date()`
 * akan membacanya sebagai waktu lokal, sehingga hitungan mundur bergeser
 * sebesar offset zona (mis. 7 jam di WIB). String tanpa zona diperlakukan UTC.
 */
export function parseServerDate(value) {
  if (!value) {
    return NaN;
  }

  const text = String(value).trim();
  if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/.test(text)) {
    return Date.parse(`${text.replace(' ', 'T')}Z`);
  }

  return Date.parse(text);
}

/**
 * Sisa waktu (ms) menuju tenggat, dijepit di 0.
 * Mengembalikan null bila tenggat tidak ada / tidak valid.
 */
export function remainingMs(expiresAt, now = Date.now()) {
  const target = parseServerDate(expiresAt);
  if (Number.isNaN(target)) {
    return null;
  }

  return Math.max(0, target - now);
}

/**
 * Tenggat pembayaran efektif (ISO) untuk satu pendaftaran.
 *
 * Tenggat eksplisit (`payment_expires_at`) selalu menang. Bila kosong
 * (pendaftaran lama sebelum tenggat disimpan), pakai `created_at` + jendela
 * bayar - aturan yang sama dengan `Registration::paymentDeadline()` di backend.
 */
export function resolveDeadline(expiresAt, createdAt, windowMinutes = PAYMENT_WINDOW_MINUTES) {
  const explicit = parseServerDate(expiresAt);
  if (!Number.isNaN(explicit)) {
    return new Date(explicit).toISOString();
  }

  const created = parseServerDate(createdAt);
  if (Number.isNaN(created)) {
    return null;
  }

  return new Date(created + windowMinutes * 60_000).toISOString();
}

/** Format mm:ss, atau h:mm:ss bila lebih dari satu jam. Detik dibulatkan ke atas. */
export function formatCountdown(ms) {
  const totalSeconds = Math.max(0, Math.ceil(ms / 1000));
  const hours = Math.floor(totalSeconds / 3600);
  const minutes = Math.floor((totalSeconds % 3600) / 60);
  const seconds = totalSeconds % 60;
  const mm = String(minutes).padStart(2, '0');
  const ss = String(seconds).padStart(2, '0');

  return hours > 0 ? `${hours}:${mm}:${ss}` : `${mm}:${ss}`;
}

/** Tone tampilan: none (tanpa tenggat), normal, urgent (<= 5 menit), expired. */
export function countdownTone(ms) {
  if (ms === null) {
    return 'none';
  }
  if (ms <= 0) {
    return 'expired';
  }
  if (ms <= URGENT_THRESHOLD_MS) {
    return 'urgent';
  }

  return 'normal';
}
