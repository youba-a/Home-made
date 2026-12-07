// @vitest-environment jsdom
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'
import { ProductDialog } from '../components/ProductDialog'
import { getAnnonce } from '../api/annonces'

vi.mock('../api/annonces', () => ({
  getAnnonce: vi.fn(),
}))

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = vi.fn(function () {
    this.setAttribute('open', '')
  })
  HTMLDialogElement.prototype.close = vi.fn(function () {
    this.removeAttribute('open')
  })
})

afterEach(() => {
  cleanup()
  vi.clearAllMocks()
})

it('affiche immédiatement les détails déjà chargés sans attendre la requête réseau', () => {
  // La requête de rafraîchissement reste en attente : la modale ne doit pas attendre pour afficher ses infos.
  getAnnonce.mockReturnValueOnce(new Promise(() => {}))

  const product = {
    id: 1,
    type: 'OBJET',
    titre: 'Bougie artisanale',
    description: 'Bougie faite main.',
    prix: '12.00',
    image_url: '/storage/produits/demo-bougie.jpg',
    disponible: true,
    vendeur: { id: 1, nom: 'Vendeur démo' },
    retrait: {
      lieu: {
        type: 'POINT',
        commune: { nom: 'Namur', code_postal: '5000' },
        zone: { nom: 'Namur' },
      },
      debut_retrait: '2026-12-10T17:00:00.000000Z',
      fin_retrait: '2026-12-10T18:00:00.000000Z',
    },
  }

  render(
    <ProductDialog
      product={product}
      onClose={vi.fn()}
      user={null}
      onConnect={vi.fn()}
    />,
  )

  expect(screen.queryByText('Chargement des conditions de retrait…')).toBeNull()
  expect(screen.getByText('Vendeur démo')).toBeTruthy()
  expect(screen.getByText(/Namur \(5000\)/)).toBeTruthy()
})
