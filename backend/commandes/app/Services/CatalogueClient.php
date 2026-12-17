<?php

namespace App\Services;

use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Client HTTP vers Catalogue : lit la fiche d'une annonce et demande
 * la réservation du stock en s'authentifiant avec X-Internal-Token.
 */
class CatalogueClient
{
    /**
     * @return array<string, mixed>
     */
    public function inspecterAnnonce(int $annonceId, ?int $offreRepasId = null): array
    {
        $query = $offreRepasId === null ? [] : ['offre_repas_id' => $offreRepasId];

        try {
            $response = $this->requete()->get("/api/internal/v1/annonces/{$annonceId}", $query);
        } catch (ConnectionException) {
            throw new RuntimeException('Le service Catalogue est temporairement indisponible.');
        }

        if ($response->status() === 422 || $response->status() === 404) {
            throw new DomainException((string) $response->json('message', 'Cette annonce est indisponible.'));
        }

        if (! $response->successful()) {
            throw new RuntimeException('Le service Catalogue n’a pas pu vérifier cette annonce.');
        }

        return (array) $response->json('data');
    }

    /**
     * @return array<string, mixed>
     */
    public function reserverDisponibilite(
        int $commandeId,
        int $annonceId,
        int $acheteurId,
        int $quantite,
        ?int $offreRepasId = null,
    ): array {
        try {
            $response = $this->requete()->post('/api/internal/v1/disponibilite/reserver', [
                'commande_id' => $commandeId,
                'annonce_id' => $annonceId,
                'acheteur_id' => $acheteurId,
                'quantite' => $quantite,
                'offre_repas_id' => $offreRepasId,
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Le service Catalogue est injoignable. Ta commande reste en cours de reprise.');
        }

        if ($response->status() === 409 || $response->status() === 422) {
            throw new DomainException((string) $response->json('message', 'Cet achat ne peut pas être confirmé.'));
        }

        if (! $response->successful()) {
            throw new RuntimeException('La confirmation auprès du Catalogue est en attente.');
        }

        return (array) $response->json('data');
    }

    private function requete()
    {
        return Http::baseUrl((string) config('services.catalogue.url'))
            ->acceptJson()
            ->timeout(8)
            ->withHeader('X-Internal-Token', (string) config('services.catalogue.internal_token'));
    }
}
