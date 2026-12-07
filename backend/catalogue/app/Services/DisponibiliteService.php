<?php

namespace App\Services;

use App\Models\Annonce;
use App\Models\OffreRepas;
use DomainException;
use Illuminate\Support\Facades\DB;

class DisponibiliteService
{
    public function verifierPortionsDisponibles(int $portionsRestantes, int $quantiteDemandee): void
    {
        if ($quantiteDemandee < 1) {
            throw new DomainException('Choisis au moins une portion.');
        }

        if ($quantiteDemandee > $portionsRestantes) {
            throw new DomainException('Il ne reste pas assez de portions pour cette commande.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function inspecterAnnoncePourCommande(int $annonceId, ?int $offreRepasId = null): array
    {
        $annonce = Annonce::query()
            ->with(['vendeur:id,first_name,last_name', 'lieuRetrait.zone', 'lieuRetrait.commune', 'offresRepas.lieuRetrait.zone', 'offresRepas.lieuRetrait.commune'])
            ->find($annonceId);

        if ($annonce === null) {
            throw new DomainException('Cette annonce est introuvable.');
        }

        if ($annonce->type === 'OBJET') {
            $lieu = $annonce->lieuRetrait;
            if ($lieu === null || $annonce->debut_retrait === null || $annonce->fin_retrait === null) {
                throw new DomainException('Les conditions de retrait de cet objet sont incomplètes.');
            }

            return [
                'annonce_id' => $annonce->id,
                'vendeur_id' => $annonce->vendeur_id,
                'vendeur_nom' => $annonce->vendeur?->displayName(),
                'type_annonce' => 'OBJET',
                'titre' => $annonce->titre,
                'prix_unitaire' => (string) $annonce->prix,
                'etat_objet' => $annonce->etat_objet,
                'disponible' => $annonce->etat_objet === 'DISPONIBLE' && $annonce->debut_retrait->isFuture(),
                'offre_repas_id' => null,
                'portions_restantes' => null,
                'lieu_retrait_id' => $lieu->id,
                'zone' => $lieu->zone->nom,
                'commune' => $lieu->commune->nom,
                'code_postal' => $lieu->commune->code_postal,
                'adresse' => $lieu->adresse,
                'limite_achat' => null,
                'debut_retrait' => $annonce->debut_retrait->format('Y-m-d H:i:s'),
                'fin_retrait' => $annonce->fin_retrait->format('Y-m-d H:i:s'),
            ];
        }

        $offre = $annonce->offresRepas
            ->when($offreRepasId !== null, fn ($c) => $c->where('id', $offreRepasId))
            ->first();

        if ($offre === null || $offre->lieuRetrait === null) {
            throw new DomainException('Aucune offre active disponible pour ce repas.');
        }

        $lieu = $offre->lieuRetrait;

        return [
            'annonce_id' => $annonce->id,
            'vendeur_id' => $annonce->vendeur_id,
            'vendeur_nom' => $annonce->vendeur?->displayName(),
            'type_annonce' => 'REPAS',
            'titre' => $annonce->titre,
            'prix_unitaire' => (string) $annonce->prix,
            'etat_objet' => null,
            'disponible' => $offre->portions_restantes > 0 && $offre->limite_achat->isFuture(),
            'offre_repas_id' => $offre->id,
            'portions_restantes' => $offre->portions_restantes,
            'lieu_retrait_id' => $lieu->id,
            'zone' => $lieu->zone->nom,
            'commune' => $lieu->commune->nom,
            'code_postal' => $lieu->commune->code_postal,
            'adresse' => $lieu->adresse,
            'limite_achat' => $offre->limite_achat->format('Y-m-d H:i:s'),
            'debut_retrait' => $offre->debut_retrait->format('Y-m-d H:i:s'),
            'fin_retrait' => $offre->fin_retrait->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reserver(
        int $commandeId,
        int $annonceId,
        int $acheteurId,
        int $quantite,
        ?int $offreRepasId = null,
    ): array {
        $parametres = [
            'annonce_id' => $annonceId,
            'acheteur_id' => $acheteurId,
            'quantite' => $quantite,
            'offre_repas_id' => $offreRepasId,
        ];

        return DB::transaction(function () use ($commandeId, $annonceId, $acheteurId, $quantite, $offreRepasId, $parametres): array {
            $existante = DB::table('operations_disponibilite')
                ->where('commande_id', $commandeId)
                ->lockForUpdate()
                ->first();

            if ($existante !== null) {
                $anciensParametres = json_decode((string) $existante->parametres, true);
                if ($anciensParametres !== $parametres) {
                    throw new DomainException('Cette clé de commande correspond déjà à d’autres paramètres.');
                }

                return json_decode((string) $existante->resultat, true);
            }

            $annonce = Annonce::query()
                ->with(['lieuRetrait.zone', 'lieuRetrait.commune'])
                ->lockForUpdate()
                ->find($annonceId);

            if ($annonce === null) {
                throw new DomainException('Cette annonce est introuvable.');
            }

            if ((int) $annonce->vendeur_id === $acheteurId) {
                throw new DomainException('Tu ne peux pas acheter ta propre annonce.');
            }

            if ($annonce->type === 'OBJET') {
                if ($quantite !== 1 || $offreRepasId !== null) {
                    throw new DomainException('Un objet unique se commande à l’unité.');
                }

                if ($annonce->etat_objet !== 'DISPONIBLE') {
                    throw new DomainException('Cet objet a déjà été vendu.');
                }

                if ($annonce->debut_retrait === null || ! $annonce->debut_retrait->isFuture()) {
                    throw new DomainException('Le délai d’achat de cet objet est dépassé.');
                }

                DB::table('annonces')
                    ->where('id', $annonce->id)
                    ->update(['etat_objet' => 'VENDU']);

                $lieu = $annonce->lieuRetrait;
                $resultat = [
                    'annonce_id' => $annonce->id,
                    'vendeur_id' => $annonce->vendeur_id,
                    'type_annonce' => 'OBJET',
                    'offre_repas_id' => null,
                    'quantite' => 1,
                    'prix_catalogue' => (string) $annonce->prix,
                    'titre' => $annonce->titre,
                    'lieu_retrait_id' => $lieu->id,
                    'zone' => $lieu->zone->nom,
                    'commune' => $lieu->commune->nom,
                    'code_postal' => $lieu->commune->code_postal,
                    'adresse' => $lieu->adresse,
                    'limite_achat' => null,
                    'debut_retrait' => $annonce->debut_retrait->format('Y-m-d H:i:s'),
                    'fin_retrait' => $annonce->fin_retrait->format('Y-m-d H:i:s'),
                ];
            } else {
                $offre = OffreRepas::query()
                    ->with(['lieuRetrait.zone', 'lieuRetrait.commune'])
                    ->where('annonce_id', $annonce->id)
                    ->where('est_active', true)
                    ->when($offreRepasId !== null, fn ($q) => $q->where('id', $offreRepasId))
                    ->lockForUpdate()
                    ->first();

                if ($offre === null || $offre->lieuRetrait === null) {
                    throw new DomainException('Aucune offre active disponible pour ce repas.');
                }

                if (! $offre->limite_achat->isFuture()) {
                    throw new DomainException('La limite d’achat de ce repas est dépassée.');
                }

                $this->verifierPortionsDisponibles((int) $offre->portions_restantes, $quantite);

                $restantes = (int) $offre->portions_restantes - $quantite;
                DB::table('offres_repas')
                    ->where('id', $offre->id)
                    ->update(['portions_restantes' => $restantes]);

                $lieu = $offre->lieuRetrait;
                $resultat = [
                    'annonce_id' => $annonce->id,
                    'vendeur_id' => $annonce->vendeur_id,
                    'type_annonce' => 'REPAS',
                    'offre_repas_id' => $offre->id,
                    'quantite' => $quantite,
                    'portions_restantes' => $restantes,
                    'prix_catalogue' => (string) $annonce->prix,
                    'titre' => $annonce->titre,
                    'lieu_retrait_id' => $lieu->id,
                    'zone' => $lieu->zone->nom,
                    'commune' => $lieu->commune->nom,
                    'code_postal' => $lieu->commune->code_postal,
                    'adresse' => $lieu->adresse,
                    'limite_achat' => $offre->limite_achat->format('Y-m-d H:i:s'),
                    'debut_retrait' => $offre->debut_retrait->format('Y-m-d H:i:s'),
                    'fin_retrait' => $offre->fin_retrait->format('Y-m-d H:i:s'),
                ];
            }

            DB::table('operations_disponibilite')->insert([
                'commande_id' => $commandeId,
                'parametres' => json_encode($parametres, JSON_THROW_ON_ERROR),
                'resultat' => json_encode($resultat, JSON_THROW_ON_ERROR),
                'executee_at' => now()->utc()->format('Y-m-d H:i:s'),
            ]);

            return $resultat;
        });
    }
}
