import { nextTick, onMounted, onUnmounted, watch } from 'vue'

const prefersReducedMotion = () =>
  typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

const hasFinePointer = () =>
  typeof window !== 'undefined' && window.matchMedia?.('(hover: hover) and (pointer: fine)').matches

/**
 * Scène 3D interactive et lueur spéculaire 60 fps sur le bloc Hero via styles directs hors cycle Vue.
 */
export function useHeroParallax(heroRef) {
  let rafId = 0
  let latestEvent = null
  let cleanupListeners = null

  function resetParallax(hero) {
    if (!hero) return
    const spotlight = hero.querySelector('[data-hero-spotlight]')
    if (spotlight) spotlight.style.opacity = '0'
    for (const selector of ['[data-hero-crest="home"]', '[data-hero-crest="away"]', '[data-hero-pitch]', '[data-hero-core]']) {
      const el = hero.querySelector(selector)
      if (el) el.style.transform = ''
    }
  }

  function updateParallax() {
    rafId = 0
    const hero = heroRef.value
    if (!hero || !latestEvent) return
    const rect = hero.getBoundingClientRect()
    if (!rect.width || !rect.height) return

    const x = latestEvent.clientX - rect.left
    const y = latestEvent.clientY - rect.top
    const dx = Math.max(-0.5, Math.min(0.5, x / rect.width - 0.5))
    const dy = Math.max(-0.5, Math.min(0.5, y / rect.height - 0.5))

    const spotlight = hero.querySelector('[data-hero-spotlight]')
    if (spotlight) {
      spotlight.style.opacity = '1'
      spotlight.style.transform = `translate3d(${(x - 260).toFixed(1)}px, ${(y - 260).toFixed(1)}px, 0)`
    }

    const homeCrest = hero.querySelector('[data-hero-crest="home"]')
    if (homeCrest) {
      homeCrest.style.transform = `perspective(900px) translate3d(${(-dx * 22).toFixed(1)}px, ${(-dy * 14).toFixed(1)}px, 0) rotateY(${(18 + dx * 16).toFixed(2)}deg) rotateX(${(6 - dy * 12).toFixed(2)}deg) rotateZ(-5deg)`
    }

    const awayCrest = hero.querySelector('[data-hero-crest="away"]')
    if (awayCrest) {
      awayCrest.style.transform = `perspective(900px) translate3d(${(dx * 22).toFixed(1)}px, ${(dy * 14).toFixed(1)}px, 0) rotateY(${(-18 + dx * 16).toFixed(2)}deg) rotateX(${(6 - dy * 12).toFixed(2)}deg) rotateZ(5deg)`
    }

    const pitch = hero.querySelector('[data-hero-pitch]')
    if (pitch) {
      pitch.style.transform = `perspective(560px) rotateX(${(60 - dy * 6).toFixed(2)}deg) rotateZ(${(dx * 3).toFixed(2)}deg) translate3d(${(-dx * 14).toFixed(1)}px, 0, 0)`
    }

    const core = hero.querySelector('[data-hero-core]')
    if (core) {
      core.style.transform = `translate3d(${(-dx * 10).toFixed(1)}px, ${(-dy * 8).toFixed(1)}px, 0)`
    }
  }

  onMounted(() => {
    const hero = heroRef.value
    if (!hero || prefersReducedMotion() || !hasFinePointer()) return

    const onMove = (event) => {
      latestEvent = event
      if (!rafId) rafId = window.requestAnimationFrame(updateParallax)
    }

    const onLeave = () => {
      latestEvent = null
      if (rafId) {
        window.cancelAnimationFrame(rafId)
        rafId = 0
      }
      resetParallax(hero)
    }

    hero.addEventListener('pointermove', onMove, { passive: true })
    hero.addEventListener('pointerleave', onLeave)
    cleanupListeners = () => {
      hero.removeEventListener('pointermove', onMove)
      hero.removeEventListener('pointerleave', onLeave)
    }
  })

  onUnmounted(() => {
    if (rafId) window.cancelAnimationFrame(rafId)
    cleanupListeners?.()
    resetParallax(heroRef.value)
  })
}

const pendingMeasures = new Set()
let sharedMeasureFrame = 0

function flushSlidingMeasures() {
  sharedMeasureFrame = 0
  const jobs = [...pendingMeasures]
  pendingMeasures.clear()

  // Phase 1 : toutes les lectures de géométrie groupées avant toute mutation DOM.
  const snapshots = jobs.map(job => job.read())
  // Phase 2 : toutes les écritures de style groupées pour éviter les reflows en cascade.
  for (let i = 0; i < jobs.length; i++) {
    if (snapshots[i]) jobs[i].write(snapshots[i])
  }
}

function enqueueMeasure(job) {
  if (typeof window === 'undefined') return
  pendingMeasures.add(job)
  if (!sharedMeasureFrame) {
    sharedMeasureFrame = window.requestAnimationFrame(flushSlidingMeasures)
  }
}

/**
 * Pilule indicatrice glissante sans re-render Vue, recalibrée sur redimensionnement et polices.
 */
