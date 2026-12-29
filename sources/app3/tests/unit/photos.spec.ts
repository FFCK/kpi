import { describe, expect, it } from 'vitest'
import { albumApiPath, albumPath, albumsApiPath, galleryOfAlbum, photoIndex, swipeStep, type AlbumPhoto } from '../../app/utils/photos'

const photo = (id: number): AlbumPhoto => ({
  id, url: `/media/content/2026/06/p${id}.jpg`, mime: 'image/jpeg', alt: `Photo ${id}`, credit: '', width: 2000, height: 1000,
  variants: [{ width: 320, url: `/media/content/2026/06/p${id}-320.webp` }, { width: 1920, url: `/media/content/2026/06/p${id}-1920.webp` }],
})

describe('photo albums (PAGE_PHOTOS.md)', () => {
  it('PHO-03 / PHO-04: api2 paths follow the language; a malformed slug asks nothing', () => {
    expect(albumsApiPath('fr')).toBe('/albums')
    expect(albumsApiPath('en')).toBe('/albums?lang=en')
    expect(albumApiPath('cdf-2026', 'en')).toBe('/albums/cdf-2026?lang=en')
    expect(albumApiPath('../x', 'fr')).toBeNull()
  })

  it('PHO-06 / PHO-07: an album path can open the viewer on a photo; an unknown id is ignored', () => {
    expect(albumPath('cdf')).toBe('/photos/cdf')
    expect(albumPath('cdf', 12)).toBe('/photos/cdf?photo=12')
    expect(photoIndex([photo(5), photo(12)], '12')).toBe(1)
    expect(photoIndex([photo(5)], '99')).toBeNull()
    expect(photoIndex([photo(5)], undefined)).toBeNull()
  })

  it('PHO-05: the viewer shows the large variant, the strip the small one, on the media host', () => {
    expect(galleryOfAlbum([photo(1)], 'https://legacy.example')).toEqual([{
      src: 'https://legacy.example/media/content/2026/06/p1-1920.webp',
      thumbnail: 'https://legacy.example/media/content/2026/06/p1-320.webp',
      alt: 'Photo 1',
      credit: '',
    }])
  })

  it('PHO-05: a horizontal swipe long enough moves by one image', () => {
    expect([swipeStep(-80, 5), swipeStep(80, 5), swipeStep(20, 0), swipeStep(60, 200)]).toEqual([1, -1, 0, 0])
  })
})
