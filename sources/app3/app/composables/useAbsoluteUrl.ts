/** Absolute public address of a site path, in the current language (shared links, Open Graph). */
export function useAbsoluteUrl(): (path: string) => string {
  const localePath = useLocalePath()
  const { i18n } = useRuntimeConfig().public
  return path => `${i18n.baseUrl.replace(/\/+$/, '')}${localePath(path)}`
}
