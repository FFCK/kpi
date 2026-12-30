/**
 * Pure helpers of the editorial section (DOC/specs/PAGE_CMS.md). No Nuxt import: unit-tested with Vitest.
 */

import type { CmsMedia } from '../types/cms'
import { allowsProfile, isAllowed } from './permissions'

export const EDITOR_CAPABILITY = 'editor'

export const CONTENT_STATUSES = ['draft', 'published', 'archived'] as const
export type ContentStatus = typeof CONTENT_STATUSES[number]
export type DisplayStatus = ContentStatus | 'scheduled'

/** Slugs that are routes of the public site: a page cannot use them (FEATURE_CMS.md § 6). Same list as api2. */
export const RESERVED_PAGE_SLUGS = [
  'news', 'competitions', 'calendar', 'events', 'groups', 'history', 'teams', 'clubs', 'search', 'forms',
  'media', 'img', 'api', 'api2', 'admin', 'admin2', 'en', 'fr', 'healthz', 'robots.txt', 'sitemap.xml',
  'rss.xml', 'games', '_nuxt', '_payload.json', '_internal',
] as const

const SLUG_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/
export const SLUG_MAX_LENGTH = 150
const FIELD_KEY_MAX_LENGTH = 36

/** Editorial screens: the Editor capability or profile 1–2 (ADM-CMS-01). */
export function canEditContent(profile: number, capabilities: readonly string[] | undefined): boolean {
  return isAllowed('cms.view', { profile, mainProfile: profile, capabilities })
}

/** Deletion and the Editor capability: profile 1–2 only (ADM-CMS-01, ADM-CMS-05). */
export function canAdministerContent(profile: number): boolean {
  return allowsProfile('cms.delete', profile)
}

/** Lower-case ASCII slug from a title (same rule as api2 CmsRules::slugify). */
export function slugify(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/[œŒ]/g, 'oe')
    .replace(/[æÆ]/g, 'ae')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, SLUG_MAX_LENGTH)
}

export function isValidSlug(slug: string): boolean {
  return slug.length <= SLUG_MAX_LENGTH && SLUG_PATTERN.test(slug)
}

export function isReservedPageSlug(slug: string): boolean {
  return (RESERVED_PAGE_SLUGS as readonly string[]).includes(slug)
}

/** Badge colour of a content status. */
export function statusColor(status: DisplayStatus): 'neutral' | 'success' | 'info' | 'warning' {
  return ({ draft: 'neutral', published: 'success', scheduled: 'info', archived: 'warning' } as const)[status]
}

/** Levels of the editorial menu: entry, sub-entry, sub-sub-entry (PAGE_CMS.md § 5, api2 CmsRules::MENU_MAX_DEPTH). */
export const MENU_MAX_DEPTH = 3

/** An entry at this depth (1 = top level) can receive sub-entries. */
export function canHaveMenuChildren(depth: number): boolean {
  return depth < MENU_MAX_DEPTH
}

/** Copy of a list with one item moved up (-1) or down (+1); unchanged at the ends. */
export function moveItem<T>(items: readonly T[], index: number, delta: -1 | 1): T[] {
  const target = index + delta
  if (index < 0 || index >= items.length || target < 0 || target >= items.length) {
    return [...items]
  }
  const moved = [...items]
  const [item] = moved.splice(index, 1)
  moved.splice(target, 0, item as T)
  return moved
}

/** « 1,2 Mo » style file size. */
export function formatBytes(bytes: number, locale: string): string {
  const units = locale.startsWith('fr') ? ['o', 'Ko', 'Mo', 'Go'] : ['B', 'KB', 'MB', 'GB']
  let value = bytes
  let unit = 0
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024
    unit++
  }
  const digits = unit === 0 ? 0 : 1
  return `${new Intl.NumberFormat(locale, { maximumFractionDigits: digits }).format(value)} ${units[unit]}`
}

/** Unique form field key (`[a-z0-9_]`) derived from its label. */
export function fieldKeyFromLabel(label: string, existingKeys: readonly string[]): string {
  const base = slugify(label).replace(/-/g, '_').slice(0, FIELD_KEY_MAX_LENGTH) || 'field'
  let key = base
  for (let suffix = 2; existingKeys.includes(key); suffix++) {
    key = `${base}_${suffix}`
  }
  return key
}

/** Preview address on the public site: the content with its signed token (ADM-CMS-04). */
export function previewUrl(publicSiteUrl: string, path: string, token?: string): string {
  const url = `${publicSiteUrl.replace(/\/$/, '')}${path}`
  return token ? `${url}?preview=${encodeURIComponent(token)}` : url
}

/** Absolute address of a media URL of api2 (`/media/content/…`, served by the legacy host). */
export function mediaSrc(url: string, legacyBaseUrl: string): string {
  return url.startsWith('/') ? `${legacyBaseUrl.replace(/\/$/, '')}${url}` : url
}

