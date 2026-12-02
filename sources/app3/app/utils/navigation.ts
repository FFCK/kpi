/**
 * Main navigation: configuration and pure resolution rules (DOC/specs/public/SITE_NAVIGATION.md).
 * Delivering a page = setting `ready: true` on its entry; components never hard-code entries.
 */

export interface MenuLink {
  /** Stable identifier, also the i18n key suffix: `nav.<id>`. */
  id: string
  /** app3 route, without language prefix. */
  to?: string
  /** Equivalent page of the current (legacy) website, used until `ready`. */
  legacyPath?: string
  /** Link to the event-following application (app2). */
  app2?: true
  /** The app3 page is delivered. */
  ready: boolean
}

export interface MenuGroup {
  id: string
  children: MenuLink[]
}

export type MenuItem = MenuLink | MenuGroup

export const MEDALS_LINK_ID = 'medals'

export const MAIN_MENU: readonly MenuItem[] = [
  { id: 'home', to: '/', ready: true },
  { id: 'news', to: '/news', legacyPath: '/', ready: true },
  { id: 'calendar', to: '/calendar', legacyPath: '/kpcalendrier.php', ready: true },
  { id: 'events', to: '/events', ready: true },
  {
    id: 'competitions',
    children: [
      { id: 'competitions-list', to: '/competitions', legacyPath: '/kpclassements.php', ready: true },
      { id: 'history', to: '/history', legacyPath: '/kphistorique.php', ready: true },
      // Explanation of the match medals and timeline statistics (FEATURE_MATCH_MEDALS.md § 8): no legacy page.
      { id: MEDALS_LINK_ID, to: '/medals', ready: true },
    ],
  },
  // One « Clubs and teams » page: the map, the clubs and the teams (PAGE_CLUBS.md § 2.1).
  { id: 'teams-clubs', to: '/clubs', legacyPath: '/kpclubs.php', ready: true },
  { id: 'live', app2: true, ready: true },
]

export interface LinkContext {
  locale: string
  legacyBaseUrl: string
  app2BaseUrl: string
  /** Localises an app3 route (`/news` → `/en/news`), i.e. Nuxt i18n `localePath`. */
  localePath: (path: string) => string
}

/**
 * `label` replaces the translated `nav.<id>` for the entries written by the editors, `level` (1–3) is their depth in
 * the editorial menu (PAGE_CONTENT.md § 3).
 */
export type ResolvedLink =
  | { id: string, kind: 'internal', href: string, to: string, label?: string, level?: number, subLinks?: ResolvedLink[] }
  | { id: string, kind: 'legacy' | 'app2' | 'external', href: string, label?: string, level?: number, subLinks?: ResolvedLink[] }
  // Editorial entry without destination: a label that only opens its sub-entries.
  | { id: string, kind: 'label', label: string, level?: number, subLinks?: ResolvedLink[] }

export interface ResolvedGroup {
  id: string
  children: ResolvedLink[]
}

export type ResolvedMenuItem = ResolvedLink | ResolvedGroup

/** Narrows a configured or resolved menu item to a group. */
export function isMenuGroup<T extends object>(item: T): item is Extract<T, { children: unknown }> {
  return 'children' in item
}

/** The menu without the link `id`, at any level. */
export function withoutLink(menu: readonly MenuItem[], id: string): MenuItem[] {
  return menu.flatMap((item): MenuItem[] => {
    if (isMenuGroup(item)) {
      return [{ ...item, children: item.children.filter(link => link.id !== id) }]
    }
    return item.id === id ? [] : [item]
  })
}

/** A menu link by id, at any level of the menu. */
export function findMenuLink(menu: readonly MenuItem[], id: string): MenuLink | undefined {
  return menu.flatMap(item => (isMenuGroup(item) ? item.children : [item])).find(link => link.id === id)
}