export function useSlidingIndicator(containerRef, activeSelector, watchDeps) {
  let observer = null
  let readyTimer = 0
  let unmounted = false

  const job = {
    read() {
      const container = containerRef.value
      if (!container || unmounted) return null
      const pill = container.querySelector('.sliding-pill')
      if (!pill) return null
      const active = container.querySelector(activeSelector)
      if (!active) return { container, pill, hidden: true }

      const needsParentRect = active.offsetParent !== container
      const width = active.offsetWidth
      const height = active.offsetHeight
      let left = active.offsetLeft
      let top = active.offsetTop
      if (needsParentRect) {
        const cRect = container.getBoundingClientRect()
        const aRect = active.getBoundingClientRect()
        left = aRect.left - cRect.left + container.scrollLeft
        top = aRect.top - cRect.top + container.scrollTop
      }
      const notReady = container.getAttribute('data-ready') !== 'true'
      return { container, pill, hidden: false, width, height, left, top, notReady }
    },
    write(snap) {
      if (unmounted) return
      if (snap.hidden) {
        snap.pill.style.opacity = '0'
        return
      }
      snap.pill.style.width = `${snap.width}px`
      snap.pill.style.height = `${snap.height}px`
      snap.pill.style.transform = `translate3d(${snap.left}px, ${snap.top}px, 0)`
      snap.pill.style.opacity = '1'

      if (snap.notReady && !readyTimer) {
        readyTimer = window.requestAnimationFrame(() => {
          readyTimer = 0
          if (!unmounted && containerRef.value) {
            containerRef.value.setAttribute('data-ready', 'true')
          }
        })
      }
    },
  }

  function scheduleMeasure() {
    if (!unmounted) enqueueMeasure(job)
  }

  watch(
    containerRef,
    (el) => {
      observer?.disconnect()
      observer = null
      if (el) {
        if (typeof ResizeObserver !== 'undefined') {
          observer = new ResizeObserver(scheduleMeasure)
          observer.observe(el)
        }
        nextTick(scheduleMeasure)
      }
    },
    { immediate: true, flush: 'post' },
  )

  onMounted(() => {
    nextTick(scheduleMeasure)
    if (typeof document !== 'undefined' && document.fonts?.ready) {
      document.fonts.ready.then(() => {
        if (!unmounted) scheduleMeasure()
      }).catch(() => {})
    }
  })

  watch(watchDeps, () => nextTick(scheduleMeasure), { flush: 'post' })

  onUnmounted(() => {
    unmounted = true
    pendingMeasures.delete(job)
    if (readyTimer) window.cancelAnimationFrame(readyTimer)
    observer?.disconnect()
  })
}

/**
 * Tilt 3D tactile et reflet spéculaire de verre délégués sur les cartes matchs (écouteur unique hors Vue).
 */
export function useCardGlow(containerRef) {
  let rafId = 0
  let latestEvent = null
  let activeCard = null
  let cleanupListeners = null

  function clearGlow() {
    if (!activeCard) return
    activeCard.removeAttribute('data-tilting')
    activeCard.style.transform = ''
    const prev = activeCard.querySelector('[data-card-glow]')
    if (prev) prev.style.opacity = '0'
    activeCard = null
  }

  function updateGlow() {
    rafId = 0
    const container = containerRef.value
    if (!container || !latestEvent) return
    const card = latestEvent.target?.closest?.('.match-card.home-match-card')
    if (!card || !container.contains(card)) {
      clearGlow()
      return
    }
    if (activeCard && activeCard !== card) clearGlow()
    activeCard = card

    const rect = card.getBoundingClientRect()
    if (!rect.width || !rect.height) return

    const x = latestEvent.clientX - rect.left
    const y = latestEvent.clientY - rect.top
    const dx = Math.max(-0.5, Math.min(0.5, x / rect.width - 0.5))
    const dy = Math.max(-0.5, Math.min(0.5, y / rect.height - 0.5))

    card.setAttribute('data-tilting', 'true')
    card.style.transform = `perspective(900px) rotateX(${(-dy * 6.5).toFixed(2)}deg) rotateY(${(dx * 7.5).toFixed(2)}deg) translate3d(0, -4px, 0)`

    const glow = card.querySelector('[data-card-glow]')
    if (glow) {
      glow.style.opacity = '1'
      glow.style.transform = `translate3d(${(x - 160).toFixed(1)}px, ${(y - 160).toFixed(1)}px, 0)`
    }
  }

  onMounted(() => {
    const container = containerRef.value
    if (!container || prefersReducedMotion() || !hasFinePointer()) return

    const onMove = (event) => {
      latestEvent = event
      if (!rafId) rafId = window.requestAnimationFrame(updateGlow)
    }

    const onLeave = () => {
      latestEvent = null
      if (rafId) {
        window.cancelAnimationFrame(rafId)
        rafId = 0
      }
      clearGlow()
    }

    container.addEventListener('pointermove', onMove, { passive: true })
    container.addEventListener('pointerleave', onLeave)
    cleanupListeners = () => {
      container.removeEventListener('pointermove', onMove)
      container.removeEventListener('pointerleave', onLeave)
    }
  })

  onUnmounted(() => {
    if (rafId) window.cancelAnimationFrame(rafId)
    cleanupListeners?.()
    clearGlow()
  })
}