/** Body images shown by the editor: `/media/…` paths are served by the legacy host, not by app4 (display only). */
export function absolutizeBodyMedia(html: string, legacyBaseUrl: string): string {
  return html.replace(/(<img\b[^>]*?\ssrc=")(\/media\/)/g, `$1${legacyBaseUrl.replace(/\/$/, '')}$2`)
}

/** Reverse of {@link absolutizeBodyMedia}: the stored body keeps the host-independent `/media/…` paths. */
export function relativizeBodyMedia(html: string, legacyBaseUrl: string): string {
  const base = legacyBaseUrl.replace(/\/$/, '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
  return html.replace(new RegExp(`(<img\\b[^>]*?\\ssrc=")${base}(/media/)`, 'g'), '$1$2')
}

/** SQL date-time (`YYYY-MM-DD HH:MM:SS`) → readable date and time in the given locale, '' when empty. */
export function formatSqlDateTime(sql: string | null | undefined, locale: string): string {
  if (!sql) return ''
  const date = new Date(sql.replace(' ', 'T'))
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString(locale, { dateStyle: 'long', timeStyle: 'short' })
}

/** SQL date-time (`YYYY-MM-DD HH:MM:SS`) → value of an `<input type="datetime-local">`. */
export function toDateTimeLocal(sql: string | null | undefined): string {
  return sql ? sql.replace(' ', 'T').slice(0, 16) : ''
}

/** `<input type="datetime-local">` value → SQL date-time, or null when empty. */
export function fromDateTimeLocal(value: string): string | null {
  return value ? `${value.replace('T', ' ')}:00`.slice(0, 19) : null
}

/** Field errors returned by api2 (`{ error: 'validation_failed', errors: { field: code } }`), or {}. */
export function validationErrors(error: unknown): Record<string, string> {
  const body = error as { error?: string, errors?: Record<string, string> } | null
  return body?.error === 'validation_failed' && body.errors ? body.errors : {}
}

/** Browser storage key of the local draft of a content being edited. */
/** Value shared by every item, or undefined when they differ or there is none (media bulk edit, ADM-CMS-24). */
export function commonValue<T, K extends keyof T>(items: readonly T[], key: K): T[K] | undefined {
  const first = items[0]
  return first !== undefined && items.every(item => item[key] === first[key]) ? first[key] : undefined
}

export function draftStorageKey(kind: 'article' | 'page', id: number | 'new'): string {
  return `kpi-cms-draft-${kind}-${id}`
}

/** Widths offered for an image of a body (px, written in the `width` attribute that the api2 filter keeps, ADM-CMS-10). */
export const IMAGE_WIDTHS = [100, 150, 200, 300, 450, 600] as const

const EXTERNAL_LINK = /^https?:\/\//i
const MEDIA_LINK = /^\/media\//
const IMAGE_FILE = /\.(?:jpe?g|png|webp|gif|avif)(?:[?#]|$)/i

/** Family of a document, which gives the colour of its icon (ADM-CMS-32). */
export type DocumentFamily = 'pdf' | 'text' | 'sheet' | 'slides'

/** Document types of the media library (ADM-CMS-30): extension → family. */
export const DOCUMENT_EXTENSIONS: Readonly<Record<string, DocumentFamily>> = {
  pdf: 'pdf',
  doc: 'text', docx: 'text', odt: 'text',
  xls: 'sheet', xlsx: 'sheet', ods: 'sheet', csv: 'sheet',
  ppt: 'slides', pptx: 'slides', odp: 'slides',
}

/** `accept` of the file choosers of the media library: images and documents. */
export const MEDIA_ACCEPT = ['image/jpeg', 'image/png', 'image/webp', ...Object.keys(DOCUMENT_EXTENSIONS).map(extension => `.${extension}`)].join(',')

/** Type of a document from its name or address (`?…` and `#…` ignored), or null for anything else. */
export function documentType(nameOrHref: string): { extension: string, family: DocumentFamily } | null {
  const extension = /\.([a-z0-9]+)(?:[?#]|$)/i.exec(nameOrHref.trim())?.[1]?.toLowerCase()
  const family = extension ? DOCUMENT_EXTENSIONS[extension] : undefined
  return extension && family ? { extension, family } : null
}

/** Whether the address is a file of the media library that is not an image (ADM-CMS-31). */
export function isMediaDocument(href: string): boolean {
  const url = href.trim()
  return MEDIA_LINK.test(url) && !IMAGE_FILE.test(url)
}

/** Last segment of an address, decoded, without its query or anchor. */
export function fileNameOf(href: string): string {
  const name = href.split(/[?#]/)[0]?.split('/').pop() ?? ''
  try {
    return decodeURIComponent(name)
  } catch {
    return name
  }
}

/**
 * The link pointed at a media of the library (ADM-CMS-31): its address without version, a new tab, and the name of
 * the file as text when the link had none or bore the name of the former file.
 */
export function linkToMedia(draft: LinkDraft, media: Pick<CmsMedia, 'url' | 'name'>): LinkDraft {
  const text = draft.text.trim()
  const named = text === '' || (draft.href !== '' && text === fileNameOf(draft.href))
  return { text: named ? media.name : draft.text, href: media.url.split('?')[0] ?? media.url, newTab: true }
}

/** A media keyword as api2 stores it (ADM-CMS-27): lowercase, single spaces. */
export function normalizeKeyword(value: string): string {
  return value.trim().replace(/\s+/g, ' ').toLowerCase()
}

/**
 * Whether a link opens in a new tab by default (ADM-CMS-17): an external address or a document (a PDF, or a file
 * of the media library that is not an image); a page of the site, an anchor, `mailto:` and `tel:` stay in the tab.
 */
export function opensInNewTab(href: string): boolean {
  const url = href.trim()
  return EXTERNAL_LINK.test(url) || documentType(url) !== null || isMediaDocument(url)
}

/** What the link form edits (ADM-CMS-17). */
export interface LinkDraft {
  text: string
  href: string
  newTab: boolean
}
