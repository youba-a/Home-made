// @vitest-environment jsdom
import { afterEach, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'
import { PurchasePanel } from '../components/PurchasePanel'

vi.mock('../api/commandes', () => ({
  createOrder: vi.fn(),
  createOffer: vi.fn(),
}))

afterEach(() => {
  cleanup()
  vi.clearAllMocks()
})

const object = {
  id: 1,
  type: 'OBJET',
  titre: 'Bougie artisanale',
  disponible: true,
  vendeur: { id: 7, nom: 'Vendeur démo' },
}

it('propose Commander à un visiteur non connecté', () => {
  render(<PurchasePanel product={object} user={null} onConnect={vi.fn()} />)

  expect(screen.getByRole('button', { name: 'Commander' })).toBeTruthy()
})

it('ne propose pas d’acheter sa propre annonce', () => {
  render(<PurchasePanel product={object} user={{ id: 7 }} onConnect={vi.fn()} />)

  expect(screen.queryByRole('button', { name: 'Acheter' })).toBeNull()
  expect(screen.getByText(/tu ne peux pas la commander/)).toBeTruthy()
})

it('propose Acheter et Proposer un prix pour l’objet d’un autre vendeur', () => {
  render(<PurchasePanel product={object} user={{ id: 2 }} onConnect={vi.fn()} />)

  expect(screen.getByRole('button', { name: 'Acheter' })).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Proposer' })).toBeTruthy()
})

it('propose le choix des portions pour un repas', () => {
  const meal = {
    ...object,
    type: 'REPAS',
    offres_repas: [{ id: 4, portions_restantes: 5 }],
  }
  render(<PurchasePanel product={meal} user={{ id: 2 }} onConnect={vi.fn()} />)

  expect(screen.getByLabelText('Portions')).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Proposer' })).toBeNull()
})