/** Target of a menu entry, or `null` when it has none (the entry is then hidden). */
export function resolveMenuLink(link: MenuLink, context: LinkContext): ResolvedLink | null {
  if (link.app2) {
    return { id: link.id, kind: 'app2', href: context.app2BaseUrl }
  }
  if (link.ready && link.to) {
    return { id: link.id, kind: 'internal', href: context.localePath(link.to), to: link.to }
  }
  if (link.legacyPath) {
    return { id: link.id, kind: 'legacy', href: `${context.legacyBaseUrl}${link.legacyPath}?lang=${context.locale}` }
  }
  return null
}

/** Resolves every entry, dropping hidden entries and groups left empty. */
export function resolveMenu(menu: readonly MenuItem[], context: LinkContext): ResolvedMenuItem[] {
  return menu.flatMap((item): ResolvedMenuItem[] => {
    if (isMenuGroup(item)) {
      const children = item.children
        .map(child => resolveMenuLink(child, context))
        .filter((child): child is ResolvedLink => child !== null)
      return children.length > 0 ? [{ id: item.id, children }] : []
    }
    const link = resolveMenuLink(item, context)
    return link ? [link] : []
  })
}

/** Editorial menu « Le kayak-polo », written by the editors (api2 `GET /menu`, PAGE_CONTENT.md § 3). */
export interface EditorialMenuEntry {
  label: string
  path: string
  external: boolean
  children: EditorialMenuEntry[]
}

export const EDITORIAL_MENU_ID = 'editorial'
/** The editorial entry is inserted after this one (between « Teams and clubs » and « Live »). */
const EDITORIAL_MENU_AFTER = 'teams-clubs'

/**
 * Inserts the editorial group in the resolved menu. Its three levels are nested: an entry with sub-entries opens them (`subLinks`); no entry (empty menu, api2 unavailable) → no group (CNT-04).
 */
export function withEditorialMenu(
  items: readonly ResolvedMenuItem[],
  entries: readonly EditorialMenuEntry[],
  localePath: LinkContext['localePath'],
): ResolvedMenuItem[] {
  let counter = 0
  const toLink = (entry: EditorialMenuEntry, level: number): ResolvedLink => {
    const id = `${EDITORIAL_MENU_ID}-${counter++}`
    const subLinks = entry.children.length > 0 ? entry.children.map(child => toLink(child, level + 1)) : undefined
    const sub = subLinks ? { subLinks } : {}
    if (entry.path === '') {
      return { id, kind: 'label', label: entry.label, level, ...sub }
    }
    return entry.external
      ? { id, kind: 'external', href: entry.path, label: entry.label, level, ...sub }
      : { id, kind: 'internal', href: localePath(entry.path), to: entry.path, label: entry.label, level, ...sub }
  }
  const children = entries.map(entry => toLink(entry, 1))
  if (children.length === 0) {
    return [...items]
  }
  const position = items.findIndex(item => item.id === EDITORIAL_MENU_AFTER) + 1
  return [...items.slice(0, position), { id: EDITORIAL_MENU_ID, children }, ...items.slice(position)]
}

/** An internal route is active on its own path and its sub-paths; `/` only on itself. */
export function isActiveLink(to: string | undefined, currentPath: string): boolean {
  if (!to) {
    return false
  }
  if (to === '/') {
    return currentPath === '/'
  }
  return currentPath === to || currentPath.startsWith(`${to}/`)
}

/** Removes the language prefix of a non-default locale (`/en/news` → `/news`). */
export function stripLocalePrefix(path: string, prefixedLocales: readonly string[]): string {
  for (const locale of prefixedLocales) {
    if (path === `/${locale}`) {
      return '/'
    }
    if (path.startsWith(`/${locale}/`)) {
      return path.slice(locale.length + 1)
    }
  }
  return path
}

/** A link is « within » when it, or one of its sub-links at any depth, satisfies `isActive`. */
export function isWithinActive(link: ResolvedLink, isActive: (link: ResolvedLink) => boolean): boolean {
  return isActive(link) || (link.subLinks ?? []).some(sub => isWithinActive(sub, isActive))
}
