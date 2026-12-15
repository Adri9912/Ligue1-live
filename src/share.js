export async function shareLink({ title = '', text = '', url } = {}) {
  url ||= globalThis.location?.href
  if (!url) return { status: 'unsupported' }

  const navigator = globalThis.navigator
  if (typeof navigator?.share === 'function') {
    try {
      await navigator.share({ title, text, url })
      return { status: 'shared' }
    } catch (error) {
      if (error?.name === 'AbortError') return { status: 'cancelled' }
    }
  }

  try {
    if (typeof navigator?.clipboard?.writeText === 'function') {
      await navigator.clipboard.writeText(url)
      return { status: 'copied' }
    }
  } catch {
    return { status: 'unsupported' }
  }
  return { status: 'unsupported' }
}
