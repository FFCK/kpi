import { withQuery } from 'ufo'
import type { GalleryImage } from './content'
import { cmsLanguageQuery, creditLabel, mediaUrl, mediaVariant, type MediaView } from './news'

/** Public photo albums, api2 `GET /albums` and `GET /albums/{slug}` (PAGE_PHOTOS.md). */

export interface AlbumSummary {
  slug: string
  title: string
  count: number
  cover: MediaView
}

export interface AlbumPhoto extends MediaView {
  id: number
}

export interface Album {
  slug: string
  title: string
  media: AlbumPhoto[]
}

export const PHOTOS_PATH = '/photos'
/** Time each photo of the slideshow stays on screen (PHO-05). */
export const SLIDESHOW_INTERVAL_MS = 5000
/** Width asked for the full screen view and for the thumbnail strip of the viewer. */
const VIEWER_WIDTH = 1920
const STRIP_WIDTH = 320
/** A shorter or mostly vertical move is not a swipe. */
const SWIPE_MIN_PX = 40
const SLUG_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/

export function albumsApiPath(locale: string): string {
  return withQuery('/albums', cmsLanguageQuery(locale))
}

export function albumApiPath(slug: string, locale: string): string | null {
  return SLUG_PATTERN.test(slug) ? withQuery(`/albums/${slug}`, cmsLanguageQuery(locale)) : null
}

/** Site path of an album; with `photoId`, the viewer opens on that photo (PHO-06). */
export function albumPath(slug: string, photoId?: number): string {
  return withQuery(`${PHOTOS_PATH}/${slug}`, { photo: photoId })
}

/** Position of the `?photo=` photo in the album, `null` when absent or unknown. */
export function photoIndex(photos: readonly AlbumPhoto[], query: unknown): number | null {
  const index = photos.findIndex(photo => String(photo.id) === query)
  return index === -1 ? null : index
}

export function galleryOfAlbum(photos: readonly AlbumPhoto[], legacyBaseUrl: string): GalleryImage[] {
  return photos.map(photo => ({
    src: mediaUrl(mediaVariant(photo, VIEWER_WIDTH), legacyBaseUrl),
    thumbnail: mediaUrl(mediaVariant(photo, STRIP_WIDTH), legacyBaseUrl),
    alt: photo.alt,
    credit: creditLabel(photo.credit),
  }))
}

/** Step of a touch move: to the left shows the next image (1), to the right the previous one (-1). */
export function swipeStep(deltaX: number, deltaY: number): -1 | 0 | 1 {
  if (Math.abs(deltaX) < SWIPE_MIN_PX || Math.abs(deltaX) <= Math.abs(deltaY)) {
    return 0
  }
  return deltaX < 0 ? 1 : -1
}
