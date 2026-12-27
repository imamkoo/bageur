export type VoucherOrderLine = {
  price_category_slug: string
  name: string
  quantity: number
  unit_price: number
  cashback_per_voucher: number
  subtotal: number
}

export type VoucherOrderComputation = {
  items: VoucherOrderLine[]
  quantity: number
  gross: number
  discount: number
  total: number
  error: string | null
}

export type VoucherOrderType = {
  slug: string
  name: string
  price: number
}

export type VoucherOrderSettings = {
  min_voucher_qty: number
  cashback_per_voucher: number
  min_cashback_qty: number
}

export function computeVoucherOrder(
  types: VoucherOrderType[],
  quantities: Record<string, string>,
  settings: VoucherOrderSettings,
): VoucherOrderComputation
