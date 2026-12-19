import type { Batch } from '../types/batch'

export const GLOBAL_BATCH_LOCATION_LABEL = 'Sumedang'

const ROMAN_NUMERALS: Array<[number, string]> = [
  [1000, 'M'],
  [900, 'CM'],
  [500, 'D'],
  [400, 'CD'],
  [100, 'C'],
  [90, 'XC'],
  [50, 'L'],
  [40, 'XL'],
  [10, 'X'],
  [9, 'IX'],
  [5, 'V'],
  [4, 'IV'],
  [1, 'I'],
]

const MAX_ROMAN = 3999

export function toRoman(value: number | string): string {
  const digits = String(value).replace(/\D/g, '')
  let number = Number(digits)

  if (!Number.isFinite(number) || number <= 0 || number > MAX_ROMAN) {
    return ''
  }

  let result = ''

  for (const [amount, symbol] of ROMAN_NUMERALS) {
    while (number >= amount) {
      result += symbol
      number -= amount
    }
  }

  return result
}

export function getBatchLocationLabel(batch: Pick<Batch, 'isGlobal' | 'districtName'>): string {
  return batch.isGlobal ? GLOBAL_BATCH_LOCATION_LABEL : batch.districtName
}

export function getBatchBadgeLabel(batch: Pick<Batch, 'edition' | 'batchNumber' | 'name'>): string {
  if (batch.edition === 'vip') {
    const suffix = batch.name.startsWith('Mushaf VIP ') ? batch.name.slice('Mushaf VIP '.length).trim() : ''

    return suffix ? `VIP ${suffix}` : 'VIP'
  }

  const wave = toRoman(batch.batchNumber)

  return wave ? `Gelombang ${wave}` : `Gelombang ${batch.batchNumber}`
}
