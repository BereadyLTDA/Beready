/* Service worker do BeReady (PWA).
 *
 * - Instalação: guarda o index.html e todos os arquivos do build (lista em /sw-precache.json, gerada
 *   pelo vite.config.ts), para o app abrir sem conexão (a revisão de flashcards funciona offline).
 * - Navegação: rede primeiro; sem conexão, o index.html guardado.
 * - /assets/*: têm hash no nome, então o guardado vale para sempre (cache primeiro).
 * - A API (outra origem) nunca passa pelo cache.
 * - Push: mostra a notificação (lembrete da meta do dia) e abre o app no clique.
 */
const VERSAO = 'beready-v1'
const CACHE = `${VERSAO}-app`

self.addEventListener('install', (event) => {
  event.waitUntil(
    (async () => {
      const cache = await caches.open(CACHE)
      let arquivos = []
      try {
        const resp = await fetch('/sw-precache.json', { cache: 'no-store' })
        if (resp.ok) arquivos = await resp.json()
      } catch {
        // Sem a lista (ex.: modo dev): o cache se forma com o uso
      }
      await cache.addAll(['/index.html', '/manifest.webmanifest', '/pwa-192.png'])
      // Um arquivo que falhe não impede a instalação
      await Promise.all(arquivos.map((a) => cache.add(`/${a}`).catch(() => undefined)))
      await self.skipWaiting()
    })(),
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      const nomes = await caches.keys()
      await Promise.all(nomes.filter((n) => n.startsWith('beready-') && n !== CACHE).map((n) => caches.delete(n)))
      await self.clients.claim()
    })(),
  )
})

self.addEventListener('fetch', (event) => {
  const req = event.request
  if (req.method !== 'GET') return
  const url = new URL(req.url)
  if (url.origin !== self.location.origin) return

  if (req.mode === 'navigate') {
    event.respondWith(
      (async () => {
        try {
          const resp = await fetch(req)
          if (resp.ok) {
            const cache = await caches.open(CACHE)
            await cache.put('/index.html', resp.clone())
          }
          return resp
        } catch {
          const guardado = await caches.match('/index.html')
          return guardado ?? Response.error()
        }
      })(),
    )
    return
  }

  if (url.pathname.startsWith('/assets/')) {
    event.respondWith(
      (async () => {
        const guardado = await caches.match(req)
        if (guardado) return guardado
        const resp = await fetch(req)
        if (resp.ok) {
          const cache = await caches.open(CACHE)
          await cache.put(req, resp.clone())
        }
        return resp
      })(),
    )
  }
})

self.addEventListener('push', (event) => {
  let dados = {}
  try {
    dados = event.data ? event.data.json() : {}
  } catch {
    dados = { corpo: event.data ? event.data.text() : '' }
  }
  event.waitUntil(
    self.registration.showNotification(dados.titulo || 'BeReady', {
      body: dados.corpo || '',
      icon: '/pwa-192.png',
      badge: '/pwa-192.png',
      tag: dados.tag || 'beready',
      data: { url: dados.url || '/dashboard' },
    }),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const destino = new URL(event.notification.data?.url || '/dashboard', self.location.origin).href
  event.waitUntil(
    (async () => {
      const janelas = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      for (const janela of janelas) {
        if (janela.url.startsWith(self.location.origin) && 'focus' in janela) {
          await janela.focus()
          if ('navigate' in janela) await janela.navigate(destino)
          return
        }
      }
      await self.clients.openWindow(destino)
    })(),
  )
})
