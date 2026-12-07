<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PropositionPrix;
use App\Services\CatalogueClient;
use App\Services\JetonUtilisateurService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PropositionPrixController extends Controller
{
    public function __construct(
        private readonly JetonUtilisateurService $jetons,
        private readonly CatalogueClient $catalogue,
    ) {}

    public function envoyees(Request $request): JsonResponse
    {
        $acheteur = $this->jetons->authentifier($request);

        $propositions = PropositionPrix::query()
            ->where('acheteur_id', $acheteur['id'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $propositions]);
    }

    public function recues(Request $request): JsonResponse
    {
        $vendeur = $this->jetons->authentifier($request);

        $propositions = PropositionPrix::query()
            ->where('vendeur_id', $vendeur['id'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $propositions]);
    }

    public function store(Request $request): JsonResponse
    {
        $acheteur = $this->jetons->authentifier($request);

        $data = $request->validate([
            'annonce_id' => ['required', 'integer', 'min:1'],
            'montant' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
        ]);

        try {
            $fiche = $this->catalogue->inspecterAnnonce((int) $data['annonce_id']);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        if (($fiche['type_annonce'] ?? '') !== 'OBJET') {
            return response()->json(['message' => 'Les propositions de prix sont réservées aux objets uniques.'], 422);
        }

        if ((int) $fiche['vendeur_id'] === $acheteur['id']) {
            return response()->json(['message' => 'Tu ne peux pas faire d’offre sur ta propre annonce.'], 422);
        }

        if (empty($fiche['disponible'])) {
            return response()->json(['message' => 'Cet objet n’est plus disponible.'], 409);
        }

        if ((float) $data['montant'] >= (float) $fiche['prix_unitaire']) {
            return response()->json([
                'message' => 'Propose un montant strictement inférieur au prix affiché.',
            ], 422);
        }

        $proposition = PropositionPrix::create([
            'annonce_id' => (int) $fiche['annonce_id'],
            'acheteur_id' => $acheteur['id'],
            'acheteur_nom' => $acheteur['nom'],
            'vendeur_id' => (int) $fiche['vendeur_id'],
            'montant' => $data['montant'],
            'statut' => 'EN_ATTENTE',
        ]);

        return response()->json(['data' => $proposition], 201);
    }

    public function decide(Request $request, int $proposition): JsonResponse
    {
        $vendeur = $this->jetons->authentifier($request);

        $data = $request->validate([
            'statut' => ['required', 'string', 'in:ACCEPTEE,REFUSEE'],
        ]);

        $cible = PropositionPrix::query()->findOrFail($proposition);

        if ((int) $cible->vendeur_id !== $vendeur['id']) {
            abort(403, 'Seul le vendeur de cette annonce peut répondre à cette proposition.');
        }

        if ($cible->statut !== 'EN_ATTENTE') {
            return response()->json(['message' => 'Cette proposition a déjà été traitée ou clôturée.'], 409);
        }

        $cible->update([
            'statut' => $data['statut'],
            'decision_at' => now()->utc(),
        ]);

        return response()->json(['data' => $cible->fresh()]);
    }

    public function cancel(Request $request, int $proposition): JsonResponse
    {
        $acheteur = $this->jetons->authentifier($request);

        $cible = PropositionPrix::query()->findOrFail($proposition);

        if ((int) $cible->acheteur_id !== $acheteur['id']) {
            abort(403, 'Seul l’auteur de cette proposition peut l’annuler.');
        }

        if (! in_array($cible->statut, ['EN_ATTENTE', 'ACCEPTEE'], true)) {
            return response()->json(['message' => 'Cette proposition est déjà refusée ou clôturée.'], 409);
        }

        $cible->update([
            'statut' => 'CLOTUREE',
            'decision_at' => now()->utc(),
        ]);

        return response()->json(['data' => $cible->fresh()]);
    }
}
