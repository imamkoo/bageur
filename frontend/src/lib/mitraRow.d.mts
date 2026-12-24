export function applyRowChange<T extends Record<string, unknown>>(
  row: T,
  field: string,
  value: string,
): T
