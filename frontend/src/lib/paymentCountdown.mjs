/** Ambang "segera berakhir": 5 menit terakhir sebelum tenggat. */
export const URGENT_THRESHOLD_MS = 5 * 60 * 1000;

/**
 * Sisa waktu (ms) menuju tenggat, dijepit di 0.
 * Mengembalikan null bila tenggat tidak ada / tidak valid.
 */
export function remainingMs(expiresAt, now = Date.now()) {
  if (!expiresAt) {
    return null;
  }

  const target = new Date(expiresAt).getTime();
  if (Number.isNaN(target)) {
    return null;
  }

  return Math.max(0, target - now);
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
