export const MITRA_TABS = [
  { to: '/mitra', label: 'Beranda', end: true },
  { to: '/mitra/daftar', label: 'Daftar' },
  { to: '/mitra/peserta', label: 'Peserta saya' },
  { to: '/mitra/checkout', label: 'Beli' },
  { to: '/mitra/akun', label: 'Akun' },
]

export function isMitraRoute(pathname) {
  return pathname === '/mitra' || pathname.startsWith('/mitra/')
}

export function mitraActiveTab(pathname) {
  if (pathname === '/mitra' || pathname === '/mitra/') return '/mitra'
  if (pathname.startsWith('/mitra/daftar')) return '/mitra/daftar'
  if (pathname.startsWith('/mitra/peserta')) return '/mitra/peserta'
  if (pathname.startsWith('/mitra/checkout') || pathname.startsWith('/mitra/pesanan/')) return '/mitra/checkout'
  if (pathname.startsWith('/mitra/akun')) return '/mitra/akun'
  return null
}

export function shouldResumeMitra({ audience, isApp, pathname, search = '' }) {
  return audience === 'mitra' && isApp && pathname === '/' && search === ''
}
