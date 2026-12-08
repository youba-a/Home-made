// @vitest-environment jsdom
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ProposalsPanel, PurchasesPanel, SalesPanel } from '../components/Orders'
import { getAnnonce } from '../api/annonces'
import { getPurchases, getReceivedOffers, getSales, getSentOffers } from '../api/commandes'

vi.mock('../api/annonces', () => ({
  getAnnonce: vi.fn(),
}))

vi.mock('../api/commandes', () => ({
  cancelOffer: vi.fn(),
  createOrder: vi.fn(),
  decideOffer: vi.fn(),
  getPurchases: vi.fn(),
  getReceivedOffers: vi.fn(),
  getSales: vi.fn(),
  getSentOffers: vi.fn(),
}))

beforeEach(() => {
  HTMLDialogElement.prototype.showModal ??= function showModal() {
    this.setAttribute('open', '')
  }
  HTMLDialogElement.prototype.close ??= function close() {
    this.removeAttribute('open')
  }
})

afterEach(() => {
  cleanup()
  vi.clearAllMocks()
})

it('affiche un achat en carte produit et ouvre ses détails avec l’historique des propositions', async () => {
  getPurchases.mockResolvedValueOnce([
    {
      id: 9,
      annonce_id: 5,
      type_annonce: 'OBJET',
      quantite: 1,
      prix_unitaire: '15.00',
      montant_total: '15.00',
      statut: 'CONFIRMEE',
      titre: 'Vase en céramique',
      zone: 'Namur',
      commune: 'Namur',
      code_postal: '5000',
      adresse: 'Rue de Fer 12',
      debut_retrait: '2030-01-01T17:00:00Z',
      fin_retrait: '2030-01-01T18:00:00Z',
    },
  ])
  getSentOffers.mockResolvedValueOnce([
    { id: 3, annonce_id: 5, montant: '15.00', statut: 'CLOTUREE' },
  ])
  getAnnonce.mockResolvedValueOnce({
    id: 5,
    type: 'OBJET',
    titre: 'Vase en céramique',
    description: 'Vase façonné à la main.',
    categorie: 'Décoration',
    prix: '22.00',
    image_url: '/storage/produits/demo-vase.jpg',
    vendeur: { id: 1, nom: 'Camille' },
  })

  const user = userEvent.setup()
  render(<PurchasesPanel />)

  expect(await screen.findByRole('img', { name: 'Vase en céramique' })).toBeTruthy()
  expect(screen.getByText(/Adresse : Rue de Fer 12/)).toBeTruthy()
  expect(screen.getByText('1 proposition')).toBeTruthy()

  await user.click(
    screen.getByRole('button', { name: 'Voir les détails de Vase en céramique' }),
  )

  expect(
    screen.getByRole('heading', { name: 'Historique des propositions sur ce produit' }),
  ).toBeTruthy()
  expect(screen.getByText('Clôturée')).toBeTruthy()
})

it('affiche les produits vendus en cartes dans Mes ventes', async () => {
  getSales.mockResolvedValueOnce([
    {
      id: 12,
      annonce_id: 7,
      acheteur_nom: 'Camille Martin',
      type_annonce: 'OBJET',
      quantite: 1,
      prix_unitaire: '12.00',
      montant_total: '12.00',
      statut: 'CONFIRMEE',
      titre: 'Bougie artisanale',
      zone: 'Namur',
      commune: 'Namur',
      code_postal: '5000',
      adresse: 'Rue Haute 3',
      debut_retrait: '2030-01-01T17:00:00Z',
      fin_retrait: '2030-01-01T18:00:00Z',
    },
  ])
  getReceivedOffers.mockResolvedValueOnce([])
  getAnnonce.mockResolvedValueOnce({
    id: 7,
    type: 'OBJET',
    titre: 'Bougie artisanale',
    categorie: 'Décoration',
    prix: '12.00',
    image_url: '/storage/produits/demo-bougie.jpg',
    commune: 'Namur',
  })

  render(<SalesPanel />)

  expect(await screen.findByRole('heading', { name: 'Bougie artisanale' })).toBeTruthy()
  expect(screen.getByText('Vendu')).toBeTruthy()
  expect(screen.getByText('Vendu à Camille Martin')).toBeTruthy()
})

it('regroupe les propositions par produit sur une seule carte et par acheteur au clic', async () => {
  getReceivedOffers.mockResolvedValueOnce([
    {
      id: 12,
      annonce_id: 2,
      acheteur_id: 3,
      acheteur_nom: 'Camille Martin',
      montant: '14.00',
      statut: 'EN_ATTENTE',
    },
    {
      id: 11,
      annonce_id: 2,
      acheteur_id: 3,
      acheteur_nom: 'Camille Martin',
      montant: '10.00',
      statut: 'REFUSEE',
    },
    {
      id: 13,
      annonce_id: 2,
      acheteur_id: 4,
      acheteur_nom: 'Paul Dupont',
      montant: '15.00',
      statut: 'EN_ATTENTE',
    },
    { id: 10, annonce_id: 9, montant: '15.00', statut: 'CLOTUREE' },
  ])
  getSentOffers.mockResolvedValueOnce([])
  getSales.mockResolvedValueOnce([{ id: 5, annonce_id: 9, statut: 'CONFIRMEE' }])
  getPurchases.mockResolvedValueOnce([])
  getAnnonce.mockResolvedValueOnce({
    id: 2,
    type: 'OBJET',
    titre: 'Sac cousu main',
    description: 'Sac en tissu fait main.',
    categorie: 'Accessoires',
    prix: '18.00',
    image_url: '/storage/produits/demo-sac.jpg',
    commune: 'Namur',
  })

  const user = userEvent.setup()
  render(<ProposalsPanel />)

  const cards = await screen.findAllByRole('heading', { name: 'Sac cousu main' })
  expect(cards).toHaveLength(1)
  expect(screen.getByText('3 propositions')).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Accepter' })).toBeNull()

  await user.click(
    screen.getByRole('button', { name: 'Voir les propositions pour Sac cousu main' }),
  )

  expect(
    screen.getByRole('heading', { name: 'Historique des propositions sur ce produit' }),
  ).toBeTruthy()
  expect(screen.getByText('Camille Martin')).toBeTruthy()
  expect(screen.getByText('Paul Dupont')).toBeTruthy()
  expect(screen.getAllByRole('button', { name: 'Accepter' })).toHaveLength(2)
  expect(screen.getAllByRole('button', { name: 'Refuser' })).toHaveLength(2)
})

it('permet à l’acheteur de commander ou d’annuler une proposition acceptée', async () => {
  getReceivedOffers.mockResolvedValueOnce([])
  getSentOffers.mockResolvedValueOnce([
    { id: 15, annonce_id: 4, montant: '19.00', statut: 'ACCEPTEE' },
  ])
  getSales.mockResolvedValueOnce([])
  getPurchases.mockResolvedValueOnce([])
  getAnnonce.mockResolvedValueOnce({
    id: 4,
    type: 'OBJET',
    titre: 'Tasse en grès',
    categorie: 'Vaisselle',
    prix: '25.00',
    image_url: '/storage/produits/demo-vase.jpg',
    commune: 'Namur',
  })

  const user = userEvent.setup()
  render(<ProposalsPanel />)

  await user.click(
    await screen.findByRole('button', { name: 'Voir les propositions pour Tasse en grès' }),
  )

  expect(screen.getByRole('button', { name: /Commander à 19/ })).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Annuler' })).toBeTruthy()
})
