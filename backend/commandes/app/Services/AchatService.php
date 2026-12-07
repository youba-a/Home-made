<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\PropositionPrix;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AchatService
{
    public function __construct(
        private readonly CatalogueClient $catalogue,
    ) {}

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function creerEtFinaliser(
        array $fiche,
        int $acheteurId,
        string $acheteurNom,
        string $cleAchat,
        int $quantite,
        string $prixUnitaire,
        ?int $propositionId = null,
    ): JsonResponse {
        $estObjet = $fiche['type_annonce'] === 'OBJET';

        $commande = Commande::create([
            'cle_achat' => $cleAchat,
            'acheteur_id' => $acheteurId,
            'vendeur_id' => (int) $fiche['vendeur_id'],
            'annonce_id' => (int) $fiche['annonce_id'],
            'type_annonce' => $fiche['type_annonce'],
            'proposition_prix_id' => $propositionId,
            'offre_repas_id' => $estObjet ? null : (int) $fiche['offre_repas_id'],
            'lieu_retrait_id' => (int) $fiche['lieu_retrait_id'],
            'quantite' => $quantite,
            'prix_unitaire' => $prixUnitaire,
            'statut' => 'EN_COURS',
            'instantane_titre' => (string) $fiche['titre'],
            'instantane_zone' => (string) $fiche['zone'],
            'instantane_commune' => (string) $fiche['commune'],
            'instantane_code_postal' => (string) $fiche['code_postal'],
            'instantane_adresse' => (string) $fiche['adresse'],
            'limite_achat' => $fiche['limite_achat'],
            'debut_retrait' => (string) $fiche['debut_retrait'],
            'fin_retrait' => (string) $fiche['fin_retrait'],
            'parametres_achat' => [
                'annonce_id' => (int) $fiche['annonce_id'],
                'acheteur_id' => $acheteurId,
                'acheteur_nom' => $acheteurNom,
                'quantite' => $quantite,
                'offre_repas_id' => $estObjet ? null : (int) $fiche['offre_repas_id'],
                'proposition_prix_id' => $propositionId,
            ],
            'derniere_tentative_at' => now()->utc(),
        ]);

        return $this->finaliser($commande, 201);
    }

    public function finaliser(Commande $commande, int $successStatus = 200): JsonResponse
    {
        try {
            $confirmation = $this->catalogue->reserverDisponibilite(
                $commande->id,
                (int) $commande->annonce_id,
                (int) $commande->acheteur_id,
                (int) $commande->quantite,
                $commande->offre_repas_id === null ? null : (int) $commande->offre_repas_id,
            );
        } catch (DomainException $exception) {
            $commande->update([
                'statut' => 'ECHOUEE',
                'derniere_tentative_at' => now()->utc(),
                'erreur' => mb_substr($exception->getMessage(), 0, 255),
            ]);

            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (RuntimeException $exception) {
            $commande->update(['derniere_tentative_at' => now()->utc()]);

            return response()->json([
                'message' => $exception->getMessage(),
                'data' => $this->formatter($commande->fresh()),
            ], 503);
        }

        DB::transaction(function () use ($commande, $confirmation): void {
            $commande->update([
                'statut' => 'CONFIRMEE',
                'instantane_adresse' => (string) ($confirmation['adresse'] ?? $commande->instantane_adresse),
                'derniere_tentative_at' => now()->utc(),
                'erreur' => null,
            ]);

            if ($commande->type_annonce === 'OBJET') {
                PropositionPrix::query()
                    ->where('annonce_id', $commande->annonce_id)
                    ->when(
                        $commande->proposition_prix_id !== null,
                        fn ($query) => $query->where('id', '!=', $commande->proposition_prix_id),
                    )
                    ->whereIn('statut', ['EN_ATTENTE', 'ACCEPTEE'])
                    ->update([
                        'statut' => 'CLOTUREE',
                        'decision_at' => now()->utc(),
                    ]);
            }
        });

        return response()->json(['data' => $this->formatter($commande->fresh())], $successStatus);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatter(Commande $commande): array
    {
        $confirmee = $commande->statut === 'CONFIRMEE';

        return [
            'id' => $commande->id,
            'cle_achat' => $commande->cle_achat,
            'annonce_id' => $commande->annonce_id,
            'acheteur_id' => $commande->acheteur_id,
            'acheteur_nom' => $commande->parametres_achat['acheteur_nom'] ?? null,
            'vendeur_id' => $commande->vendeur_id,
            'type_annonce' => $commande->type_annonce,
            'quantite' => $commande->quantite,
            'prix_unitaire' => (string) $commande->prix_unitaire,
            'montant_total' => number_format((float) $commande->prix_unitaire * (int) $commande->quantite, 2, '.', ''),
            'statut' => $commande->statut,
            'titre' => $commande->instantane_titre,
            'zone' => $commande->instantane_zone,
            'commune' => $commande->instantane_commune,
            'code_postal' => $commande->instantane_code_postal,
            'adresse' => $confirmee ? $commande->instantane_adresse : null,
            'debut_retrait' => $commande->debut_retrait?->toISOString(),
            'fin_retrait' => $commande->fin_retrait?->toISOString(),
            'erreur' => $commande->erreur,
            'created_at' => $commande->created_at?->toISOString(),
        ];
    }
}
