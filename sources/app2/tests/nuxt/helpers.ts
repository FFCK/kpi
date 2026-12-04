import { defineComponent } from 'vue'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useNuxtApp } from '#imports'

/**
 * Translate with the app's own i18n, so that tests follow the wording instead of copying it (same helper as app4).
 * A missing key comes back as the key itself: it fails loudly instead of letting a « contains » assertion pass.
 */
export const t = (key: string, params: Record<string, unknown> = {}): string => {
  const text = useNuxtApp().$i18n.t(key, params) as string
  if (text === key) throw new Error(`Missing i18n key in the test locale: ${key}`)
  return text
}

/**
 * Runs a composable inside the `setup` of a mounted component: `useI18n` and the lifecycle hooks need one.
 * Returns what the composable returns, and the wrapper to unmount it.
 */
export const withSetup = async <T>(composable: () => T) => {
  let result!: T
  const wrapper = await mountSuspended(defineComponent({
    setup() {
      result = composable()
      return () => null
    },
  }))
  return { result, wrapper }
}

/**
 * The Nuxt test app keeps one Pinia for the whole file: put every store created so far back to its initial state.
 */
export const resetStores = () => {
  const pinia = useNuxtApp().$pinia as unknown as { _s: Map<string, { $reset: () => void }> }
  pinia._s.forEach(store => store.$reset())
}

/** Lets the promises that the stores do not await (`putItem` → `fetchItems`) settle. */
export const flushPromises = async () => {
  for (let i = 0; i < 5; i++) await new Promise(resolve => setTimeout(resolve, 0))
}

/** `navigator.onLine`, as the browser reports it. */
export const setNavigatorOnline = (online: boolean) =>
  Object.defineProperty(navigator, 'onLine', { configurable: true, get: () => online })
