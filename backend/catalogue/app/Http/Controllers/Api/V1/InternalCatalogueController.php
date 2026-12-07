<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DisponibiliteService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InternalCatalogueController extends Controller
{
    public function __construct(private readonly DisponibiliteService $disponibilite) {}

    public function showAnnonce(Request $request, int $annonce): JsonResponse
    {
        $this->verifierJetonInterne($request);

        $offreRepasId = $request->filled('offre_repas_id') ? (int) $request->query('offre_repas_id') : null;

        try {
            return response()->json([
                'data' => $this->disponibilite->inspecterAnnoncePourCommande($annonce, $offreRepasId),
            ]);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function reserver(Request $request): JsonResponse
    {
        $this->verifierJetonInterne($request);

        $data = $request->validate([
            'commande_id' => ['required', 'integer', 'min:1'],
            'annonce_id' => ['required', 'integer', 'min:1'],
            'acheteur_id' => ['required', 'integer', 'min:1'],
            'quantite' => ['required', 'integer', 'min:1'],
            'offre_repas_id' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $resultat = $this->disponibilite->reserver(
                (int) $data['commande_id'],
                (int) $data['annonce_id'],
                (int) $data['acheteur_id'],
                (int) $data['quantite'],
                isset($data['offre_repas_id']) ? (int) $data['offre_repas_id'] : null,
            );

            return response()->json(['data' => $resultat]);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }
    }

    private function verifierJetonInterne(Request $request): void
    {
        $attendu = (string) config('services.internal.token');
        $fourni = (string) $request->header('X-Internal-Token', '');

        if ($attendu === '' || ! hash_equals($attendu, $fourni)) {
            abort(401, 'Jeton inter-services invalide.');
        }
    }
}
