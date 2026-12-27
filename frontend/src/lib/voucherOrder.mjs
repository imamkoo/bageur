/**
 * Hitung rincian pesanan voucher Mitra dari jumlah per jenis.
 * Murni tanpa efek samping agar bisa diuji dengan node:test.
 *
 * @param {{ slug: string, name: string, price: number }[]} types
 * @param {Record<string, string>} quantities
 * @param {{ min_voucher_qty: number, cashback_per_voucher: number, min_cashback_qty: number }} settings
 */
export function computeVoucherOrder(types, quantities, settings) {
  const items = []
  let error = null

  for (const type of types) {
    const parsed = Math.trunc(Number(quantities[type.slug] ?? 0))
    const quantity = Number.isFinite(parsed) ? parsed : 0

    if (quantity <= 0) continue

    if (quantity < settings.min_voucher_qty && error === null) {
      error = `Minimal ${settings.min_voucher_qty} voucher untuk jenis ${type.name}.`
    }

    const cashback =
      quantity >= settings.min_cashback_qty
        ? Math.min(settings.cashback_per_voucher, Math.max(0, type.price - 1))
        : 0

    items.push({
      price_category_slug: type.slug,
      name: type.name,
      quantity,
      unit_price: type.price,
      cashback_per_voucher: cashback,
      subtotal: quantity * (type.price - cashback),
    })
  }

  if (items.length === 0) {
    error = error ?? 'Pilih minimal satu jenis voucher.'
  }

  const quantity = items.reduce((sum, item) => sum + item.quantity, 0)

  if (quantity > 10000) {
    error = error ?? 'Maksimal 10.000 voucher per pesanan.'
  }

  const gross = items.reduce((sum, item) => sum + item.quantity * item.unit_price, 0)
  const discount = items.reduce((sum, item) => sum + item.quantity * item.cashback_per_voucher, 0)

  return { items, quantity, gross, discount, total: gross - discount, error }
}
