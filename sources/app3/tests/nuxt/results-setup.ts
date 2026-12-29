import { h } from 'vue'
import { afterEach } from 'vitest'
import { NuxtPage } from '#components'
import { mountSuspended } from '@nuxt/test-utils/runtime'

const mounted: Array<{ unmount: () => void }> = []

// A full page tree left mounted stays in memory until the end of the file: a long spec file ends out of heap.
afterEach(() => {
  mounted.splice(0).forEach(wrapper => wrapper.unmount())
})

/** Mounts the page tree of a route (parent page + child tab), as the router would; unmounted after each test. */
export async function mountRoute(route: string) {
  const wrapper = await mountSuspended({ setup: () => () => h(NuxtPage) }, { route })
  mounted.push(wrapper)
  return wrapper
}

/** The route renders the site's 404 (error state set by `useApiResource`); the real HTTP status is checked in e2e. */
export async function expectNotFound(route: string) {
  await mountRoute(route)
  const error = useError()
  const statusCode = error.value?.statusCode
  await clearError()
  return statusCode
}
