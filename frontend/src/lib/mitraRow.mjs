import { normalizeVoucherCode } from './voucher.mjs'

export function applyRowChange(row, field, value) {
  if (field === 'voucher_code') {
    return { ...row, voucher_code: normalizeVoucherCode(value) }
  }

  if (field === 'nik') {
    return { ...row, nik: String(value).replace(/\D/g, '').slice(0, 16) }
  }

  return { ...row, [field]: value }
}
