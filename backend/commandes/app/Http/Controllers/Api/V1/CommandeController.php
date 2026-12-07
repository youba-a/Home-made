<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Commande;
use App\Models\PropositionPrix;
use App\Services\AchatService;
use App\Services\CatalogueClient;
use App\Services\JetonUtilisateurService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class CommandeController extends Controller
{
    public function __construct(
        private readonly JetonUtilisateurService $jetons,
        private readonly CatalogueClient $catalogue,
        private readonly AchatService $achats,
    ) {}

    public function achats(Request $request): JsonResponse
    {
        $acheteur = $this->jetons->authentifier($request);

        $commandes = Commande::query()
            ->where('acheteur_id', $acheteur['id'])
            ->where('statut', '!=', 'ECHOUEE')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Commande $commande) => $this->achats->formatter($commande));

        return response()->json(['data' => $commandes]);
    }

    public function ventes(Request $request): JsonResponse
    {
        $vendeur = $this->jetons->authentifier($request);

        $commandes = Commande::query()
            ->where('vendeur_id', $vendeur['id'])
            ->where('statut', 'CONFIRMEE')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Commande $commande) => $this->achats->formatter($commande));

        return response()->json(['data' => $commandes]);
    }

    public function store(Request $request): JsonResponse
    {
        $acheteur = $this->jetons->authentifier($request);

        $data = $request->validate([
            'cle_achat' => ['required', 'uuid'],
            'annonce_id' => ['required', 'integer', 'min:1'],
            'quantite' => ['sometimes', 'integer', 'min:1'],
            'offre_repas_id' => ['nullable', 'integer', 'min:1'],
            'proposition_prix_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $existante = Commande::query()->where('cle_achat', $data['cle_achat'])->first();
        if ($existante !== null) {
            if ((int) $existante->acheteur_id !== $acheteur['id']) {
                return response()->json(['message' => 'Clé d’achat déjà utilisée.'], 409);
            }

            if ($existante->statut === 'CONFIRMEE') {
                return response()->json(['data' => $this->achats->formatter($existante)]);
            }

            if ($existante->statut === 'ECHOUEE') {
                return response()->json(['message' => $existante->erreur ?? 'Cet achat a échoué.'], 409);
            }

            return $this->achats->finaliser($existante);
        }

        $offreRepasId = isset($data['offre_repas_id']) ? (int) $data['offre_repas_id'] : null;

        try {
            $fiche = $this->catalogue->inspecterAnnonce((int) $data['annonce_id'], $offreRepasId);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        if ((int) $fiche['vendeur_id'] === $acheteur['id']) {
            return response()->json(['message' => 'Tu ne peux pas acheter ta propre annonce.'], 422);
        }

        $estObjet = $fiche['type_annonce'] === 'OBJET';
        $quantite = $estObjet ? 1 : (int) ($data['quantite'] ?? 1);
        if (! $estObjet && $quantite > (int) ($fiche['portions_restantes'] ?? 0)) {
            return response()->json(['message' => 'Il ne reste pas assez de portions pour cette commande.'], 422);
        }

        $prixUnitaire = (string) $fiche['prix_unitaire'];
        $propositionId = isset($data['proposition_prix_id']) ? (int) $data['proposition_prix_id'] : null;

        if ($propositionId !== null) {
            if (! $estObjet) {
                return response()->json(['message' => 'Un repas ne peut pas être acheté avec une proposition de prix.'], 422);
            }

            $proposition = PropositionPrix::query()->find($propositionId);
            if (
                $proposition === null
                || (int) $proposition->acheteur_id !== $acheteur['id']
                || (int) $proposition->annonce_id !== (int) $fiche['annonce_id']
                || $proposition->statut !== 'ACCEPTEE'
            ) {
                return response()->json(['message' => 'Cette proposition de prix n’est pas valable pour cet achat.'], 422);
            }

            $prixUnitaire = (string) $proposition->montant;
        }

        return $this->achats->creerEtFinaliser(
            $fiche,
            $acheteur['id'],
            $acheteur['nom'],
            $data['cle_achat'],
            $quantite,
            $prixUnitaire,
            $propositionId,
        );
    }
}
