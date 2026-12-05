// Links of app2 counted as Matomo campaigns (FEATURE_ANALYTICS.md § 6.6).

const QR_CAMPAIGN = 'mtm_campaign=qrcode&mtm_medium=qr&mtm_source=app2'
const PWA_CAMPAIGN = 'mtm_campaign=pwa&mtm_source=ecran-accueil'

export interface ShareSelection {
  eventId?: number | string | null
  season?: string | null
  groupCode?: string | null
}

/**
 * The « Share » link of the selected event, or else of the selected group: `url` is copied as is, `qr` is encoded in
 * the QR code with the campaign (ANA-21).
 */
export function shareLink(origin: string, baseUrl: string, selection: ShareSelection): { url: string, qr: string } | null {
  const { eventId, season, groupCode } = selection
  const target = eventId
    ? { path: `/event/${eventId}`, content: `evt-${eventId}` }
    : groupCode && season ? { path: `/group/${season}/${groupCode}`, content: `grp-${season}-${groupCode}` } : null
  if (!target) {
    return null
  }
  const url = `${origin}${baseUrl}${target.path}`
  return { url, qr: `${url}?${QR_CAMPAIGN}&mtm_content=${target.content}` }
}

/**
 * Identity of the installed app (ANA-22): each launch from its icon is a visit of the `pwa` campaign. The `id` stays
 * the former `start_url`, so the apps already installed remain the same app.
 */
export function pwaIdentity(scope: string): { id: string, start_url: string } {
  return { id: scope, start_url: `${scope}?${PWA_CAMPAIGN}` }
}
