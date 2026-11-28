import { reactive } from 'vue'

// Fotos que já falharam nesta sessão (ex.: link do LinkedIn que expirou, que responde 403).
// Compartilhado entre componentes: o navbar e o perfil param de tentar o mesmo link.
const quebradas = reactive(new Set<string>())

/**
 * Mostra a foto só enquanto ela carrega; se o link falhar, a tela usa a inicial do nome.
 */
export function useFotoPerfil() {
  const fotoValida = (url?: string | null): string | null => (url && !quebradas.has(url) ? url : null)
  const marcarQuebrada = (url?: string | null): void => {
    if (url) quebradas.add(url)
  }
  return { fotoValida, marcarQuebrada }
}
