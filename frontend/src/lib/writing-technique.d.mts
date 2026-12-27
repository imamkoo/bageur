export declare const DEFAULT_WRITING_TECHNIQUE_VIDEO: '/videos/teknik-penulisan.mp4'

export declare const DEFAULT_WRITING_TECHNIQUE_IMAGE: '/images/panduan/teknik-penulisan.svg'

export declare function resolveWritingTechniqueImage(
  item: { image_url?: string | null } | null | undefined,
): string

export declare function resolveWritingTechniqueVideo(
  item: { url?: string | null, video_url?: string | null } | null | undefined,
): string | null
