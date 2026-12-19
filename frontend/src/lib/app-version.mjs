/**
 * Bandingkan dua versi semver "X.Y.Z".
 * Mengembalikan negatif bila a < b, 0 bila sama, positif bila a > b.
 */
export function compareVersions(a, b) {
  const parse = (value) => {
    const match = String(value ?? '').trim().match(/^(\d+)\.(\d+)\.(\d+)/)
    if (!match) return null
    return [Number(match[1]), Number(match[2]), Number(match[3])]
  }

  const left = parse(a)
  const right = parse(b)

  if (!left || !right) return 0

  for (let index = 0; index < 3; index += 1) {
    if (left[index] !== right[index]) return left[index] - right[index]
  }

  return 0
}

/**
 * True bila versi terbaru dari server lebih tinggi dari versi terpasang.
 */
export function isNewerVersion(latest, current) {
  return compareVersions(latest, current) > 0
}
