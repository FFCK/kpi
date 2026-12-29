// useApi : un refus « compétition terminée » se dit comme tel, pas « accès refusé » (FEATURE_DESIGNATIONS.md DES-16).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { t } from './helpers'

const toast = vi.hoisted(() => ({ add: vi.fn() }))
mockNuxtImport('useToast', () => () => toast)
mockNuxtImport('useI18n', () => () => ({ t: (key: string) => useNuxtApp().$i18n.t(key) }))

const refuse = (body: unknown) => vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(body), { status: 403 })))

beforeEach(() => toast.add.mockReset())
afterEach(() => vi.unstubAllGlobals())

describe('useApi on a 403', () => {
  it.each([{ error: 'competition_ended' }, { message: 'Competition is locked' }])('names the ended competition for %o', async (body) => {
    refuse(body)
    await expect(useApi().post('/admin/designations', {})).rejects.toThrow()
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ title: t('competition.ended_title') }))
  })

  it('keeps the general message for any other refusal', async () => {
    refuse({ error: 'forbidden' })
    await expect(useApi().post('/admin/designations', {})).rejects.toThrow()
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ title: t('errors.http.403.title') }))
  })
})
