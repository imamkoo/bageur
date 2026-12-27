export declare const TAHAPAN_VIDEO_Hp: '(max-width: 639px)'

export declare function defaultTahapanVideo(
  slug: 'pendaftaran' | 'jadi-mitra' | 'kelola-voucher',
  isPhone: boolean,
): string

export declare function resolveTahapanVideo(
  item: { video_browser_url?: string | null, video_hp_url?: string | null } | null | undefined,
  slug: 'pendaftaran' | 'jadi-mitra' | 'kelola-voucher',
  isPhone: boolean,
): string
