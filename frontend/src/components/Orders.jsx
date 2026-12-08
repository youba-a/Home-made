import { useEffect, useRef, useState } from 'react'
import { getAnnonce } from '../api/annonces'
import {
  cancelOffer,
  createOrder,
  decideOffer,
  getPurchases,
  getReceivedOffers,
  getSales,
  getSentOffers,
} from '../api/commandes'
import { formatDate } from '../utils/formatDate'
import { formatPrice } from '../utils/formatPrice'
import { ProductImage } from './ProductCard'

const orderStatus = {
  EN_COURS: 'En cours',
  CONFIRMEE: 'Confirmée',
  ECHOUEE: 'Échouée',
}

const offerStatus = {
  EN_ATTENTE: 'En attente',
  ACCEPTEE: 'Acceptée',
  REFUSEE: 'Refusée',
  CLOTUREE: 'Clôturée',
}

async function loadProductsByIds(ids) {
  const uniqueIds = [...new Set(ids.filter(Boolean))]
  const entries = await Promise.all(
    uniqueIds.map(async (id) => {
      try {
        return [id, await getAnnonce(id)]
      } catch {
        return [id, null]
      }
    }),
  )
  return Object.fromEntries(entries)
}

function useRemoteWithProducts(loaders, extractIds, revision) {
  const [state, setState] = useState({
    revision: null,
    data: null,
    products: {},
    error: '',
  })

  useEffect(() => {
    let active = true
    Promise.all(loaders())
      .then(async (data) => {
        const products = await loadProductsByIds(extractIds(data))
        if (active) setState({ revision, data, products, error: '' })
      })
      .catch((error) => {
        if (active) setState({ revision, data: null, products: {}, error: error.message })
      })
    return () => {
      active = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [revision])

  return { loading: state.revision !== revision, ...state }
}

function buildFallbackProduct(order, product) {
  return {
    id: order.annonce_id,
    type: product?.type ?? order.type_annonce,
    titre: product?.titre ?? order.titre,
    description: product?.description ?? '',
    categorie:
      product?.categorie ?? (order.type_annonce === 'REPAS' ? 'Repas maison' : 'Création'),
    prix: product?.prix ?? order.prix_unitaire,
    image_url: product?.image_url ?? '/visuel-attente.svg',
    vendeur: product?.vendeur ?? null,
  }
}

function groupOffersByAnnonce(offers) {
  const grouped = new Map()
  for (const offer of offers) {
    if (!grouped.has(offer.annonce_id)) {
      grouped.set(offer.annonce_id, [])
    }
    grouped.get(offer.annonce_id).push(offer)
  }
  return Array.from(grouped.entries()).map(([annonceId, items]) => ({
    annonceId,
    offers: items,
  }))
}

function pickSummaryOffer(offers) {
  return (
    offers.find((offer) => offer.statut === 'ACCEPTEE') ??
    offers.find((offer) => offer.statut === 'EN_ATTENTE') ??
    offers[0]
  )
}

function groupOffersByBuyer(offers) {
  const grouped = new Map()
  for (const offer of offers) {
    const buyerId = offer.acheteur_id ?? 0
    if (!grouped.has(buyerId)) {
      grouped.set(buyerId, {
        buyerId,
        buyerName: offer.acheteur_nom || `Acheteur n°${buyerId}`,
        offers: [],
      })
    }
    grouped.get(buyerId).offers.push(offer)
  }
  return Array.from(grouped.values())
}

function OrderProductCard({ order, product, offerCount, role, onSelect }) {
  const cardProduct = buildFallbackProduct(order, product)
  const isMeal = cardProduct.type === 'REPAS'
  const statusLabel =
    role === 'vente' && order.statut === 'CONFIRMEE'
      ? isMeal
        ? `${order.quantite} portion${order.quantite > 1 ? 's' : ''} vendue${order.quantite > 1 ? 's' : ''}`
        : 'Vendu'
      : (orderStatus[order.statut] ?? order.statut)

  return (
    <article className="product-card transaction-product-card">
      <div className={`product-image-wrap ${isMeal ? 'meal' : 'creation'}`}>
        <ProductImage product={cardProduct} />
        <span className={`product-badge ${isMeal ? 'meal-badge' : ''}`}>
          {isMeal ? 'Repas maison' : 'Création'}
        </span>
        <span className={`transaction-chip order-${order.statut.toLowerCase()}`}>
          {statusLabel}
        </span>
      </div>
      <div className="product-content">
        <span className="product-category">{cardProduct.categorie}</span>
        <div className="product-title-row">
          <h3>{order.titre}</h3>
          <span className="product-price">{formatPrice(order.montant_total)}</span>
        </div>
        <p>
          {order.quantite > 1
            ? `${order.quantite} portions × ${formatPrice(order.prix_unitaire)}`
            : cardProduct.description || 'Commande enregistrée sur Home Made.'}
        </p>
        <p className="product-location">
          Retrait à {order.commune} ({order.code_postal}) · {formatDate(order.debut_retrait)}
        </p>
        {order.adresse && (
          <p className="transaction-card-address">Adresse : {order.adresse}</p>
        )}
        <div className="product-bottom">
          <span>
            {role === 'vente' && order.acheteur_nom
              ? `Vendu à ${order.acheteur_nom}`
              : offerCount > 0
                ? `${offerCount} proposition${offerCount > 1 ? 's' : ''}`
                : role === 'vente'
                  ? 'Vente confirmée'
                  : 'Achat enregistré'}
          </span>
          <button
            className="product-open"
            type="button"
            onClick={() => onSelect(order)}
            aria-label={`Voir les détails de ${order.titre}`}
          >
            Détails <span aria-hidden="true">↗</span>
          </button>
        </div>
      </div>
    </article>
  )
}

function TransactionDialog({ order, product, offers, role, onClose }) {
  const dialogRef = useRef(null)

  useEffect(() => {
    const dialog = dialogRef.current
    if (order && !dialog.open) dialog.showModal()
    if (!order && dialog.open) dialog.close()
  }, [order])

  const detailProduct = order ? buildFallbackProduct(order, product) : null

  return (
    <dialog
      className="product-dialog"
      ref={dialogRef}
      aria-labelledby="transaction-dialog-title"
      onCancel={(event) => {
        event.preventDefault()
        onClose()
      }}
      onClick={(event) => {
        if (event.target === event.currentTarget) onClose()
      }}
    >
      {order && detailProduct && (
        <>
          <button
            className="dialog-close"
            type="button"
            onClick={onClose}
            aria-label="Fermer les détails"
          >
            ×
          </button>
          <ProductImage
            product={detailProduct}
            eager
          />
          <div className="dialog-content">
            <span className="eyebrow">
              {role === 'vente' ? 'Détail de la vente' : 'Détail de l’achat'}
            </span>
            <h2 id="transaction-dialog-title">{order.titre}</h2>
            <p className="dialog-price">
              {formatPrice(order.montant_total)}
              {order.quantite > 1 && (
                <small>
                  {' '}
                  ({order.quantite} × {formatPrice(order.prix_unitaire)})
                </small>
              )}
            </p>
            {detailProduct.description && <p>{detailProduct.description}</p>}
            {role === 'achat' && detailProduct.vendeur?.nom && (
              <p className="seller-name">
                Vendeur : <strong>{detailProduct.vendeur.nom}</strong>
              </p>
            )}
            {role === 'vente' && order.acheteur_nom && (
              <p className="seller-name">
                Acheteur : <strong>{order.acheteur_nom}</strong>
              </p>
            )}
            <span
              className={`availability-chip ${order.statut === 'CONFIRMEE' ? 'available' : 'unavailable'}`}
            >
              {orderStatus[order.statut] ?? order.statut}
            </span>
            <dl className="pickup-details">
              <div>
                <dt>Retrait</dt>
                <dd>
                  {order.commune} ({order.code_postal}) · {order.zone}
                </dd>
              </div>
              <div>
                <dt>Adresse</dt>
                <dd>
                  {order.adresse ||
                    'L’adresse exacte apparaît uniquement après confirmation.'}
                </dd>
              </div>
              <div>
                <dt>Créneau</dt>
                <dd>
                  Du {formatDate(order.debut_retrait)} au {formatDate(order.fin_retrait)}
                </dd>
              </div>
            </dl>
            {order.erreur && <p className="form-error">{order.erreur}</p>}

            <div className="offer-history-box">
              <h3>Historique des propositions sur ce produit</h3>
              {offers.length === 0 ? (
                <p className="offer-history-empty">
                  Aucune proposition de prix liée à ce produit.
                </p>
              ) : (
                <ul className="offer-history-list">
                  {offers.map((offer) => (
                    <li key={offer.id}>
                      <div className="offer-history-row">
                        <span>
                          Offre de <strong>{formatPrice(offer.montant)}</strong>
                          {role === 'vente' && offer.acheteur_nom && (
                            <> · {offer.acheteur_nom}</>
                          )}
                        </span>
                        <span className="order-status">
                          {offerStatus[offer.statut] ?? offer.statut}
                        </span>
                      </div>
                    </li>
                  ))}
                </ul>
              )}
            </div>

            <div className="dialog-actions">
              <button
                className="button button-secondary"
                type="button"
                onClick={onClose}
              >
                Fermer
              </button>
            </div>
          </div>
        </>
      )}
    </dialog>
  )
}

function ProposalProductCard({ group, product, role, onSelect }) {
  const summary = pickSummaryOffer(group.offers)
  const cardProduct = {
    id: group.annonceId,
    type: product?.type ?? 'OBJET',
    titre: product?.titre ?? `Annonce n°${group.annonceId}`,
    description: product?.description ?? '',
    categorie: product?.categorie ?? 'Création',
    prix: product?.prix ?? null,
    image_url: product?.image_url ?? '/visuel-attente.svg',
  }
  const count = group.offers.length

  return (
    <article className="product-card transaction-product-card">
      <div className="product-image-wrap creation">
        <ProductImage product={cardProduct} />
        <span className="product-badge">
          {role === 'recue' ? 'Offre reçue' : 'Offre envoyée'}
        </span>
        <span className="transaction-chip">
          {offerStatus[summary.statut] ?? summary.statut}
        </span>
      </div>
      <div className="product-content">
        <span className="product-category">{cardProduct.categorie}</span>
        <div className="product-title-row">
          <h3>{cardProduct.titre}</h3>
          <span className="product-price">{formatPrice(summary.montant)}</span>
        </div>
        <p>
          {cardProduct.prix
            ? `Prix affiché : ${formatPrice(cardProduct.prix)} · Dernière offre : ${formatPrice(summary.montant)}`
            : `Montant proposé : ${formatPrice(summary.montant)}`}
        </p>
        {product?.commune && (
          <p className="product-location">Retrait à {product.commune}</p>
        )}
        <div className="product-bottom">
          <span>
            {count} proposition{count > 1 ? 's' : ''}
          </span>
          <button
            className="product-open"
            type="button"
            onClick={() => onSelect({ annonceId: group.annonceId, role })}
            aria-label={`Voir les propositions pour ${cardProduct.titre}`}
          >
            Voir <span aria-hidden="true">↗</span>
          </button>
        </div>
      </div>
    </article>
  )
}

function ProposalDialog({
  selection,
  product,
  offers,
  busyId,
  error,
  onDecide,
  onPay,
  onCancel,
  onClose,
}) {
  const dialogRef = useRef(null)

  useEffect(() => {
    const dialog = dialogRef.current
    if (selection && !dialog.open) dialog.showModal()
    if (!selection && dialog.open) dialog.close()
  }, [selection])

  const cardProduct = selection
    ? {
        id: selection.annonceId,
        type: product?.type ?? 'OBJET',
        titre: product?.titre ?? `Annonce n°${selection.annonceId}`,
        description: product?.description ?? '',
        categorie: product?.categorie ?? 'Création',
        prix: product?.prix ?? null,
        image_url: product?.image_url ?? '/visuel-attente.svg',
      }
    : null

  return (
    <dialog
      className="product-dialog"
      ref={dialogRef}
      aria-labelledby="proposal-dialog-title"
      onCancel={(event) => {
        event.preventDefault()
        onClose()
      }}
      onClick={(event) => {
        if (event.target === event.currentTarget) onClose()
      }}
    >
      {selection && cardProduct && (
        <>
          <button
            className="dialog-close"
            type="button"
            onClick={onClose}
            aria-label="Fermer les propositions"
          >
            ×
          </button>
          <ProductImage
            product={cardProduct}
            eager
          />
          <div className="dialog-content">
            <span className="eyebrow">
              {selection.role === 'recue'
                ? 'Propositions reçues'
                : 'Propositions envoyées'}
            </span>
            <h2 id="proposal-dialog-title">{cardProduct.titre}</h2>
            {cardProduct.prix && (
              <p className="dialog-price">
                {formatPrice(cardProduct.prix)}
                <small> · prix affiché</small>
              </p>
            )}
            {cardProduct.description && <p>{cardProduct.description}</p>}

            {error && (
              <p
                className="form-error"
                role="alert"
              >
                {error}
              </p>
            )}

            <div className="offer-history-box">
              <h3>Historique des propositions sur ce produit</h3>
              {selection.role === 'recue' ? (
                <div className="offer-buyer-groups">
                  {groupOffersByBuyer(offers).map((buyerGroup) => (
                    <div
                      className="offer-buyer-box"
                      key={buyerGroup.buyerId}
                    >
                      <p className="offer-buyer-name">{buyerGroup.buyerName}</p>
                      <ul className="offer-history-list">
                        {buyerGroup.offers.map((offer) => (
                          <li key={offer.id}>
                            <div className="offer-history-row">
                              <span>
                                Offre de <strong>{formatPrice(offer.montant)}</strong>
                              </span>
                              <span className="order-status">
                                {offerStatus[offer.statut] ?? offer.statut}
                              </span>
                            </div>
                            {offer.statut === 'EN_ATTENTE' && (
                              <div className="order-actions">
                                <button
                                  className="button button-primary"
                                  type="button"
                                  disabled={busyId !== null}
                                  onClick={() => onDecide(offer, 'ACCEPTEE')}
                                >
                                  Accepter
                                </button>
                                <button
                                  className="button button-secondary"
                                  type="button"
                                  disabled={busyId !== null}
                                  onClick={() => onDecide(offer, 'REFUSEE')}
                                >
                                  Refuser
                                </button>
                              </div>
                            )}
                          </li>
                        ))}
                      </ul>
                    </div>
                  ))}
                </div>
              ) : (
                <ul className="offer-history-list">
                  {offers.map((offer) => (
                    <li key={offer.id}>
                      <div className="offer-history-row">
                        <span>
                          Offre de <strong>{formatPrice(offer.montant)}</strong>
                        </span>
                        <span className="order-status">
                          {offerStatus[offer.statut] ?? offer.statut}
                        </span>
                      </div>
                      {(offer.statut === 'EN_ATTENTE' || offer.statut === 'ACCEPTEE') && (
                        <div className="order-actions">
                          {offer.statut === 'ACCEPTEE' && (
                            <button
                              className="button button-primary"
                              type="button"
                              disabled={busyId !== null}
                              onClick={() => onPay(offer)}
                            >
                              {busyId === offer.id
                                ? 'Validation…'
                                : `Commander à ${formatPrice(offer.montant)}`}
                            </button>
                          )}
                          <button
                            className="button button-secondary"
                            type="button"
                            disabled={busyId !== null}
                            onClick={() => onCancel(offer)}
                          >
                            Annuler
                          </button>
                        </div>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </div>

            <div className="dialog-actions">
              <button
                className="button button-secondary"
                type="button"
                onClick={onClose}
              >
                Fermer
              </button>
            </div>
          </div>
        </>
      )}
    </dialog>
  )
}

export function PurchasesPanel() {
  const [selectedOrder, setSelectedOrder] = useState(null)
  const { loading, data, products, error } = useRemoteWithProducts(
    () => [getPurchases(), getSentOffers()],
    ([orders, offers]) => [
      ...orders.map((order) => order.annonce_id),
      ...offers.map((offer) => offer.annonce_id),
    ],
    0,
  )

  if (loading) {
    return (
      <p
        className="personal-panel"
        role="status"
      >
        Chargement de tes achats…
      </p>
    )
  }

  if (error) {
    return (
      <p
        className="personal-panel"
        role="alert"
      >
        {error}
      </p>
    )
  }

  const [orders, offers] = data

  return (
    <>
      {orders.length === 0 ? (
        <div className="personal-panel personal-empty">
          <p>Tu n’as encore rien acheté.</p>
        </div>
      ) : (
        <div className="personal-announcements">
          {orders.map((order) => {
            const productOffers = offers.filter(
              (offer) => offer.annonce_id === order.annonce_id,
            )
            return (
              <OrderProductCard
                key={order.id}
                order={order}
                product={products[order.annonce_id]}
                offerCount={productOffers.length}
                role="achat"
                onSelect={setSelectedOrder}
              />
            )
          })}
        </div>
      )}

      <TransactionDialog
        order={selectedOrder}
        product={selectedOrder ? products[selectedOrder.annonce_id] : null}
        offers={
          selectedOrder
            ? offers.filter((offer) => offer.annonce_id === selectedOrder.annonce_id)
            : []
        }
        role="achat"
        onClose={() => setSelectedOrder(null)}
      />
    </>
  )
}

export function SalesPanel() {
  const [selectedSale, setSelectedSale] = useState(null)
  const { loading, data, products, error } = useRemoteWithProducts(
    () => [getSales(), getReceivedOffers()],
    ([sales, offers]) => [
      ...sales.map((sale) => sale.annonce_id),
      ...offers.map((offer) => offer.annonce_id),
    ],
    0,
  )

  if (loading) {
    return (
      <p
        className="personal-panel"
        role="status"
      >
        Chargement de tes ventes…
      </p>
    )
  }

  if (error) {
    return (
      <p
        className="personal-panel"
        role="alert"
      >
        {error}
      </p>
    )
  }

  const [sales, offers] = data

  return (
    <>
      {sales.length === 0 ? (
        <div className="personal-panel personal-empty">
          <p>Aucune vente confirmée pour le moment.</p>
        </div>
      ) : (
        <div className="personal-announcements">
          {sales.map((sale) => {
            const productOffers = offers.filter(
              (offer) => offer.annonce_id === sale.annonce_id,
            )
            return (
              <OrderProductCard
                key={sale.id}
                order={sale}
                product={products[sale.annonce_id]}
                offerCount={productOffers.length}
                role="vente"
                onSelect={setSelectedSale}
              />
            )
          })}
        </div>
      )}

      <TransactionDialog
        order={selectedSale}
        product={selectedSale ? products[selectedSale.annonce_id] : null}
        offers={
          selectedSale
            ? offers.filter((offer) => offer.annonce_id === selectedSale.annonce_id)
            : []
        }
        role="vente"
        onClose={() => setSelectedSale(null)}
      />
    </>
  )
}

export function ProposalsPanel({ onOrderCreated }) {
  const [revision, setRevision] = useState(0)
  const [busyId, setBusyId] = useState(null)
  const [error, setError] = useState('')
  const [selection, setSelection] = useState(null)
  const keys = useRef(new Map())

  const {
    loading,
    data,
    products,
    error: loadError,
  } = useRemoteWithProducts(
    () => [getReceivedOffers(), getSentOffers(), getSales(), getPurchases()],
    ([received, sent]) => [
      ...received.map((offer) => offer.annonce_id),
      ...sent.map((offer) => offer.annonce_id),
    ],
    revision,
  )

  async function decide(offer, statut) {
    if (busyId !== null) return
    setBusyId(offer.id)
    setError('')
    try {
      await decideOffer(offer.id, statut)
      setRevision((value) => value + 1)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusyId(null)
    }
  }

  async function cancel(offer) {
    if (busyId !== null) return
    setBusyId(offer.id)
    setError('')
    try {
      await cancelOffer(offer.id)
      setRevision((value) => value + 1)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusyId(null)
    }
  }

  async function pay(offer) {
    if (busyId !== null) return
    if (!keys.current.has(offer.id)) keys.current.set(offer.id, crypto.randomUUID())
    setBusyId(offer.id)
    setError('')
    try {
      await createOrder({
        cle_achat: keys.current.get(offer.id),
        annonce_id: offer.annonce_id,
        proposition_prix_id: offer.id,
      })
      keys.current.delete(offer.id)
      setSelection(null)
      setRevision((value) => value + 1)
      onOrderCreated?.()
    } catch (failure) {
      if (failure.status !== 503) keys.current.delete(offer.id)
      setError(failure.message)
    } finally {
      setBusyId(null)
    }
  }

  async function cancel(offer) {
    if (busyId !== null) return
    setBusyId(offer.id)
    setError('')
    try {
      await cancelOffer(offer.id)
      setRevision((value) => value + 1)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setBusyId(null)
    }
  }

  if (loading) {
    return (
      <p
        className="personal-panel"
        role="status"
      >
        Chargement de tes propositions…
      </p>
    )
  }

  if (loadError) {
    return (
      <p
        className="personal-panel"
        role="alert"
      >
        {loadError}
      </p>
    )
  }

  const [received, sent, sales, purchases] = data
  const soldAnnonceIds = new Set(sales.map((sale) => sale.annonce_id))
  const boughtAnnonceIds = new Set(
    purchases
      .filter((order) => order.statut === 'CONFIRMEE')
      .map((order) => order.annonce_id),
  )
  const receivedGroups = groupOffersByAnnonce(
    received.filter((offer) => !soldAnnonceIds.has(offer.annonce_id)),
  )
  const sentGroups = groupOffersByAnnonce(
    sent.filter((offer) => !boughtAnnonceIds.has(offer.annonce_id)),
  )
  const activeOffers = selection
    ? (selection.role === 'recue' ? received : sent).filter(
        (offer) => offer.annonce_id === selection.annonceId,
      )
    : []

  return (
    <div className="proposals-space">
      <section className="proposals-section">
        <h2 className="order-heading">Propositions reçues sur mes créations</h2>
        {receivedGroups.length === 0 ? (
          <div className="personal-panel personal-empty">
            <p>Aucune proposition reçue pour le moment.</p>
          </div>
        ) : (
          <div className="personal-announcements">
            {receivedGroups.map((group) => (
              <ProposalProductCard
                key={`recue-${group.annonceId}`}
                group={group}
                product={products[group.annonceId]}
                role="recue"
                onSelect={(next) => {
                  setError('')
                  setSelection(next)
                }}
              />
            ))}
          </div>
        )}
      </section>

      <section className="proposals-section">
        <h2 className="order-heading">Propositions envoyées</h2>
        {sentGroups.length === 0 ? (
          <div className="personal-panel personal-empty">
            <p>Tu n’as encore envoyé aucune proposition de prix.</p>
          </div>
        ) : (
          <div className="personal-announcements">
            {sentGroups.map((group) => (
              <ProposalProductCard
                key={`envoyee-${group.annonceId}`}
                group={group}
                product={products[group.annonceId]}
                role="envoyee"
                onSelect={(next) => {
                  setError('')
                  setSelection(next)
                }}
              />
            ))}
          </div>
        )}
      </section>

      <ProposalDialog
        selection={selection}
        product={selection ? products[selection.annonceId] : null}
        offers={activeOffers}
        busyId={busyId}
        error={error}
        onDecide={decide}
        onPay={pay}
        onCancel={cancel}
        onClose={() => {
          setError('')
          setSelection(null)
        }}
      />
    </div>
  )
}
