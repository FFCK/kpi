import { describe, expect, it } from 'vitest'
import { pwaIdentity, shareLink } from '../../utils/campaignLinks'

// FEATURE_ANALYTICS.md § 6.6: the QR code « Share » and the launch of the installed app are Matomo campaigns.
const QR = 'mtm_campaign=qrcode&mtm_medium=qr&mtm_source=app2'

describe('shareLink (ANA-21)', () => {
  it('ANA-21: the QR code of the selected event is tagged, the copied link is not', () => {
    expect(shareLink('https://app.kayak-polo.info', '', { eventId: 77 })).toEqual({
      url: 'https://app.kayak-polo.info/event/77',
      qr: `https://app.kayak-polo.info/event/77?${QR}&mtm_content=evt-77`,
    })
  })

  it('ANA-21: the selected group, under the base URL', () => {
    expect(shareLink('https://kpi.localhost', '/app2', { season: '2027', groupCode: 'N1H' })).toEqual({
      url: 'https://kpi.localhost/app2/group/2027/N1H',
      qr: `https://kpi.localhost/app2/group/2027/N1H?${QR}&mtm_content=grp-2027-N1H`,
    })
  })

  it('ANA-21: the event wins over the group', () => {
    expect(shareLink('https://app.kayak-polo.info', '', { eventId: 77, season: '2027', groupCode: 'N1H' })?.url)
      .toBe('https://app.kayak-polo.info/event/77')
  })

  it('ANA-21: nothing selected, no link', () => {
    expect(shareLink('https://app.kayak-polo.info', '', {})).toBeNull()
    expect(shareLink('https://app.kayak-polo.info', '', { groupCode: 'N1H' })).toBeNull()
  })
})

describe('pwaIdentity (ANA-22)', () => {
  it('ANA-22: launches on the scope tagged as the pwa campaign, and keeps the scope as id', () => {
    expect(pwaIdentity('/')).toEqual({ id: '/', start_url: '/?mtm_campaign=pwa&mtm_source=ecran-accueil' })
    expect(pwaIdentity('/app2/')).toEqual({ id: '/app2/', start_url: '/app2/?mtm_campaign=pwa&mtm_source=ecran-accueil' })
  })
})
