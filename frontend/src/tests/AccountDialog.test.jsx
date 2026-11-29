// @vitest-environment jsdom
import { afterEach, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { AccountDialog } from '../components/AccountDialog'
import { login } from '../api/auth'

vi.mock('../api/auth', () => ({
  login: vi.fn(),
  register: vi.fn(),
  logout: vi.fn(),
  getCommunes: vi.fn().mockResolvedValue([]),
}))

afterEach(() => {
  cleanup()
  vi.clearAllMocks()
})

it('affiche une erreur quand la connexion échoue', async () => {
  login.mockRejectedValueOnce(new Error('Email ou mot de passe incorrect.'))
  const user = userEvent.setup()
  render(<AccountDialog open={false} onClose={vi.fn()} onUserChange={vi.fn()} />)

  // Le dialogue fermé est masqué aux technologies d’assistance dans le navigateur.
  const dialog = document.querySelector('dialog')
  dialog.setAttribute('open', '')
  await user.type(screen.getByLabelText('Adresse email'), 'test@example.com')
  await user.type(screen.getByLabelText('Mot de passe'), 'incorrect')
  await user.click(screen.getByRole('button', { name: 'Se connecter' }))

  expect((await screen.findByRole('alert')).textContent).toBe(
    'Email ou mot de passe incorrect.',
  )
})

it('affiche le formulaire d’inscription après un clic sur S’inscrire', async () => {
  const user = userEvent.setup()
  render(<AccountDialog open={false} onClose={vi.fn()} onUserChange={vi.fn()} />)
  document.querySelector('dialog').setAttribute('open', '')

  await user.click(screen.getByRole('button', { name: /S’inscrire/ }))

  expect(screen.getByRole('button', { name: 'Créer mon compte' })).toBeTruthy()
  expect(screen.getByLabelText('Confirmer le mot de passe')).toBeTruthy()
})
