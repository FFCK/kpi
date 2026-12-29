import { withQuery } from 'ufo'

/** Sharing of a page of the site (PAGE_NEWS.md § 2.2.6, NEWS-05). */

export interface ShareLink {
  id: 'facebook' | 'x' | 'whatsapp' | 'email'
  href: string
}

/** Plain share URLs, no third-party script (NEWS-05). */
export function shareLinks(url: string, title: string): ShareLink[] {
  return [
    { id: 'facebook', href: withQuery('https://www.facebook.com/sharer/sharer.php', { u: url }) },
    { id: 'x', href: withQuery('https://x.com/intent/post', { url, text: title }) },
    { id: 'whatsapp', href: withQuery('https://wa.me/', { text: `${title} ${url}` }) },
    { id: 'email', href: `mailto:?subject=${encodeURIComponent(title)}&body=${encodeURIComponent(url)}` },
  ]
}
