// The copy of kpi-layer/app/utils/matomo.ts used by this app (ANA-14): the campaign of the landing URL (ANA-17,
// ANA-18). The full suite lives in kpi-layer/tests/matomo.spec.ts; this one exercises the copy shipped here.
import { describe, expect, it } from 'vitest'
import { createMatomoTracker, type MatomoCommand, withLandingCampaign } from '../../utils/matomo'

const CAMPAIGN = 'mtm_campaign=saison2027&mtm_source=relais&mtm_content=kit-qr'

describe('matomo copy — landing campaign (ANA-17, ANA-18)', () => {
  it('ANA-17: a redirect keeps the campaign on the first page view only', () => {
    let href = `https://app.kayak-polo.info/?${CAMPAIGN}`
    const commands: MatomoCommand[] = []
    const tracker = createMatomoTracker(command => commands.push(command), {
      href: () => href,
      title: () => 'KPI',
      referrer: () => '',
      landing: href,
      defer: send => send(),
    })
    href = 'https://app.kayak-polo.info/games'
    tracker.pageView()
    href = 'https://app.kayak-polo.info/charts'
    tracker.pageView()
    expect(commands.filter(([name]) => name === 'setCustomUrl')).toEqual([
      ['setCustomUrl', `https://app.kayak-polo.info/games?${CAMPAIGN}`],
      ['setCustomUrl', 'https://app.kayak-polo.info/charts'],
    ])
  })

  it('ANA-18: keeps the own campaign of the final URL, and a landing URL without campaign changes nothing', () => {
    expect(withLandingCampaign('https://app.kayak-polo.info/?mtm_campaign=pwa', `https://app.kayak-polo.info/?${CAMPAIGN}`))
      .toBe('https://app.kayak-polo.info/?mtm_campaign=pwa')
    expect(withLandingCampaign('https://app.kayak-polo.info/games', 'https://app.kayak-polo.info/'))
      .toBe('https://app.kayak-polo.info/games')
  })
})
