import { useRef, useState } from 'react'
import { createOffer, createOrder } from '../api/commandes'
import { formatDate } from '../utils/formatDate'

export function PurchasePanel({ product, user, onConnect, onPurchased }) {
  const isMeal = product.type === 'REPAS'
  const offer = isMeal ? product.offres_repas?.[0] : null
  const maxPortions = offer?.portions_restantes ?? 1
  const [quantity, setQuantity] = useState(1)
  const [amount, setAmount] = useState('')
  const [pending, setPending] = useState(false)
  const [feedback, setFeedback] = useState(null)
  // La même clé est renvoyée après une panne réseau : l'achat n'est jamais compté deux fois.
  const purchaseKey = useRef(null)

  if (!user) {
    return (
      <button
        className="button button-primary"
        type="button"
        onClick={onConnect}
      >
        Commander
      </button>
    )
  }

  if (product.vendeur?.id === user.id) {
    return <p className="purchase-note">C’est ton annonce : tu ne peux pas la commander.</p>
  }

  if (!product.disponible) {
    return <p className="purchase-note">Cette annonce n’est plus disponible.</p>
  }

  async function order() {
    if (pending) return
    purchaseKey.current ??= crypto.randomUUID()
    setPending(true)
    setFeedback(null)
    try {
      const result = await createOrder({
        cle_achat: purchaseKey.current,
        annonce_id: product.id,
        quantite: isMeal ? quantity : undefined,
        offre_repas_id: isMeal ? offer?.id : undefined,
      })
      purchaseKey.current = null
      setFeedback({ order: result })
      onPurchased?.()
    } catch (error) {
      // Un refus métier ferme la tentative ; une panne (503) garde la clé pour réessayer.
      if (error.status !== 503) purchaseKey.current = null
      setFeedback({ error: error.message })
    } finally {
      setPending(false)
    }
  }

  async function propose(event) {
    event.preventDefault()
    if (pending) return
    setPending(true)
    setFeedback(null)
    try {
      await createOffer({ annonce_id: product.id, montant: Number(amount) })
      setAmount('')
      setFeedback({ info: 'Proposition envoyée au vendeur. Retrouve-la dans Mes propositions.' })
    } catch (error) {
      setFeedback({ error: error.message })
    } finally {
      setPending(false)
    }
  }

  if (feedback?.order) {
    const { order: confirmed } = feedback
    return (
      <div
        className="purchase-success"
        role="status"
      >
        <strong>Commande confirmée</strong>
        <p>
          {confirmed.quantite} × {confirmed.titre} — {confirmed.montant_total} €
        </p>
        <p>
          Retrait : {confirmed.adresse}, {confirmed.code_postal} {confirmed.commune}
          <br />
          Du {formatDate(confirmed.debut_retrait)} au {formatDate(confirmed.fin_retrait)}
        </p>
      </div>
    )
  }

  return (
    <div className="purchase-panel">
      {isMeal && (
        <label className="purchase-field">
          Portions
          <input
            type="number"
            min="1"
            max={maxPortions}
            step="1"
            value={quantity}
            onChange={(event) => setQuantity(Number(event.target.value))}
            disabled={pending}
          />
        </label>
      )}
      <button
        className="button button-primary"
        type="button"
        disabled={pending}
        onClick={order}
      >
        {pending ? 'Un instant…' : isMeal ? 'Commander' : 'Acheter'}
      </button>
      {!isMeal && (
        <form
          className="purchase-offer"
          onSubmit={propose}
        >
          <label className="purchase-field">
            Proposer un prix (€)
            <input
              type="number"
              min="0.01"
              step="0.01"
              required
              value={amount}
              onChange={(event) => setAmount(event.target.value)}
              disabled={pending}
            />
          </label>
          <button
            className="button button-secondary"
            type="submit"
            disabled={pending}
          >
            Proposer
          </button>
        </form>
      )}
      {feedback?.error && (
        <p
          className="form-error"
          role="alert"
        >
          {feedback.error}
        </p>
      )}
      {feedback?.info && <p role="status">{feedback.info}</p>}
    </div>
  )
}
