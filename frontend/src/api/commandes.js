// Appels vers le service Commandes. Le jeton est signé par Catalogue (qui gère la session)
// et vérifié par Commandes : les deux services ne partagent aucune session.
async function getInternalToken() {
  const response = await fetch('/api/v1/auth/jeton', {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  })
  if (response.status === 401) throw new Error('Reconnecte-toi pour continuer.')
  if (!response.ok) {
    throw new Error('La liaison avec le service Commandes est indisponible.')
  }
  return (await response.json()).data.token
}

async function callCommandes(path, { method = 'GET', body } = {}) {
  const token = await getInternalToken()
  const headers = { Accept: 'application/json', Authorization: `Bearer ${token}` }
  if (body !== undefined) headers['Content-Type'] = 'application/json'

  let response
  try {
    response = await fetch(path, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    })
  } catch {
    throw new Error('Le service Commandes est injoignable pour le moment.')
  }

  const payload = await response.json().catch(() => ({}))
  if (!response.ok) {
    const firstError = payload.errors ? Object.values(payload.errors).flat()[0] : null
    const error = new Error(
      firstError || payload.message || 'L’opération a échoué. Réessaie.',
    )
    error.status = response.status
    throw error
  }
  return payload.data
}

export const createOrder = (data) =>
  callCommandes('/api/v1/commandes', { method: 'POST', body: data })

export const createOffer = (data) =>
  callCommandes('/api/v1/propositions', { method: 'POST', body: data })

export const decideOffer = (id, statut) =>
  callCommandes(`/api/v1/propositions/${id}`, { method: 'PATCH', body: { statut } })

export const cancelOffer = (id) =>
  callCommandes(`/api/v1/propositions/${id}/annuler`, { method: 'POST' })

export const getPurchases = () => callCommandes('/api/v1/commandes/achats')
export const getSales = () => callCommandes('/api/v1/commandes/ventes')
export const getSentOffers = () => callCommandes('/api/v1/propositions/envoyees')
export const getReceivedOffers = () => callCommandes('/api/v1/propositions/recues')
