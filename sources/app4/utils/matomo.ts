// Matomo audience measurement, cookie-free (FEATURE_ANALYTICS.md). Pure logic: the browser is injected, so every
// rule is unit tested. Copied as is into app2/utils/ and app4/utils/ until they adopt the layer (phase 6); the copies
// are checked identical by kpi-layer/tests/matomo.spec.ts.

export type MatomoCommand = [string, ...unknown[]]

export interface MatomoSettings {
  url?: string
  siteId?: string | number
}

export interface MatomoTarget {
  trackerUrl: string
  scriptUrl: string
  siteId: string
}

/** What the tracker reads from the browser, at the time the hit is sent. */
export interface MatomoPage {
  href: () => string
  title: () => string
  referrer: () => string
  /** The URL the visit landed on, before any client-side redirect: its campaign goes on the first hit (ANA-17). */
  landing: string
  /** Runs after the head of the new page is rendered (its title included). */
  defer: (send: () => void) => void
}

/** A click on an element carrying `data-analytics-category` and `data-analytics-action` (§ 5.5). */
export interface AnalyticsEvent {
  category: string
  action: string
  name?: string
}

export interface MatomoTracker {
  pageView: () => void
  notFound: () => void
  siteSearch: (keyword: string, category: string | null, count: number) => void
  event: (event: AnalyticsEvent) => void
}

/** `.ics` files count as downloads (ANA-12); Matomo already knows pdf, csv, xlsx… */
export const MATOMO_EXTRA_DOWNLOAD_EXTENSIONS = ['ics']

/** Tracking is on if and only if both the URL and the site are set (ANA-01). */
export function matomoTarget(settings: MatomoSettings): MatomoTarget | null {
  const base = (settings.url ?? '').trim().replace(/\/+$/, '')
  const siteId = String(settings.siteId ?? '').trim()
  if (!base || !siteId) {
    return null
  }
  return { trackerUrl: `${base}/matomo.php`, scriptUrl: `${base}/matomo.js`, siteId }
}

/** Sent before any hit (ANA-02): no cookie, then where and for which site. */
export function matomoInitCommands(target: MatomoTarget): MatomoCommand[] {
  return [
    ['disableCookies'],
    ['setTrackerUrl', target.trackerUrl],
    ['setSiteId', target.siteId],
    ['addDownloadExtensions', MATOMO_EXTRA_DOWNLOAD_EXTENSIONS.join('|')],
    ['enableLinkTracking'],
    ['enableHeartBeatTimer'],
  ]
}

/**
 * The way to send a command to Matomo (ANA-16). `window._paq` is read at each push: once matomo.js is loaded it
 * replaces the array by its own object, and a reference kept from before would silently swallow every later command.
 */
export function matomoQueue(win: { _paq?: MatomoCommand[] }): (command: MatomoCommand) => void {
  win._paq = win._paq ?? []
  return command => win._paq!.push(command)
}

/** Matomo's convention for the « Pages not found » report (ANA-10). */
export function notFoundTitle(href: string, referrer: string): string {
  const { pathname, search } = new URL(href)
  return `404/URL = ${encodeURIComponent(pathname + search)}/From = ${encodeURIComponent(referrer)}`
}

/** Same page = same origin and path: a query or hash change (tab, filter) is not a new page (ANA-08). */
function pageKey(href: string): string {
  const { origin, pathname } = new URL(href)
  return origin + pathname
}

/** Parameters Matomo reads as a campaign in the page URL (FEATURE_ANALYTICS.md § 6.6). */
const CAMPAIGN_PARAMETER = /^(mtm|utm|pk|matomo|piwik)_/i

function campaignOf(href: string): [string, string][] {
  return [...new URL(href).searchParams].filter(([name]) => CAMPAIGN_PARAMETER.test(name))
}

/**
 * The final URL with the campaign of the landing URL, which a client-side redirect may have dropped
 * (`/admin2?mtm_…` → `/admin2/login`, ANA-17). A final URL with its own campaign is kept as is (ANA-18).
 */
export function withLandingCampaign(href: string, landing: string): string {
  const campaign = campaignOf(landing)
  if (campaign.length === 0 || campaignOf(href).length > 0) {
    return href
  }
  const url = new URL(href)
  campaign.forEach(([name, value]) => url.searchParams.append(name, value))
  return url.href
}

/** The event declared by `data-analytics-*` attributes, or null when they are incomplete. */
export function analyticsEventOf(dataset: Record<string, string | undefined>): AnalyticsEvent | null {
  const { analyticsCategory: category, analyticsAction: action, analyticsName: name } = dataset
  if (!category || !action) {
    return null
  }
  return name ? { category, action, name } : { category, action }
}

export function createMatomoTracker(push: (command: MatomoCommand) => void, page: MatomoPage): MatomoTracker {
  let previousHref: string | null = null
  let previousPage: string | null = null

  // Internal navigation: the referrer is the previous page (ANA-07); the first one keeps document.referrer and gets
  // the campaign of the landing URL (ANA-17, ANA-18).
  function locate(href: string) {
    if (previousHref !== null) {
      push(['setReferrerUrl', previousHref])
    }
    const url = previousHref === null ? withLandingCampaign(href, page.landing) : href
    push(['setCustomUrl', url])
    previousHref = url
    previousPage = pageKey(url)
  }

  return {
    pageView: () => page.defer(() => {
      const href = page.href()
      if (pageKey(href) === previousPage) {
        return
      }
      locate(href)
      push(['setDocumentTitle', page.title()])
      push(['trackPageView'])
    }),
    notFound: () => page.defer(() => {
      const href = page.href()
      const from = previousHref ?? page.referrer()
      locate(href)
      push(['setDocumentTitle', notFoundTitle(href, from)])
      push(['trackPageView'])
    }),
    siteSearch: (keyword, category, count) => page.defer(() => {
      locate(page.href())
      push(['setDocumentTitle', page.title()])
      push(['trackSiteSearch', keyword, category ?? false, count])
    }),
    event: ({ category, action, name }) => {
      push(name ? ['trackEvent', category, action, name] : ['trackEvent', category, action])
    },
  }
}
