<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'cle_achat', 'acheteur_id', 'vendeur_id', 'annonce_id', 'type_annonce',
    'proposition_prix_id', 'offre_repas_id', 'lieu_retrait_id', 'quantite',
    'prix_unitaire', 'statut', 'instantane_titre', 'instantane_zone',
    'instantane_commune', 'instantane_code_postal', 'instantane_adresse',
    'limite_achat', 'debut_retrait', 'fin_retrait', 'parametres_achat',
    'derniere_tentative_at', 'erreur',
])]
class Commande extends Model
{
    protected $table = 'commandes';

    public function propositionPrix(): BelongsTo
    {
        return $this->belongsTo(PropositionPrix::class, 'proposition_prix_id');
    }

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'prix_unitaire' => 'decimal:2',
            'montant_total' => 'decimal:2',
            'limite_achat' => 'datetime',
            'debut_retrait' => 'datetime',
            'fin_retrait' => 'datetime',
            'parametres_achat' => 'array',
            'derniere_tentative_at' => 'datetime',
        ];
    }
}
