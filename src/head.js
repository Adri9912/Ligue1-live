export function setHeadMeta({ title, description, robots, canonical, clearJsonLd = false } = {}) {
  if (typeof document === 'undefined' || !document.head) return

  if (title) {
    document.title = title
  }

  const upsertMeta = (name, content) => {
    if (!content) return
    let el = document.head.querySelector(`meta[name="${name}"]`)
    if (!el) {
      el = document.createElement('meta')
      el.setAttribute('name', name)
      document.head.appendChild(el)
    }
    el.setAttribute('content', content)
  }

  upsertMeta('description', description)
  upsertMeta('robots', robots)

  if (canonical !== undefined) {
    const existing = document.head.querySelector('link[rel="canonical"]')
    if (canonical === null) {
      existing?.remove()
    } else if (canonical) {
      const link = existing || document.createElement('link')
      link.setAttribute('rel', 'canonical')
      link.setAttribute('href', canonical)
      if (!existing) document.head.appendChild(link)
    }
  }

  if (clearJsonLd) {
    for (const script of document.head.querySelectorAll('script[type="application/ld+json"]')) {
      script.remove()
    }
  }
}
